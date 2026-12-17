<?php
/**
 * Tests for the cross-plugin conversation history (source filter).
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Agent;

use GetWPF\AICore\Agent\ConversationMigration;
use GetWPF\AICore\Agent\Hosts;
use GetWPF\AICore\Agent\SharedStore;
use GetWPF\AICore\Rest\ConversationController;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Rest\FakeRequest;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

require_once __DIR__ . '/Fakes.php';
require_once dirname( __DIR__ ) . '/Rest/FakeRequest.php';

/**
 * Records the last query; returns canned rows.
 */
final class HistoryDb {

	/**
	 * Table prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';

	/**
	 * Queries run.
	 *
	 * @var string[]
	 */
	public $queries = array();

	/**
	 * Rows to return.
	 *
	 * @var array
	 */
	public $rows = array();

	/**
	 * Prepare: substitute placeholders.
	 *
	 * @param string $query Query.
	 * @param mixed  ...$args Values.
	 * @return string
	 */
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		foreach ( $args as $arg ) {
			$query = preg_replace( '/%[sd]/', is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'", $query, 1 );
		}
		return $query;
	}

	/**
	 * Results.
	 *
	 * @param string $query  Query.
	 * @param mixed  $output Output.
	 * @return array
	 */
	public function get_results( $query, $output = null ) {
		unset( $output );
		$this->queries[] = $query;
		return $this->rows;
	}
}

/**
 * Shared history tests.
 */
class SharedHistoryTest extends SettingsTestCase {

	/**
	 * Previous $wpdb.
	 *
	 * @var mixed
	 */
	private $saved_db;

	/**
	 * Fake db.
	 *
	 * @var HistoryDb
	 */
	private $db;

	/**
	 * Two hosts, both migrated.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['getwpf_test_user_id'] = 7;
		$GLOBALS['getwpf_test_caps']    = array( 'manage_options', 'getwpf_ai_use' );
		Settings::save( array( 'policy' => array( 'preset' => 'standard' ) ) );
		$this->saved_db  = isset( $GLOBALS['wpdb'] ) ? $GLOBALS['wpdb'] : null;
		$this->db        = new HistoryDb();
		$GLOBALS['wpdb'] = $this->db;
		$this->useHosts( array( new FakeHost( array( 'source' => 'alpha' ) ), new FakeHost( array( 'source' => 'beta' ) ) ) );
		update_option( SharedStore::DB_VERSION_OPTION, SharedStore::DB_VERSION );
		update_option(
			ConversationMigration::STATE_OPTION,
			array(
				'alpha' => array( 'done' => true ),
				'beta'  => array( 'done' => true ),
			)
		);
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Hosts::reset();
		$GLOBALS['wpdb'] = $this->saved_db;
		unset( $GLOBALS['getwpf_test_user_id'] );
		parent::tearDown();
	}

	/**
	 * Register hosts.
	 *
	 * @param FakeHost[] $list Hosts.
	 * @return void
	 */
	private function useHosts( array $list ): void {
		unset( $GLOBALS['getwpf_test_hooks']['getwpf_ai/hosts'] );
		add_filter(
			'getwpf_ai/hosts',
			static function ( $hosts ) use ( $list ) {
				return array_merge( $hosts, $list );
			}
		);
		Hosts::reset();
	}

	/**
	 * Body of a response.
	 *
	 * @param mixed $response Response.
	 * @return array
	 */
	private function body( $response ): array {
		return is_object( $response ) && method_exists( $response, 'get_data' ) ? $response->get_data() : $response;
	}

	public function test_all_lists_both_sources_with_links_to_the_other_plugin(): void {
		$this->db->rows = array(
			array( 'id' => 5, 'source' => 'beta', 'title' => 'B' ),
			array( 'id' => 4, 'source' => 'alpha', 'title' => 'A' ),
		);
		$body = $this->body( ConversationController::listConversations( new FakeRequest( array( 'plugin' => 'alpha', 'source' => 'all' ) ) ) );

		$this->assertSame( array( 'alpha', 'beta' ), array_column( $body['sources'], 'slug' ) );
		$this->assertStringContainsString( "source IN ('alpha', 'beta')", end( $this->db->queries ) );
		$this->assertStringContainsString( 'user_id = 7', end( $this->db->queries ) );
		$this->assertSame( 'https://example.test/beta/5', $body['conversations'][0]['url'] );
		$this->assertFalse( $body['conversations'][0]['own'] );
		$this->assertSame( 'Label beta', $body['conversations'][0]['label'] );
		$this->assertSame( '', $body['conversations'][1]['url'] );
		$this->assertTrue( $body['conversations'][1]['own'] );
	}

	public function test_single_other_source_filter(): void {
		ConversationController::listConversations( new FakeRequest( array( 'plugin' => 'alpha', 'source' => 'beta' ) ) );
		$this->assertStringContainsString( "source IN ('beta')", end( $this->db->queries ) );
	}

	public function test_unknown_source_returns_nothing_not_everything(): void {
		$this->db->rows = array( array( 'id' => 1, 'source' => 'alpha' ) );
		$body           = $this->body( ConversationController::listConversations( new FakeRequest( array( 'plugin' => 'alpha', 'source' => 'gamma' ) ) ) );
		$this->assertSame( array(), $body['conversations'] );
	}

	public function test_default_stays_own_store(): void {
		$body = $this->body( ConversationController::listConversations( new FakeRequest( array( 'plugin' => 'alpha' ) ) ) );
		$this->assertSame( array(), $this->db->queries );
		$this->assertCount( 2, $body['sources'] );
	}

	public function test_source_the_user_cannot_open_is_excluded(): void {
		$this->useHosts( array( new FakeHost( array( 'source' => 'alpha' ) ), new FakeHost( array( 'source' => 'beta', 'deny' => true ) ) ) );
		$body = $this->body( ConversationController::listConversations( new FakeRequest( array( 'plugin' => 'alpha', 'source' => 'all' ) ) ) );
		$this->assertSame( array( 'alpha' ), array_column( $body['sources'], 'slug' ) );
		$this->assertSame( array(), $this->db->queries, 'one source left: falls back to the own store' );
	}

	public function test_unmigrated_source_is_excluded(): void {
		update_option( ConversationMigration::STATE_OPTION, array( 'alpha' => array( 'done' => true ) ) );
		$body = $this->body( ConversationController::listConversations( new FakeRequest( array( 'plugin' => 'alpha', 'source' => 'all' ) ) ) );
		$this->assertSame( array( 'alpha' ), array_column( $body['sources'], 'slug' ) );
	}
}
