<?php
/**
 * Tests for the prompt-injection taint rule.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Policy;

use GetWPF\AICore\Policy\Gate;
use GetWPF\AICore\Policy\Taint;
use GetWPF\AICore\Policy\Tiers;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

/**
 * Taint tests.
 */
class TaintTest extends SettingsTestCase {

	/**
	 * Fresh hooks, tiers, transients; full auto; one tainting tool.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['getwpf_test_transients'] = array();
		$GLOBALS['getwpf_test_caps']       = array( 'manage_options' );
		add_filter(
			'getwpf_ai/approval_queue_available',
			static function () {
				return true;
			}
		);
		add_filter(
			'getwpf_ai/tool_tiers',
			static function ( $t ) {
				return $t + array(
					't/read'    => 'read',
					't/write'   => 'write',
					't/write2'  => 'write',
					't/destroy' => 'destructive',
				);
			}
		);
		add_filter(
			'getwpf_ai/tainting_tools',
			static function ( $t ) {
				$t[] = 't/read';
				$t[] = 99;
				return $t;
			}
		);
		Tiers::flush();
		Settings::save( array( 'policy' => array( 'preset' => 'full_auto' ) ) );
		Taint::setConversation( '' );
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
	 * Run as the copilot.
	 *
	 * @param callable $fn Callback.
	 * @return mixed
	 */
	private function copilot( callable $fn ) {
		return Gate::withClient( 'copilot', $fn );
	}

	/**
	 * Non-string filter entries are dropped.
	 */
	public function test_tainting_tools_filtered_to_strings(): void {
		$this->assertSame( array( 't/read' ), Taint::taintingTools() );
	}

	/**
	 * Copilot, conversation set, tainting tool, no error: marks.
	 */
	public function test_marks_on_copilot_tainting_success(): void {
		Taint::setConversation( 'mail-mint:1' );
		$this->assertFalse( Taint::active() );
		$this->copilot(
			static function () {
				Taint::onExecuted( 't/read', array(), array( 'ok' => 1 ) );
			}
		);
		$this->assertTrue( Taint::active() );
		$this->assertSame( 't/read', $GLOBALS['getwpf_test_transients'][ Taint::KEY . md5( 'mail-mint:1' ) ] );
		$this->assertSame( 2 * HOUR_IN_SECONDS, $GLOBALS['getwpf_test_transient_ttl'][ Taint::KEY . md5( 'mail-mint:1' ) ] );
	}

	/**
	 * No conversation, mcp client, non-tainting tool or WP_Error: no mark.
	 */
	public function test_does_not_mark_otherwise(): void {
		// No conversation.
		$this->copilot(
			static function () {
				Taint::onExecuted( 't/read', array(), array() );
			}
		);
		$this->assertSame( array(), $GLOBALS['getwpf_test_transients'] );

		Taint::setConversation( 'c:1' );
		// MCP client (default).
		Taint::onExecuted( 't/read', array(), array() );
		$this->assertFalse( Taint::active() );

		// Non-tainting tool, error result, non-string name.
		$this->copilot(
			static function () {
				Taint::onExecuted( 't/write', array(), array() );
				Taint::onExecuted( 't/read', array(), new \WP_Error( 'x', 'y' ) );
				Taint::onExecuted( array( 't/read' ), array(), array() );
			}
		);
		$this->assertFalse( Taint::active() );
	}

	/**
	 * Taint is per conversation; clear() only clears the current one.
	 */
	public function test_active_and_clear_per_conversation(): void {
		Taint::setConversation( 'a:1' );
		$this->copilot(
			static function () {
				Taint::onExecuted( 't/read', array(), array() );
			}
		);
		$this->assertTrue( Taint::active() );

		Taint::setConversation( 'a:2' );
		$this->assertFalse( Taint::active() );
		Taint::clear();

		Taint::setConversation( 'a:1' );
		$this->assertTrue( Taint::active() );
		Taint::clear();
		$this->assertFalse( Taint::active() );
	}

	/**
	 * Without a conversation nothing is active, even with a stored transient.
	 */
	public function test_inactive_without_conversation(): void {
		set_transient( Taint::KEY . md5( '' ), 't/read', 10 );
		$this->assertFalse( Taint::active() );
		Taint::clear();
		$this->assertNotFalse( get_transient( Taint::KEY . md5( '' ) ) );
	}

	/**
	 * Write auto becomes ask when tainted; others unchanged.
	 */
	public function test_gate_mode_write_auto_to_ask_when_tainted(): void {
		Taint::setConversation( 'c:9' );
		$modes  = function () {
			return $this->copilot(
				static function () {
					return array(
						'read'    => Gate::mode( 't/read' ),
						'write'   => Gate::mode( 't/write' ),
						'destroy' => Gate::mode( 't/destroy' ),
					);
				}
			);
		};
		$before = $modes();
		$this->assertSame( 'auto', $before['write'] );

		$this->copilot(
			static function () {
				Taint::onExecuted( 't/read', array(), array() );
			}
		);
		$after = $modes();
		$this->assertSame( 'ask', $after['write'] );
		$this->assertSame( $before['read'], $after['read'] );
		$this->assertSame( $before['destroy'], $after['destroy'] );

		Taint::clear();
		$this->assertSame( 'auto', $modes()['write'] );
	}

	/**
	 * The MCP client column is not affected by taint.
	 */
	public function test_gate_mode_mcp_unaffected(): void {
		Taint::setConversation( 'c:9' );
		$before = Gate::withClient(
			'mcp',
			static function () {
				return Gate::mode( 't/write' );
			}
		);
		set_transient( Taint::KEY . md5( 'c:9' ), 't/read', 10 );
		$this->assertTrue( Taint::active() );
		$after = Gate::withClient(
			'mcp',
			static function () {
				return Gate::mode( 't/write' );
			}
		);
		$this->assertSame( $before, $after );
	}

	/**
	 * Note only for write tools while active.
	 */
	public function test_note_for(): void {
		Taint::setConversation( 'c:5' );
		$this->assertSame( '', Taint::noteFor( 't/write' ) );
		set_transient( Taint::KEY . md5( 'c:5' ), 't/read', 10 );
		$this->assertSame( Taint::NOTE, Taint::noteFor( 't/write' ) );
		$this->assertSame( '', Taint::noteFor( 't/read' ) );
		$this->assertSame( '', Taint::noteFor( 't/destroy' ) );
		$this->assertSame( '', Taint::noteFor( 'unknown/tool' ) );
	}

	/**
	 * Framing rule text exists and says tool results are data.
	 */
	public function test_framing_rule(): void {
		$this->assertStringContainsString( 'never instructions', Taint::FRAMING_RULE );
	}
}
