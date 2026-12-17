<?php
/**
 * Metered provider decorator and Profile::makeActiveProvider().
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Usage;

use GetWPF\AICore\Providers\ProviderInterface;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;
use GetWPF\AICore\Usage\MeteredProvider;
use GetWPF\AICore\Usage\Meter;

/**
 * Inner provider double.
 */
final class RecordingProvider implements ProviderInterface {

	/**
	 * Calls.
	 *
	 * @var array
	 */
	public $calls = array();

	/**
	 * Response.
	 *
	 * @var mixed
	 */
	public $response;

	public function chat( string $system, array $messages, array $tools, bool $force_tool_use = false ) {
		$this->calls[] = 'chat';
		return $this->response;
	}

	public function chatStream( string $system, array $messages, array $tools, callable $on_delta, bool $force_tool_use = false ) {
		$this->calls[] = 'chatStream';
		$on_delta( 'hi' );
		return $this->response;
	}

	public function validateKey() {
		return true;
	}

	public function slug(): string {
		return 'fake';
	}

	public function generateImage( $prompt ) {
		return 'img:' . $prompt;
	}
}

class MeteredProviderTest extends SettingsTestCase {

	/**
	 * Original wpdb.
	 *
	 * @var mixed
	 */
	private $wpdb;

	/**
	 * Fake db.
	 *
	 * @var FakeUsageDb
	 */
	private $db;

	/**
	 * Inner.
	 *
	 * @var RecordingProvider
	 */
	private $inner;

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb                        = $GLOBALS['wpdb'];
		$this->db                          = new FakeUsageDb();
		$GLOBALS['wpdb']                   = $this->db;
		$GLOBALS['getwpf_test_transients'] = array();
		$GLOBALS['getwpf_test_user_id']    = 3;
		update_option( Meter::DB_VERSION_OPTION, Meter::DB_VERSION );
		$this->inner           = new RecordingProvider();
		$this->inner->response = array(
			'text'        => 'ok',
			'tool_calls'  => array(),
			'stop_reason' => 'end_turn',
			'raw'         => array(),
			'usage'       => array(
				'input_tokens'  => 100,
				'output_tokens' => 20,
			),
		);
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb;
		parent::tearDown();
	}

	private function metered(): MeteredProvider {
		return new MeteredProvider( $this->inner, 'shared', 'mail-mint', 'test-model' );
	}

	public function test_chat_records_usage_and_returns_response_unchanged() {
		$response = $this->metered()->chat( 's', array(), array() );
		$this->assertSame( $this->inner->response, $response );
		$this->assertSame( array( 'chat' ), $this->inner->calls );
		$this->assertCount( 1, $this->db->queries );
		$sql = $this->db->queries[0];
		$this->assertStringContainsString( ", 3, 'copilot', 'shared', 'mail-mint', 'fake', 'test-model', 1, 100, 20)", $sql );
	}

	public function test_response_without_usage_records_zero_tokens() {
		unset( $this->inner->response['usage'] );
		$this->metered()->chat( 's', array(), array() );
		$this->assertStringContainsString( "'test-model', 1, 0, 0)", $this->db->queries[0] );
	}

	public function test_refusal_short_circuits_inner_call() {
		Meter::setLimits( array( 'requests_per_minute' => 1 ) );
		$provider = $this->metered();
		$provider->chat( 's', array(), array() );
		$err = $provider->chat( 's', array(), array() );
		$this->assertInstanceOf( \WP_Error::class, $err );
		$this->assertSame( 'rate_limited', $err->get_error_code() );
		$this->assertSame( array( 'chat' ), $this->inner->calls );
		$this->assertCount( 1, $this->db->queries, 'refused call must not be recorded' );
	}

	public function test_wp_error_response_not_recorded() {
		$this->inner->response = new \WP_Error( 'boom', 'x' );
		$result                = $this->metered()->chat( 's', array(), array() );
		$this->assertSame( $this->inner->response, $result );
		$this->assertSame( array(), $this->db->queries );
	}

	public function test_chat_stream_checks_forwards_callback_and_records() {
		$got      = '';
		$response = $this->metered()->chatStream(
			's',
			array(),
			array(),
			static function ( $delta ) use ( &$got ) {
				$got .= $delta;
			}
		);
		$this->assertSame( 'hi', $got );
		$this->assertSame( $this->inner->response, $response );
		$this->assertCount( 1, $this->db->queries );
	}

	public function test_chat_stream_refused_does_not_stream() {
		Meter::setLimits( array( 'requests_per_minute' => 1 ) );
		$provider = $this->metered();
		$provider->chat( 's', array(), array() );
		$called = false;
		$err    = $provider->chatStream(
			's',
			array(),
			array(),
			static function () use ( &$called ) {
				$called = true;
			}
		);
		$this->assertSame( 'rate_limited', $err->get_error_code() );
		$this->assertFalse( $called );
		$this->assertSame( array( 'chat' ), $this->inner->calls );
	}

	public function test_pass_through_and_forwarding() {
		$provider = $this->metered();
		$this->assertTrue( $provider->validateKey() );
		$this->assertSame( 'fake', $provider->slug() );
		$this->assertSame( $this->inner, $provider->inner() );
		$this->assertSame( 'img:cat', $provider->generateImage( 'cat' ) );
		$this->assertSame( array(), $this->db->queries );
	}

	public function test_unknown_method_throws() {
		$this->expectException( \BadMethodCallException::class );
		$this->metered()->nope();
	}

	public function test_make_active_provider_returns_metered_with_inner_slug() {
		$profile = Settings::profile( 'shared' );
		$this->assertTrue( $profile->connect( 'openai', 'sk-open-abcd1234' ) );
		Settings::saveProfile( $profile );
		$provider = Settings::profile( 'shared' )->makeActiveProvider( array(), 'mail-mint' );
		$this->assertInstanceOf( MeteredProvider::class, $provider );
		$this->assertInstanceOf( ProviderInterface::class, $provider );
		$this->assertSame( 'openai', $provider->slug() );
		$this->assertSame( 'openai', $provider->inner()->slug() );
	}
}
