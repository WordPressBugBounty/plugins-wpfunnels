<?php
/**
 * Tests for per-conversation tool grants.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Policy;

use GetWPF\AICore\Policy\ConversationGrants;
use GetWPF\AICore\Policy\Gate;
use GetWPF\AICore\Policy\Policy;
use GetWPF\AICore\Policy\Taint;
use GetWPF\AICore\Policy\Tiers;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

/**
 * ConversationGrants tests.
 */
class ConversationGrantsTest extends SettingsTestCase {

	/**
	 * Tier map and clean state.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['getwpf_test_transients'] = array();
		$GLOBALS['getwpf_test_user_caps']  = array();
		$GLOBALS['getwpf_test_caps']       = array( 'manage_options' );
		Taint::setConversation( '' );
		Tiers::flush();
		add_filter(
			'getwpf_ai/tool_tiers',
			static function ( $tiers ) {
				return array_merge(
					$tiers,
					array(
						't/read'    => 'read',
						't/write'   => 'write',
						't/write2'  => 'write',
						't/destroy' => 'destructive',
						't/egress'  => 'egress',
						't/admin'   => 'admin',
					)
				);
			}
		);
	}

	/**
	 * Reset static state.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Taint::setConversation( '' );
		Tiers::flush();
		parent::tearDown();
	}

	/**
	 * Enable per-tool overrides (Pro).
	 *
	 * @return void
	 */
	private function enableOverrides(): void {
		add_filter( 'getwpf_ai/policy_overrides_enabled', '__return_true' );
	}

	/**
	 * Read and write tools can be granted.
	 */
	public function test_allow_read_and_write_only(): void {
		Taint::setConversation( 'c:1' );
		$this->assertTrue( ConversationGrants::allow( 't/write' ) );
		$this->assertTrue( ConversationGrants::allow( 't/read' ) );
		foreach ( array( 't/destroy', 't/egress', 't/admin' ) as $name ) {
			$this->assertFalse( ConversationGrants::allow( $name ), $name );
			$this->assertFalse( ConversationGrants::allows( $name ), $name );
		}
		$this->assertTrue( ConversationGrants::allows( 't/write' ) );
		$this->assertFalse( ConversationGrants::allows( 't/write2' ) );
	}

	/**
	 * An unknown tool is admin tier and never granted.
	 */
	public function test_unknown_tool_not_granted(): void {
		Taint::setConversation( 'c:1' );
		$this->assertFalse( ConversationGrants::allow( 'x/unknown' ) );
	}

	/**
	 * No conversation, no grant.
	 */
	public function test_no_conversation_returns_false(): void {
		$this->assertFalse( ConversationGrants::allow( 't/write' ) );
		$this->assertFalse( ConversationGrants::allows( 't/write' ) );
		$this->assertSame( array(), $GLOBALS['getwpf_test_transients'] );
	}

	/**
	 * Grants are per conversation and expire after a day.
	 */
	public function test_isolation_and_ttl(): void {
		Taint::setConversation( 'c:1' );
		ConversationGrants::allow( 't/write' );
		$this->assertSame( DAY_IN_SECONDS, $GLOBALS['getwpf_test_transient_ttl'][ ConversationGrants::KEY . md5( 'c:1' ) ] );

		Taint::setConversation( 'c:2' );
		$this->assertFalse( ConversationGrants::allows( 't/write' ) );
		ConversationGrants::allow( 't/write2' );
		$this->assertTrue( ConversationGrants::allows( 't/write2' ) );
		$this->assertFalse( ConversationGrants::allows( 't/write' ) );

		Taint::setConversation( 'c:1' );
		$this->assertTrue( ConversationGrants::allows( 't/write' ) );
		$this->assertFalse( ConversationGrants::allows( 't/write2' ) );
	}

	/**
	 * A grant for a tool that later becomes floor-limited is ignored.
	 */
	public function test_stale_grant_for_floor_tool_ignored(): void {
		Taint::setConversation( 'c:1' );
		set_transient( ConversationGrants::KEY . md5( 'c:1' ), array( 't/destroy' => true ), DAY_IN_SECONDS );
		$this->assertFalse( ConversationGrants::allows( 't/destroy' ) );
	}

	/**
	 * Standard preset, copilot: write ask becomes auto with a grant; mcp unaffected.
	 */
	public function test_gate_mode_grant_turns_ask_into_auto(): void {
		Settings::save( array( 'policy' => array( 'preset' => 'standard' ) ) );
		Taint::setConversation( 'c:1' );
		$copilot = static function ( $name ) {
			return Gate::withClient(
				'copilot',
				static function () use ( $name ) {
					return Gate::mode( $name );
				}
			);
		};
		$this->assertSame( 'ask', $copilot( 't/write' ) );
		ConversationGrants::allow( 't/write' );
		$this->assertSame( 'auto', $copilot( 't/write' ) );
		$this->assertSame( 'ask', $copilot( 't/write2' ), 'other tool still asks' );
		$this->assertSame( 'ask', $copilot( 't/destroy' ) );

		// MCP column is auto for writes anyway, and a grant never loosens it.
		$this->assertSame( 'auto', Gate::mode( 't/write' ) );
		$this->assertSame( 'off', Gate::mode( 't/destroy' ), 'no approval queue: ask over MCP is off' );

		// A different conversation does not inherit the grant.
		Taint::setConversation( 'c:2' );
		$this->assertSame( 'ask', $copilot( 't/write' ) );
	}

	/**
	 * Read-only preset: a grant cannot turn off into auto.
	 */
	public function test_grant_does_not_override_off(): void {
		Settings::save( array( 'policy' => array( 'preset' => 'read_only' ) ) );
		Taint::setConversation( 'c:1' );
		ConversationGrants::allow( 't/write' );
		$mode = Gate::withClient(
			'copilot',
			static function () {
				return Gate::mode( 't/write' );
			}
		);
		$this->assertSame( 'off', $mode );
	}

	/**
	 * Taint beats a grant: a tainted turn asks before a write.
	 */
	public function test_taint_beats_grant(): void {
		Settings::save( array( 'policy' => array( 'preset' => 'standard' ) ) );
		Taint::setConversation( 'c:1' );
		ConversationGrants::allow( 't/write' );
		$mode = static function () {
			return Gate::withClient(
				'copilot',
				static function () {
					return Gate::mode( 't/write' );
				}
			);
		};
		$this->assertSame( 'auto', $mode() );
		set_transient( Taint::KEY . md5( 'c:1' ), 't/read', HOUR_IN_SECONDS );
		$this->assertTrue( Taint::active() );
		$this->assertSame( 'ask', $mode() );
		Taint::clear();
		$this->assertSame( 'auto', $mode() );
	}

	/**
	 * Options: conversation for read/write only.
	 */
	public function test_options_conversation(): void {
		$this->assertTrue( ConversationGrants::options( 't/write' )['conversation'] );
		$this->assertTrue( ConversationGrants::options( 't/read' )['conversation'] );
		foreach ( array( 't/destroy', 't/egress', 't/admin', 'x/unknown' ) as $name ) {
			$this->assertSame(
				array(
					'conversation' => false,
					'always'       => false,
				),
				ConversationGrants::options( $name ),
				$name
			);
		}
	}

	/**
	 * Always needs the overrides filter and manage_options.
	 */
	public function test_options_always_requires_overrides_and_cap(): void {
		$this->assertFalse( ConversationGrants::options( 't/write' )['always'], 'no Pro filter' );

		$this->enableOverrides();
		$this->assertTrue( ConversationGrants::options( 't/write' )['always'] );
		$this->assertFalse( ConversationGrants::options( 't/destroy' )['always'] );

		$GLOBALS['getwpf_test_caps'] = array();
		$options                     = ConversationGrants::options( 't/write' );
		$this->assertFalse( $options['always'], 'no manage_options' );
		$this->assertTrue( $options['conversation'] );
	}

	/**
	 * Once applies nothing.
	 */
	public function test_apply_once(): void {
		Taint::setConversation( 'c:1' );
		$this->enableOverrides();
		$this->assertSame( array(), ConversationGrants::applyApproval( array( 't/write' ), 'once' ) );
		$this->assertFalse( ConversationGrants::allows( 't/write' ) );
		$this->assertSame( array(), Policy::stored() );
		$this->assertSame( array(), ConversationGrants::applyApproval( array( 't/write' ), 'bogus' ) );
	}

	/**
	 * Conversation scope grants floor-auto tools and skips the rest.
	 */
	public function test_apply_conversation(): void {
		Taint::setConversation( 'c:1' );
		$applied = ConversationGrants::applyApproval( array( 't/write', 't/destroy', 't/write', 't/egress', 't/read', 5 ), 'conversation' );
		$this->assertSame( array( 't/write', 't/read' ), array_values( $applied ) );
		$this->assertTrue( ConversationGrants::allows( 't/write' ) );
		$this->assertFalse( ConversationGrants::allows( 't/destroy' ) );
		$this->assertSame( array(), Policy::stored(), 'no override written' );
	}

	/**
	 * Conversation scope without a conversation applies nothing.
	 */
	public function test_apply_conversation_without_conversation(): void {
		$this->assertSame( array(), ConversationGrants::applyApproval( array( 't/write' ), 'conversation' ) );
	}

	/**
	 * Always writes a copilot override only for floor-auto tools, with Pro and admin.
	 */
	public function test_apply_always(): void {
		$this->enableOverrides();
		$applied = ConversationGrants::applyApproval( array( 't/write', 't/destroy', 't/admin' ), 'always' );
		$this->assertSame( array( 't/write' ), array_values( $applied ) );
		$stored = Policy::stored();
		$this->assertSame( array( 't/write' => 'auto' ), $stored['copilot']['tools'] );
		$this->assertArrayNotHasKey( 'mcp', $stored );
		$this->assertSame( 'auto', Policy::configuredMode( 't/write', 'write', 'copilot' ) );
	}

	/**
	 * Always is ignored without Pro or without manage_options.
	 */
	public function test_apply_always_blocked(): void {
		$this->assertSame( array(), ConversationGrants::applyApproval( array( 't/write' ), 'always' ), 'no Pro' );
		$this->assertSame( array(), Policy::stored() );

		$this->enableOverrides();
		$GLOBALS['getwpf_test_caps'] = array();
		$this->assertSame( array(), ConversationGrants::applyApproval( array( 't/write' ), 'always' ), 'no cap' );
		$this->assertSame( array(), Policy::stored() );
	}
}
