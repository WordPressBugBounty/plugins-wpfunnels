<?php
/**
 * Loader: with two bundled copies, the newest boots, once, whatever the
 * plugin load order.
 *
 * Each test runs in its own process: the Loader and the booted classes are
 * process-global, exactly as on a real site.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class LoaderTest extends TestCase {

	/**
	 * Temp dir holding the fake plugin copies.
	 *
	 * @var string
	 */
	private $tmp;

	protected function setUp(): void {
		$this->tmp = sys_get_temp_dir() . '/getwpf-ai-core-' . uniqid();
		mkdir( $this->tmp );
	}

	protected function tearDown(): void {
		exec( 'rm -rf ' . escapeshellarg( $this->tmp ) );
	}

	/**
	 * Build a bundled copy of ai-core at the given version: the real
	 * bootstrap + loader, plus a src/Marker.php that reports which copy
	 * its classes came from.
	 *
	 * @param string $name    Directory name.
	 * @param string $version Version to report.
	 * @return string Path to the copy's bootstrap.php.
	 */
	private function makeCopy( $name, $version ) {
		$root = dirname( __DIR__, 2 );
		$dir  = $this->tmp . '/' . $name;
		mkdir( $dir . '/loader', 0777, true );
		mkdir( $dir . '/src', 0777, true );
		copy( $root . '/bootstrap.php', $dir . '/bootstrap.php' );
		copy( $root . '/loader/Loader.php', $dir . '/loader/Loader.php' );
		copy( $root . '/src/Core.php', $dir . '/src/Core.php' );
		file_put_contents( $dir . '/version.php', "<?php\nreturn '" . $version . "';\n" );
		file_put_contents(
			$dir . '/src/Marker.php',
			"<?php\nnamespace GetWPF\\AICore;\nclass Marker { const FROM = '" . $version . "'; }\n"
		);
		return $dir . '/bootstrap.php';
	}

	public function test_newest_copy_boots_when_loaded_last() {
		require $this->makeCopy( 'plugin-a', '1.0.0' );
		require $this->makeCopy( 'plugin-b', '1.2.0' );
		do_action( 'plugins_loaded' );

		$this->assertSame( '1.2.0', \GetWPF\AICore\Loader::bootedVersion() );
		$this->assertSame( '1.2.0', \GetWPF\AICore\Marker::FROM );
		$this->assertSame( '1.2.0', \GetWPF\AICore\Core::version() );
		$this->assertSame( '1.2.0', GETWPF_AI_CORE_VERSION );
	}

	public function test_newest_copy_boots_when_loaded_first() {
		require $this->makeCopy( 'plugin-b', '1.2.0' );
		require $this->makeCopy( 'plugin-a', '1.0.0' );
		do_action( 'plugins_loaded' );

		$this->assertSame( '1.2.0', \GetWPF\AICore\Marker::FROM );
		$this->assertStringEndsWith( 'plugin-b', GETWPF_AI_CORE_PATH );
	}

	public function test_semver_is_compared_numerically() {
		require $this->makeCopy( 'plugin-a', '1.10.0' );
		require $this->makeCopy( 'plugin-b', '1.9.3' );
		do_action( 'plugins_loaded' );

		$this->assertSame( '1.10.0', \GetWPF\AICore\Marker::FROM );
	}

	public function test_boots_once_and_fires_init_once() {
		require $this->makeCopy( 'plugin-a', '1.0.0' );
		require $this->makeCopy( 'plugin-b', '1.0.0' );
		do_action( 'plugins_loaded' );
		\GetWPF\AICore\Loader::boot();

		$inits = array_filter(
			$GLOBALS['getwpf_test_actions'],
			static function ( $a ) {
				return 'getwpf_ai/init' === $a[0];
			}
		);
		$this->assertCount( 1, $inits );
		$this->assertSame( '1.0.0', array_values( $inits )[0][1][0] );
		$this->assertCount( 1, \GetWPF\AICore\Loader::registeredCopies() );
	}

	public function test_copy_registered_after_boot_is_ignored() {
		require $this->makeCopy( 'plugin-a', '1.0.0' );
		do_action( 'plugins_loaded' );
		require $this->makeCopy( 'plugin-late', '9.9.9' );

		$this->assertSame( '1.0.0', \GetWPF\AICore\Loader::bootedVersion() );
		$this->assertArrayNotHasKey( '9.9.9', \GetWPF\AICore\Loader::registeredCopies() );
	}

	public function test_same_version_keeps_first_path() {
		require $this->makeCopy( 'plugin-a', '1.0.0' );
		require $this->makeCopy( 'plugin-b', '1.0.0' );
		do_action( 'plugins_loaded' );

		$this->assertStringEndsWith( 'plugin-a', GETWPF_AI_CORE_PATH );
	}

	public function test_boot_is_hooked_at_plugins_loaded_priority_1() {
		require $this->makeCopy( 'plugin-a', '1.0.0' );

		$hooks = $GLOBALS['getwpf_test_hooks']['plugins_loaded'];
		$this->assertSame( array( 1 ), array_keys( $hooks ) );
		$this->assertSame( array( 'GetWPF\AICore\Loader', 'boot' ), $hooks[1][0][0] );
	}

	public function test_copy_without_core_is_skipped() {
		$broken = $this->makeCopy( 'plugin-broken', '2.0.0' );
		unlink( dirname( $broken ) . '/src/Core.php' );
		require $this->makeCopy( 'plugin-a', '1.0.0' );
		require $broken;
		do_action( 'plugins_loaded' );

		$this->assertSame( '1.0.0', \GetWPF\AICore\Loader::bootedVersion() );
		$this->assertArrayNotHasKey( '2.0.0', \GetWPF\AICore\Loader::registeredCopies() );
	}

	public function test_copy_registered_after_plugins_loaded_boots_immediately() {
		// A plugin whose bootstrap loads late (after plugins_loaded started).
		eval( 'function did_action( $hook ) { foreach ( $GLOBALS["getwpf_test_actions"] as $a ) { if ( $a[0] === $hook ) { return 1; } } return 0; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
		do_action( 'plugins_loaded' );
		require $this->makeCopy( 'plugin-late', '1.0.0' );

		$this->assertSame( '1.0.0', \GetWPF\AICore\Loader::bootedVersion() );
		$this->assertTrue( class_exists( '\GetWPF\AICore\Marker' ) );
	}

	public function test_failing_core_boot_does_not_fire_init() {
		$copy = $this->makeCopy( 'plugin-a', '1.0.0' );
		file_put_contents(
			dirname( $copy ) . '/src/Core.php',
			'<?php namespace GetWPF\\AICore; final class Core { public static function boot( $v, $p ) { throw new \\RuntimeException( \'boom\' ); } }'
		);
		ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		require $copy;
		do_action( 'plugins_loaded' );

		$this->assertSame( 'boom', \GetWPF\AICore\Loader::bootError() );
		foreach ( $GLOBALS['getwpf_test_actions'] as $action ) {
			$this->assertNotSame( 'getwpf_ai/init', $action[0] );
		}
	}

	public function test_nothing_boots_before_plugins_loaded() {
		require $this->makeCopy( 'plugin-a', '1.0.0' );

		$this->assertNull( \GetWPF\AICore\Loader::bootedVersion() );
		$this->assertFalse( class_exists( '\GetWPF\AICore\Marker' ) );
	}
}
