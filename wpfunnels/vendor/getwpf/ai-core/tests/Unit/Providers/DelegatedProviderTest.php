<?php
/**
 * DelegatedProvider tests.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Providers;

use GetWPF\AICore\Providers\DelegatedProvider;
use PHPUnit\Framework\TestCase;

/**
 * Delegate with chat() only.
 */
class ChatOnlyDelegate {

	/**
	 * Calls received.
	 *
	 * @var array
	 */
	public $calls = array();

	public function chat( $system, $messages, $tools, $force = false ) {
		$this->calls[] = array( $system, $force );
		return array( 'text' => 'from chat' );
	}

	public function validateKey() {
		return true;
	}

	public function slug() {
		return 'anthropic';
	}
}

/**
 * Delegate with chatStream() too, and a switch to throw.
 */
class StreamingDelegate extends ChatOnlyDelegate {

	/**
	 * Whether to throw.
	 *
	 * @var bool
	 */
	public $boom = false;

	public function chat( $system, $messages, $tools, $force = false ) {
		if ( $this->boom ) {
			throw new \RuntimeException( 'kaput' );
		}
		return parent::chat( $system, $messages, $tools, $force );
	}

	public function chatStream( $system, $messages, $tools, $on_delta, $force = false ) {
		$this->calls[] = array( 'stream', $force );
		$on_delta( 'chunk' );
		return array( 'text' => 'chunk' );
	}

	public function validateKey() {
		throw new \RuntimeException( 'key boom' );
	}

	public function slug() {
		throw new \RuntimeException( 'slug boom' );
	}
}

/**
 * Forwarding and exception catching.
 */
class DelegatedProviderTest extends TestCase {

	public function test_forwards_chat_with_force_flag_and_slug(): void {
		$delegate = new ChatOnlyDelegate();
		$provider = new DelegatedProvider( $delegate, 'mail-mint' );

		$this->assertSame( array( 'text' => 'from chat' ), $provider->chat( 'SYS', array(), array(), true ) );
		$this->assertSame( array( array( 'SYS', true ) ), $delegate->calls );
		$this->assertSame( 'anthropic', $provider->slug() );
		$this->assertTrue( $provider->validateKey() );
		$this->assertSame( 'mail-mint', $provider->source() );
	}

	public function test_forwards_chat_stream_when_delegate_has_it(): void {
		$delegate = new StreamingDelegate();
		$chunks   = array();
		$res      = ( new DelegatedProvider( $delegate ) )->chatStream(
			's',
			array(),
			array(),
			static function ( $c ) use ( &$chunks ) {
				$chunks[] = $c;
			},
			true
		);

		$this->assertSame( array( 'chunk' ), $chunks );
		$this->assertSame( 'chunk', $res['text'] );
		$this->assertSame( array( array( 'stream', true ) ), $delegate->calls );
	}

	public function test_chat_stream_falls_back_to_chat_with_one_delta(): void {
		$delegate = new ChatOnlyDelegate();
		$chunks   = array();
		$res      = ( new DelegatedProvider( $delegate ) )->chatStream(
			's',
			array(),
			array(),
			static function ( $c ) use ( &$chunks ) {
				$chunks[] = $c;
			},
			true
		);

		$this->assertSame( array( 'from chat' ), $chunks );
		$this->assertSame( 'from chat', $res['text'] );
		$this->assertSame( array( array( 's', true ) ), $delegate->calls );
	}

	public function test_throwables_become_errors(): void {
		$delegate       = new StreamingDelegate();
		$delegate->boom = true;
		$provider       = new DelegatedProvider( $delegate, 'mail-mint' );

		$err = $provider->chat( 's', array(), array() );
		$this->assertSame( 'ai_delegate_error', $err->get_error_code() );
		$this->assertStringContainsString( 'kaput', $err->get_error_message() );
		$this->assertStringContainsString( 'mail-mint', $err->get_error_message() );

		$stream_err = new DelegatedProvider(
			new class() {
				public function chat() {
					return array();
				}
				public function validateKey() {
					return true;
				}
				public function slug() {
					return 'x';
				}
				public function chatStream() {
					throw new \Exception( 'stream boom' );
				}
			}
		);
		$this->assertSame( 'ai_delegate_error', $stream_err->chatStream( 's', array(), array(), static function () {} )->get_error_code() );

		$this->assertSame( 'ai_delegate_error', $provider->validateKey()->get_error_code() );
		$this->assertSame( 'delegated', $provider->slug() );
	}

	public function test_is_compatible(): void {
		$this->assertTrue( DelegatedProvider::isCompatible( new ChatOnlyDelegate() ) );
		$this->assertFalse( DelegatedProvider::isCompatible( new \stdClass() ) );
		$this->assertFalse( DelegatedProvider::isCompatible( 'nope' ) );
	}
}
