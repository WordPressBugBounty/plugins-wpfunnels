<?php
/**
 * HTTP error mapping shared by every HTTP provider (exercised via OpenAI and Gemini).
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Providers;

use GetWPF\AICore\Providers\GeminiProvider;
use GetWPF\AICore\Providers\OpenAIProvider;
use GetWPF\AICore\Tests\HttpFake;

/**
 * Status code to error code mapping.
 */
class ErrorMappingTest extends ProviderTestCase {

	/**
	 * Run one chat() against a queued error.
	 *
	 * @param int    $code    HTTP status.
	 * @param array  $body    JSON body.
	 * @param array  $headers Response headers.
	 * @return \WP_Error
	 */
	private function failWith( int $code, array $body, array $headers = array() ): \WP_Error {
		HttpFake::queueJson( $body, $code, $headers );
		$res = ( new OpenAIProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), array() );
		$this->assertInstanceOf( \WP_Error::class, $res );
		return $res;
	}

	public function test_401_and_403_are_auth_errors(): void {
		$this->assertSame( 'ai_auth_error', $this->failWith( 401, array( 'error' => array( 'message' => 'x' ) ) )->get_error_code() );
		$this->assertSame( 'ai_auth_error', $this->failWith( 403, array() )->get_error_code() );
	}

	public function test_404_is_model_error(): void {
		$err = $this->failWith( 404, array( 'error' => array( 'message' => 'no model' ) ) );
		$this->assertSame( 'ai_model_error', $err->get_error_code() );
		$this->assertStringContainsString( 'no model', $err->get_error_message() );
		$this->assertSame( 404, $err->get_error_data()['status'] );
	}

	public function test_500_is_provider_error(): void {
		$err = $this->failWith( 500, array() );
		$this->assertSame( 'ai_provider_error', $err->get_error_code() );
		$this->assertStringContainsString( 'HTTP 500', $err->get_error_message() );
	}

	public function test_529_is_overloaded(): void {
		$this->assertSame( 'ai_overloaded', $this->failWith( 529, array() )->get_error_code() );
	}

	public function test_429_reads_retry_after_header(): void {
		$err = $this->failWith( 429, array( 'error' => array( 'message' => 'slow down' ) ), array( 'Retry-After' => '12' ) );
		$this->assertSame( 'ai_rate_limited', $err->get_error_code() );
		$this->assertSame( 12, $err->get_error_data()['retry_after'] );
		$this->assertStringContainsString( 'Retry in 12s', $err->get_error_message() );
	}

	public function test_429_parses_try_again_prose(): void {
		$err = $this->failWith( 429, array( 'error' => array( 'message' => 'Rate limit. Please try again in 6.636s.' ) ) );
		$this->assertSame( 7, $err->get_error_data()['retry_after'] );
	}

	public function test_429_without_hint_has_null_retry_after(): void {
		$err = $this->failWith( 429, array( 'error' => array( 'message' => 'busy' ) ) );
		$this->assertNull( $err->get_error_data()['retry_after'] );
	}

	public function test_429_insufficient_quota_is_quota_exceeded(): void {
		$err = $this->failWith(
			429,
			array(
				'error' => array(
					'message' => 'You exceeded your current quota',
					'type'    => 'insufficient_quota',
				),
			)
		);
		$this->assertSame( 'ai_quota_exceeded', $err->get_error_code() );
		$this->assertSame( 'You exceeded your current quota', $err->get_error_message() );
	}

	public function test_gemini_retry_delay_is_parsed(): void {
		HttpFake::queueJson(
			array(
				'error' => array(
					'message' => 'quota',
					'details' => array(
						array(
							'@type'      => 'type.googleapis.com/google.rpc.RetryInfo',
							'retryDelay' => '30s',
						),
					),
				),
			),
			429
		);
		$err = ( new GeminiProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), array() );
		$this->assertSame( 'ai_rate_limited', $err->get_error_code() );
		$this->assertSame( 30, $err->get_error_data()['retry_after'] );
	}

	public function test_network_failure_is_network_error(): void {
		HttpFake::queueError( 'cURL error 28' );
		$err = ( new OpenAIProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), array() );
		$this->assertSame( 'ai_network_error', $err->get_error_code() );
		$this->assertStringContainsString( 'openai', $err->get_error_message() );
		$this->assertStringContainsString( 'cURL error 28', $err->get_error_message() );
	}

	public function test_401_body_echoing_api_key_is_redacted(): void {
		HttpFake::queueJson( array( 'error' => array( 'message' => 'Incorrect API key provided: sk-abcdefghijklmnopqrstuvwxyz' ) ), 401 );
		$err = ( new OpenAIProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), array() );
		$this->assertSame( 'ai_auth_error', $err->get_error_code() );
		$this->assertStringNotContainsString( 'sk-abcdefghijklmnop', $err->get_error_message() );
		$this->assertStringContainsString( 'Incorrect API key provided', $err->get_error_message() );
	}

	public function test_network_error_message_is_redacted(): void {
		HttpFake::queueError( 'cURL error 7 for https://x/?key=AIzaSyA1234567890abcdefghijklmnopqrstuv Bearer abcdefgh12345678' );
		$err = ( new OpenAIProvider( 'k', 'm' ) )->chat( 's', $this->userMessages(), array() );
		$this->assertSame( 'ai_network_error', $err->get_error_code() );
		$this->assertStringNotContainsString( 'AIzaSyA1234567890', $err->get_error_message() );
		$this->assertStringNotContainsString( 'abcdefgh12345678', $err->get_error_message() );
	}
}
