<?php
/**
 * REST: limits in settings and the usage endpoint.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Usage;

use GetWPF\AICore\Rest\ActivityController;
use GetWPF\AICore\Rest\SettingsController;
use GetWPF\AICore\Tests\Unit\Rest\FakeRequest;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;
use GetWPF\AICore\Usage\Meter;

class UsageRestTest extends SettingsTestCase {

	/**
	 * Original wpdb.
	 *
	 * @var mixed
	 */
	private $wpdb;

	protected function setUp(): void {
		parent::setUp();
		$this->registerPlugins( array( 'mail-mint' => 'Mail Mint' ) );
		$this->wpdb = $GLOBALS['wpdb'];
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb;
		parent::tearDown();
	}

	public function test_settings_state_contains_limits() {
		$state = SettingsController::getSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ) ) );
		$this->assertSame( Meter::DEFAULT_LIMITS, $state['limits'] );
	}

	public function test_save_limits_persists_and_clamps() {
		$state = SettingsController::saveSettings(
			new FakeRequest(
				array( 'plugin' => 'mail-mint' ),
				array(
					'limits' => array(
						'requests_per_minute'   => 10,
						'daily_tokens_per_user' => -4,
						'monthly_tokens_site'   => 9000,
					),
				)
			)
		);
		$this->assertSame(
			array(
				'requests_per_minute'   => 10,
				'daily_tokens_per_user' => 0,
				'monthly_tokens_site'   => 9000,
			),
			$state['limits']
		);
		$this->assertSame( 9000, Meter::limits()['monthly_tokens_site'] );
	}

	public function test_save_limits_non_array_is_400() {
		$result = SettingsController::saveSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ), array( 'limits' => 'lots' ) ) );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'invalid_limits', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	public function test_usage_endpoint_shape_and_default_range() {
		$db              = new FakeUsageDb();
		$db->rows        = array(
			array(
				'day'           => '2026-01-02',
				'requests'      => '3',
				'input_tokens'  => '300',
				'output_tokens' => '60',
			),
		);
		$GLOBALS['wpdb'] = $db;
		update_option( Meter::DB_VERSION_OPTION, Meter::DB_VERSION );

		$out = ActivityController::usage(
			new FakeRequest(
				array(
					'from' => '2026-01-01',
					'to'   => '2026-01-31',
				)
			)
		);
		$this->assertSame( array( 'from', 'to', 'detailed', 'rows', 'limits' ), array_keys( $out ) );
		$this->assertSame( '2026-01-01', $out['from'] );
		$this->assertFalse( $out['detailed'] );
		$this->assertSame( $db->rows, $out['rows'] );

		$out = ActivityController::usage(
			new FakeRequest(
				array(
					'from' => 'garbage',
					'to'   => '2026-03-31',
				)
			)
		);
		$this->assertSame( '2026-03-02', $out['from'] );
		$this->assertSame( '2026-03-31', $out['to'] );
	}

	public function test_detailed_view_gated_by_filter() {
		$db              = new FakeUsageDb();
		$GLOBALS['wpdb'] = $db;
		update_option( Meter::DB_VERSION_OPTION, Meter::DB_VERSION );
		$req = new FakeRequest( array( 'view' => 'detailed' ) );

		$out = ActivityController::usage( $req );
		$this->assertFalse( $out['detailed'] );
		$this->assertStringNotContainsString( 'user_id, client', end( $db->queries ) );

		add_filter(
			'getwpf_ai/usage_details_enabled',
			static function () {
				return true;
			}
		);
		$out = ActivityController::usage( $req );
		$this->assertTrue( $out['detailed'] );
		$this->assertStringContainsString( 'user_id, client', end( $db->queries ) );

		// Filter on but view not requested.
		$out = ActivityController::usage( new FakeRequest() );
		$this->assertFalse( $out['detailed'] );
	}

	public function test_usage_route_requires_manage() {
		ActivityController::register();
		$found = false;
		foreach ( $GLOBALS['getwpf_test_routes'] as $route ) {
			if ( '/ai/usage' === $route[1] ) {
				$found = true;
				$this->assertSame( array( SettingsController::class, 'canManage' ), $route[2]['permission_callback'] );
			}
		}
		$this->assertTrue( $found );
	}
}
