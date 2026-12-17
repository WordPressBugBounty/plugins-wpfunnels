<?php
/**
 * PolicyController (tool catalog and policy REST).
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Rest;

use GetWPF\AICore\Policy\Policy;
use GetWPF\AICore\Policy\Tiers;
use GetWPF\AICore\Rest\PolicyController;
use GetWPF\AICore\Rest\SettingsController;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

/**
 * Fake WP_Ability.
 */
final class FakePolicyAbility {

	/**
	 * Data.
	 *
	 * @var array
	 */
	private $data;

	/**
	 * Constructor.
	 *
	 * @param string $name Name.
	 * @param array  $meta Meta.
	 * @param string $label Label.
	 */
	public function __construct( string $name, array $meta = array(), string $label = '' ) {
		$this->data = array( $name, $meta, $label );
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return $this->data[0];
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return $this->data[2];
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return 'Does ' . $this->data[0];
	}

	/**
	 * Meta item.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public function get_meta_item( $key, $default = null ) {
		return array_key_exists( $key, $this->data[1] ) ? $this->data[1][ $key ] : $default;
	}
}

/**
 * Policy REST tests.
 */
class PolicyControllerTest extends SettingsTestCase {

	/**
	 * Abilities, tiers, admin user.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['getwpf_test_transients'] = array();
		$GLOBALS['getwpf_test_user_caps']  = array();
		$GLOBALS['getwpf_test_caps']       = array( 'manage_options' );
		$GLOBALS['getwpf_test_user_id']    = 0;
		Tiers::flush();
		add_filter(
			'getwpf_ai/tool_tiers',
			static function ( $tiers ) {
				return array_merge(
					$tiers,
					array(
						'wpfunnels/zeta'     => 'write',
						'wpfunnels/alpha'    => 'destructive',
						'mail-mint/b-write'  => 'write',
						'mail-mint/a-read'   => 'read',
						'mail-mint/z-read'   => 'read',
						'mail-mint/ex-admin' => 'admin',
					)
				);
			}
		);
		$GLOBALS['getwpf_test_abilities'] = array(
			new FakePolicyAbility( 'wpfunnels/zeta', array(), 'Zeta' ),
			new FakePolicyAbility( 'mail-mint/z-read', array(), 'Z Read' ),
			new FakePolicyAbility( 'core/untiered', array(), 'Not ours' ),
			new FakePolicyAbility( 'mail-mint/b-write', array(), 'B Write' ),
			new FakePolicyAbility( 'wpfunnels/alpha', array(), 'Alpha' ),
			new FakePolicyAbility( 'mail-mint/a-read', array(), 'A Read' ),
			new FakePolicyAbility( 'mail-mint/ex-admin', array(), 'Admin' ),
			new FakePolicyAbility( 'other/meta-only', array( Tiers::META_KEY => 'read' ), 'Meta' ),
		);
	}

	/**
	 * Reset.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['getwpf_test_abilities'] );
		Tiers::flush();
		parent::tearDown();
	}

	/**
	 * Request.
	 *
	 * @param array|null $json JSON body.
	 * @return FakeRequest
	 */
	private function req( $json = null ): FakeRequest {
		return new FakeRequest( array(), $json );
	}

	/**
	 * Assert a WP_Error.
	 *
	 * @param mixed  $result Result.
	 * @param string $code   Code.
	 * @param int    $status Status.
	 * @return void
	 */
	private function assertError( $result, string $code, int $status ): void {
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $status, $result->get_error_data()['status'] );
	}

	/**
	 * Tool rows by name.
	 *
	 * @return array
	 */
	private function catalogByName(): array {
		$out = array();
		foreach ( PolicyController::catalog()['tools'] as $row ) {
			$out[ $row['name'] ] = $row;
		}
		return $out;
	}

	/**
	 * Enable overrides (Pro).
	 *
	 * @return void
	 */
	private function pro(): void {
		add_filter( 'getwpf_ai/policy_overrides_enabled', '__return_true' );
	}

	/**
	 * Routes and permission callbacks.
	 */
	public function test_register_routes(): void {
		PolicyController::register();
		$routes = array();
		foreach ( $GLOBALS['getwpf_test_routes'] as $route ) {
			$this->assertSame( 'getwpf/v1', $route[0] );
			$list = isset( $route[2]['methods'] ) ? array( $route[2] ) : $route[2];
			foreach ( $list as $handler ) {
				$this->assertSame( array( SettingsController::class, 'canManage' ), $handler['permission_callback'] );
				$this->assertIsCallable( $handler['callback'] );
				$routes[] = $route[1] . ' ' . $handler['methods'];
			}
		}
		$this->assertSame( array( '/ai/catalog GET', '/ai/policy GET', '/ai/policy POST' ), $routes );

		$GLOBALS['getwpf_test_caps'] = array();
		$this->assertFalse( SettingsController::canManage() );
	}

	/**
	 * Catalog shape.
	 */
	public function test_catalog_shape(): void {
		$result = PolicyController::catalog();
		$this->assertSame( 'standard', $result['preset'] );
		$row = $this->catalogByName()['mail-mint/b-write'];
		$this->assertSame(
			array( 'name', 'label', 'description', 'plugin', 'tier', 'floor', 'toolset', 'copilot', 'mcp' ),
			array_keys( $row )
		);
		$this->assertSame( 'B Write', $row['label'] );
		$this->assertSame( 'Does mail-mint/b-write', $row['description'] );
		$this->assertSame( 'mail-mint', $row['plugin'] );
		$this->assertSame( 'write', $row['tier'] );
		$this->assertSame( 'auto', $row['floor'] );
		$this->assertSame(
			array(
				'configured' => 'ask',
				'effective'  => 'ask',
			),
			$row['copilot']
		);
		$this->assertSame(
			array(
				'configured' => 'auto',
				'effective'  => 'auto',
			),
			$row['mcp']
		);
	}

	/**
	 * Untiered abilities are dropped; meta-tiered ones kept.
	 */
	public function test_catalog_filters_untiered(): void {
		$names = array_keys( $this->catalogByName() );
		$this->assertNotContains( 'core/untiered', $names );
		$this->assertContains( 'other/meta-only', $names );
		$this->assertCount( 7, $names );
	}

	/**
	 * Sorted by plugin, then tier order, then name.
	 */
	public function test_catalog_sorting(): void {
		$names = array_column( PolicyController::catalog()['tools'], 'name' );
		$this->assertSame(
			array(
				'mail-mint/a-read',
				'mail-mint/z-read',
				'mail-mint/b-write',
				'mail-mint/ex-admin',
				'other/meta-only',
				'wpfunnels/zeta',
				'wpfunnels/alpha',
			),
			$names
		);
	}

	/**
	 * Destructive tool floor and effective modes; admin tool for a non-admin user.
	 */
	public function test_catalog_floor_and_effective_modes(): void {
		$rows = $this->catalogByName();
		$this->assertSame( 'ask', $rows['wpfunnels/alpha']['floor'] );
		$this->assertSame( 'ask', $rows['wpfunnels/alpha']['copilot']['effective'] );
		$this->assertSame( 'ask', $rows['mail-mint/ex-admin']['floor'] );

		$GLOBALS['getwpf_test_caps'] = array();
		$rows                        = $this->catalogByName();
		$this->assertSame( 'off', $rows['mail-mint/ex-admin']['copilot']['effective'] );
	}

	/**
	 * Presets change configured modes.
	 */
	public function test_catalog_follows_preset(): void {
		PolicyController::savePolicy( $this->req( array( 'preset' => 'full_auto' ) ) );
		$rows = $this->catalogByName();
		$this->assertSame( 'auto', $rows['mail-mint/b-write']['copilot']['effective'] );
		$this->assertSame( 'ask', $rows['wpfunnels/alpha']['copilot']['effective'] );

		PolicyController::savePolicy( $this->req( array( 'preset' => 'read_only' ) ) );
		$rows = $this->catalogByName();
		$this->assertSame( 'off', $rows['mail-mint/b-write']['copilot']['effective'] );
		$this->assertSame( 'auto', $rows['mail-mint/a-read']['copilot']['effective'] );
	}

	/**
	 * Empty registry yields an empty catalog.
	 */
	public function test_catalog_empty(): void {
		$GLOBALS['getwpf_test_abilities'] = array();
		$this->assertSame( array(), PolicyController::catalog()['tools'] );
	}

	/**
	 * GET policy shape.
	 */
	public function test_get_policy(): void {
		$policy = PolicyController::getPolicy();
		$this->assertSame( 'standard', $policy['preset'] );
		$this->assertSame( Policy::PRESETS, $policy['presets']['copilot'] );
		$this->assertSame( Policy::MCP_PRESETS, $policy['presets']['mcp'] );
		// Empty override columns are objects so they encode as {} in JSON.
		$this->assertEquals( new \stdClass(), $policy['overrides']['copilot'] );
		$this->assertEquals( new \stdClass(), $policy['overrides']['mcp'] );
		$this->assertSame( '{"copilot":{},"mcp":{}}', wp_json_encode( $policy['overrides'] ) );
		$this->assertFalse( $policy['overrides_enabled'] );
		$this->assertFalse( $policy['approval_queue_available'] );

		add_filter( 'getwpf_ai/approval_queue_available', '__return_true' );
		$this->pro();
		$policy = PolicyController::getPolicy();
		$this->assertTrue( $policy['overrides_enabled'] );
		$this->assertTrue( $policy['approval_queue_available'] );
	}

	/**
	 * POST preset.
	 */
	public function test_post_preset(): void {
		$result = PolicyController::savePolicy( $this->req( array( 'preset' => 'full_auto' ) ) );
		$this->assertSame( 'full_auto', $result['preset'] );
		$this->assertSame( 'full_auto', Policy::preset() );
		$result = PolicyController::savePolicy( $this->req( array( 'preset' => 'standard' ) ) );
		$this->assertSame( 'standard', $result['preset'] );
	}

	/**
	 * Invalid presets are 400 and change nothing.
	 */
	public function test_post_invalid_preset(): void {
		foreach ( array( 'bogus', '', 'FULL_AUTO' ) as $bad ) {
			$this->assertError( PolicyController::savePolicy( $this->req( array( 'preset' => $bad ) ) ), 'invalid_preset', 400 );
		}
		$this->assertSame( 'standard', Policy::preset() );
	}

	/**
	 * Tool overrides need Pro.
	 */
	public function test_post_override_requires_pro(): void {
		$body = array(
			'client' => 'copilot',
			'tool'   => 'mail-mint/b-write',
			'mode'   => 'auto',
		);
		$this->assertError( PolicyController::savePolicy( $this->req( $body ) ), 'overrides_pro', 403 );
		$this->assertSame( array(), Policy::stored() );
	}

	/**
	 * Override saved, shown in policy and catalog; cleared with null.
	 */
	public function test_post_override_saved_and_cleared(): void {
		$this->pro();
		$result = PolicyController::savePolicy(
			$this->req(
				array(
					'client' => 'copilot',
					'tool'   => 'mail-mint/b-write',
					'mode'   => 'auto',
				)
			)
		);
		$this->assertSame( array( 'mail-mint/b-write' => 'auto' ), (array) $result['overrides']['copilot'] );
		$this->assertSame( array(), (array) $result['overrides']['mcp'] );
		$row = $this->catalogByName()['mail-mint/b-write'];
		$this->assertSame(
			array(
				'configured' => 'auto',
				'effective'  => 'auto',
			),
			$row['copilot']
		);

		$result = PolicyController::savePolicy(
			$this->req(
				array(
					'client' => 'copilot',
					'tool'   => 'mail-mint/b-write',
					'mode'   => null,
				)
			)
		);
		$this->assertSame( array(), (array) $result['overrides']['copilot'] );
		$this->assertSame( 'ask', $this->catalogByName()['mail-mint/b-write']['copilot']['configured'] );

		// Missing mode key also clears.
		PolicyController::savePolicy(
			$this->req(
				array(
					'client' => 'mcp',
					'tool'   => 'mail-mint/b-write',
					'mode'   => 'off',
				)
			)
		);
		$this->assertSame( 'off', $this->catalogByName()['mail-mint/b-write']['mcp']['effective'] );
		$result = PolicyController::savePolicy(
			$this->req(
				array(
					'client' => 'mcp',
					'tool'   => 'mail-mint/b-write',
				)
			)
		);
		$this->assertSame( array(), (array) $result['overrides']['mcp'] );
	}

	/**
	 * Overrides are clamped to the tier floor.
	 */
	public function test_post_override_clamped_by_floor(): void {
		$this->pro();
		$result = PolicyController::savePolicy(
			$this->req(
				array(
					'client' => 'copilot',
					'tool'   => 'wpfunnels/alpha',
					'mode'   => 'auto',
				)
			)
		);
		$this->assertSame( array( 'wpfunnels/alpha' => 'ask' ), (array) $result['overrides']['copilot'] );
		$row = $this->catalogByName()['wpfunnels/alpha'];
		$this->assertSame( 'ask', $row['copilot']['configured'] );
		$this->assertSame( 'ask', $row['copilot']['effective'] );
	}

	/**
	 * Validation of client, mode and tool.
	 */
	public function test_post_override_validation(): void {
		$this->pro();
		$bad = array(
			array(
				'client' => 'nope',
				'tool'   => 'mail-mint/b-write',
				'mode'   => 'auto',
			),
			array(
				'tool' => 'mail-mint/b-write',
				'mode' => 'auto',
			),
			array(
				'client' => 'copilot',
				'tool'   => 'mail-mint/b-write',
				'mode'   => 'bogus',
			),
		);
		foreach ( $bad as $body ) {
			$this->assertError( PolicyController::savePolicy( $this->req( $body ) ), 'invalid_override', 400 );
		}
		$this->assertError(
			PolicyController::savePolicy(
				$this->req(
					array(
						'client' => 'copilot',
						'tool'   => 'x/unknown',
						'mode'   => 'auto',
					)
				)
			),
			'unknown_tool',
			400
		);
		$this->assertSame( array(), Policy::stored() );
	}

	/**
	 * Preset and override can be sent together; an invalid preset aborts both.
	 */
	public function test_post_preset_and_override_together(): void {
		$this->pro();
		$result = PolicyController::savePolicy(
			$this->req(
				array(
					'preset' => 'read_only',
					'client' => 'copilot',
					'tool'   => 'mail-mint/b-write',
					'mode'   => 'auto',
				)
			)
		);
		$this->assertSame( 'read_only', $result['preset'] );
		$this->assertSame( 'auto', ( (array) $result['overrides']['copilot'] )['mail-mint/b-write'] );

		$this->assertError(
			PolicyController::savePolicy(
				$this->req(
					array(
						'preset' => 'bad',
						'client' => 'copilot',
						'tool'   => 'mail-mint/b-write',
						'mode'   => 'ask',
					)
				)
			),
			'invalid_preset',
			400
		);
		$this->assertSame( 'auto', Policy::stored()['copilot']['tools']['mail-mint/b-write'] );
	}

	public function test_bulk_threshold_get_and_save(): void {
		$this->assertSame( 100, PolicyController::getPolicy()['bulk_threshold'] );
		$saved = PolicyController::savePolicy( $this->req( array( 'bulk_threshold' => 25 ) ) );
		$this->assertSame( 25, $saved['bulk_threshold'] );
		$this->assertSame( 25, \GetWPF\AICore\Agent\Impact::threshold() );
		$this->assertSame( 0, PolicyController::savePolicy( $this->req( array( 'bulk_threshold' => 0 ) ) )['bulk_threshold'] );
	}

	public function test_bulk_threshold_rejects_bad_values(): void {
		foreach ( array( -1, 'abc', 2000000 ) as $bad ) {
			$this->assertSame( 'invalid_bulk_threshold', PolicyController::savePolicy( $this->req( array( 'bulk_threshold' => $bad ) ) )->get_error_code() );
		}
	}
}
