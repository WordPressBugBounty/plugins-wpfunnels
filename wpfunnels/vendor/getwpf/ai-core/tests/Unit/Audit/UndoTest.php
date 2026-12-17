<?php
/**
 * Tests for undo of reversible AI tool calls.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Audit;

use GetWPF\AICore\Audit\ActivityLog;
use GetWPF\AICore\Audit\Undo;
use GetWPF\AICore\Policy\Tiers;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

require_once __DIR__ . '/undo-ability-stub.php';

/**
 * Fake $wpdb for snapshots and the activity table.
 */
final class UndoFakeWpdb extends \GetWPF_Test_WPDB {

	/**
	 * Inserted [table, data] pairs.
	 *
	 * @var array
	 */
	public $inserts = array();

	/**
	 * Updates [table, data, where].
	 *
	 * @var array
	 */
	public $updates = array();

	/**
	 * Last insert id.
	 *
	 * @var int
	 */
	public $insert_id = 0;

	/**
	 * Activity row returned by get_row.
	 *
	 * @var array|null
	 */
	public $row = null;

	/**
	 * Snapshot data returned by get_var.
	 *
	 * @var mixed
	 */
	public $var = null;

	/**
	 * Insert.
	 *
	 * @param string $table Table.
	 * @param array  $data  Data.
	 * @return int
	 */
	public function insert( $table, $data ) {
		$this->inserts[] = array( $table, $data );
		++$this->insert_id;
		return 1;
	}

	/**
	 * Update.
	 *
	 * @param string $table Table.
	 * @param array  $data  Data.
	 * @param array  $where Where.
	 * @return int
	 */
	public function update( $table, $data, $where ) {
		$this->updates[] = array( $table, $data, $where );
		return 1;
	}

	/**
	 * Activity row.
	 *
	 * @param string $query  Query.
	 * @param string $output Output type.
	 * @return array|null
	 */
	public function get_row( $query, $output = null ) {
		unset( $query, $output );
		return $this->row;
	}

	/**
	 * Snapshot data.
	 *
	 * @param string $query Query.
	 * @return mixed
	 */
	public function get_var( $query ) {
		unset( $query );
		return $this->var;
	}

	/**
	 * Substitute %s and %d.
	 *
	 * @param string $query Query.
	 * @param mixed  ...$args Values.
	 * @return string
	 */
	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) {
			$query = preg_replace( '/%[sd]/', is_int( $arg ) ? (string) $arg : "'" . addslashes( $arg ) . "'", $query, 1 );
		}
		return $query;
	}
}

/**
 * Undo tests.
 */
class UndoTest extends SettingsTestCase {

	const TOOL = 'demo/write-thing';

	/**
	 * Previous $wpdb.
	 *
	 * @var mixed
	 */
	private $old_wpdb;

	/**
	 * Fake db.
	 *
	 * @var UndoFakeWpdb
	 */
	private $db;

	/**
	 * Restore calls received.
	 *
	 * @var array
	 */
	private $restored = array();

	/**
	 * Fresh state.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->old_wpdb                   = $GLOBALS['wpdb'];
		$this->db                         = new UndoFakeWpdb();
		$GLOBALS['wpdb']                  = $this->db;
		$GLOBALS['getwpf_test_abilities'] = array( self::TOOL => true );
		$this->restored                   = array();
		update_option( Undo::DB_VERSION_OPTION, Undo::DB_VERSION );
		update_option( ActivityLog::DB_VERSION_OPTION, ActivityLog::DB_VERSION );
		// Drain pending refs left by other tests.
		Undo::takeRef( self::TOOL );
	}

	/**
	 * Restore globals.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->old_wpdb;
		unset( $GLOBALS['getwpf_test_abilities'] );
		parent::tearDown();
	}

	/**
	 * Enable undo and register a handler.
	 *
	 * @param mixed $snapshot Snapshot returned (or callable).
	 * @param mixed $restore  Restore result (or callable).
	 * @return void
	 */
	private function enableWithHandler( $snapshot = array( 'before' => 1 ), $restore = true ): void {
		add_filter( 'getwpf_ai/undo_enabled', '__return_true' );
		add_filter(
			'getwpf_ai/undo_handlers',
			function ( $handlers ) use ( $snapshot, $restore ) {
				$handlers[ self::TOOL ] = array(
					'snapshot' => is_callable( $snapshot ) ? $snapshot : static function () use ( $snapshot ) {
						return $snapshot;
					},
					'restore'  => function ( $snap ) use ( $restore ) {
						$this->restored[] = $snap;
						return is_callable( $restore ) ? call_user_func( $restore, $snap ) : $restore;
					},
				);
				return $handlers;
			}
		);
	}

	/**
	 * Set the activity row and snapshot data for undo().
	 *
	 * @param array $overrides Row overrides.
	 * @return void
	 */
	private function givenRow( array $overrides = array() ): void {
		$this->db->row = array_merge(
			array(
				'id'           => 7,
				'tool'         => self::TOOL,
				'status'       => 'success',
				'snapshot_ref' => '3',
			),
			$overrides
		);
		$this->db->var = wp_json_encode( array( 'before' => 1 ) );
	}

	/**
	 * Disabled: no snapshot stored, no ref.
	 */
	public function test_disabled_takes_no_snapshot(): void {
		add_filter(
			'getwpf_ai/undo_handlers',
			static function ( $h ) {
				$h[ UndoTest::TOOL ] = array(
					'snapshot' => static function () {
						return array( 'x' => 1 );
					},
					'restore'  => '__return_true',
				);
				return $h;
			}
		);
		$this->assertFalse( Undo::enabled() );
		Undo::onBeforeExecute( self::TOOL, array() );
		$this->assertCount( 0, $this->db->inserts );
		$this->assertNull( Undo::takeRef( self::TOOL ) );
	}

	/**
	 * Enabled without a handler for the tool: nothing stored.
	 */
	public function test_enabled_without_handler_takes_nothing(): void {
		add_filter( 'getwpf_ai/undo_enabled', '__return_true' );
		Undo::onBeforeExecute( self::TOOL, array() );
		$this->assertCount( 0, $this->db->inserts );
		$this->assertNull( Undo::takeRef( self::TOOL ) );
	}

	/**
	 * Invalid handlers are dropped.
	 */
	public function test_invalid_handlers_ignored(): void {
		add_filter(
			'getwpf_ai/undo_handlers',
			static function () {
				return array(
					'a/no-restore'   => array( 'snapshot' => '__return_true' ),
					'b/not-callable' => array(
						'snapshot' => 'nope_fn',
						'restore'  => 'nope_fn',
					),
					'c/ok'           => array(
						'snapshot' => '__return_true',
						'restore'  => '__return_true',
					),
					5                => array(
						'snapshot' => '__return_true',
						'restore'  => '__return_true',
					),
				);
			}
		);
		$this->assertSame( array( 'c/ok' ), array_keys( Undo::handlers() ) );
		$this->assertTrue( Undo::supports( 'c/ok' ) );
		$this->assertFalse( Undo::supports( 'a/no-restore' ) );
	}

	/**
	 * Enabled + handler: snapshot stored, ref consumed once.
	 */
	public function test_snapshot_stored_and_ref_taken_once(): void {
		$this->enableWithHandler( array( 'k' => 'v' ) );
		Undo::onBeforeExecute( self::TOOL, array( 'a' => 1 ) );
		$this->assertCount( 1, $this->db->inserts );
		$this->assertSame( 'wp_getwpf_ai_snapshots', $this->db->inserts[0][0] );
		$this->assertSame( self::TOOL, $this->db->inserts[0][1]['tool'] );
		$this->assertSame( array( 'k' => 'v' ), json_decode( $this->db->inserts[0][1]['data'], true ) );
		$this->assertSame( '1', Undo::takeRef( self::TOOL ) );
		$this->assertNull( Undo::takeRef( self::TOOL ) );
	}

	/**
	 * Handler receives the input.
	 */
	public function test_snapshot_receives_input(): void {
		$seen = null;
		$this->enableWithHandler(
			function ( $input ) use ( &$seen ) {
				$seen = $input;
				return array( 'i' => 1 );
			}
		);
		Undo::onBeforeExecute( self::TOOL, array( 'email' => 'a@b.c' ) );
		$this->assertSame( array( 'email' => 'a@b.c' ), $seen );
	}

	/**
	 * A null snapshot stores nothing.
	 */
	public function test_null_snapshot_stores_nothing(): void {
		$this->enableWithHandler( null );
		Undo::onBeforeExecute( self::TOOL, array() );
		$this->assertCount( 0, $this->db->inserts );
		$this->assertNull( Undo::takeRef( self::TOOL ) );
	}

	/**
	 * Snapshot handler exception is caught and stores nothing.
	 */
	public function test_snapshot_exception_caught(): void {
		$this->enableWithHandler(
			static function () {
				throw new \RuntimeException( 'boom' );
			}
		);
		Undo::onBeforeExecute( self::TOOL, array() );
		$this->assertCount( 0, $this->db->inserts );
		$this->assertNull( Undo::takeRef( self::TOOL ) );
	}

	/**
	 * Successful call links the snapshot into the activity row; an error result does not.
	 */
	public function test_activity_row_links_snapshot_but_not_on_error(): void {
		add_filter(
			'getwpf_ai/tool_tiers',
			static function ( $tiers ) {
				return $tiers + array( UndoTest::TOOL => 'write' );
			}
		);
		add_filter( 'getwpf_ai/approval_queue_available', '__return_true' );
		Tiers::flush();
		ActivityLog::register();
		Undo::register();
		$this->enableWithHandler();

		// Success.
		do_action( 'wp_ability_invoked', self::TOOL, array() );
		apply_filters( 'wp_ability_validate_input', true, array(), self::TOOL );
		apply_filters( 'wp_ability_permission_result', true, self::TOOL, array() );
		do_action( 'wp_before_execute_ability', self::TOOL, array() );
		do_action( 'wp_after_execute_ability', self::TOOL, array(), array( 'ok' => 1 ) );
		$audit_rows = array_values(
			array_filter(
				$this->db->inserts,
				static function ( $i ) {
					return 'wp_getwpf_ai_audit' === $i[0];
				}
			)
		);
		$this->assertCount( 1, $audit_rows );
		$this->assertSame( '1', (string) $audit_rows[0][1]['snapshot_ref'] );

		// Error result.
		do_action( 'wp_ability_invoked', self::TOOL, array() );
		apply_filters( 'wp_ability_validate_input', true, array(), self::TOOL );
		apply_filters( 'wp_ability_permission_result', true, self::TOOL, array() );
		do_action( 'wp_before_execute_ability', self::TOOL, array() );
		do_action( 'wp_after_execute_ability', self::TOOL, array(), new \WP_Error( 'fail', 'x' ) );
		$audit_rows = array_values(
			array_filter(
				$this->db->inserts,
				static function ( $i ) {
					return 'wp_getwpf_ai_audit' === $i[0];
				}
			)
		);
		$this->assertCount( 2, $audit_rows );
		$this->assertEmpty( $audit_rows[1][1]['snapshot_ref'] );
		Tiers::flush();
	}

	/**
	 * Pro off: 403 undo_pro.
	 */
	public function test_undo_requires_pro(): void {
		$this->givenRow();
		$r = Undo::undo( 7 );
		$this->assertSame( 'undo_pro', $r->get_error_code() );
		$this->assertSame( 403, $r->get_error_data()['status'] );
	}

	/**
	 * Missing row or no ref.
	 */
	public function test_undo_without_ref(): void {
		$this->enableWithHandler();
		$this->db->row = null;
		$this->assertSame( 'undo_unavailable', Undo::undo( 7 )->get_error_code() );
		$this->givenRow( array( 'snapshot_ref' => null ) );
		$this->assertSame( 'undo_unavailable', Undo::undo( 7 )->get_error_code() );
	}

	/**
	 * Already undone: 409.
	 */
	public function test_undo_already_undone(): void {
		$this->enableWithHandler();
		$this->givenRow( array( 'status' => 'undone' ) );
		$r = Undo::undo( 7 );
		$this->assertSame( 'undo_done', $r->get_error_code() );
		$this->assertSame( 409, $r->get_error_data()['status'] );
		$this->assertSame( array(), $this->restored );
	}

	/**
	 * No handler for the row's tool.
	 */
	public function test_undo_no_handler(): void {
		add_filter( 'getwpf_ai/undo_enabled', '__return_true' );
		$this->givenRow();
		$this->assertSame( 'undo_unavailable', Undo::undo( 7 )->get_error_code() );
	}

	/**
	 * Permission denied (false, WP_Error, unknown ability).
	 */
	public function test_undo_permission_denied(): void {
		$this->enableWithHandler();
		$this->givenRow();
		foreach ( array( false, new \WP_Error( 'x', 'x' ) ) as $perm ) {
			$GLOBALS['getwpf_test_abilities'][ self::TOOL ] = $perm;
			$r = Undo::undo( 7 );
			$this->assertSame( 'undo_forbidden', $r->get_error_code() );
			$this->assertSame( 403, $r->get_error_data()['status'] );
		}
		unset( $GLOBALS['getwpf_test_abilities'][ self::TOOL ] );
		$this->assertSame( 'undo_forbidden', Undo::undo( 7 )->get_error_code() );
		$this->assertSame( array(), $this->restored );
		$this->assertSame( array(), $this->db->updates );
	}

	/**
	 * Snapshot purged: 410.
	 */
	public function test_undo_snapshot_missing(): void {
		$this->enableWithHandler();
		$this->givenRow();
		foreach ( array( null, 'not json' ) as $var ) {
			$this->db->var = $var;
			$r             = Undo::undo( 7 );
			$this->assertSame( 'undo_unavailable', $r->get_error_code() );
			$this->assertSame( 410, $r->get_error_data()['status'] );
		}
		$this->assertSame( array(), $this->restored );
	}

	/**
	 * Restore WP_Error passes through and the row is not marked.
	 */
	public function test_restore_error_passthrough(): void {
		$err = new \WP_Error( 'undo_conflict', 'conflict', array( 'status' => 409 ) );
		$this->enableWithHandler( array( 'before' => 1 ), $err );
		$this->givenRow();
		$this->assertSame( $err, Undo::undo( 7 ) );
		$this->assertSame( array(), $this->db->updates );
	}

	/**
	 * A non-true restore return becomes a 500; an exception becomes undo_failed.
	 */
	public function test_restore_falsy_and_exception(): void {
		$this->enableWithHandler( array( 'before' => 1 ), false );
		$this->givenRow();
		$r = Undo::undo( 7 );
		$this->assertSame( 'undo_failed', $r->get_error_code() );
		$this->assertSame( 500, $r->get_error_data()['status'] );
		$this->assertSame( array(), $this->db->updates );
	}

	/**
	 * Restore exception is caught.
	 */
	public function test_restore_exception_caught(): void {
		$this->enableWithHandler(
			array( 'before' => 1 ),
			static function () {
				throw new \RuntimeException( 'kaput' );
			}
		);
		$this->givenRow();
		$r = Undo::undo( 7 );
		$this->assertSame( 'undo_failed', $r->get_error_code() );
		$this->assertSame( 'kaput', $r->get_error_message() );
		$this->assertSame( array(), $this->db->updates );
	}

	/**
	 * Success restores the snapshot and marks the row undone.
	 */
	public function test_success_marks_undone(): void {
		$this->enableWithHandler();
		$this->givenRow();
		$this->assertTrue( Undo::undo( 7 ) );
		$this->assertSame( array( array( 'before' => 1 ) ), $this->restored );
		$this->assertCount( 1, $this->db->updates );
		$this->assertSame( 'wp_getwpf_ai_audit', $this->db->updates[0][0] );
		$this->assertSame( array( 'status' => 'undone' ), $this->db->updates[0][1] );
		$this->assertSame( array( 'id' => 7 ), $this->db->updates[0][2] );
	}

	/**
	 * Purge deletes snapshots older than the retention; skipped when not installed.
	 */
	public function test_purge_uses_retention(): void {
		Undo::purge();
		$this->assertCount( 1, $this->db->queries );
		$this->assertStringContainsString( 'DELETE FROM wp_getwpf_ai_snapshots WHERE created_at <', $this->db->queries[0] );
		$cutoff = gmdate( 'Y-m-d', time() - 7 * DAY_IN_SECONDS );
		$this->assertStringContainsString( $cutoff, $this->db->queries[0] );

		$this->db->queries = array();
		delete_option( Undo::DB_VERSION_OPTION );
		Undo::purge();
		$this->assertSame( array(), $this->db->queries );
	}
}
