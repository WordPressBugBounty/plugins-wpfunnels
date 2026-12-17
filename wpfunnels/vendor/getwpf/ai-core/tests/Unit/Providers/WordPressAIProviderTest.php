<?php
/**
 * WordPressAIProvider tests.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Providers;

use GetWPF\AICore\Providers\WordPressAIProvider;

/**
 * Availability handling and the native client path.
 */
class WordPressAIProviderTest extends ProviderTestCase {

	/**
	 * Runs without any WordPress AI function defined (the default process).
	 */
	public function test_unavailable_without_any_ai_client(): void {
		$provider = new WordPressAIProvider( '', '' );

		$this->assertSame( 'wordpress_ai', $provider->slug() );
		$this->assertSame( 'wp_ai_unavailable', $provider->validateKey()->get_error_code() );
		$this->assertSame( 'wp_ai_unavailable', $provider->chat( 's', $this->userMessages(), array(), true )->get_error_code() );
		$this->assertFalse( WordPressAIProvider::isAvailable() );
		$this->assertSame( array(), WordPressAIProvider::getAvailableServices() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_native_path_returns_text_only_and_ignores_tools(): void {
		// phpcs:ignore Generic.Files.OneObjectStructurePerFile
		eval(
			'class FakeNativePrompt {
				public $system = "";
				public $text;
				public function __construct( $text ) { $this->text = $text; }
				public function using_system_instruction( $s ) { $this->system = $s; $GLOBALS["native_system"] = $s; $GLOBALS["native_prompt"] = $this->text; }
				public function is_supported_for_text_generation() { return true; }
				public function generate_text() { return "native reply"; }
			}
			function wp_ai_client_prompt( $text ) { return new FakeNativePrompt( $text ); }'
		);

		$provider = new WordPressAIProvider();
		$this->assertTrue( $provider->validateKey() );

		$chunks = array();
		$res    = $provider->chatStream(
			'SYS',
			array(
				array(
					'role'    => 'user',
					'content' => array( 'text' => 'hi' ),
				),
				array(
					'role'    => 'assistant',
					'content' => array( 'text' => 'yo' ),
				),
			),
			$this->tools(),
			static function ( $c ) use ( &$chunks ) {
				$chunks[] = $c;
			},
			true
		);

		$this->assertSame( 'native reply', $res['text'] );
		$this->assertSame( array(), $res['tool_calls'] );
		$this->assertSame( 'end_turn', $res['stop_reason'] );
		$this->assertSame( array( 'native reply' ), $chunks );
		$this->assertSame( 'SYS', $GLOBALS['native_system'] );
		$this->assertSame( "User: hi\n\nAssistant: yo", $GLOBALS['native_prompt'] );
	}
}
