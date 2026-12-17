<?php
/**
 * Fake HTTP transport behind the wp_remote_* stubs: a queue of canned
 * responses and a log of the requests made.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests;

/**
 * Canned-response queue and request log.
 */
final class HttpFake {

	/**
	 * Queued responses, consumed in order.
	 *
	 * @var array
	 */
	public static $queue = array();

	/**
	 * Requests made: method, url, args, headers, body (decoded JSON or null).
	 *
	 * @var array
	 */
	public static $log = array();

	/**
	 * Reset queue, log and the in-memory options.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$queue                    = array();
		self::$log                      = array();
		$GLOBALS['getwpf_test_options'] = array();
	}

	/**
	 * Queue a JSON response.
	 *
	 * @param array $body    Body, JSON-encoded.
	 * @param int   $code    HTTP status.
	 * @param array $headers Response headers.
	 * @return void
	 */
	public static function queueJson( array $body, int $code = 200, array $headers = array() ): void {
		self::queueRaw( (string) json_encode( $body ), $code, $headers );
	}

	/**
	 * Queue a raw-body response.
	 *
	 * @param string $body    Body.
	 * @param int    $code    HTTP status.
	 * @param array  $headers Response headers.
	 * @return void
	 */
	public static function queueRaw( string $body, int $code = 200, array $headers = array() ): void {
		self::$queue[] = array(
			'response' => array( 'code' => $code ),
			'body'     => $body,
			'headers'  => array_change_key_case( $headers, CASE_LOWER ),
		);
	}

	/**
	 * Queue a transport failure.
	 *
	 * @param string $message Error message.
	 * @return void
	 */
	public static function queueError( string $message = 'timed out' ): void {
		self::$queue[] = new \WP_Error( 'http_request_failed', $message );
	}

	/**
	 * Serve the next response and log the request.
	 *
	 * @param string $method HTTP method.
	 * @param string $url    URL.
	 * @param array  $args   Request args.
	 * @return array|\WP_Error
	 */
	public static function request( string $method, string $url, array $args ) {
		self::$log[] = array(
			'method'  => $method,
			'url'     => $url,
			'args'    => $args,
			'headers' => $args['headers'] ?? array(),
			'body'    => isset( $args['body'] ) ? json_decode( $args['body'], true ) : null,
		);
		if ( empty( self::$queue ) ) {
			return new \WP_Error( 'no_canned_response', 'No canned HTTP response queued.' );
		}
		return array_shift( self::$queue );
	}

	/**
	 * Last logged request.
	 *
	 * @return array
	 */
	public static function last(): array {
		return self::$log[ count( self::$log ) - 1 ];
	}
}
