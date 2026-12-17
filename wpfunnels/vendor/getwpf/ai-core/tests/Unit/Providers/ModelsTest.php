<?php
/**
 * Models and ToolNames tests.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Providers;

use GetWPF\AICore\Providers\Models;
use GetWPF\AICore\Providers\ToolNames;
use PHPUnit\Framework\TestCase;

/**
 * Catalogue and tool-name encoding.
 */
class ModelsTest extends TestCase {

	public function test_resolve_uses_default_when_empty(): void {
		$this->assertSame( 'claude-opus-4-8', Models::resolve( 'anthropic', '' ) );
		$this->assertSame( 'gpt-4o', Models::resolve( 'openai' ) );
		$this->assertSame( 'gemini-3.6-flash', Models::resolve( 'gemini', '' ) );
		$this->assertSame( 'auto', Models::resolve( 'wordpress_ai', '' ) );
		$this->assertSame( '', Models::resolve( 'unknown', '' ) );
	}

	public function test_resolve_remaps_retired_models(): void {
		$this->assertSame( 'gemini-3.6-flash', Models::resolve( 'gemini', 'gemini-2.0-flash' ) );
		$this->assertSame( 'gemini-3.6-flash-lite', Models::resolve( 'gemini', 'gemini-2.0-flash-lite' ) );
		$this->assertSame( 'gpt-4.1-nano', Models::resolve( 'openai', 'gpt-4.1-nano' ) );
	}

	public function test_lists_are_consistent(): void {
		$this->assertSame( array( 'anthropic', 'openai', 'gemini' ), Models::REQUIRES_KEY );
		foreach ( Models::PROVIDERS as $slug ) {
			$this->assertSame( Models::DEFAULT_MODELS[ $slug ], Models::MODEL_LISTS[ $slug ][0]['id'], $slug );
		}
		$this->assertContains( 'gpt-4.1-nano', array_column( Models::MODEL_LISTS['openai'], 'id' ) );
	}

	public function test_tool_names_roundtrip(): void {
		$this->assertSame( 'mail-mint__list-orders', ToolNames::wire( 'mail-mint/list-orders' ) );
		$this->assertSame( 'mail-mint/list-orders', ToolNames::ability( 'mail-mint__list-orders' ) );
		$this->assertSame( 'wpfunnels/list-funnels', ToolNames::ability( ToolNames::wire( 'wpfunnels/list-funnels' ) ) );
		$this->assertSame( 'plain', ToolNames::wire( 'plain' ) );
	}
}
