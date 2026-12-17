<?php
/**
 * CircuitBreaker tests.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Providers;

use GetWPF\AICore\Providers\CircuitBreaker;
use GetWPF\AICore\Providers\OpenAIProvider;
use GetWPF\AICore\Providers\ProviderFactory;
use GetWPF\AICore\Tests\HttpFake;

/**
 * Failure counting, opening and closing.
 */
class CircuitBreakerTest extends ProviderTestCase {

	public function test_opens_after_five_failures_and_blocks_calls(): void {
		$provider = ProviderFactory::make( 'openai', 'k', 'm', array( 'circuit_breaker' => true ) );
		for ( $i = 0; $i < 5; $i++ ) {
			HttpFake::queueJson( array(), 500 );
			$this->assertSame( 'ai_provider_error', $provider->chat( 's', $this->userMessages(), array() )->get_error_code() );
		}

		$this->assertTrue( $provider->isCircuitOpen() );
		$before = count( HttpFake::$log );
		$err    = $provider->chat( 's', $this->userMessages(), array() );
		$this->assertSame( 'ai_circuit_open', $err->get_error_code() );
		$this->assertSame( $before, count( HttpFake::$log ), 'No request while open.' );
		$this->assertSame( 'ai_circuit_open', $provider->validateKey()->get_error_code() );
		$this->assertArrayHasKey( 'getwpf_ai_circuit_openai', $GLOBALS['getwpf_test_options'] );
	}

	public function test_four_failures_keep_it_closed_and_success_resets(): void {
		$provider = ProviderFactory::make( 'openai', 'k', 'm', array( 'circuit_breaker' => true ) );
		for ( $i = 0; $i < 4; $i++ ) {
			HttpFake::queueError();
			$provider->chat( 's', $this->userMessages(), array() );
		}
		$this->assertFalse( $provider->isCircuitOpen() );

		HttpFake::queueJson( array( 'choices' => array() ) );
		$provider->chat( 's', $this->userMessages(), array() );
		$this->assertArrayNotHasKey( 'getwpf_ai_circuit_openai', $GLOBALS['getwpf_test_options'] );
	}

	public function test_rate_limits_do_not_count(): void {
		$provider = ProviderFactory::make( 'openai', 'k', 'm', array( 'circuit_breaker' => true ) );
		for ( $i = 0; $i < 6; $i++ ) {
			HttpFake::queueJson( array(), 429 );
			$provider->chat( 's', $this->userMessages(), array() );
		}
		$this->assertFalse( $provider->isCircuitOpen() );
	}

	public function test_disabled_by_default(): void {
		$provider = new OpenAIProvider( 'k', 'm' );
		for ( $i = 0; $i < 7; $i++ ) {
			HttpFake::queueJson( array(), 500 );
			$this->assertSame( 'ai_provider_error', $provider->chat( 's', $this->userMessages(), array() )->get_error_code() );
		}
		$this->assertFalse( $provider->isCircuitOpen() );
		$this->assertSame( array(), $GLOBALS['getwpf_test_options'] );
	}

	public function test_closes_after_cooloff(): void {
		$breaker = new CircuitBreaker( 'openai' );
		for ( $i = 0; $i < 5; $i++ ) {
			$breaker->recordFailure();
		}
		$this->assertTrue( $breaker->isOpen() );
		$this->assertGreaterThan( 290, $breaker->cooloffRemaining() );

		$GLOBALS['getwpf_test_options']['getwpf_ai_circuit_openai']['open_until'] = time() - 1;
		$this->assertFalse( $breaker->isOpen() );
		$this->assertSame( 0, $breaker->cooloffRemaining() );
	}
}
