<?php
/**
 * Usage meter: limits, check(), record(), totals.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Usage;

use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;
use GetWPF\AICore\Usage\Meter;

class MeterTest extends SettingsTestCase {

	/**
	 * Original wpdb.
	 *
	 * @var mixed
	 */
	private $wpdb;

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb                           = $GLOBALS['wpdb'];
		$GLOBALS['getwpf_test_transients']    = array();
		$GLOBALS['getwpf_test_transient_ttl'] = array();
		$GLOBALS['getwpf_test_user_id']       = 7;
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb;
		parent::tearDown();
	}

	private function db(): FakeUsageDb {
		$db              = new FakeUsageDb();
		$GLOBALS['wpdb'] = $db;
		update_option( Meter::DB_VERSION_OPTION, Meter::DB_VERSION );
		return $db;
	}

	public function test_limits_defaults() {
		$this->assertSame(
			array(
				'requests_per_minute'   => 30,
				'daily_tokens_per_user' => 0,
				'monthly_tokens_site'   => 0,
			),
			Meter::limits()
		);
	}

	public function test_set_limits_stores_and_clamps_negatives() {
		$saved = Meter::setLimits(
			array(
				'requests_per_minute'   => '5',
				'daily_tokens_per_user' => -10,
				'monthly_tokens_site'   => 1000,
				'bogus'                 => 9,
			)
		);
		$this->assertSame(
			array(
				'requests_per_minute'   => 5,
				'daily_tokens_per_user' => 0,
				'monthly_tokens_site'   => 1000,
			),
			$saved
		);
		$this->assertArrayNotHasKey( 'bogus', \GetWPF\AICore\Settings\Settings::all()['limits'] );
		$this->assertSame( $saved, Meter::limits() );
	}

	public function test_set_limits_partial_keeps_others() {
		Meter::setLimits( array( 'monthly_tokens_site' => 500 ) );
		Meter::setLimits( array( 'requests_per_minute' => 3 ) );
		$this->assertSame( 500, Meter::limits()['monthly_tokens_site'] );
		$this->assertSame( 3, Meter::limits()['requests_per_minute'] );
	}

	public function test_negative_stored_value_reads_as_zero() {
		$all           = \GetWPF\AICore\Settings\Settings::all();
		$all['limits'] = array( 'requests_per_minute' => -5 );
		\GetWPF\AICore\Settings\Settings::save( $all );
		$this->assertSame( 0, Meter::limits()['requests_per_minute'] );
	}

	public function test_filter_overrides_known_keys_only() {
		add_filter(
			'getwpf_ai/limits',
			static function ( $limits ) {
				$limits['daily_tokens_per_user'] = '250';
				$limits['unknown']               = 1;
				return $limits;
			}
		);
		$limits = Meter::limits();
		$this->assertSame( 250, $limits['daily_tokens_per_user'] );
		$this->assertArrayNotHasKey( 'unknown', $limits );
		$this->assertSame( 30, $limits['requests_per_minute'] );
	}

	public function test_filter_non_array_ignored() {
		add_filter(
			'getwpf_ai/limits',
			static function () {
				return 'nope';
			}
		);
		$this->assertSame( 30, Meter::limits()['requests_per_minute'] );
	}

	public function test_check_counts_per_minute_and_refuses() {
		$this->db();
		Meter::setLimits( array( 'requests_per_minute' => 2 ) );
		$this->assertTrue( Meter::check( 7 ) );
		$this->assertTrue( Meter::check( 7 ) );
		$this->assertSame( 2, $GLOBALS['getwpf_test_transients']['getwpf_ai_rate_7'] );
		$this->assertSame( 60, $GLOBALS['getwpf_test_transient_ttl']['getwpf_ai_rate_7'] );

		$err = Meter::check( 7 );
		$this->assertInstanceOf( \WP_Error::class, $err );
		$this->assertSame( 'rate_limited', $err->get_error_code() );
		$data = $err->get_error_data();
		$this->assertSame( 429, $data['status'] );
		$this->assertSame( 60, $data['retry_after'] );
		$this->assertSame( 'requests_per_minute', $data['limit'] );
		// Refused checks are not counted.
		$this->assertSame( 2, $GLOBALS['getwpf_test_transients']['getwpf_ai_rate_7'] );
		// Other users are independent.
		$this->assertTrue( Meter::check( 8 ) );
	}

	public function test_check_zero_user_uses_current_user_key() {
		$this->db();
		Meter::check();
		$this->assertArrayHasKey( 'getwpf_ai_rate_7', $GLOBALS['getwpf_test_transients'] );
	}

	public function test_zero_requests_per_minute_is_off() {
		$this->db();
		Meter::setLimits( array( 'requests_per_minute' => 0 ) );
		for ( $i = 0; $i < 50; $i++ ) {
			$this->assertTrue( Meter::check( 7 ) );
		}
		$this->assertArrayNotHasKey( 'getwpf_ai_rate_7', $GLOBALS['getwpf_test_transients'] );
	}

	public function test_daily_limit_refusal() {
		$db       = $this->db();
		$db->vars = array( '150' );
		Meter::setLimits( array( 'daily_tokens_per_user' => 100 ) );
		$err = Meter::check( 7 );
		$this->assertSame( 'rate_limited', $err->get_error_code() );
		$data = $err->get_error_data();
		$this->assertSame( 'daily_tokens_per_user', $data['limit'] );
		$this->assertSame( 429, $data['status'] );
		$this->assertGreaterThanOrEqual( 60, $data['retry_after'] );
		$this->assertLessThanOrEqual( 86400, $data['retry_after'] );
		// Per-minute counter untouched on refusal.
		$this->assertArrayNotHasKey( 'getwpf_ai_rate_7', $GLOBALS['getwpf_test_transients'] );
	}

	public function test_daily_limit_under_passes_and_equal_refuses() {
		$db       = $this->db();
		$db->vars = array( '99' );
		Meter::setLimits( array( 'daily_tokens_per_user' => 100 ) );
		$this->assertTrue( Meter::check( 7 ) );
		$db->vars = array( '100' );
		$this->assertInstanceOf( \WP_Error::class, Meter::check( 7 ) );
	}

	public function test_daily_limit_not_applied_without_user() {
		$db       = $this->db();
		$db->vars = array( '999' );
		Meter::setLimits( array( 'daily_tokens_per_user' => 100 ) );
		$GLOBALS['getwpf_test_user_id'] = 0;
		$this->assertTrue( Meter::check( 0 ) );
	}

	public function test_monthly_limit_refusal_checked_first() {
		$db       = $this->db();
		$db->vars = array( '5000' );
		Meter::setLimits(
			array(
				'monthly_tokens_site'   => 5000,
				'daily_tokens_per_user' => 100,
			)
		);
		$err  = Meter::check( 7 );
		$data = $err->get_error_data();
		$this->assertSame( 'monthly_tokens_site', $data['limit'] );
		$this->assertGreaterThanOrEqual( 60, $data['retry_after'] );
		$this->assertLessThanOrEqual( 31 * 86400, $data['retry_after'] );
	}

	public function test_totals_zero_when_not_installed() {
		$this->db();
		delete_option( Meter::DB_VERSION_OPTION );
		$this->assertSame( 0, Meter::userTokensToday( 7 ) );
		$this->assertSame( 0, Meter::siteTokensThisMonth() );
		$this->assertSame( array(), Meter::totals( '2026-01-01', '2026-01-31' ) );
	}

	public function test_record_builds_upsert() {
		$db = $this->db();
		$ok = Meter::record(
			array(
				'user_id'       => 7,
				'client'        => 'copilot',
				'profile'       => 'shared',
				'plugin'        => 'mail-mint',
				'provider'      => 'openai',
				'model'         => 'gpt-x',
				'input_tokens'  => 100,
				'output_tokens' => -5,
			)
		);
		$this->assertTrue( $ok );
		$this->assertCount( 1, $db->queries );
		$sql = $db->queries[0];
		$this->assertStringContainsString( 'INSERT INTO wp_getwpf_ai_usage', $sql );
		$this->assertStringContainsString( 'ON DUPLICATE KEY UPDATE requests = requests + 1', $sql );
		$this->assertMatchesRegularExpression( "/VALUES \('\d{4}-\d{2}-\d{2}', 7, 'copilot', 'shared', 'mail-mint', 'openai', 'gpt-x', 1, 100, 0\)/", $sql );
	}

	public function test_record_truncates_long_fields_and_reports_failure() {
		$db               = $this->db();
		$db->query_result = false;
		$this->assertFalse( Meter::record( array( 'model' => str_repeat( 'm', 300 ) ) ) );
		$this->assertStringContainsString( "'" . str_repeat( 'm', 100 ) . "'", $db->queries[0] );
		$this->assertStringNotContainsString( str_repeat( 'm', 101 ), $db->queries[0] );
	}

	public function test_totals_detailed_fields() {
		$db       = $this->db();
		$db->rows = array( array( 'day' => '2026-01-02' ) );
		$this->assertSame( array( array( 'day' => '2026-01-02' ) ), Meter::totals( '2026-01-01', '2026-01-31' ) );
		$this->assertStringContainsString( 'SELECT day, SUM', $db->queries[0] );
		Meter::totals( '2026-01-01', '2026-01-31', true );
		$this->assertStringContainsString( 'day, user_id, client, profile, plugin, provider, model, SUM', $db->queries[1] );
	}

	public function test_register_hooks_admin_init() {
		Meter::register();
		$this->assertSame( array( Meter::class, 'maybeInstall' ), $GLOBALS['getwpf_test_hooks']['admin_init'][10][0][0] );
	}
}
