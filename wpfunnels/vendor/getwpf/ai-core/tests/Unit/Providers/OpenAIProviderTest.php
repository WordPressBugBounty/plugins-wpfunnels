<?php
/**
 * OpenAIProvider tests.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Providers;

use GetWPF\AICore\Providers\OpenAIProvider;
use GetWPF\AICore\Tests\HttpFake;

/**
 * Streaming double: feeds canned SSE bytes through the chunk callback instead of curl.
 */
class FakeStreamOpenAI extends OpenAIProvider {

	/**
	 * Canned stream result.
	 *
	 * @var array
	 */
	public $stream = array();

	/**
	 * Bodies sent.
	 *
	 * @var array
	 */
	public $sent = array();

	protected function postJsonStreamed( string $url, array $headers, array $body, callable $on_chunk ) {
		$this->sent[] = $body;
		foreach ( $this->stream['chunks'] as $chunk ) {
			$on_chunk( $chunk );
		}
		return array(
			'code'         => $this->stream['code'] ?? 200,
			'body'         => $this->stream['body'] ?? '',
			'retry_header' => '',
		);
	}
}

/**
 * OpenAI request shape and response normalisation.
 */
class OpenAIProviderTest extends ProviderTestCase {

	public function test_request_shape(): void {
		HttpFake::queueJson( array( 'choices' => array() ) );
		( new OpenAIProvider( 'sk-oa', 'gpt-4o' ) )->chat( 'SYS', $this->userMessages(), $this->tools() );

		$req = HttpFake::last();
		$this->assertSame( 'https://api.openai.com/v1/chat/completions', $req['url'] );
		$this->assertSame( 'Bearer sk-oa', $req['headers']['Authorization'] );
		$this->assertSame( 'gpt-4o', $req['body']['model'] );
		$this->assertSame( 8192, $req['body']['max_completion_tokens'] );
		$this->assertSame(
			array(
				'role'    => 'system',
				'content' => 'SYS',
			),
			$req['body']['messages'][0]
		);
		$this->assertSame( 'mail-mint__list-orders', $req['body']['tools'][0]['function']['name'] );
		$this->assertSame( 'auto', $req['body']['tool_choice'] );
	}

	public function test_force_tool_use_is_required(): void {
		HttpFake::queueJson( array( 'choices' => array() ) );
		( new OpenAIProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), $this->tools(), true );
		$this->assertSame( 'required', HttpFake::last()['body']['tool_choice'] );
	}

	public function test_response_is_normalised(): void {
		$message = array(
			'role'       => 'assistant',
			'content'    => 'Sure.',
			'tool_calls' => array(
				array(
					'id'       => 'call_1',
					'type'     => 'function',
					'function' => array(
						'name'      => 'mail-mint__list-orders',
						'arguments' => '{"limit":3}',
					),
				),
			),
		);
		HttpFake::queueJson(
			array(
				'choices' => array(
					array(
						'message'       => $message,
						'finish_reason' => 'tool_calls',
					),
				),
				'usage'   => array(
					'prompt_tokens'     => 20,
					'completion_tokens' => 4,
				),
			)
		);

		$res = ( new OpenAIProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), $this->tools() );

		$this->assertSame( 'Sure.', $res['text'] );
		$this->assertSame( 'tool_use', $res['stop_reason'] );
		$this->assertSame( 'mail-mint/list-orders', $res['tool_calls'][0]['name'] );
		$this->assertSame( array( 'limit' => 3 ), $res['tool_calls'][0]['arguments'] );
		$this->assertSame( $message, $res['raw'] );
		$this->assertSame( 20, $res['usage']['input_tokens'] );
		$this->assertSame( 4, $res['usage']['output_tokens'] );
	}

	public function test_length_finish_maps_to_max_tokens(): void {
		HttpFake::queueJson(
			array(
				'choices' => array(
					array(
						'message'       => array( 'content' => 'cut' ),
						'finish_reason' => 'length',
					),
				),
			)
		);
		$res = ( new OpenAIProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), array() );
		$this->assertSame( 'max_tokens', $res['stop_reason'] );
	}

	public function test_generate_image(): void {
		HttpFake::queueJson( array( 'data' => array( array( 'b64_json' => 'AAA' ) ) ) );
		$res = ( new OpenAIProvider( 'k', 'm' ) )->generateImage( 'a cat', '1792x1024' );

		$req = HttpFake::last();
		$this->assertSame( 'https://api.openai.com/v1/images/generations', $req['url'] );
		$this->assertSame( 'dall-e-3', $req['body']['model'] );
		$this->assertSame( '1792x1024', $req['body']['size'] );
		$this->assertSame( 'b64_json', $req['body']['response_format'] );
		$this->assertSame( 'AAA', $res['data'][0]['b64_json'] );
	}

	public function test_validate_key_uses_models_endpoint(): void {
		HttpFake::queueJson( array( 'data' => array() ) );
		$this->assertTrue( ( new OpenAIProvider( 'k', 'm' ) )->validateKey() );
		$this->assertSame( 'GET', HttpFake::last()['method'] );
		$this->assertSame( 'https://api.openai.com/v1/models', HttpFake::last()['url'] );
	}

	public function test_sse_stream_accumulates_text_tool_calls_and_usage(): void {
		$provider         = new FakeStreamOpenAI( 'k', 'm' );
		$provider->stream = array(
			'chunks' => array(
				"data: {\"choices\":[{\"delta\":{\"content\":\"Hel\"}}]}\n\n",
				"data: {\"choices\":[{\"delta\":{\"content\":\"lo\"}}]}\n\ndata: {\"choices\":[{\"delta\":{\"tool_calls\":[{\"index\":0,\"id\":\"c1\",\"function\":{\"name\":\"mail-mint__list-orders\",\"arguments\":\"{\\\"li\"}}]}}]}\n",
				"\ndata: {\"choices\":[{\"delta\":{\"tool_calls\":[{\"index\":0,\"function\":{\"arguments\":\"mit\\\":2}\"}}]},\"finish_reason\":\"tool_calls\"}]}\n\n",
				"data: {\"choices\":[],\"usage\":{\"prompt_tokens\":9,\"completion_tokens\":3}}\n\ndata: [DONE]\n\n",
			),
		);
		$deltas           = array();
		$res              = $provider->chatStream(
			's',
			$this->userMessages(),
			$this->tools(),
			static function ( $d ) use ( &$deltas ) {
				$deltas[] = $d;
			},
			true
		);

		$this->assertSame( array( 'Hel', 'lo' ), $deltas );
		$this->assertSame( 'Hello', $res['text'] );
		$this->assertSame( 'tool_use', $res['stop_reason'] );
		$this->assertSame( 'mail-mint/list-orders', $res['tool_calls'][0]['name'] );
		$this->assertSame( array( 'limit' => 2 ), $res['tool_calls'][0]['arguments'] );
		$this->assertSame( 'mail-mint__list-orders', $res['raw']['tool_calls'][0]['function']['name'] );
		$this->assertSame( 9, $res['usage']['input_tokens'] );
		$this->assertTrue( $provider->sent[0]['stream'] );
		$this->assertSame( array( 'include_usage' => true ), $provider->sent[0]['stream_options'], 'Without include_usage OpenAI streams no token counts.' );
		$this->assertSame( 'required', $provider->sent[0]['tool_choice'] );
	}

	public function test_sse_stream_error_status_is_mapped(): void {
		$provider         = new FakeStreamOpenAI( 'k', 'm' );
		$provider->stream = array(
			'chunks' => array(),
			'code'   => 401,
			'body'   => '{"error":{"message":"nope"}}',
		);
		$res              = $provider->chatStream( 's', $this->userMessages(), array(), static function () {} );
		$this->assertSame( 'ai_auth_error', $res->get_error_code() );
	}
}
