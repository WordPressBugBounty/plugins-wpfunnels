<?php
/**
 * Tests for conversation exporter, eraser and retention purge.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Privacy;

use GetWPF\AICore\Privacy\ConversationData;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

/**
 * In-memory $wpdb understanding only the queries ConversationData issues.
 */
class ConversationFakeWpdb {

	public $prefix = 'wp_';

	/** @var array<string, array[]> table => rows */
	public $tables = array();

	public $queries = array();

	public function esc_like( $text ) {
		return addcslashes( $text, '_%\\' );
	}

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		foreach ( $args as $arg ) {
			$query = preg_replace( '/%[sd]/', is_int( $arg ) ? (string) $arg : "'" . addslashes( $arg ) . "'", $query, 1 );
		}
		return $query;
	}

	public function get_var( $q ) {
		if ( preg_match( "/SHOW TABLES LIKE '(.*)'/", $q, $m ) ) {
			$name = str_replace( '\\_', '_', stripslashes( $m[1] ) );
			return isset( $this->tables[ $name ] ) ? $name : null;
		}
		if ( preg_match( '/SELECT COUNT\(\*\) FROM (\w+)/', $q, $m ) ) {
			return count( $this->filterAudit( $q, $m[1] ) );
		}
		return null;
	}

	private function filterAudit( $q, $table ) {
		$rows = $this->tables[ $table ] ?? array();
		if ( preg_match( '/user_id = (\d+)/', $q, $m ) ) {
			$rows = array_filter(
				$rows,
				static function ( $r ) use ( $m ) {
					return (int) $r['user_id'] === (int) $m[1];
				}
			);
		}
		return array_values( $rows );
	}

	public function get_col( $q ) {
		$this->queries[] = $q;
		if ( preg_match( '/SELECT id FROM (\w+) WHERE user_id = (\d+)/', $q, $m ) ) {
			$rows = array_filter(
				$this->tables[ $m[1] ],
				static function ( $r ) use ( $m ) {
					return (int) $r['user_id'] === (int) $m[2];
				}
			);
			return array_column( $rows, 'id' );
		}
		if ( preg_match( "/SELECT id FROM (\w+) WHERE COALESCE\(updated_at, created_at\) < '([^']+)' LIMIT 500/", $q, $m ) ) {
			$out = array();
			foreach ( $this->tables[ $m[1] ] as $r ) {
				$when = $r['updated_at'] ?? $r['created_at'];
				if ( $when < $m[2] ) {
					$out[] = $r['id'];
				}
			}
			return array_slice( $out, 0, 500 );
		}
		return array();
	}

	public function get_results( $q, $output = null ) {
		if ( preg_match( '/SELECT id, title, created_at FROM (\w+) WHERE user_id = (\d+)/', $q, $m ) ) {
			$rows = array_values(
				array_filter(
					$this->tables[ $m[1] ],
					static function ( $r ) use ( $m ) {
						return (int) $r['user_id'] === (int) $m[2];
					}
				)
			);
			usort(
				$rows,
				static function ( $a, $b ) {
					return $b['id'] - $a['id'];
				}
			);
			return $rows;
		}
		if ( preg_match( '/SELECT role, content, created_at FROM (\w+) WHERE conversation_id = (\d+)/', $q, $m ) ) {
			return array_values(
				array_filter(
					$this->tables[ $m[1] ],
					static function ( $r ) use ( $m ) {
						return (int) $r['conversation_id'] === (int) $m[2] && in_array( $r['role'], array( 'user', 'assistant' ), true );
					}
				)
			);
		}
		if ( preg_match( '/SELECT \* FROM (\w+) WHERE/', $q, $m ) ) {
			return $this->filterAudit( $q, $m[1] );
		}
		return array();
	}

	public function query( $q ) {
		$this->queries[] = $q;
		if ( preg_match( '/DELETE FROM (\w+) WHERE conversation_id IN \(([\d,]+)\)/', $q, $m ) ) {
			$ids                   = explode( ',', $m[2] );
			$before                = count( $this->tables[ $m[1] ] );
			$this->tables[ $m[1] ] = array_values(
				array_filter(
					$this->tables[ $m[1] ],
					static function ( $r ) use ( $ids ) {
						return ! in_array( (string) $r['conversation_id'], $ids, true );
					}
				)
			);
			return $before - count( $this->tables[ $m[1] ] );
		}
		if ( preg_match( '/DELETE FROM (\w+) WHERE id IN \(([\d,]+)\)/', $q, $m ) ) {
			$ids                   = explode( ',', $m[2] );
			$before                = count( $this->tables[ $m[1] ] );
			$this->tables[ $m[1] ] = array_values(
				array_filter(
					$this->tables[ $m[1] ],
					static function ( $r ) use ( $ids ) {
						return ! in_array( (string) $r['id'], $ids, true );
					}
				)
			);
			return $before - count( $this->tables[ $m[1] ] );
		}
		if ( preg_match( "/UPDATE (\w+) SET user_id = 0, args = '' WHERE user_id = (\d+)/", $q, $m ) ) {
			$n = 0;
			foreach ( $this->tables[ $m[1] ] as &$r ) {
				if ( (int) $r['user_id'] === (int) $m[2] ) {
					$r['user_id'] = 0;
					$r['args']    = '';
					++$n;
				}
			}
			return $n;
		}
		return 0;
	}
}

/**
 * Tests.
 */
class ConversationDataTest extends SettingsTestCase {

	/** @var ConversationFakeWpdb */
	private $db;

	private $old_wpdb;

	protected function setUp(): void {
		parent::setUp();
		$this->old_wpdb               = $GLOBALS['wpdb'];
		$this->db                     = new ConversationFakeWpdb();
		$GLOBALS['wpdb']              = $this->db;
		$GLOBALS['getwpf_test_users'] = array( 'ann@example.com' => 7 );
		$this->db->tables['wp_c1']    = array();
		$this->db->tables['wp_m1']    = array();
		$this->db->tables['wp_c2']    = array();
		$this->db->tables['wp_m2']    = array();
		add_filter(
			'getwpf_ai/conversation_stores',
			static function () {
				return array(
					'one' => array(
						'label'         => 'One',
						'conversations' => 'c1',
						'messages'      => 'm1',
					),
					'two' => array(
						'label'         => 'Two',
						'conversations' => 'c2',
						'messages'      => 'm2',
					),
				);
			}
		);
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->old_wpdb;
		unset( $GLOBALS['getwpf_test_users'] );
		parent::tearDown();
	}

	private function conv( string $t, int $id, int $user, string $created, $updated = null ): void {
		$this->db->tables[ 'wp_c' . $t ][] = array(
			'id'         => $id,
			'user_id'    => $user,
			'title'      => "T$id",
			'created_at' => $created,
			'updated_at' => $updated,
		);
	}

	private function msg( string $t, int $id, int $conv, string $role, string $content ): void {
		$this->db->tables[ 'wp_m' . $t ][] = array(
			'id'              => $id,
			'conversation_id' => $conv,
			'role'            => $role,
			'content'         => $content,
			'created_at'      => '2026-01-01 00:00:00',
		);
	}

	public function test_register_hooks(): void {
		ConversationData::register();
		foreach ( array( 'wp_privacy_personal_data_exporters', 'wp_privacy_personal_data_erasers', 'deleted_user', 'getwpf_ai/purge_conversations' ) as $hook ) {
			$this->assertArrayHasKey( $hook, $GLOBALS['getwpf_test_hooks'], $hook );
		}
		$this->assertArrayHasKey( 'getwpf-ai', ConversationData::addExporter( array() ) );
		$this->assertArrayHasKey( 'getwpf-ai', ConversationData::addEraser( array() ) );
	}

	public function test_stores_validation(): void {
		$GLOBALS['getwpf_test_hooks'] = array();
		add_filter(
			'getwpf_ai/conversation_stores',
			static function () {
				return array(
					'ok'      => array(
						'conversations' => 'a_b1',
						'messages'      => 'a_m1',
					),
					'badchar' => array(
						'conversations' => 'a;DROP',
						'messages'      => 'm',
					),
					'upper'   => array(
						'conversations' => 'Conv',
						'messages'      => 'm',
					),
					'nomsg'   => array( 'conversations' => 'c' ),
					'notarr'  => 'x',
					5         => array(
						'conversations' => 'c',
						'messages'      => 'm',
					),
					'space'   => array(
						'conversations' => 'c',
						'messages'      => 'm m',
					),
					'prefix'  => array(
						'conversations' => 'wp_c',
						'messages'      => 'm`',
					),
				);
			}
		);
		$stores = ConversationData::stores();
		$this->assertSame( array( 'ok' ), array_keys( $stores ) );
		$this->assertSame( 'ok', $stores['ok']['label'] );
	}

	public function test_stores_non_array_filter(): void {
		$GLOBALS['getwpf_test_hooks'] = array();
		add_filter(
			'getwpf_ai/conversation_stores',
			static function () {
				return 'nope';
			}
		);
		$this->assertSame( array(), ConversationData::stores() );
	}

	public function test_export_unknown_email(): void {
		$this->assertSame(
			array(
				'data' => array(),
				'done' => true,
			),
			ConversationData::export( 'nobody@example.com', 1 )
		);
	}

	public function test_export_conversation_and_messages(): void {
		$this->conv( '1', 1, 7, '2026-01-01 00:00:00' );
		$this->conv( '1', 2, 8, '2026-01-01 00:00:00' );
		$this->msg( '1', 1, 1, 'user', wp_json_encode( array( 'text' => 'hello' ) ) );
		$this->msg( '1', 2, 1, 'assistant', 'plain reply' );
		$this->msg( '1', 3, 1, 'tool', 'secret tool' );
		$out = ConversationData::export( 'ann@example.com', 1 );
		$this->assertTrue( $out['done'] );
		$this->assertCount( 1, $out['data'] );
		$item = $out['data'][0];
		$this->assertSame( 'getwpf-ai-one-1', $item['item_id'] );
		$text = $item['data'][3]['value'];
		$this->assertStringContainsString( 'user: hello', $text );
		$this->assertStringContainsString( 'assistant: plain reply', $text );
		$this->assertStringNotContainsString( 'secret tool', $text );
	}

	public function test_export_paging_and_activity_on_last_page(): void {
		for ( $i = 1; $i <= 25; $i++ ) {
			$this->conv( '1', $i, 7, '2026-01-01 00:00:00' );
		}
		$this->conv( '2', 100, 7, '2026-01-01 00:00:00' );
		$this->conv( '2', 101, 9, '2026-01-01 00:00:00' );
		$this->audit(
			array(
				array(
					'id'         => 5,
					'user_id'    => 7,
					'tool'       => 'a/b',
					'mode'       => 'copilot',
					'status'     => 'ok',
					'created_at' => '2026-01-02 00:00:00',
					'args'       => '{}',
				),
			)
		);

		$p1 = ConversationData::export( 'ann@example.com', 1 );
		$this->assertFalse( $p1['done'] );
		$this->assertCount( 20, $p1['data'] );
		$this->assertSame( array( 'getwpf-ai-conversations' ), array_values( array_unique( array_column( $p1['data'], 'group_id' ) ) ) );

		$p2 = ConversationData::export( 'ann@example.com', 2 );
		$this->assertTrue( $p2['done'] );
		$this->assertCount( 6 + 1, $p2['data'], '26 convs -> 6 on page 2, plus 1 activity row' );
		$last = end( $p2['data'] );
		$this->assertSame( 'getwpf-ai-activity', $last['group_id'] );
		$this->assertSame( 'getwpf-ai-activity-5', $last['item_id'] );
		$this->assertSame( 'copilot / ok', $last['data'][2]['value'] );
	}

	public function test_export_exactly_one_page_is_done(): void {
		for ( $i = 1; $i <= 20; $i++ ) {
			$this->conv( '1', $i, 7, '2026-01-01 00:00:00' );
		}
		$out = ConversationData::export( 'ann@example.com', 1 );
		$this->assertTrue( $out['done'] );
		$this->assertCount( 20, $out['data'] );
	}

	private function audit( array $rows ): void {
		$GLOBALS['getwpf_test_options']['getwpf_ai_audit_db'] = '1';
		$this->db->tables['wp_getwpf_ai_audit']               = $rows;
	}

	public function test_erase_counts_and_anonymises(): void {
		$this->conv( '1', 1, 7, '2026-01-01 00:00:00' );
		$this->conv( '1', 2, 7, '2026-01-01 00:00:00' );
		$this->conv( '1', 3, 8, '2026-01-01 00:00:00' );
		$this->conv( '2', 10, 7, '2026-01-01 00:00:00' );
		$this->msg( '1', 1, 1, 'user', 'a' );
		$this->msg( '1', 2, 2, 'user', 'b' );
		$this->msg( '1', 3, 3, 'user', 'keep' );
		$this->msg( '2', 4, 10, 'user', 'c' );
		$this->audit(
			array(
				array(
					'id'      => 1,
					'user_id' => 7,
					'args'    => '{"x":1}',
				),
				array(
					'id'      => 2,
					'user_id' => 8,
					'args'    => '{"y":1}',
				),
			)
		);

		$res = ConversationData::erase( 'ann@example.com', 1 );
		$this->assertTrue( $res['items_removed'] );
		$this->assertFalse( $res['items_retained'] );
		$this->assertTrue( $res['done'] );
		$this->assertSame( array( 3 ), array_column( $this->db->tables['wp_c1'], 'id' ) );
		$this->assertSame( array( 3 ), array_column( $this->db->tables['wp_m1'], 'id' ) );
		$this->assertSame( array(), $this->db->tables['wp_c2'] );
		$this->assertSame( array(), $this->db->tables['wp_m2'] );
		$this->assertSame( 0, $this->db->tables['wp_getwpf_ai_audit'][0]['user_id'] );
		$this->assertSame( '', $this->db->tables['wp_getwpf_ai_audit'][0]['args'] );
		$this->assertSame( 8, $this->db->tables['wp_getwpf_ai_audit'][1]['user_id'] );
		$this->assertSame( '{"y":1}', $this->db->tables['wp_getwpf_ai_audit'][1]['args'] );
	}

	public function test_erase_unknown_and_nothing(): void {
		$this->assertFalse( ConversationData::erase( 'nobody@example.com' )['items_removed'] );
		$this->assertFalse( ConversationData::erase( 'ann@example.com' )['items_removed'] );
	}

	public function test_delete_for_user_counts_and_invalid_id(): void {
		$this->conv( '1', 1, 7, '2026-01-01 00:00:00' );
		$this->conv( '2', 2, 7, '2026-01-01 00:00:00' );
		$this->audit(
			array(
				array(
					'id'      => 1,
					'user_id' => 7,
					'args'    => 'a',
				),
				array(
					'id'      => 2,
					'user_id' => 7,
					'args'    => 'b',
				),
				array(
					'id'      => 3,
					'user_id' => 7,
					'args'    => 'c',
				),
			)
		);
		$this->assertSame( 0, ConversationData::deleteForUser( 0 ) );
		$this->assertSame( 0, ConversationData::deleteForUser( -3 ) );
		$this->assertSame( 2 + 3, ConversationData::deleteForUser( 7 ) );
	}

	public function test_deleted_user_hook(): void {
		$this->conv( '1', 1, 7, '2026-01-01 00:00:00' );
		$this->msg( '1', 1, 1, 'user', 'a' );
		ConversationData::onUserDeleted( 7 );
		$this->assertSame( array(), $this->db->tables['wp_c1'] );
		$this->assertSame( array(), $this->db->tables['wp_m1'] );
	}

	public function test_skips_missing_tables(): void {
		unset( $this->db->tables['wp_c2'], $this->db->tables['wp_m2'] );
		$this->conv( '1', 1, 7, '2026-01-01 00:00:00' );
		$this->assertSame( 1, ConversationData::deleteForUser( 7 ) );
		$this->assertSame( 0, ConversationData::purge( '', 30 ) );
	}

	public function test_purge_uses_coalesce_and_deletes_messages(): void {
		$now = time();
		$old = gmdate( 'Y-m-d H:i:s', $now - 100 * 86400 );
		$new = gmdate( 'Y-m-d H:i:s', $now - 5 * 86400 );
		$this->conv( '1', 1, 7, $old, $old );          // Old: purged.
		$this->conv( '1', 2, 7, $old, $new );          // Old created, recently updated: kept.
		$this->conv( '1', 3, 7, $old, null );          // Null updated -> created: purged.
		$this->conv( '1', 4, 7, $new, null );          // Recent: kept.
		$this->conv( '2', 5, 8, $old, $old );
		foreach ( array( 1, 2, 3, 4 ) as $id ) {
			$this->msg( '1', $id, $id, 'user', 'x' );
		}
		$this->msg( '2', 9, 5, 'user', 'x' );

		$this->assertSame( 3, ConversationData::purge( '', 90 ) );
		$this->assertSame( array( 2, 4 ), array_column( $this->db->tables['wp_c1'], 'id' ) );
		$this->assertSame( array( 2, 4 ), array_column( $this->db->tables['wp_m1'], 'conversation_id' ) );
		$this->assertSame( array(), $this->db->tables['wp_m2'] );
	}

	public function test_purge_batches_of_500(): void {
		$old = gmdate( 'Y-m-d H:i:s', time() - 400 * 86400 );
		for ( $i = 1; $i <= 1203; $i++ ) {
			$this->conv( '1', $i, 7, $old, $old );
		}
		$this->assertSame( 1203, ConversationData::purge( '', 365 ) );
		$this->assertSame( array(), $this->db->tables['wp_c1'] );
		$selects = array_filter(
			$this->db->queries,
			static function ( $q ) {
				return 0 === strpos( $q, 'SELECT id FROM wp_c1' );
			}
		);
		$this->assertCount( 3, $selects );
	}

	public function test_purge_days_zero_falls_back_to_setting_and_forever_noop(): void {
		$old = gmdate( 'Y-m-d H:i:s', time() - 100 * 86400 );
		$this->conv( '1', 1, 7, $old, $old );
		\GetWPF\AICore\Privacy\Privacy::setRetentionDays( 0 );
		$this->assertSame( 0, ConversationData::purge( '', 0 ) );
		$this->assertCount( 1, $this->db->tables['wp_c1'] );
		\GetWPF\AICore\Privacy\Privacy::setRetentionDays( 90 );
		$this->assertSame( 1, ConversationData::purge( '', 0 ) );
	}

	public function test_purge_cutoff_respects_gmt_offset(): void {
		$GLOBALS['getwpf_test_options']['gmt_offset'] = 6;
		// Site-local time = UTC + 6h. A row 89d 20h old in site time is inside 90 days.
		$local_now = time() + 6 * 3600;
		$inside    = gmdate( 'Y-m-d H:i:s', $local_now - 89 * 86400 - 20 * 3600 );
		$outside   = gmdate( 'Y-m-d H:i:s', $local_now - 90 * 86400 - 3600 );
		$this->conv( '1', 1, 7, $inside, $inside );
		$this->conv( '1', 2, 7, $outside, $outside );
		$this->assertSame( 1, ConversationData::purge( '', 90 ) );
		$this->assertSame( array( 1 ), array_column( $this->db->tables['wp_c1'], 'id' ) );
	}
}
