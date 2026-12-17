<?php
/**
 * uninstall.php helper.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Network;

use PHPUnit\Framework\TestCase;

class UninstallTest extends TestCase {

	public static function setUpBeforeClass(): void {
		require_once dirname( __DIR__, 3 ) . '/uninstall.php';
	}

	protected function setUp(): void {
		getwpf_test_reset_wp();
		$this->rrmdir( WP_PLUGIN_DIR );
		mkdir( WP_PLUGIN_DIR, 0777, true );
	}

	protected function tearDown(): void {
		$this->rrmdir( WP_PLUGIN_DIR );
		getwpf_test_reset_wp();
	}

	private function rrmdir( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( scandir( $dir ) as $f ) {
			if ( '.' === $f || '..' === $f ) {
				continue;
			}
			is_dir( "$dir/$f" ) ? $this->rrmdir( "$dir/$f" ) : unlink( "$dir/$f" );
		}
		rmdir( $dir );
	}

	private function plugin( string $basename, bool $bundles ): void {
		$GLOBALS['getwpf_test_plugins'][ $basename ] = array( 'Name' => $basename );
		$dir = dirname( $basename );
		if ( '.' === $dir ) {
			return;
		}
		mkdir( WP_PLUGIN_DIR . '/' . $dir . '/vendor/getwpf/ai-core', 0777, true );
		if ( $bundles ) {
			file_put_contents( WP_PLUGIN_DIR . '/' . $dir . '/vendor/getwpf/ai-core/bootstrap.php', '<?php' );
		}
	}

	private function seedOptions(): void {
		$GLOBALS['getwpf_test_options'] = array(
			'getwpf_ai_settings'          => array( 'x' ),
			'getwpf_ai_circuit_openai'    => array( 'f' ),
			'getwpf_ai_circuit_anthropic' => array( 'f' ),
			'getwpf_ai_other'             => 'keep',
			'blogname'                    => 'keep',
		);
	}

	public function test_other_consumer_blocks_deletion() {
		$this->plugin( 'mail-mint/mail-mint.php', true );
		$this->plugin( 'wpfunnels/wpfunnels.php', true );
		$this->seedOptions();
		$before = $GLOBALS['getwpf_test_options'];

		$this->assertFalse( getwpf_ai_core_uninstall( 'mail-mint/mail-mint.php' ) );
		$this->assertSame( $before, $GLOBALS['getwpf_test_options'] );
		$this->assertSame( array( 'wpfunnels/wpfunnels.php' ), getwpf_ai_core_other_consumers( 'mail-mint/mail-mint.php' ) );
	}

	public function test_last_consumer_deletes_settings_and_circuit_options_only() {
		$this->plugin( 'mail-mint/mail-mint.php', true );
		$this->plugin( 'akismet/akismet.php', false );
		$this->seedOptions();

		$this->assertTrue( getwpf_ai_core_uninstall( 'mail-mint/mail-mint.php' ) );
		$this->assertSame(
			array(
				'getwpf_ai_other' => 'keep',
				'blogname'        => 'keep',
			),
			$GLOBALS['getwpf_test_options']
		);
	}

	public function test_root_plugin_file_is_ignored() {
		$this->plugin( 'mail-mint/mail-mint.php', true );
		$this->plugin( 'hello.php', false );
		file_put_contents( WP_PLUGIN_DIR . '/hello.php', '<?php' );
		$this->assertSame( array(), getwpf_ai_core_other_consumers( 'mail-mint/mail-mint.php' ) );
		$this->seedOptions();
		$this->assertTrue( getwpf_ai_core_uninstall( 'mail-mint/mail-mint.php' ) );
	}

	public function test_multisite_deletes_each_site_and_network_option() {
		$this->plugin( 'mail-mint/mail-mint.php', true );
		$GLOBALS['getwpf_test_multisite']    = true;
		$GLOBALS['getwpf_test_sites']        = array( 1, 2, 3 );
		$GLOBALS['getwpf_test_blogs']        = array(
			1 => array(
				'getwpf_ai_settings'       => array( 'a' ),
				'getwpf_ai_circuit_openai' => array( 'f' ),
				'blogname'                 => 'one',
			),
			2 => array(
				'getwpf_ai_settings' => array( 'b' ),
				'keepme'             => 'two',
			),
			3 => array( 'getwpf_ai_circuit_gemini' => array( 'f' ) ),
		);
		$GLOBALS['getwpf_test_site_options'] = array(
			'getwpf_ai_network' => array( 'profile' => array() ),
			'other_net'         => 1,
		);

		$this->assertTrue( getwpf_ai_core_uninstall( 'mail-mint/mail-mint.php' ) );
		$this->assertSame(
			array(
				1 => array( 'blogname' => 'one' ),
				2 => array( 'keepme' => 'two' ),
				3 => array(),
			),
			$GLOBALS['getwpf_test_blogs']
		);
		$this->assertSame( array( 'other_net' => 1 ), $GLOBALS['getwpf_test_site_options'] );
		$this->assertSame( array(), $GLOBALS['getwpf_test_blog_stack'] );
	}

	public function test_multisite_with_other_consumer_keeps_everything() {
		$this->plugin( 'mail-mint/mail-mint.php', true );
		$this->plugin( 'wpfunnels/wpfunnels.php', true );
		$GLOBALS['getwpf_test_multisite']    = true;
		$GLOBALS['getwpf_test_sites']        = array( 1 );
		$GLOBALS['getwpf_test_blogs']        = array( 1 => array( 'getwpf_ai_settings' => array( 'a' ) ) );
		$GLOBALS['getwpf_test_site_options'] = array( 'getwpf_ai_network' => array( 'profile' => array() ) );

		$this->assertFalse( getwpf_ai_core_uninstall( 'mail-mint/mail-mint.php' ) );
		$this->assertArrayHasKey( 'getwpf_ai_network', $GLOBALS['getwpf_test_site_options'] );
		$this->assertArrayHasKey( 'getwpf_ai_settings', $GLOBALS['getwpf_test_blogs'][1] );
	}
}
