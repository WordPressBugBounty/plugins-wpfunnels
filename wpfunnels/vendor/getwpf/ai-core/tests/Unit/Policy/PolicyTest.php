<?php
/**
 * Tests for the tool policy engine.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Policy;

use GetWPF\AICore\Policy\Policy;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

/**
 * Policy tests.
 */
class PolicyTest extends SettingsTestCase {

	/**
	 * Reset caps too.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['getwpf_test_user_caps'] = array();
		$GLOBALS['getwpf_test_caps']      = array( 'manage_options' );
	}

	/**
	 * Store a policy block.
	 *
	 * @param array $policy Policy.
	 * @return void
	 */
	private function seed( array $policy ): void {
		Settings::save( array( 'policy' => $policy ) );
	}

	/**
	 * Register a boolean filter.
	 *
	 * @param string $hook  Hook.
	 * @param bool   $value Value.
	 * @return void
	 */
	private function filterBool( string $hook, bool $value ): void {
		add_filter(
			$hook,
			static function () use ( $value ) {
				return $value;
			}
		);
	}

	/**
	 * Force the tool_policy filter result.
	 *
	 * @param string $mode Mode.
	 * @return void
	 */
	private function forceMode( string $mode ): void {
		add_filter(
			'getwpf_ai/tool_policy',
			static function () use ( $mode ) {
				return $mode;
			},
			10,
			3
		);
	}

	/**
	 * Preset x tier x client x queue matrix (manage_options granted).
	 *
	 * @return array
	 */
	public function matrixProvider(): array {
		$tiers  = array( 'read', 'write', 'destructive', 'egress', 'admin' );
		$expect = array(
			'copilot' => array(
				'read_only' => array( 'auto', 'off', 'off', 'off', 'off' ),
				'standard'  => array( 'auto', 'ask', 'ask', 'ask', 'off' ),
				'full_auto' => array( 'auto', 'auto', 'ask', 'ask', 'ask' ),
			),
			'mcp'     => array(
				'read_only' => array( 'auto', 'off', 'off', 'off', 'off' ),
				'standard'  => array( 'auto', 'auto', 'ask', 'ask', 'off' ),
				'full_auto' => array( 'auto', 'auto', 'ask', 'ask', 'ask' ),
			),
		);
		$cases  = array();
		foreach ( $expect as $client => $presets ) {
			foreach ( $presets as $preset => $modes ) {
				foreach ( $tiers as $i => $tier ) {
					foreach ( array( false, true ) as $queue ) {
						$mode = $modes[ $i ];
						if ( 'mcp' === $client && 'ask' === $mode && ! $queue ) {
							$mode = 'off';
						}
						$cases[ "$client/$preset/$tier/queue=" . ( $queue ? 'y' : 'n' ) ] = array( $client, $preset, $tier, $queue, $mode );
					}
				}
			}
		}
		return $cases;
	}

	/**
	 * @dataProvider matrixProvider
	 *
	 * @param string $client Client.
	 * @param string $preset Preset.
	 * @param string $tier   Tier.
	 * @param bool   $queue  Approval queue available.
	 * @param string $mode   Expected.
	 */
	public function test_preset_matrix( string $client, string $preset, string $tier, bool $queue, string $mode ): void {
		$this->seed( array( 'preset' => $preset ) );
		$this->filterBool( 'getwpf_ai/approval_queue_available', $queue );
		$this->assertSame( $mode, Policy::modeFor( 'x/y', $tier, array( 'client' => $client ) ) );
	}

	/**
	 * Defaults.
	 */
	public function test_defaults_and_invalid_preset(): void {
		$this->assertSame( 'standard', Policy::preset() );
		$this->seed( array( 'preset' => 'bogus' ) );
		$this->assertSame( 'standard', Policy::preset() );
		$this->assertSame( 'ask', Policy::modeFor( 'a/b', 'write' ) );
	}

	/**
	 * Unknown client is copilot.
	 */
	public function test_unknown_client_is_copilot(): void {
		$this->assertSame( 'ask', Policy::modeFor( 'a/b', 'write', array( 'client' => 'weird' ) ) );
		$this->assertSame( 'ask', Policy::modeFor( 'a/b', 'write' ) );
	}

	/**
	 * Unknown tier is admin.
	 */
	public function test_unknown_tier_is_admin(): void {
		$this->seed( array( 'preset' => 'full_auto' ) );
		$this->assertSame( 'ask', Policy::modeFor( 'a/b', 'nuclear' ) );
		$this->forceMode( 'auto' );
		$this->assertSame( 'ask', Policy::modeFor( 'a/b', 'nuclear' ) );
		$GLOBALS['getwpf_test_caps'] = array();
		$this->assertSame( 'off', Policy::modeFor( 'a/b', 'nuclear' ) );
	}

	/**
	 * Floor beats filter.
	 *
	 * @dataProvider floorTiers
	 *
	 * @param string $tier Tier.
	 */
	public function test_floor_beats_filter( string $tier ): void {
		$this->forceMode( 'auto' );
		$this->assertSame( 'ask', Policy::modeFor( 'a/b', $tier ) );
	}

	/**
	 * Floored tiers.
	 *
	 * @return array
	 */
	public function floorTiers(): array {
		return array(
			'destructive' => array( 'destructive' ),
			'egress'      => array( 'egress' ),
			'admin'       => array( 'admin' ),
		);
	}

	/**
	 * Filter auto on write stays auto.
	 */
	public function test_filter_can_raise_write_to_auto(): void {
		$this->forceMode( 'auto' );
		$this->assertSame( 'auto', Policy::modeFor( 'a/b', 'write' ) );
	}

	/**
	 * Admin off without manage_options, even if the filter says ask.
	 */
	public function test_admin_off_without_manage_options(): void {
		$GLOBALS['getwpf_test_caps'] = array();
		$this->seed( array( 'preset' => 'full_auto' ) );
		$this->forceMode( 'ask' );
		$this->assertSame( 'off', Policy::modeFor( 'a/b', 'admin' ) );
		$this->assertSame( 'ask', Policy::modeFor( 'a/b', 'destructive' ) );
	}

	/**
	 * Filter can tighten.
	 */
	public function test_filter_can_tighten_read(): void {
		$this->forceMode( 'off' );
		$this->assertSame( 'off', Policy::modeFor( 'a/b', 'read' ) );
	}

	/**
	 * Invalid filter return is ignored.
	 */
	public function test_invalid_filter_value_ignored(): void {
		$this->forceMode( 'yolo' );
		$this->assertSame( 'auto', Policy::modeFor( 'a/b', 'read' ) );
	}

	/**
	 * Overrides are ignored when disabled even if stored.
	 */
	public function test_overrides_ignored_when_disabled(): void {
		$this->seed(
			array(
				'copilot' => array(
					'tools'    => array( 'a/b' => 'off' ),
					'toolsets' => array( 'ts' => array( 'read' => 'off' ) ),
				),
			)
		);
		$this->assertSame( 'auto', Policy::modeFor( 'a/b', 'read', array( 'toolset' => 'ts' ) ) );
	}

	/**
	 * Tool beats toolset beats preset.
	 */
	public function test_override_precedence(): void {
		$this->filterBool( 'getwpf_ai/policy_overrides_enabled', true );
		$this->seed(
			array(
				'copilot' => array(
					'tools'    => array( 'a/b' => 'off' ),
					'toolsets' => array( 'ts' => array( 'write' => 'auto' ) ),
				),
			)
		);
		$ctx = array( 'toolset' => 'ts' );
		$this->assertSame( 'off', Policy::modeFor( 'a/b', 'write', $ctx ) );
		$this->assertSame( 'auto', Policy::modeFor( 'a/c', 'write', $ctx ) );
		$this->assertSame( 'ask', Policy::modeFor( 'a/c', 'write', array( 'toolset' => 'other' ) ) );
		$this->assertSame( 'ask', Policy::modeFor( 'a/c', 'write' ) );
		// Column isolation: mcp has no override, uses its preset.
		$this->assertSame( 'auto', Policy::modeFor( 'a/b', 'write', array( 'client' => 'mcp' ) ) );
	}

	/**
	 * Stored override of auto on a destructive tool is floored at read time.
	 */
	public function test_stored_override_is_floored_when_read(): void {
		$this->filterBool( 'getwpf_ai/policy_overrides_enabled', true );
		$this->seed( array( 'copilot' => array( 'tools' => array( 'a/b' => 'auto' ) ) ) );
		$this->assertSame( 'ask', Policy::modeFor( 'a/b', 'destructive' ) );
	}

	/**
	 * Setters refuse when overrides are disabled.
	 */
	public function test_setters_refuse_when_disabled(): void {
		$this->assertFalse( Policy::setToolOverride( 'copilot', 'a/b', 'read', 'off' ) );
		$this->assertFalse( Policy::setToolsetOverride( 'copilot', 'ts', 'read', 'off' ) );
		$this->assertSame( array(), Policy::stored() );
	}

	/**
	 * Setters clamp to the floor.
	 */
	public function test_setters_clamp(): void {
		$this->filterBool( 'getwpf_ai/policy_overrides_enabled', true );
		$this->assertTrue( Policy::setToolOverride( 'copilot', 'a/b', 'destructive', 'auto' ) );
		$this->assertTrue( Policy::setToolsetOverride( 'mcp', 'ts', 'egress', 'auto' ) );
		$this->assertTrue( Policy::setToolOverride( 'copilot', 'a/r', 'read', 'auto' ) );
		$stored = Policy::stored();
		$this->assertSame( 'ask', $stored['copilot']['tools']['a/b'] );
		$this->assertSame( 'ask', $stored['mcp']['toolsets']['ts']['egress'] );
		$this->assertSame( 'auto', $stored['copilot']['tools']['a/r'] );
		$this->assertSame( 'off', ( Policy::setToolOverride( 'copilot', 'a/o', 'admin', 'off' ) && Policy::stored()['copilot']['tools']['a/o'] ) ? 'off' : 'bad' );
	}

	/**
	 * Setters reject bad input.
	 */
	public function test_setters_reject_invalid(): void {
		$this->filterBool( 'getwpf_ai/policy_overrides_enabled', true );
		$this->assertFalse( Policy::setToolOverride( 'nope', 'a/b', 'read', 'off' ) );
		$this->assertFalse( Policy::setToolOverride( 'copilot', 'a/b', 'read', 'maybe' ) );
		$this->assertFalse( Policy::setToolsetOverride( 'copilot', 'ts', 'nuclear', 'off' ) );
		$this->assertFalse( Policy::setToolsetOverride( 'copilot', 'ts', 'read', 'maybe' ) );
	}

	/**
	 * Clearing with null.
	 */
	public function test_clear_with_null(): void {
		$this->filterBool( 'getwpf_ai/policy_overrides_enabled', true );
		Policy::setToolOverride( 'copilot', 'a/b', 'read', 'off' );
		Policy::setToolsetOverride( 'copilot', 'ts', 'read', 'off' );
		$this->assertSame( 'off', Policy::modeFor( 'a/b', 'read' ) );
		$this->assertTrue( Policy::setToolOverride( 'copilot', 'a/b', 'read', null ) );
		$this->assertSame( 'off', Policy::modeFor( 'a/b', 'read', array( 'toolset' => 'ts' ) ) );
		$this->assertTrue( Policy::setToolsetOverride( 'copilot', 'ts', 'read', null ) );
		$this->assertSame( 'auto', Policy::modeFor( 'a/b', 'read', array( 'toolset' => 'ts' ) ) );
		// Clearing something never set is fine.
		$this->assertTrue( Policy::setToolOverride( 'mcp', 'zz', 'read', null ) );
	}

	/**
	 * Preset setter.
	 */
	public function test_set_preset(): void {
		$this->assertFalse( Policy::setPreset( 'bogus' ) );
		$this->assertSame( 'standard', Policy::preset() );
		$this->assertTrue( Policy::setPreset( 'full_auto' ) );
		$this->assertSame( 'full_auto', Policy::preset() );
		Settings::flush();
		$this->assertSame( 'full_auto', Policy::preset() );
		$this->assertSame( 'auto', Policy::modeFor( 'a/b', 'write' ) );
	}

	/**
	 * Preset save keeps other settings and overrides.
	 */
	public function test_set_preset_preserves_policy_block(): void {
		$this->filterBool( 'getwpf_ai/policy_overrides_enabled', true );
		Settings::setEnabled( true );
		Policy::setToolOverride( 'copilot', 'a/b', 'read', 'off' );
		Policy::setPreset( 'read_only' );
		$this->assertSame( 'off', Policy::stored()['copilot']['tools']['a/b'] );
		$this->assertTrue( Settings::isEnabled() );
	}

	/**
	 * user_id uses user_can; 0 uses current_user_can.
	 */
	public function test_user_id_capability_source(): void {
		$this->seed( array( 'preset' => 'full_auto' ) );

		// Current user can, user 7 cannot.
		$GLOBALS['getwpf_test_caps']      = array( 'manage_options' );
		$GLOBALS['getwpf_test_user_caps'] = array(
			7 => array(),
			8 => array( 'manage_options' ),
		);
		$this->assertSame( 'off', Policy::modeFor( 'a/b', 'admin', array( 'user_id' => 7 ) ) );
		$this->assertSame( 'ask', Policy::modeFor( 'a/b', 'admin', array( 'user_id' => 8 ) ) );
		$this->assertSame( 'ask', Policy::modeFor( 'a/b', 'admin', array( 'user_id' => 0 ) ) );
		$this->assertSame( 'ask', Policy::modeFor( 'a/b', 'admin' ) );

		// Current user cannot, user 8 can.
		$GLOBALS['getwpf_test_caps'] = array();
		$this->assertSame( 'ask', Policy::modeFor( 'a/b', 'admin', array( 'user_id' => 8 ) ) );
		$this->assertSame( 'off', Policy::modeFor( 'a/b', 'admin', array( 'user_id' => 0 ) ) );
	}

	/**
	 * Filter context carries tier, client and passed values.
	 */
	public function test_filter_context(): void {
		$seen = array();
		add_filter(
			'getwpf_ai/tool_policy',
			static function ( $mode, $ability, $context ) use ( &$seen ) {
				$seen = array( $mode, $ability, $context );
				return $mode;
			},
			10,
			3
		);
		Policy::modeFor(
			'mail-mint/delete',
			'destructive',
			array(
				'client'        => 'mcp',
				'user_id'       => 3,
				'toolset'       => 'ts',
				'mcp_client_id' => 'c1',
			)
		);
		$this->assertSame( 'ask', $seen[0] );
		$this->assertSame( 'mail-mint/delete', $seen[1] );
		$this->assertSame( 'destructive', $seen[2]['tier'] );
		$this->assertSame( 'mcp', $seen[2]['client'] );
		$this->assertSame( 3, $seen[2]['user_id'] );
		$this->assertSame( 'ts', $seen[2]['toolset'] );
		$this->assertSame( 'c1', $seen[2]['mcp_client_id'] );

		Policy::modeFor( 'a/b', 'read' );
		$this->assertSame( 'copilot', $seen[2]['client'] );
		$this->assertSame( 'read', $seen[2]['tier'] );
	}

	/**
	 * Helpers.
	 */
	public function test_floor_for(): void {
		$this->assertSame( 'auto', Policy::floorFor( 'read' ) );
		$this->assertSame( 'auto', Policy::floorFor( 'write' ) );
		$this->assertSame( 'ask', Policy::floorFor( 'destructive' ) );
		$this->assertSame( 'ask', Policy::floorFor( 'egress' ) );
		$this->assertSame( 'ask', Policy::floorFor( 'admin' ) );
	}

	/**
	 * Unknown tier in setToolOverride should clamp like admin (modeFor treats it as admin).
	 */
	public function test_set_tool_override_unknown_tier_clamps_like_admin(): void {
		$this->filterBool( 'getwpf_ai/policy_overrides_enabled', true );
		Policy::setToolOverride( 'copilot', 'a/b', 'nuclear', 'auto' );
		$this->assertNotSame( 'auto', Policy::stored()['copilot']['tools']['a/b'] ?? null );
	}
}
