<?php
/**
 * GeminiProvider tests.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Providers;

use GetWPF\AICore\Providers\GeminiProvider;
use GetWPF\AICore\Tests\HttpFake;

/**
 * Streaming double: feeds canned SSE bytes through the chunk callback instead of curl.
 */
class FakeStreamGemini extends GeminiProvider {

	/**
	 * Chunks to deliver.
	 *
	 * @var array
	 */
	public $chunks = array();

	/**
	 * URL requested.
	 *
	 * @var string
	 */
	public $url = '';

	protected function postJsonStreamed( string $url, array $headers, array $body, callable $on_chunk ) {
		$this->url = $url;
		foreach ( $this->chunks as $chunk ) {
			$on_chunk( $chunk );
		}
		return array(
			'code'         => 200,
			'body'         => '',
			'retry_header' => '',
		);
	}
}

/**
 * Gemini request shape and response normalisation.
 */
class GeminiProviderTest extends ProviderTestCase {

	public function test_request_shape(): void {
		HttpFake::queueJson( array( 'candidates' => array() ) );
		( new GeminiProvider( 'g-key', 'gemini-3.6-flash' ) )->chat( 'SYS', $this->userMessages(), $this->tools() );

		$req = HttpFake::last();
		$this->assertSame( 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.6-flash:generateContent', $req['url'] );
		$this->assertSame( 'g-key', $req['headers']['x-goog-api-key'] );
		$this->assertSame( 'SYS', $req['body']['systemInstruction']['parts'][0]['text'] );
		$this->assertSame( 8192, $req['body']['generationConfig']['maxOutputTokens'] );
		$this->assertSame( 'mail-mint__list-orders', $req['body']['tools'][0]['functionDeclarations'][0]['name'] );
		$this->assertSame( 'AUTO', $req['body']['toolConfig']['functionCallingConfig']['mode'] );
	}

	public function test_force_tool_use_is_any(): void {
		HttpFake::queueJson( array( 'candidates' => array() ) );
		( new GeminiProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), $this->tools(), true );
		$this->assertSame( 'ANY', HttpFake::last()['body']['toolConfig']['functionCallingConfig']['mode'] );
	}

	public function test_no_tool_config_without_tools(): void {
		HttpFake::queueJson( array( 'candidates' => array() ) );
		( new GeminiProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), array(), true );
		$this->assertArrayNotHasKey( 'toolConfig', HttpFake::last()['body'] );
	}

	public function test_response_is_normalised(): void {
		HttpFake::queueJson(
			array(
				'candidates'    => array(
					array(
						'content'      => array(
							'role'  => 'model',
							'parts' => array(
								array( 'text' => 'Ok. ' ),
								array(
									'functionCall' => array(
										'name' => 'mail-mint__list-orders',
										'args' => array( 'limit' => 1 ),
									),
								),
							),
						),
						'finishReason' => 'STOP',
					),
				),
				'usageMetadata' => array(
					'promptTokenCount'     => 5,
					'candidatesTokenCount' => 2,
				),
			)
		);
		$res = ( new GeminiProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), $this->tools() );

		$this->assertSame( 'Ok. ', $res['text'] );
		$this->assertSame( 'tool_use', $res['stop_reason'] );
		$this->assertSame( 'mail-mint/list-orders', $res['tool_calls'][0]['name'] );
		$this->assertSame( array( 'limit' => 1 ), $res['tool_calls'][0]['arguments'] );
		$this->assertStringStartsWith( 'gcall_', $res['tool_calls'][0]['id'] );
		$this->assertSame( 5, $res['usage']['input_tokens'] );
		$this->assertSame( 2, $res['usage']['output_tokens'] );
	}

	public function test_max_tokens_finish(): void {
		HttpFake::queueJson(
			array(
				'candidates' => array(
					array(
						'content'      => array( 'parts' => array( array( 'text' => 'x' ) ) ),
						'finishReason' => 'MAX_TOKENS',
					),
				),
			)
		);
		$res = ( new GeminiProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), array() );
		$this->assertSame( 'max_tokens', $res['stop_reason'] );
	}

	public function test_trailing_model_turn_is_dropped(): void {
		$messages = array(
			array(
				'role'    => 'user',
				'content' => array( 'text' => 'hi' ),
			),
			array(
				'role'    => 'assistant',
				'content' => array( 'text' => 'hello there' ),
			),
		);
		HttpFake::queueJson( array( 'candidates' => array() ) );
		( new GeminiProvider( 'k', 'm' ) )->chat( 's', $messages, array() );

		$contents = HttpFake::last()['body']['contents'];
		$this->assertCount( 1, $contents );
		$this->assertSame( 'user', $contents[0]['role'] );
	}

	public function test_history_function_calls_and_responses(): void {
		$messages = array(
			array(
				'role'    => 'user',
				'content' => array( 'text' => 'go' ),
			),
			array(
				'role'    => 'assistant',
				'content' => array(
					'text'       => '',
					'tool_calls' => array(
						array(
							'id'        => 'a',
							'name'      => 'mail-mint/list-orders',
							'arguments' => array(),
						),
					),
				),
			),
			array(
				'role'    => 'tool',
				'content' => array(
					'tool_call_id' => 'a',
					'name'         => 'mail-mint/list-orders',
					'content'      => '{"n":1}',
				),
			),
		);
		HttpFake::queueJson( array( 'candidates' => array() ) );
		( new GeminiProvider( 'k', 'm' ) )->chat( 's', $messages, array() );

		$raw = (string) HttpFake::last()['args']['body'];
		$this->assertStringContainsString( '"args":{}', $raw, 'Empty args encode as an object.' );
		$contents = HttpFake::last()['body']['contents'];
		$this->assertSame( 'mail-mint__list-orders', $contents[1]['parts'][0]['functionCall']['name'] );
		$this->assertSame( 'mail-mint__list-orders', $contents[2]['parts'][0]['functionResponse']['name'] );
		$this->assertSame( array( 'n' => 1 ), $contents[2]['parts'][0]['functionResponse']['response']['result'] );
	}

	public function test_sse_stream(): void {
		$provider         = new FakeStreamGemini( 'k', 'gemini-3.6-flash' );
		$provider->chunks = array(
			"data: {\"candidates\":[{\"content\":{\"parts\":[{\"text\":\"Hi \"}]}}]}\n\n",
			"data: {\"candidates\":[{\"content\":{\"parts\":[{\"text\":\"there\"},{\"functionCall\":{\"name\":\"mail-mint__list-orders\",\"args\":{\"limit\":4}}}]},\"finishReason\":\"STOP\"}],\"usageMetadata\":{\"promptTokenCount\":6,\"candidatesTokenCount\":3}}\n\n",
		);
		$deltas           = array();
		$res              = $provider->chatStream(
			's',
			$this->userMessages(),
			$this->tools(),
			static function ( $d ) use ( &$deltas ) {
				$deltas[] = $d;
			}
		);

		$this->assertStringEndsWith( ':streamGenerateContent?alt=sse', $provider->url );
		$this->assertSame( array( 'Hi ', 'there' ), $deltas );
		$this->assertSame( 'Hi there', $res['text'] );
		$this->assertSame( 'tool_use', $res['stop_reason'] );
		$this->assertSame( 'mail-mint/list-orders', $res['tool_calls'][0]['name'] );
		$this->assertSame( 'model', $res['raw']['role'] );
		$this->assertSame( 6, $res['usage']['input_tokens'] );
	}
}
