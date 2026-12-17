<?php
/**
 * Tests for the shared conversation routes.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Agent;

use GetWPF\AICore\Agent\Hosts;
use GetWPF\AICore\Rest\ConversationController;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Rest\FakeRequest;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

require_once __DIR__ . '/Fakes.php';
require_once dirname( __DIR__ ) . '/Rest/FakeRequest.php';

/**
 * Conversation controller tests.
 */
class ConversationControllerTest extends SettingsTestCase {

	/**
	 * Host.
	 *
	 * @var FakeHost
	 */
	private $host;

	/**
	 * Register the fake host for user 7.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['getwpf_test_user_id']   = 7;
		$GLOBALS['getwpf_test_caps']      = array( 'manage_options', 'getwpf_ai_use' );
		$GLOBALS['getwpf_test_abilities'] = array();
		Settings::save( array( 'policy' => array( 'preset' => 'standard' ) ) );
		$this->host = new FakeHost();
		$host       = $this->host;
		add_filter(
			'getwpf_ai/hosts',
			static function ( $hosts ) use ( $host ) {
				$hosts[] = $host;
				return $hosts;
			}
		);
		Hosts::reset();
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Hosts::reset();
		unset( $GLOBALS['getwpf_test_user_id'], $GLOBALS['getwpf_test_abilities'], $GLOBALS['getwpf_test_deny_ai_use'] );
		parent::tearDown();
	}

	/**
	 * Body of a response.
	 *
	 * @param mixed $response Response.
	 * @return array
	 */
	private function body( $response ): array {
		return is_object( $response ) && method_exists( $response, 'get_data' ) ? $response->get_data() : $response;
	}

	public function test_registers_all_routes(): void {
		$GLOBALS['getwpf_test_routes'] = array();
		ConversationController::register();
		$routes = array_map(
			static function ( $route ) {
				return $route[0] . $route[1];
			},
			$GLOBALS['getwpf_test_routes']
		);
		foreach ( array( '/ai/conversations', '/ai/conversations/(?P<id>\d+)/step', '/ai/conversations/(?P<id>\d+)/step-stream', '/ai/conversations/(?P<id>\d+)/confirm' ) as $route ) {
			$this->assertContains( 'getwpf/v1' . $route, $routes );
		}
	}

	public function test_permission_needs_known_plugin_and_access(): void {
		$unknown = ConversationController::canUse( new FakeRequest( array( 'plugin' => 'nope' ) ) );
		$this->assertInstanceOf( \WP_Error::class, $unknown );
		$this->assertSame( 'getwpf_ai_unknown_plugin', $unknown->get_error_code() );

		$this->assertTrue( ConversationController::canUse( new FakeRequest( array( 'plugin' => 'fake' ) ) ) );

		$GLOBALS['getwpf_test_deny_ai_use'] = true;
		$GLOBALS['getwpf_test_caps']        = array( 'manage_options' );
		$this->assertInstanceOf( \WP_Error::class, ConversationController::canUse( new FakeRequest( array( 'plugin' => 'fake' ) ) ) );
	}

	public function test_create_list_get_rename_step_delete(): void {
		$created = $this->body( ConversationController::create( new FakeRequest( array( 'plugin' => 'fake' ), array( 'message' => 'Hello world' ) ) ) );
		$this->assertTrue( $created['success'] );
		$this->assertSame( 'running', $created['status'] );
		$id = $created['conversation_id'];

		$list = $this->body( ConversationController::listConversations( new FakeRequest( array( 'plugin' => 'fake' ) ) ) );
		$this->assertCount( 1, $list['conversations'] );

		$this->body(
			ConversationController::rename(
				new FakeRequest(
					array(
						'plugin' => 'fake',
						'id'     => $id,
						'title'  => 'Renamed',
					)
				)
			)
		);
		$this->assertSame( 'Renamed', $this->host->store->conversations[ $id ]['title'] );

		$this->host->provider->responses = array( ScriptedProvider::reply( 'Hi!' ) );
		$state                           = $this->body(
			ConversationController::step(
				new FakeRequest(
					array(
						'plugin' => 'fake',
						'id'     => $id,
					)
				)
			)
		);
		$this->assertSame( 'done', $state['status'] );

		$this->body(
			ConversationController::appendMessage(
				new FakeRequest(
					array(
						'plugin' => 'fake',
						'id'     => $id,
					),
					array( 'content' => 'More' )
				)
			)
		);
		$got = $this->body(
			ConversationController::get(
				new FakeRequest(
					array(
						'plugin' => 'fake',
						'id'     => $id,
					)
				)
			)
		);
		$this->assertCount( 3, $got['messages'] );
		$this->assertSame( array(), $got['pending'] );

		$this->body(
			ConversationController::delete(
				new FakeRequest(
					array(
						'plugin' => 'fake',
						'id'     => $id,
					)
				)
			)
		);
		$this->assertArrayNotHasKey( $id, $this->host->store->conversations );
	}

	public function test_other_users_conversation_is_not_found(): void {
		$id                             = $this->host->store->createConversation( 7, 'fake', 'dashboard', 0, 'Mine' );
		$GLOBALS['getwpf_test_user_id'] = 8;

		foreach ( array( 'get', 'rename', 'delete', 'appendMessage', 'step', 'confirm', 'stepStream' ) as $method ) {
			$result = ConversationController::$method(
				new FakeRequest(
					array(
						'plugin' => 'fake',
						'id'     => $id,
						'title'  => 'x',
					),
					array( 'message' => 'x' )
				)
			);
			$this->assertInstanceOf( \WP_Error::class, $result, $method );
			$this->assertSame( 'not_found', $result->get_error_code(), $method );
		}
		$this->assertArrayHasKey( $id, $this->host->store->conversations );
	}

	public function test_append_refused_while_awaiting_confirmation(): void {
		$id = $this->host->store->createConversation( 7, 'fake', 'dashboard', 0, 'Mine' );
		$this->host->store->updateConversation( $id, array( 'status' => 'awaiting_confirmation' ) );

		$result = ConversationController::appendMessage(
			new FakeRequest(
				array(
					'plugin' => 'fake',
					'id'     => $id,
				),
				array( 'message' => 'x' )
			)
		);

		$this->assertSame( 'pending_confirmation', $result->get_error_code() );
	}
}
