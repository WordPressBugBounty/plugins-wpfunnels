<?php
/**
 * Tests for the shared agent loop and tool gateway.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Agent;

use GetWPF\AICore\Agent\AgentLoop;
use GetWPF\AICore\Tests\Unit\Rest\FakeRequest;
use GetWPF\AICore\Rest\ConversationController;
use GetWPF\AICore\Agent\Hosts;
use GetWPF\AICore\Agent\Impact;
use GetWPF\AICore\Audit\ActivityLog;
use GetWPF\AICore\Agent\ToolGateway;
use GetWPF\AICore\Policy\Gate;
use GetWPF\AICore\Policy\Policy;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

require_once __DIR__ . '/Fakes.php';
require_once dirname( __DIR__ ) . '/Rest/FakeRequest.php';
require_once dirname( __DIR__ ) . '/Audit/undo-ability-stub.php';

/**
 * Agent loop tests.
 */
class AgentLoopTest extends SettingsTestCase {

	/**
	 * Host under test.
	 *
	 * @var FakeHost
	 */
	private $host;

	/**
	 * Abilities by name.
	 *
	 * @var FakeAbility[]
	 */
	private $abilities = array();

	/**
	 * Previous $wpdb.
	 *
	 * @var mixed
	 */
	private $old_wpdb;

	/**
	 * Fake db.
	 *
	 * @var AgentFakeWpdb
	 */
	private $db;

	/**
	 * Admin user 7 with assistant access, standard preset, a few tools.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['getwpf_test_user_id'] = 7;
		$GLOBALS['getwpf_test_caps']    = array( 'manage_options', 'getwpf_ai_use' );
		Settings::save( array( 'policy' => array( 'preset' => 'standard' ) ) );
		$this->old_wpdb  = isset( $GLOBALS['wpdb'] ) ? $GLOBALS['wpdb'] : null;
		$this->db        = new AgentFakeWpdb();
		$GLOBALS['wpdb'] = $this->db;
		update_option( ActivityLog::DB_VERSION_OPTION, ActivityLog::DB_VERSION );

		$this->host = new FakeHost();
		$this->addAbility( 'fake/read-thing', Policy::TIER_READ );
		$this->addAbility(
			'fake/create-thing',
			Policy::TIER_WRITE,
			static function () {
				return array(
					'thing_id' => 42,
					'api_key'  => 'secret-value',
				);
			}
		);
		$this->addAbility( 'other/read', Policy::TIER_READ );
	}

	/**
	 * Clean globals.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['getwpf_test_abilities'], $GLOBALS['getwpf_test_user_id'] );
		$GLOBALS['wpdb'] = $this->old_wpdb;
		parent::tearDown();
	}

	/**
	 * Register a fake ability.
	 *
	 * @param string        $name Name.
	 * @param string        $tier Tier.
	 * @param callable|null $run  Callback.
	 * @return FakeAbility
	 */
	private function addAbility( string $name, string $tier, $run = null ): FakeAbility {
		$ability                          = new FakeAbility( $name, $tier, $run );
		$this->abilities[ $name ]         = $ability;
		$GLOBALS['getwpf_test_abilities'] = array_values( $this->abilities );
		return $ability;
	}

	/**
	 * A conversation of user 7 with one user message.
	 *
	 * @param string $context_type Context.
	 * @param int    $context_id   Context id.
	 * @return int
	 */
	private function conversation( string $context_type = 'dashboard', int $context_id = 0 ): int {
		$id = $this->host->store->createConversation( 7, 'fake', $context_type, $context_id, 'Test' );
		$this->host->store->appendMessage( $id, 'user', array( 'text' => 'hi' ) );
		return $id;
	}

	/**
	 * Script the provider.
	 *
	 * @param array ...$responses Responses.
	 * @return void
	 */
	private function script( ...$responses ): void {
		$this->host->provider->responses = $responses;
	}

	public function test_definitions_list_only_own_permitted_tools_with_normalised_schema(): void {
		$this->abilities['fake/create-thing']->permission = false;

		$tools = ToolGateway::definitions( $this->host );

		$this->assertSame( array( 'fake/read-thing' ), array_column( $tools, 'name' ) );
		$this->assertInstanceOf( \stdClass::class, $tools[0]['input_schema']['properties']['opt']['properties'] );
		$this->assertSame( array( 'type' => 'string' ), $tools[0]['input_schema']['properties']['ids']['items'] );
		$this->assertSame( Policy::CLIENT_MCP, Gate::client(), 'client restored after listing' );
	}

	public function test_text_reply_finishes_the_turn(): void {
		$id = $this->conversation();
		$this->script( ScriptedProvider::reply( 'Hello there' ) );

		$state = AgentLoop::step( $this->host, $id );

		$this->assertSame( 'done', $state['status'] );
		$this->assertSame( 'Hello there', $state['message'] );
		$system = $this->host->provider->calls[0]['system'];
		$this->assertStringStartsWith( \GetWPF\AICore\Agent\CorePrompt::RULES, $system, 'shared rules first (stable prefix)' );
		$this->assertStringContainsString( 'system:dashboard', $system );
		$this->assertMatchesRegularExpression( '/Today is \d{4}-\d{2}-\d{2}/', substr( $system, -120 ), 'date last' );
		$this->assertSame( 'idle', $this->host->store->conversations[ $id ]['status'] );
	}

	public function test_read_tool_runs_without_asking(): void {
		$id = $this->conversation();
		$this->script( ScriptedProvider::reply( '', array( 'fake/read-thing' => array( 'q' => 1 ) ) ) );

		$state = AgentLoop::step( $this->host, $id );

		$this->assertSame( 'running', $state['status'] );
		$this->assertSame(
			array(
				array(
					'tool'     => 'fake/read-thing',
					'is_error' => false,
				),
			),
			$state['executed']
		);
		$this->assertSame( array( array( 'q' => 1 ) ), $this->abilities['fake/read-thing']->inputs );
		$messages = $this->host->store->decoded( $id );
		$this->assertSame( 'tool', end( $messages )['role'] );
		$this->assertSame( 'c1', end( $messages )['tool_call_id'] );
		$this->assertSame( 'executed', $this->host->events[0][0] );
	}

	public function test_write_tool_waits_for_approval_then_runs_with_confirm_token_and_binds_context(): void {
		$id = $this->conversation();
		$this->script( ScriptedProvider::reply( 'Creating', array( 'fake/create-thing' => array( 'name' => 'A' ) ) ) );

		$state = AgentLoop::step( $this->host, $id );

		$this->assertSame( 'pending_confirmation', $state['status'] );
		$this->assertSame( 'fake/create-thing', $state['pending'][0]['tool'] );
		$this->assertSame( 'Create thing', $state['pending'][0]['summary'] );
		$this->assertSame( array(), $this->abilities['fake/create-thing']->inputs, 'not run yet' );

		// A step while waiting returns the same card.
		$again = AgentLoop::step( $this->host, $id );
		$this->assertSame( 'pending_confirmation', $again['status'] );

		$done = AgentLoop::confirm( $this->host, $id, true );

		$this->assertSame( 'running', $done['status'] );
		$this->assertTrue( $done['executed'][0]['approved'] );
		$this->assertSame(
			array(
				'name'    => 'A',
				'confirm' => true,
			),
			$this->abilities['fake/create-thing']->inputs[0]
		);
		$row = $this->host->store->conversations[ $id ];
		$this->assertSame( 'thing', $row['context_type'] );
		$this->assertSame( 42, $row['context_id'] );
		$this->assertSame( 'Test', $row['title'], 'afterCall may only change the context' );
		$this->assertNull( $row['pending'] );

		$tool_message = $this->host->store->decoded( $id );
		$tool_message = end( $tool_message );
		$this->assertSame( array( 'kind' => 'thing' ), $tool_message['preview'] );
		$this->assertStringNotContainsString( 'secret-value', $tool_message['content'], 'results are redacted' );
	}

	public function test_deny_returns_denied_by_user_with_reason(): void {
		$id = $this->conversation();
		$this->script( ScriptedProvider::reply( '', array( 'fake/create-thing' => array() ) ) );
		AgentLoop::step( $this->host, $id );

		$state = AgentLoop::confirm( $this->host, $id, false, 'not now' );

		$this->assertFalse( $state['executed'][0]['approved'] );
		$messages = $this->host->store->decoded( $id );
		$result   = json_decode( end( $messages )['content'], true );
		$this->assertSame( 'denied_by_user', $result['error'] );
		$this->assertStringContainsString( 'not now', $result['message'] );
		$this->assertSame( array(), $this->abilities['fake/create-thing']->inputs );
		$this->assertSame( 'fake/create-thing', $this->db->inserts[0]['tool'] );
	}

	public function test_always_confirm_tool_asks_and_offers_no_longer_grant(): void {
		$this->host->options['always'] = array( 'fake/read-thing' );
		$id                            = $this->conversation();
		$this->script( ScriptedProvider::reply( '', array( 'fake/read-thing' => array() ) ) );

		$state = AgentLoop::step( $this->host, $id );

		$this->assertSame( 'pending_confirmation', $state['status'] );
		$this->assertSame(
			array(
				'conversation' => false,
				'always'       => false,
			),
			$state['pending'][0]['allow']
		);
	}

	public function test_confirm_without_pending_is_an_error(): void {
		$id = $this->conversation();

		$state = AgentLoop::confirm( $this->host, $id, true );

		$this->assertSame( 'error', $state['status'] );
	}

	public function test_other_plugins_and_unknown_tools_are_refused(): void {
		$id = $this->conversation();
		$this->script(
			ScriptedProvider::reply(
				'',
				array(
					'other/read'   => array(),
					'fake/missing' => array(),
				)
			)
		);

		$state = AgentLoop::step( $this->host, $id );

		$this->assertTrue( $state['executed'][0]['is_error'] );
		$this->assertTrue( $state['executed'][1]['is_error'] );
		$this->assertSame( array(), $this->abilities['other/read']->inputs );
		$this->assertSame( array( 'failed', 'other/read', 'unknown_tool' ), $this->host->events[0] );
	}

	public function test_off_tool_is_refused_with_reason(): void {
		Settings::save(
			array(
				'enabled' => true,
				'killed'  => true,
			)
		);
		$id = $this->conversation();
		$this->script( ScriptedProvider::reply( '', array( 'fake/read-thing' => array() ) ) );

		$state = AgentLoop::step( $this->host, $id );

		$this->assertTrue( $state['executed'][0]['is_error'] );
		$this->assertSame( array(), $this->abilities['fake/read-thing']->inputs );
		$this->assertSame( 'failed', $this->host->events[0][0] );
		$this->assertSame( 'refused', $this->db->inserts[0]['mode'] );
	}

	public function test_other_users_conversation_is_refused(): void {
		$id                             = $this->conversation();
		$GLOBALS['getwpf_test_user_id'] = 8;

		$this->assertSame( 'error', AgentLoop::step( $this->host, $id )['status'] );
		$this->assertSame( 'error', AgentLoop::confirm( $this->host, $id, true )['status'] );
		$this->assertSame( array(), $this->host->provider->calls );
	}

	public function test_provider_error_is_kept_in_the_thread_and_left_out_of_history(): void {
		$id = $this->conversation();
		$this->script( new \WP_Error( 'ai_http_error', 'Boom', array( 'retry_after' => 3 ) ), ScriptedProvider::reply( 'ok' ) );

		$state = AgentLoop::step( $this->host, $id );

		$this->assertSame( 'error', $state['status'] );
		$this->assertSame( 'ai_http_error', $state['code'] );
		$this->assertSame( 3, $state['retry_after'] );
		$messages = $this->host->store->decoded( $id );
		$this->assertTrue( end( $messages )['is_error'] );

		AgentLoop::step( $this->host, $id );
		$history = $this->host->provider->calls[1]['messages'];
		$this->assertSame( array( 'user' ), array_column( $history, 'role' ), 'failed turn not replayed' );
	}

	public function test_errors_not_kept_when_host_opts_out(): void {
		$this->host->options['persist'] = false;
		$id                             = $this->conversation();
		$this->script( new \WP_Error( 'ai_http_error', 'Boom' ) );

		AgentLoop::step( $this->host, $id );

		$this->assertCount( 1, $this->host->store->messages[ $id ] );
	}

	public function test_rate_limit_as_state(): void {
		$this->host->options['rate_state'] = true;
		$id                                = $this->conversation();
		$this->script( new \WP_Error( 'ai_rate_limited', 'Slow down', array( 'retry_after' => 2 ) ) );

		$state = AgentLoop::step( $this->host, $id );

		$this->assertSame( 'rate_limited', $state['status'] );
		$this->assertSame( 2.0, $state['retry_after'] );
		$this->assertCount( 1, $this->host->store->messages[ $id ] );
	}

	public function test_provider_unavailable_is_an_error(): void {
		$this->host->provider = new \WP_Error( 'ai_not_connected', 'Connect first' );
		$id                   = $this->conversation();

		$state = AgentLoop::step( $this->host, $id );

		$this->assertSame( 'ai_not_connected', $state['code'] );
	}

	public function test_empty_reply_gets_fallback_text(): void {
		$id = $this->conversation();
		$this->script( ScriptedProvider::reply( '' ) );

		$state = AgentLoop::step( $this->host, $id );

		$this->assertSame( 'done', $state['status'] );
		$this->assertNotSame( '', $state['message'] );
	}

	public function test_force_tool_use_only_on_first_step_of_turn(): void {
		$this->host->options['force'] = true;
		$id                           = $this->conversation();
		$this->script( ScriptedProvider::reply( '', array( 'fake/read-thing' => array() ) ), ScriptedProvider::reply( 'done' ) );

		AgentLoop::step( $this->host, $id );
		AgentLoop::step( $this->host, $id );

		$this->assertTrue( $this->host->provider->calls[0]['force'] );
		$this->assertFalse( $this->host->provider->calls[1]['force'] );
	}

	public function test_streaming_passes_text_to_callback(): void {
		$id     = $this->conversation();
		$chunks = array();
		$this->script( ScriptedProvider::reply( 'streamed' ) );

		$state = AgentLoop::step(
			$this->host,
			$id,
			static function ( $chunk ) use ( &$chunks ) {
				$chunks[] = $chunk;
			}
		);

		$this->assertSame( 'done', $state['status'] );
		$this->assertSame( array( 'streamed' ), $chunks );
		$this->assertTrue( $this->host->provider->calls[0]['stream'] );
	}

	public function test_before_call_binds_context_id(): void {
		$id = $this->conversation( 'thing', 9 );
		$this->script( ScriptedProvider::reply( '', array( 'fake/read-thing' => array() ) ) );

		AgentLoop::step( $this->host, $id );

		$this->assertSame( array( 'thing_id' => 9 ), $this->abilities['fake/read-thing']->inputs[0] );
	}

	public function test_step_limit_stops_the_turn(): void {
		$id = $this->conversation();
		for ( $i = 0; $i < AgentLoop::MAX_STEPS_PER_TURN; $i++ ) {
			$this->host->store->appendMessage(
				$id,
				'assistant',
				array(
					'text'       => 'x',
					'tool_calls' => array(),
				)
			);
		}

		$state = AgentLoop::step( $this->host, $id );

		$this->assertSame( 'done', $state['status'] );
		$this->assertStringContainsString( 'step limit', $state['message'] );
		$this->assertSame( array(), $this->host->provider->calls );
	}

	public function test_destructive_annotated_tool_offers_no_grant(): void {
		$this->abilities['fake/create-thing']->annotations = array( 'destructive' => true );
		$id = $this->conversation();
		$this->script( ScriptedProvider::reply( '', array( 'fake/create-thing' => array() ) ) );

		$state = AgentLoop::step( $this->host, $id );

		$this->assertSame(
			array(
				'conversation' => false,
				'always'       => false,
			),
			$state['pending'][0]['allow']
		);
	}

	public function test_pending_card_counts_affected_records_and_asks_to_type_above_threshold(): void {
		Settings::save(
			array(
				'policy' => array( 'preset' => 'standard' ),
				'safety' => array( 'bulk_threshold' => 2 ),
			)
		);
		$id    = $this->conversation();
		$this->script( ScriptedProvider::reply( '', array( 'fake/create-thing' => array( 'contact_ids' => array( 1, 2, 3 ) ) ) ) );
		$state = AgentLoop::step( $this->host, $id );

		$this->assertSame(
			array(
				'count' => 3,
				'label' => 'contacts',
			),
			$state['pending'][0]['impact']
		);
		$this->assertSame( 3, $state['pending'][0]['typed_confirm'] );
	}

	public function test_small_or_unknown_impact_needs_no_typing(): void {
		$id    = $this->conversation();
		$this->script( ScriptedProvider::reply( '', array( 'fake/create-thing' => array( 'name' => 'A' ) ) ) );
		$state = AgentLoop::step( $this->host, $id );
		$this->assertNull( $state['pending'][0]['impact'] );
		$this->assertSame( 0, $state['pending'][0]['typed_confirm'] );
	}

	public function test_host_and_filter_can_set_impact(): void {
		$this->assertSame( 5, Impact::fromArguments( array( 'emails' => 'a@x,b@x,c@x,d@x,e@x' ) )['count'] );
		add_filter(
			'getwpf_ai/call_impact',
			static function ( $impact, $name ) {
				return 'fake/send' === $name ? array(
					'count' => 4213,
					'label' => 'contacts in list Customers',
				) : $impact;
			},
			10,
			3
		);
		$impact = Impact::of( $this->host, 'fake/send', array() );
		$this->assertSame( 4213, $impact['count'] );
		$this->assertSame( 4213, Impact::typedConfirm( $impact ) );
	}

	public function test_typed_confirm_is_enforced_by_the_confirm_route(): void {
		Settings::save(
			array(
				'policy' => array( 'preset' => 'standard' ),
				'safety' => array( 'bulk_threshold' => 2 ),
			)
		);
		$host = $this->host;
		add_filter(
			'getwpf_ai/hosts',
			static function ( $hosts ) use ( $host ) {
				$hosts[] = $host;
				return $hosts;
			}
		);
		Hosts::reset();
		$id = $this->conversation();
		$this->script( ScriptedProvider::reply( '', array( 'fake/create-thing' => array( 'contact_ids' => array( 1, 2, 3 ) ) ) ) );
		AgentLoop::step( $this->host, $id );

		$refused = ConversationController::confirm(
			new FakeRequest(
				array(
					'plugin'  => 'fake',
					'id'      => $id,
					'approve' => true,
					'typed'   => '2',
				)
			)
		);
		$this->assertSame( 'getwpf_ai_typed_confirm', $refused->get_error_code() );
		$this->assertSame( array(), $this->abilities['fake/create-thing']->inputs );

		ConversationController::confirm(
			new FakeRequest(
				array(
					'plugin'  => 'fake',
					'id'      => $id,
					'approve' => true,
					'typed'   => '3',
				)
			)
		);
		$this->assertCount( 1, $this->abilities['fake/create-thing']->inputs );
		Hosts::reset();
	}

	public function test_stop_declines_pending_calls(): void {
		$id = $this->conversation();
		$this->script( ScriptedProvider::reply( '', array( 'fake/create-thing' => array() ) ) );
		AgentLoop::step( $this->host, $id );

		$state = AgentLoop::stop( $this->host, $id );

		$this->assertSame( 'stopped', $state['status'] );
		$this->assertSame( array( 'fake/create-thing' ), $state['cancelled'] );
		$this->assertSame( array(), $this->abilities['fake/create-thing']->inputs );
		$this->assertSame( 'idle', $this->host->store->conversations[ $id ]['status'] );
	}

	public function test_stop_during_a_step_discards_the_reply_until_the_next_message(): void {
		$id = $this->conversation();
		// Stop pressed while the provider was answering: the flag is set
		// after the turn began.
		$this->host->store->appendMessage( $id, 'assistant', array( 'text' => 'thinking' ) );
		AgentLoop::stop( $this->host, $id );
		$this->script( ScriptedProvider::reply( 'Late answer', array( 'fake/read-thing' => array() ) ) );

		$state = AgentLoop::step( $this->host, $id );

		$this->assertSame( 'stopped', $state['status'] );
		$this->assertSame( array( 'fake/read-thing' ), $state['cancelled'] );
		$this->assertSame( array(), $this->abilities['fake/read-thing']->inputs );
		$messages = $this->host->store->decoded( $id );
		$last     = end( $messages );
		$this->assertSame( AgentLoop::STOPPED_TEXT, $last['text'] );
		$this->assertSame( array(), $last['tool_calls'] );
		$this->assertStringNotContainsString( 'Late answer', wp_json_encode( $messages ) );
		$this->assertSame( 'idle', $this->host->store->conversations[ $id ]['status'] );

		// A new message from the person starts a fresh turn.
		$this->host->store->appendMessage( $id, 'user', array( 'text' => 'go on' ) );
		$this->script( ScriptedProvider::reply( '', array( 'fake/read-thing' => array() ) ) );
		AgentLoop::step( $this->host, $id );
		$this->assertCount( 1, $this->abilities['fake/read-thing']->inputs );
	}
}
