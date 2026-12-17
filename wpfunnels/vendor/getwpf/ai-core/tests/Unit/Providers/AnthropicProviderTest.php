<?php
/**
 * AnthropicProvider tests.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Providers;

use GetWPF\AICore\Providers\AnthropicProvider;
use GetWPF\AICore\Tests\HttpFake;

/**
 * Anthropic request shape and response normalisation.
 */
class AnthropicProviderTest extends ProviderTestCase {

	public function test_request_shape_and_system_cache_block(): void {
		HttpFake::queueJson(
			array(
				'content'     => array(),
				'stop_reason' => 'end_turn',
			)
		);
		( new AnthropicProvider( 'sk-ant', 'claude-x' ) )->chat( 'SYS', $this->userMessages(), $this->tools() );

		$req = HttpFake::last();
		$this->assertSame( 'https://api.anthropic.com/v1/messages', $req['url'] );
		$this->assertSame( 'sk-ant', $req['headers']['x-api-key'] );
		$this->assertSame( '2023-06-01', $req['headers']['anthropic-version'] );
		$this->assertSame( 90, $req['args']['timeout'] );
		$this->assertSame( 'claude-x', $req['body']['model'] );
		$this->assertSame( 8192, $req['body']['max_tokens'] );
		$this->assertSame(
			array(
				array(
					'type'          => 'text',
					'text'          => 'SYS',
					'cache_control' => array( 'type' => 'ephemeral' ),
				),
			),
			$req['body']['system']
		);
		$this->assertSame( 'mail-mint__list-orders', $req['body']['tools'][0]['name'] );
		$this->assertSame( array( 'type' => 'adaptive' ), $req['body']['thinking'] );
		$this->assertArrayNotHasKey( 'tool_choice', $req['body'] );
	}

	public function test_newest_user_turn_carries_a_history_cache_breakpoint(): void {
		HttpFake::queueJson( array( 'content' => array() ) );
		( new AnthropicProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), $this->tools() );

		$messages = HttpFake::last()['body']['messages'];
		$last     = end( $messages );
		$this->assertSame( 'user', $last['role'] );
		$block = end( $last['content'] );
		$this->assertSame( array( 'type' => 'ephemeral' ), $block['cache_control'] );
		$this->assertSame( 'text', $block['type'] );
	}

	public function test_force_tool_use_sets_tool_choice_any_and_skips_thinking(): void {
		HttpFake::queueJson( array( 'content' => array() ) );
		( new AnthropicProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), $this->tools(), true );

		$body = HttpFake::last()['body'];
		$this->assertSame( array( 'type' => 'any' ), $body['tool_choice'] );
		$this->assertArrayNotHasKey( 'thinking', $body );
	}

	public function test_force_without_tools_keeps_thinking(): void {
		HttpFake::queueJson( array( 'content' => array() ) );
		( new AnthropicProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), array(), true );

		$body = HttpFake::last()['body'];
		$this->assertArrayNotHasKey( 'tool_choice', $body );
		$this->assertArrayHasKey( 'thinking', $body );
	}

	public function test_response_is_normalised_and_tool_names_decoded(): void {
		$content = array(
			array(
				'type' => 'text',
				'text' => 'Looking.',
			),
			array(
				'type'  => 'tool_use',
				'id'    => 'toolu_1',
				'name'  => 'mail-mint__list-orders',
				'input' => array( 'limit' => 5 ),
			),
		);
		HttpFake::queueJson(
			array(
				'content'     => $content,
				'stop_reason' => 'tool_use',
				'usage'       => array(
					'input_tokens'  => 11,
					'output_tokens' => 7,
				),
			)
		);

		$res = ( new AnthropicProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), $this->tools() );

		$this->assertSame( 'Looking.', $res['text'] );
		$this->assertSame( 'tool_use', $res['stop_reason'] );
		$this->assertSame(
			array(
				array(
					'id'        => 'toolu_1',
					'name'      => 'mail-mint/list-orders',
					'arguments' => array( 'limit' => 5 ),
				),
			),
			$res['tool_calls']
		);
		$this->assertSame( $content, $res['raw'] );
		$this->assertSame(
			array(
				'input_tokens'  => 11,
				'output_tokens' => 7,
			),
			$res['usage']
		);
	}

	public function test_history_replays_raw_for_same_provider_only(): void {
		$raw      = array(
			array(
				'type'      => 'thinking',
				'thinking'  => 'hmm',
				'signature' => 'sig',
			),
		);
		$messages = array(
			array(
				'role'    => 'assistant',
				'content' => array( 'text' => 'plain' ),
				'meta'    => array(
					'provider' => 'anthropic',
					'raw'      => $raw,
				),
			),
			array(
				'role'    => 'assistant',
				'content' => array(
					'text'       => 'other',
					'tool_calls' => array(
						array(
							'id'        => 't2',
							'name'      => 'mail-mint/list-orders',
							'arguments' => array(),
						),
					),
				),
				'meta'    => array(
					'provider' => 'openai',
					'raw'      => array( 'x' => 1 ),
				),
			),
			array(
				'role'    => 'tool',
				'content' => array(
					'tool_call_id' => 't2',
					'content'      => 'ok',
				),
			),
			array(
				'role'    => 'tool',
				'content' => array(
					'tool_call_id' => 't3',
					'content'      => 'bad',
					'is_error'     => true,
				),
			),
		);
		HttpFake::queueJson( array( 'content' => array() ) );
		( new AnthropicProvider( 'k', 'm' ) )->chat( 's', $messages, array() );

		$sent = HttpFake::last()['body']['messages'];
		$this->assertSame( $raw, $sent[0]['content'] );
		$this->assertSame( 'mail-mint__list-orders', $sent[1]['content'][1]['name'] );
		$this->assertSame( 'user', $sent[2]['role'] );
		$this->assertCount( 2, $sent[2]['content'], 'Consecutive tool results merge.' );
		$this->assertTrue( $sent[2]['content'][1]['is_error'] );
	}

	public function test_stream_falls_back_to_one_delta(): void {
		HttpFake::queueJson(
			array(
				'content' => array(
					array(
						'type' => 'text',
						'text' => 'whole reply',
					),
				),
			)
		);
		$chunks = array();
		$res    = ( new AnthropicProvider( 'k', 'm' ) )->chatStream(
			's',
			$this->userMessages(),
			array(),
			static function ( $chunk ) use ( &$chunks ) {
				$chunks[] = $chunk;
			},
			true
		);

		$this->assertSame( array( 'whole reply' ), $chunks );
		$this->assertSame( 'whole reply', $res['text'] );
	}

	public function test_validate_key(): void {
		HttpFake::queueJson( array( 'content' => array() ) );
		$provider = new AnthropicProvider( 'k', 'm' );
		$this->assertTrue( $provider->validateKey() );
		$this->assertSame( 1, HttpFake::last()['body']['max_tokens'] );

		HttpFake::queueJson( array( 'error' => array( 'message' => 'bad' ) ), 401 );
		$this->assertSame( 'ai_auth_error', $provider->validateKey()->get_error_code() );
	}
}
