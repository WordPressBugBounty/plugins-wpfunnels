<?php
/**
 * Tests for the AI activity log.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Audit;

use GetWPF\AICore\Audit\ActivityLog;
use GetWPF\AICore\Policy\Gate;
use GetWPF\AICore\Policy\Tiers;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

/**
 * Fake $wpdb capturing inserts.
 */
final class AuditFakeWpdb extends \GetWPF_Test_WPDB {

	/**
	 * Inserted [table, data] pairs.
	 *
	 * @var array
	 */
	public $inserts = array();

	/**
	 * Insert.
	 *
	 * @param string $table Table.
	 * @param array  $data  Data.
	 * @return int
	 */
	public function insert( $table, $data ) {
		$this->inserts[] = array( $table, $data );
		return 1;
	}
}

/**
 * Activity log tests.
 */
class ActivityLogTest extends SettingsTestCase {

	/**
	 * Previous $wpdb.
	 *
	 * @var mixed
	 */
	private $old_wpdb;

	/**
	 * Fake db.
	 *
	 * @var AuditFakeWpdb
	 */
	private $db;

	/**
	 * Fresh state, table marked installed, hooks registered, tiers registered.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->old_wpdb                   = $GLOBALS['wpdb'];
		$this->db                         = new AuditFakeWpdb();
		$GLOBALS['wpdb']                  = $this->db;
		$GLOBALS['getwpf_test_user_caps'] = array();
		update_option( ActivityLog::DB_VERSION_OPTION, ActivityLog::DB_VERSION );
		add_filter(
			'getwpf_ai/approval_queue_available',
			static function () {
				return true;
			}
		);
		add_filter(
			'getwpf_ai/tool_tiers',
			static function ( $tiers ) {
				return $tiers + array(
					'demo/read-thing'  => 'read',
					'demo/write-thing' => 'write',
				);
			}
		);
		Tiers::flush();
		ActivityLog::register();
		ActivityLog::setConversation( '' );
		// Drain any pending state from other tests.
		ActivityLog::onExecuted( 'demo/read-thing', array(), array() );
		ActivityLog::onExecuted( 'demo/write-thing', array(), array() );
		$this->db->inserts = array();
	}

	/**
	 * Restore globals.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->old_wpdb;
		Tiers::flush();
		parent::tearDown();
	}

	/**
	 * Rows logged so far (data only).
	 *
	 * @return array
	 */
	private function rows(): array {
		return array_map(
			static function ( $i ) {
				return $i[1];
			},
			$this->db->inserts
		);
	}

	/**
	 * Simulate the Abilities API call flow.
	 *
	 * @param string $name   Ability.
	 * @param mixed  $input  Input.
	 * @param mixed  $result Result.
	 * @return void
	 */
	private function runCall( string $name, $input, $result ): void {
		do_action( 'wp_ability_invoked', $name, $input );
		apply_filters( 'wp_ability_validate_input', true, $input, $name );
		$perm = apply_filters( 'wp_ability_permission_result', true, $name, $input );
		if ( true === $perm ) {
			do_action( 'wp_after_execute_ability', $name, $input, $result );
		}
	}

	/**
	 * Invoked then executed logs exactly one row.
	 */
	public function test_invoked_then_executed_logs_once(): void {
		$this->runCall( 'demo/read-thing', array( 'a' => 1 ), array( 'ok' => true ) );
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'demo/read-thing', $rows[0]['tool'] );
		$this->assertSame( 'demo', $rows[0]['plugin'] );
		$this->assertSame( 'read', $rows[0]['tier'] );
		$this->assertSame( 'auto', $rows[0]['mode'] );
		$this->assertSame( 'success', $rows[0]['status'] );
		$this->assertSame( 'mcp', $rows[0]['client'] );
		$this->assertSame( 'wp_getwpf_ai_audit', $this->db->inserts[0][0] );

		// A second after-execute without a new invoke does not log again.
		do_action( 'wp_after_execute_ability', 'demo/read-thing', array(), array() );
		$this->assertCount( 1, $this->rows() );
	}

	/**
	 * Permission failure after invoke logs a refused row with the error code.
	 */
	public function test_permission_refusal_logs_refused(): void {
		do_action( 'wp_ability_invoked', 'demo/write-thing', array( 'x' => 1 ) );
		$err = new \WP_Error( 'policy_off', 'off' );
		$out = apply_filters( 'wp_ability_permission_result', $err, 'demo/write-thing', array( 'x' => 1 ) );
		$this->assertSame( $err, $out );
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'refused', $rows[0]['mode'] );
		$this->assertSame( 'error', $rows[0]['status'] );
		$this->assertSame( 'policy_off', $rows[0]['error_code'] );
	}

	/**
	 * A plain false refusal gets the generic code.
	 */
	public function test_permission_false_uses_generic_code(): void {
		do_action( 'wp_ability_invoked', 'demo/write-thing', array() );
		apply_filters( 'wp_ability_permission_result', false, 'demo/write-thing', array() );
		$this->assertSame( 'permission_denied', $this->rows()[0]['error_code'] );
	}

	/**
	 * Permission checks with no invoke (tool listing) are not logged.
	 */
	public function test_listing_permission_checks_not_logged(): void {
		apply_filters( 'wp_ability_permission_result', new \WP_Error( 'policy_off', 'off' ), 'demo/write-thing', null );
		apply_filters( 'wp_ability_permission_result', false, 'demo/read-thing', null );
		$this->assertCount( 0, $this->rows() );
	}

	/**
	 * Validation failure clears the pending call, so a later listing check is silent.
	 */
	public function test_validate_failure_clears_pending(): void {
		do_action( 'wp_ability_invoked', 'demo/write-thing', array() );
		apply_filters( 'wp_ability_validate_input', new \WP_Error( 'bad', 'bad' ), array(), 'demo/write-thing' );
		apply_filters( 'wp_ability_permission_result', false, 'demo/write-thing', null );
		do_action( 'wp_after_execute_ability', 'demo/write-thing', array(), array() );
		$this->assertCount( 0, $this->rows() );
	}

	/**
	 * Tools without a tier are ignored.
	 */
	public function test_untiered_tool_ignored(): void {
		$this->runCall( 'other/unknown', array(), array() );
		do_action( 'wp_ability_invoked', 'other/unknown', array() );
		apply_filters( 'wp_ability_permission_result', false, 'other/unknown', array() );
		$this->assertCount( 0, $this->rows() );
	}

	/**
	 * Mode is approved when the policy asks, auto otherwise.
	 */
	public function test_mode_approved_vs_auto_by_preset(): void {
		// Copilot, standard: write = ask.
		Settings::save( array( 'policy' => array( 'preset' => 'standard' ) ) );
		Gate::withClient(
			'copilot',
			function () {
				$this->runCall( 'demo/write-thing', array(), array( 'done' => 1 ) );
			}
		);
		// Copilot, full_auto: write = auto.
		Settings::save( array( 'policy' => array( 'preset' => 'full_auto' ) ) );
		Gate::withClient(
			'copilot',
			function () {
				$this->runCall( 'demo/write-thing', array(), array( 'done' => 1 ) );
			}
		);
		// Read stays auto under standard.
		Settings::save( array( 'policy' => array( 'preset' => 'standard' ) ) );
		Gate::withClient(
			'copilot',
			function () {
				$this->runCall( 'demo/read-thing', array(), array() );
			}
		);
		$rows = $this->rows();
		$this->assertCount( 3, $rows );
		$this->assertSame( 'approved', $rows[0]['mode'] );
		$this->assertSame( 'copilot', $rows[0]['client'] );
		$this->assertSame( 'auto', $rows[1]['mode'] );
		$this->assertSame( 'auto', $rows[2]['mode'] );
	}

	/**
	 * MCP column: standard write is auto, so not 'approved'.
	 */
	public function test_mcp_standard_write_is_auto(): void {
		Settings::save( array( 'policy' => array( 'preset' => 'standard' ) ) );
		$this->runCall( 'demo/write-thing', array(), array() );
		$this->assertSame( 'auto', $this->rows()[0]['mode'] );
		$this->assertSame( 'mcp', $this->rows()[0]['client'] );
	}

	/**
	 * A confirmation_required answer ran nothing and is not logged (the
	 * approved call is); WP_Errors are logged as errors.
	 */
	public function test_confirmation_required_not_logged_and_error_status(): void {
		$this->runCall( 'demo/write-thing', array(), array( 'confirmation_required' => true ) );
		$this->assertCount( 0, $this->rows() );
		$this->runCall( 'demo/write-thing', array(), new \WP_Error( 'boom', 'x' ) );
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'error', $rows[0]['status'] );
		$this->assertSame( 'boom', $rows[0]['error_code'] );
	}

	/**
	 * Calls made inside quiet() are not logged; logging resumes after.
	 */
	public function test_quiet_suppresses_logging(): void {
		ActivityLog::quiet(
			function () {
				$this->runCall( 'demo/write-thing', array(), array() );
			}
		);
		$this->assertCount( 0, $this->rows() );
		$this->runCall( 'demo/write-thing', array(), array() );
		$this->assertCount( 1, $this->rows() );
	}

	/**
	 * Denied rows are always the copilot's.
	 */
	public function test_denied_row_client_is_copilot(): void {
		ActivityLog::recordDenied( 'demo/write-thing', array() );
		$this->assertSame( 'copilot', $this->rows()[0]['client'] );
		$this->assertSame( 'denied', $this->rows()[0]['mode'] );
	}

	/**
	 * Secrets in args are redacted.
	 */
	public function test_args_redacted(): void {
		$this->runCall(
			'demo/read-thing',
			array(
				'api_key' => 'sk-ant-abcdefghijklmnopqrstuvwx',
				'name'    => 'visible',
			),
			array()
		);
		$args = $this->rows()[0]['args'];
		$this->assertStringContainsString( '[redacted]', $args );
		$this->assertStringNotContainsString( 'sk-ant', $args );
		$this->assertStringContainsString( 'visible', $args );
	}

	/**
	 * Long args are cut to the limit.
	 */
	public function test_args_truncated(): void {
		$this->runCall( 'demo/read-thing', array( 'text' => str_repeat( 'a', 10000 ) ), array() );
		$args = $this->rows()[0]['args'];
		$this->assertLessThanOrEqual( ActivityLog::ARGS_LIMIT + 3, strlen( $args ) ); // Plus the ellipsis bytes.
		$this->assertStringEndsWith( '…', $args );
	}

	/**
	 * Conversation id is stored and capped at 64 chars.
	 */
	public function test_conversation_id(): void {
		ActivityLog::setConversation( 'mail-mint:42' );
		$this->runCall( 'demo/read-thing', array(), array() );
		ActivityLog::setConversation( str_repeat( 'x', 100 ) );
		$this->runCall( 'demo/read-thing', array(), array() );
		$rows = $this->rows();
		$this->assertSame( 'mail-mint:42', $rows[0]['conversation_id'] );
		$this->assertSame( 64, strlen( $rows[1]['conversation_id'] ) );
		ActivityLog::setConversation( '' );
	}

	/**
	 * Denied card is logged as denied.
	 */
	public function test_record_denied(): void {
		ActivityLog::recordDenied( 'demo/write-thing', array( 'id' => 5 ) );
		$row = $this->rows()[0];
		$this->assertSame( 'denied', $row['mode'] );
		$this->assertSame( 'denied', $row['status'] );
		$this->assertSame( 'write', $row['tier'] );
	}

	/**
	 * Invalid mode falls back to auto; empty tool is not stored.
	 */
	public function test_record_guards(): void {
		$this->assertFalse( ActivityLog::record( array( 'mode' => 'auto' ) ) );
		ActivityLog::record(
			array(
				'tool' => 'demo/read-thing',
				'mode' => 'bogus',
			)
		);
		$this->assertSame( 'auto', $this->rows()[0]['mode'] );
	}

	/**
	 * Retention default, filter and "forever".
	 */
	public function test_retention_days_filter(): void {
		$this->assertSame( 7, ActivityLog::retentionDays() );

		$GLOBALS['getwpf_test_hooks'] = array();
		add_filter(
			'getwpf_ai/audit_retention_days',
			static function () {
				return 90;
			}
		);
		$this->assertSame( 90, ActivityLog::retentionDays() );

		$GLOBALS['getwpf_test_hooks'] = array();
		add_filter(
			'getwpf_ai/audit_retention_days',
			static function () {
				return 0;
			}
		);
		$this->assertGreaterThan( 3650, ActivityLog::retentionDays() );
	}

	/**
	 * Purge uses the retention cutoff.
	 */
	public function test_purge_cutoff(): void {
		$GLOBALS['getwpf_test_hooks'] = array();
		add_filter(
			'getwpf_ai/audit_retention_days',
			static function () {
				return 10;
			}
		);
		$before = time();
		ActivityLog::purge();
		$sql = end( $this->db->queries );
		$this->assertStringContainsString( 'DELETE FROM wp_getwpf_ai_audit WHERE created_at <', $sql );
		preg_match( "/'([^']+)'/", $sql, $m );
		$cutoff = strtotime( $m[1] . ' UTC' );
		$this->assertEqualsWithDelta( $before - 10 * 86400, $cutoff, 5 );
	}

	/**
	 * Purge and query are no-ops when the table was never installed.
	 */
	public function test_not_installed_noops(): void {
		delete_option( ActivityLog::DB_VERSION_OPTION );
		$this->assertSame( 0, ActivityLog::purge() );
		$this->assertSame(
			array(
				'rows'  => array(),
				'total' => 0,
			),
			ActivityLog::query()
		);
	}
}
