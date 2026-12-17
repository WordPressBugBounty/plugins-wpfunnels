<?php
/**
 * Result shaping, read cache and history compaction.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Agent;

use GetWPF\AICore\Agent\AgentLoop;
use GetWPF\AICore\Agent\ResultShaper;
use GetWPF\AICore\Policy\Policy;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

require_once __DIR__ . '/Fakes.php';
require_once dirname( __DIR__ ) . '/Audit/undo-ability-stub.php';

/**
 * Shaper tests.
 */
class ResultShaperTest extends SettingsTestCase {

	/**
	 * Rows a fake list tool returns.
	 *
	 * @param int $n Rows.
	 * @return array
	 */
	private function rows( int $n ): array {
		$rows = array();
		for ( $i = 1; $i <= $n; $i++ ) {
			$rows[] = array(
				'id'    => $i,
				'name'  => 'Row ' . $i,
				'notes' => str_repeat( 'x', 100 ),
			);
		}
		return $rows;
	}

	public function test_list_schema_gets_fields_and_page_default(): void {
		$schema = array(
			'type'       => 'object',
			'properties' => array( 'per_page' => array( 'type' => 'integer' ) ),
		);
		$this->assertArrayHasKey( 'fields', ResultShaper::schema( 'x/list-things', $schema )['properties'] );
		$empty = ResultShaper::schema(
			'x/get-thing',
			array(
				'type'       => 'object',
				'properties' => new \stdClass(),
			)
		);
		$this->assertInstanceOf( \stdClass::class, $empty['properties'], 'empty properties object left alone' );
		$this->assertArrayNotHasKey(
			'fields',
			ResultShaper::schema(
				'x/get-thing',
				array(
					'type'       => 'object',
					'properties' => array( 'id' => array() ),
				)
			)['properties']
		);

		$prepared = ResultShaper::arguments( array( 'fields' => array( 'name' ) ), $schema, 'x/list-things' );
		$this->assertSame( array( 'per_page' => 10 ), $prepared['arguments'], 'fields taken out, page default added' );
		$this->assertSame( array( 'name' ), $prepared['fields'] );

		$own = ResultShaper::arguments(
			array(
				'fields'   => array( 'a' ),
				'per_page' => 3,
			),
			array(
				'properties' => array(
					'fields'   => array(),
					'per_page' => array(),
				),
			),
			'x/list-things'
		);
		$this->assertSame(
			array(
				'fields'   => array( 'a' ),
				'per_page' => 3,
			),
			$own['arguments'],
			'a tool with its own fields keeps them'
		);
	}

	public function test_project_keeps_id_and_asked_keys(): void {
		$result = ResultShaper::project(
			array(
				'items' => $this->rows( 2 ),
				'total' => 2,
			),
			array( 'name' )
		);

		$this->assertSame(
			array(
				'id'   => 1,
				'name' => 'Row 1',
			),
			$result['items'][0]
		);
		$this->assertSame( 2, $result['total'] );
	}

	public function test_oversized_result_is_cut_at_whole_rows_with_a_note(): void {
		$json = ResultShaper::encode(
			array(
				'items' => $this->rows( 200 ),
				'total' => 200,
			),
			3000
		);
		$data = json_decode( $json, true );

		$this->assertLessThanOrEqual( 3000, strlen( $json ) );
		$this->assertIsArray( $data, 'valid JSON' );
		$this->assertGreaterThan( 0, count( $data['items'] ) );
		$this->assertStringContainsString( 'of 200 rows', $data['_truncated'] );
		$this->assertSame( 200, $data['total'] );

		$bare = json_decode( ResultShaper::encode( $this->rows( 200 ), 3000 ), true );
		$this->assertArrayHasKey( 'rows', $bare, 'a bare list is wrapped' );

		$blob = json_decode( ResultShaper::encode( array( 'text' => str_repeat( 'y', 5000 ) ), 1000 ), true );
		$this->assertArrayHasKey( 'preview', $blob, 'no rows: preview + note, still JSON' );
	}

	public function test_compaction_stubs_old_turns_only(): void {
		$tool     = static function ( $id ) {
			return array(
				'role'    => 'tool',
				'content' => wp_json_encode(
					array(
						'tool_call_id' => 'c' . $id,
						'name'         => 'x/list-things',
						'content'      => wp_json_encode( array( 'items' => array( array( 'id' => 5 ), array( 'id' => 6 ) ) ) ),
					)
				),
			);
		};
		$user     = array(
			'role'    => 'user',
			'content' => '{"text":"q"}',
		);
		$messages = array( $user, $tool( 1 ), $user, $tool( 2 ), $user, $tool( 3 ) );

		$out = ResultShaper::compact( $messages );

		$old = json_decode( $out[1]['content'], true );
		$this->assertSame( 'c1', $old['tool_call_id'], 'pairing kept' );
		$this->assertStringContainsString( '2 rows, ids 5,6', $old['content'] );
		$this->assertSame( $messages[3], $out[3], 'last two turns untouched' );
		$this->assertSame( $messages[5], $out[5] );
	}

	public function test_same_read_in_a_turn_runs_once_until_a_write(): void {
		$GLOBALS['getwpf_test_user_id'] = 7;
		$GLOBALS['getwpf_test_caps']    = array( 'manage_options' );
		Settings::save( array( 'policy' => array( 'preset' => 'full_auto' ) ) );
		$read                             = new FakeAbility( 'fake/list-things', Policy::TIER_READ );
		$write                            = new FakeAbility( 'fake/add-thing', Policy::TIER_WRITE );
		$GLOBALS['getwpf_test_abilities'] = array( $read, $write );
		$host                             = new FakeHost();
		$id                               = $host->store->createConversation( 7, 'x', 'dashboard', 0, 'T' );
		$host->store->appendMessage( $id, 'user', array( 'text' => 'hi' ) );
		$host->provider->responses = array(
			ScriptedProvider::reply( '', array( 'fake/list-things' => array( 'q' => 1 ) ) ),
			ScriptedProvider::reply( '', array( 'fake/list-things' => array( 'q' => 1 ) ) ),
			ScriptedProvider::reply( '', array( 'fake/add-thing' => array() ) ),
			ScriptedProvider::reply( '', array( 'fake/list-things' => array( 'q' => 1 ) ) ),
		);

		for ( $i = 0; $i < 4; $i++ ) {
			AgentLoop::step( $host, $id );
		}

		$this->assertCount( 2, $read->inputs, 'second read cached; read after the write runs again' );
		$this->assertCount( 1, $write->inputs );
		unset( $GLOBALS['getwpf_test_abilities'], $GLOBALS['getwpf_test_user_id'] );
	}
}
