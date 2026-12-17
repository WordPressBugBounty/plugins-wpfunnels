<?php
/**
 * ProviderFactory and SchemaTranslator tests.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Providers;

use GetWPF\AICore\Providers\AnthropicProvider;
use GetWPF\AICore\Providers\GeminiProvider;
use GetWPF\AICore\Providers\OpenAIProvider;
use GetWPF\AICore\Providers\ProviderFactory;
use GetWPF\AICore\Providers\SchemaTranslator;
use GetWPF\AICore\Providers\WordPressAIProvider;
use GetWPF\AICore\Tests\HttpFake;

/**
 * Factory mapping and Gemini schema clean-up.
 */
class ProviderFactoryTest extends ProviderTestCase {

	public function test_make_returns_each_provider(): void {
		$this->assertInstanceOf( AnthropicProvider::class, ProviderFactory::make( 'anthropic', 'k' ) );
		$this->assertInstanceOf( OpenAIProvider::class, ProviderFactory::make( 'openai', 'k' ) );
		$this->assertInstanceOf( GeminiProvider::class, ProviderFactory::make( 'gemini', 'k' ) );
		$this->assertInstanceOf( WordPressAIProvider::class, ProviderFactory::make( 'wordpress_ai', '' ) );
		$this->assertNull( ProviderFactory::make( 'nope', 'k' ) );
		$this->assertSame( 'wordpress_ai', ProviderFactory::make( 'wordpress_ai', '' )->slug() );
	}

	public function test_default_and_retired_models_reach_the_wire(): void {
		HttpFake::queueJson( array( 'candidates' => array() ) );
		ProviderFactory::make( 'gemini', 'k' )->chat( 's', $this->userMessages(), array() );
		$this->assertStringContainsString( '/models/gemini-3.6-flash:', HttpFake::last()['url'] );

		HttpFake::queueJson( array( 'candidates' => array() ) );
		ProviderFactory::make( 'gemini', 'k', 'gemini-2.0-flash' )->chat( 's', $this->userMessages(), array() );
		$this->assertStringContainsString( '/models/gemini-3.6-flash:', HttpFake::last()['url'] );

		HttpFake::queueJson( array( 'content' => array() ) );
		ProviderFactory::make( 'anthropic', 'k' )->chat( 's', $this->userMessages(), array() );
		$this->assertSame( 'claude-opus-4-8', HttpFake::last()['body']['model'] );
	}

	public function test_schema_translator_strips_unsupported_keywords(): void {
		$clean = SchemaTranslator::forGemini(
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'status' => array(
						'type' => 'string',
						'enum' => array( 1, 2 ),
					),
					'when'   => array(
						'type'   => 'string',
						'format' => 'uri',
					),
				),
			)
		);
		$this->assertArrayNotHasKey( 'additionalProperties', $clean );
		$this->assertSame( array( '1', '2' ), $clean['properties']['status']['enum'] );
		$this->assertArrayNotHasKey( 'format', $clean['properties']['when'] );

		$empty = SchemaTranslator::forGemini( array( 'type' => 'object' ) );
		$this->assertArrayHasKey( '_', $empty['properties'] );
	}
}
