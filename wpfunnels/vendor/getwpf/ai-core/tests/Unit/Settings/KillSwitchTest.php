<?php
/**
 * Tests for the AI kill switch.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Settings;

use GetWPF\AICore\Policy\Gate;
use GetWPF\AICore\Policy\Policy;
use GetWPF\AICore\Rest\SettingsController;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Rest\FakeRequest;

/**
 * Kill switch tests.
 */
class KillSwitchTest extends SettingsTestCase {

	/**
	 * Admin caps and a registered plugin.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['getwpf_test_caps'] = array( 'manage_options' );
		$this->registerPlugins( array( 'mail-mint' => 'Mail Mint' ) );
	}

	/**
	 * Force the tool_policy filter.
	 *
	 * @param string $mode Mode.
	 * @return void
	 */
	private function forceFilter( string $mode ): void {
		add_filter(
			'getwpf_ai/tool_policy',
			static function () use ( $mode ) {
				return $mode;
			}
		);
	}

	public function test_stored_kill_disables_everything_and_restores() {
		Settings::save( array( 'enabled' => true ) );
		$this->assertTrue( Settings::isEnabled() );
		$this->assertTrue( Settings::isPluginEnabled( 'mail-mint' ) );
		$this->assertFalse( Settings::isKilled() );
		$this->assertFalse( Settings::killedByConstant() );

		Settings::setKilled( true );
		$this->assertTrue( Settings::isKilled() );
		$this->assertTrue( Settings::all()['enabled'], 'enabled flag itself is kept' );
		$this->assertFalse( Settings::isEnabled() );
		$this->assertFalse( Settings::isPluginEnabled( 'mail-mint' ) );

		Settings::flush();
		$this->assertTrue( Settings::isKilled(), 'persisted' );

		Settings::setKilled( false );
		$this->assertFalse( Settings::isKilled() );
		$this->assertTrue( Settings::isEnabled() );
		$this->assertTrue( Settings::isPluginEnabled( 'mail-mint' ) );
	}

	public function test_normalise_killed_is_bool() {
		$this->assertFalse( Settings::normalise( array() )['killed'] );
		$this->assertTrue( Settings::normalise( array( 'killed' => 1 ) )['killed'] );
		$this->assertFalse( Settings::normalise( array( 'killed' => '' ) )['killed'] );
	}

	public function test_mode_is_off_for_every_tier_client_and_preset_even_with_auto_filter() {
		$this->forceFilter( 'auto' );
		foreach ( array_keys( Policy::PRESETS ) as $preset ) {
			Settings::save(
				array(
					'enabled' => true,
					'policy'  => array( 'preset' => $preset ),
				)
			);
			Settings::setKilled( true );
			foreach ( Policy::TIERS as $tier ) {
				foreach ( array( 'copilot', 'mcp' ) as $client ) {
					$this->assertSame(
						'off',
						Policy::modeFor(
							'mail-mint/x',
							$tier,
							array(
								'client'  => $client,
								'user_id' => 0,
							)
						),
						"$preset $tier $client"
					);
				}
			}
			Settings::setKilled( false );
		}
		$this->assertSame( 'auto', Policy::modeFor( 'mail-mint/x', 'read', array( 'client' => 'copilot' ) ), 'filter applies again once lifted' );
	}

	public function test_gate_permission_returns_ai_disabled_error() {
		Settings::setKilled( true );
		$result = Gate::permission( 'mail-mint/list-tags', true, 'read' )( null );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'ai_disabled', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data()['status'] );

		// An allow() opt-in cannot override the kill switch? Documented: allow runs before refusal.
		Settings::setKilled( false );
		$this->assertTrue( Gate::permission( 'mail-mint/list-tags', true, 'read' )( null ) );
	}

	public function test_refusal_code_depends_on_kill() {
		$this->assertSame( 'policy_off', Gate::refusal( 'a/b', 'mcp' )->get_error_code() );
		Settings::setKilled( true );
		foreach ( array( 'mcp', 'copilot' ) as $client ) {
			$this->assertSame( 'ai_disabled', Gate::refusal( 'a/b', $client )->get_error_code() );
		}
		$this->assertStringContainsString( 'a/b', Gate::refusal( 'a/b', 'mcp' )->get_error_message() );
	}

	public function test_public_state_exposes_kill_keys() {
		$state = Settings::publicState( 'mail-mint' );
		$this->assertFalse( $state['killed'] );
		$this->assertFalse( $state['killed_by_constant'] );
		Settings::save( array( 'enabled' => true ) );
		Settings::setKilled( true );
		$state = Settings::publicState( 'mail-mint' );
		$this->assertTrue( $state['killed'] );
		$this->assertFalse( $state['killed_by_constant'] );
		$this->assertFalse( $state['enabled'] );
	}

	public function test_rest_save_settings_killed_true_then_false() {
		$state = SettingsController::saveSettings(
			new FakeRequest(
				array( 'plugin' => 'mail-mint' ),
				array(
					'enabled' => true,
					'killed'  => true,
				)
			)
		);
		$this->assertTrue( $state['killed'] );
		$this->assertFalse( $state['enabled'] );
		$this->assertTrue( Settings::isKilled() );

		$state = SettingsController::saveSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ), array( 'plugin_enabled' => true ) ) );
		$this->assertTrue( $state['killed'], 'omitted key leaves it unchanged' );

		$state = SettingsController::saveSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ), array( 'killed' => false ) ) );
		$this->assertFalse( $state['killed'] );
		$this->assertTrue( $state['enabled'] );
	}

	/**
	 * Separate process: a constant cannot be undefined.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_constant_forces_kill_and_cannot_be_lifted() {
		Settings::save( array( 'enabled' => true ) );
		define( 'GETWPF_AI_DISABLED', true );
		$this->forceFilter( 'auto' );

		$this->assertTrue( Settings::killedByConstant() );
		$this->assertTrue( Settings::isKilled() );
		$this->assertFalse( Settings::isEnabled() );
		$this->assertSame( 'off', Policy::modeFor( 'a/b', 'read', array( 'client' => 'copilot' ) ) );
		$this->assertSame( 'ai_disabled', Gate::refusal( 'a/b', 'mcp' )->get_error_code() );

		Settings::setKilled( false );
		$this->assertTrue( Settings::isKilled(), 'setKilled(false) does not lift the constant' );
		$this->assertTrue( Settings::publicState( 'mail-mint' )['killed_by_constant'] );

		$state = SettingsController::saveSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ), array( 'killed' => false ) ) );
		$this->assertTrue( $state['killed'] );
		$this->assertTrue( $state['killed_by_constant'] );
	}

	/**
	 * Separate process: constant defined falsy does not kill.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_falsy_constant_does_not_kill() {
		define( 'GETWPF_AI_DISABLED', false );
		$this->assertFalse( Settings::killedByConstant() );
		$this->assertFalse( Settings::isKilled() );
	}
}
