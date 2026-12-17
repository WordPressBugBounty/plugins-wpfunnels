<?php
/**
 * Legacy settings migration.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Settings;

use GetWPF\AICore\Security\Crypto;
use GetWPF\AICore\Settings\Migration;
use GetWPF\AICore\Settings\Settings;

class MigrationTest extends SettingsTestCase {

	/**
	 * Plaintext keys used in the current test (for leak scans).
	 *
	 * @var string[]
	 */
	private $keys = array();

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['getwpf_test_options'] = array();
		$this->keys                     = array();
	}

	/**
	 * Encrypt like the legacy code did.
	 */
	private function legacyEncrypt( string $plain, string $context ): string {
		$this->keys[] = $plain;
		$iv           = str_repeat( 'i', 16 );
		$key          = hash( 'sha256', $context . '|' . AUTH_KEY . SECURE_AUTH_KEY, true );
		return base64_encode( $iv . openssl_encrypt( $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Legacy option value.
	 *
	 * @param string $context  Legacy context.
	 * @param string $active   Active provider.
	 * @param array  $keys     provider => plain key.
	 * @param array  $extra    Extra top-level fields.
	 */
	private function legacy( string $context, string $active, array $keys, array $extra = array() ): array {
		$providers = array();
		foreach ( $keys as $slug => $plain ) {
			$providers[ $slug ] = array(
				'key'   => $this->legacyEncrypt( $plain, $context ),
				'model' => 'm-' . $slug,
			);
		}
		return array_merge(
			array(
				'enabled'             => true,
				'active_provider'     => $active,
				'custom_instructions' => '',
				'providers'           => $providers,
			),
			$extra
		);
	}

	private function mm( string $active, array $keys, array $extra = array() ): array {
		return $this->legacy( Crypto::LEGACY_MAIL_MINT, $active, $keys, $extra );
	}

	private function wpf( string $active, array $keys, array $extra = array() ): array {
		return $this->legacy( Crypto::LEGACY_WPFUNNELS, $active, $keys, $extra );
	}

	private function setLegacy( $mm, $wpf = null ): void {
		if ( null !== $mm ) {
			$GLOBALS['getwpf_test_options'][ Migration::MAIL_MINT_OPTION ] = $mm;
		}
		if ( null !== $wpf ) {
			$GLOBALS['getwpf_test_options'][ Migration::WPFUNNELS_OPTION ] = $wpf;
		}
	}

	private function run_migration(): bool {
		Settings::flush();
		return Migration::maybeRun();
	}

	public function test_neither_option_saves_defaults_once() {
		$this->assertTrue( $this->run_migration() );
		$this->assertTrue( Settings::exists() );
		$this->assertFalse( Settings::isEnabled() );
		$this->assertSame( array(), Settings::all()['profiles'] );
		$this->assertSame( 'shared', Settings::pluginConfig( 'mail-mint' )['profile'] );

		$before = $GLOBALS['getwpf_test_options'][ Settings::OPTION ];
		$this->setLegacy( $this->mm( 'openai', array( 'openai' => 'sk-late-key-1' ) ) );
		$this->assertFalse( $this->run_migration() );
		$this->assertSame( $before, $GLOBALS['getwpf_test_options'][ Settings::OPTION ] );
	}

	public function test_only_mail_mint() {
		$this->setLegacy(
			$this->mm(
				'openai',
				array(
					'openai'    => 'sk-mm-openai',
					'anthropic' => 'sk-mm-anth',
				),
				array( 'custom_instructions' => 'MM rules' )
			)
		);
		$this->assertTrue( $this->run_migration() );

		$shared = Settings::profile( 'shared' );
		$this->assertSame( 'openai', $shared->getActiveProvider() );
		$this->assertSame( 'sk-mm-openai', $shared->getApiKey( 'openai' ) );
		$this->assertSame( 'sk-mm-anth', $shared->getApiKey( 'anthropic' ) );
		$this->assertSame( 'm-openai', $shared->getModel( 'openai' ) );
		$this->assertSame( 'shared', Settings::pluginConfig( 'mail-mint' )['profile'] );
		$this->assertSame( 'shared', Settings::pluginConfig( 'wpfunnels' )['profile'] );
		$this->assertTrue( Settings::isEnabled() );
		$this->assertSame( 'MM rules', Settings::pluginConfig( 'mail-mint' )['instructions'] );
		$this->assertSame( '', Settings::pluginConfig( 'wpfunnels' )['instructions'] );
		$this->assertSame( array(), Migration::pendingNotices() );
	}

	public function test_only_wpfunnels() {
		$this->setLegacy(
			null,
			$this->wpf(
				'gemini',
				array( 'gemini' => 'AIza-wpf-key' ),
				array(
					'custom_instructions' => 'WPF rules',
					'legacy_migrated'     => true,
				)
			)
		);
		$this->assertTrue( $this->run_migration() );

		$shared = Settings::profile( 'shared' );
		$this->assertSame( 'gemini', $shared->getActiveProvider() );
		$this->assertSame( 'AIza-wpf-key', $shared->getApiKey( 'gemini' ) );
		$this->assertSame( 'shared', Settings::pluginConfig( 'mail-mint' )['profile'] );
		$this->assertSame( 'shared', Settings::pluginConfig( 'wpfunnels' )['profile'] );
		$this->assertSame( 'WPF rules', Settings::pluginConfig( 'wpfunnels' )['instructions'] );
		$this->assertTrue( Settings::isEnabled() );
	}

	public function test_both_same_connection_merges_providers() {
		$this->setLegacy(
			$this->mm(
				'openai',
				array(
					'openai'    => 'sk-same-key',
					'anthropic' => 'sk-mm-anth',
				)
			),
			$this->wpf(
				'openai',
				array(
					'openai'    => 'sk-same-key',
					'anthropic' => 'sk-wpf-anth',
					'gemini'    => 'AIza-wpf-only',
				)
			)
		);
		$this->assertTrue( $this->run_migration() );

		$all = Settings::all();
		$this->assertSame( array( 'shared' ), array_keys( $all['profiles'] ) );
		$shared = Settings::profile( 'shared' );
		$this->assertSame( 'sk-same-key', $shared->getApiKey( 'openai' ) );
		$this->assertSame( 'AIza-wpf-only', $shared->getApiKey( 'gemini' ) );
		$this->assertSame( 'sk-mm-anth', $shared->getApiKey( 'anthropic' ), 'MM wins on conflict' );
		$this->assertSame( array(), Migration::pendingNotices() );
		$this->assertSame( 'shared', Settings::pluginConfig( 'wpfunnels' )['profile'] );
	}

	public function test_both_different_keys_split_with_notice() {
		$this->setLegacy(
			$this->mm( 'openai', array( 'openai' => 'sk-mm-key' ) ),
			$this->wpf( 'openai', array( 'openai' => 'sk-wpf-key' ) )
		);
		$this->assertTrue( $this->run_migration() );

		$this->assertSame( 'wpfunnels', Settings::pluginConfig( 'wpfunnels' )['profile'] );
		$this->assertSame( 'shared', Settings::pluginConfig( 'mail-mint' )['profile'] );
		$this->assertSame( array( 'two_connections' ), Migration::pendingNotices() );
		$this->assertSame( 'sk-wpf-key', Settings::profileFor( 'wpfunnels' )->getApiKey( 'openai' ) );
		$this->assertSame( 'sk-mm-key', Settings::profileFor( 'mail-mint' )->getApiKey( 'openai' ) );
	}

	public function test_both_different_active_provider_splits() {
		$this->setLegacy(
			$this->mm( 'openai', array( 'openai' => 'sk-mm-key' ) ),
			$this->wpf( 'anthropic', array( 'anthropic' => 'sk-wpf-key' ) )
		);
		$this->run_migration();
		$this->assertSame( array( 'two_connections' ), Migration::pendingNotices() );
		$this->assertSame( 'sk-wpf-key', Settings::profileFor( 'wpfunnels' )->getApiKey( 'anthropic' ) );
	}

	/**
	 * @dataProvider useMailMintProvider
	 */
	public function test_wpf_uses_mail_mint_connection( bool $wpf_has_key ) {
		$this->setLegacy(
			$this->mm( 'openai', array( 'openai' => 'sk-mm-key' ) ),
			$this->wpf( 'openai', $wpf_has_key ? array( 'openai' => 'sk-wpf-key' ) : array(), array( 'use_mail_mint_connection' => true ) )
		);
		$this->assertTrue( $this->run_migration() );

		$all = Settings::all();
		$this->assertSame( array( 'shared' ), array_keys( $all['profiles'] ) );
		$this->assertSame( 'shared', Settings::pluginConfig( 'wpfunnels' )['profile'] );
		$this->assertSame( 'sk-mm-key', Settings::profileFor( 'wpfunnels' )->getApiKey( 'openai' ) );
		$this->assertSame( array(), Migration::pendingNotices() );
	}

	public function useMailMintProvider(): array {
		return array(
			'wpf has own key' => array( true ),
			'wpf has no key'  => array( false ),
		);
	}

	public function test_undecryptable_key_dropped_others_kept() {
		$mm                        = $this->mm( 'openai', array( 'anthropic' => 'sk-good-anth' ) );
		$mm['providers']['openai'] = array(
			'key'   => $this->legacyEncrypt( 'sk-wrong-ctx', 'some-other-context' ),
			'model' => 'x',
		);
		$mm['providers']['gemini'] = array(
			'key'   => 'not-base64-!!!',
			'model' => 'y',
		);
		$this->setLegacy( $mm );
		$this->run_migration();

		$shared = Settings::profile( 'shared' );
		$this->assertArrayNotHasKey( 'openai', $shared->toArray()['providers'] );
		$this->assertArrayNotHasKey( 'gemini', $shared->toArray()['providers'] );
		$this->assertSame( 'sk-good-anth', $shared->getApiKey( 'anthropic' ) );
		$this->assertSame( 'anthropic', $shared->getActiveProvider() );
	}

	public function test_no_decryptable_key_means_not_connected() {
		$mm                        = $this->mm( 'openai', array() );
		$mm['providers']['openai'] = array(
			'key'   => $this->legacyEncrypt( 'sk-wrong-ctx', 'other' ),
			'model' => 'x',
		);
		$this->setLegacy( $mm );
		$this->run_migration();

		$this->assertSame( array(), Settings::all()['profiles'] );
		$this->assertFalse( Settings::isEnabled() );
	}

	public function test_undecryptable_mm_with_good_wpf_uses_wpf() {
		$mm                        = $this->mm( 'openai', array() );
		$mm['providers']['openai'] = array(
			'key'   => 'garbage',
			'model' => 'x',
		);
		$this->setLegacy( $mm, $this->wpf( 'openai', array( 'openai' => 'sk-wpf-key' ) ) );
		$this->run_migration();

		$this->assertSame( 'sk-wpf-key', Settings::profile( 'shared' )->getApiKey( 'openai' ) );
		$this->assertSame( array(), Migration::pendingNotices() );
	}

	public function test_no_plaintext_keys_or_plain_field_stored() {
		$this->setLegacy(
			$this->mm(
				'openai',
				array(
					'openai'    => 'sk-mm-secret',
					'anthropic' => 'sk-mm-anth-secret',
				)
			),
			$this->wpf(
				'openai',
				array(
					'openai' => 'sk-wpf-secret',
					'gemini' => 'AIza-wpf-secret',
				)
			)
		);
		$this->run_migration();

		$json = (string) json_encode( get_option( Settings::OPTION ) );
		foreach ( $this->keys as $key ) {
			$this->assertStringNotContainsString( $key, $json );
		}
		$this->assertStringNotContainsString( '"plain"', $json );

		$profiles = get_option( Settings::OPTION )['profiles'];
		foreach ( $profiles as $profile ) {
			foreach ( $profile['providers'] as $row ) {
				$this->assertSame( 0, strpos( $row['key'], 'v2:' ) );
			}
		}
		$this->assertSame( 'sk-wpf-secret', Settings::profile( 'wpfunnels' )->getApiKey( 'openai' ) );
	}

	public function test_no_plaintext_in_merged_case() {
		$this->setLegacy(
			$this->mm( 'openai', array( 'openai' => 'sk-same-secret' ) ),
			$this->wpf(
				'openai',
				array(
					'openai' => 'sk-same-secret',
					'gemini' => 'AIza-only-secret',
				)
			)
		);
		$this->run_migration();
		$json = (string) json_encode( get_option( Settings::OPTION ) );
		$this->assertStringNotContainsString( 'sk-same-secret', $json );
		$this->assertStringNotContainsString( 'AIza-only-secret', $json );
		$this->assertStringNotContainsString( '"plain"', $json );
	}

	public function test_old_options_untouched() {
		$mm  = $this->mm( 'openai', array( 'openai' => 'sk-mm-key' ), array( 'custom_instructions' => 'a' ) );
		$wpf = $this->wpf( 'openai', array( 'openai' => 'sk-wpf-key' ), array( 'legacy_migrated' => true ) );
		$this->setLegacy( $mm, $wpf );
		$before_mm  = serialize( $mm );
		$before_wpf = serialize( $wpf );
		$this->run_migration();
		$this->assertSame( $before_mm, serialize( get_option( Migration::MAIL_MINT_OPTION ) ) );
		$this->assertSame( $before_wpf, serialize( get_option( Migration::WPFUNNELS_OPTION ) ) );
	}

	public function test_wordpress_ai_connected_and_retired_model() {
		$mm                                 = $this->mm( 'wordpress_ai', array( 'gemini' => 'AIza-key' ) );
		$mm['providers']['gemini']['model'] = 'gemini-2.0-flash';
		$mm['providers']['wordpress_ai']    = array(
			'connected' => true,
			'model'     => '',
		);
		$this->setLegacy( $mm );
		$this->run_migration();

		$shared = Settings::profile( 'shared' );
		$this->assertTrue( $shared->isConnected( 'wordpress_ai' ) );
		$this->assertSame( 'wordpress_ai', $shared->getActiveProvider() );
		$this->assertSame( 'gemini-3.6-flash', $shared->getModel( 'gemini' ) );
	}

	public function test_wordpress_ai_not_connected_is_dropped() {
		$mm                              = $this->mm( 'openai', array( 'openai' => 'sk-k' ) );
		$mm['providers']['wordpress_ai'] = array(
			'connected' => false,
			'model'     => '',
		);
		$this->setLegacy( $mm );
		$this->run_migration();
		$this->assertArrayNotHasKey( 'wordpress_ai', Settings::profile( 'shared' )->toArray()['providers'] );
	}

	public function test_only_wordpress_ai_counts_as_connected() {
		$this->setLegacy(
			array(
				'enabled'         => true,
				'active_provider' => 'wordpress_ai',
				'providers'       => array( 'wordpress_ai' => array( 'connected' => true ) ),
			)
		);
		$this->run_migration();
		$this->assertTrue( Settings::profile( 'shared' )->isConnected( 'wordpress_ai' ) );
		$this->assertTrue( Settings::isEnabled() );
	}

	public function test_pending_and_dismiss_notice() {
		$this->setLegacy(
			$this->mm( 'openai', array( 'openai' => 'sk-mm-key' ) ),
			$this->wpf( 'openai', array( 'openai' => 'sk-wpf-key' ) )
		);
		$this->run_migration();
		$this->assertSame( array( 'two_connections' ), Migration::pendingNotices() );

		Migration::dismissNotice( 'unknown' );
		$this->assertSame( array( 'two_connections' ), Migration::pendingNotices() );

		Migration::dismissNotice( 'two_connections' );
		Settings::flush();
		$this->assertSame( array(), Migration::pendingNotices() );
		// Dismissing keeps the profiles.
		$this->assertSame( 'sk-wpf-key', Settings::profileFor( 'wpfunnels' )->getApiKey( 'openai' ) );
	}

	public function test_enabled_false_in_mm_keeps_global_off() {
		$this->setLegacy( $this->mm( 'openai', array( 'openai' => 'sk-mm-key' ), array( 'enabled' => false ) ) );
		$this->run_migration();
		$this->assertFalse( Settings::isEnabled() );
		$this->assertTrue( Settings::profile( 'shared' )->isConnected( 'openai' ) );
	}

	public function test_wpf_using_mm_connection_enabled_true() {
		$this->setLegacy(
			$this->mm( 'openai', array( 'openai' => 'sk-mm-key' ), array( 'enabled' => false ) ),
			$this->wpf(
				'openai',
				array(),
				array(
					'enabled'                  => true,
					'use_mail_mint_connection' => true,
				)
			)
		);
		$this->run_migration();
		$this->assertTrue( Settings::isEnabled() );
	}

	public function test_per_plugin_enabled_flags_migrate() {
		$this->setLegacy(
			$this->mm( 'openai', array( 'openai' => 'sk-mm-key' ), array( 'enabled' => false ) ),
			$this->wpf( 'openai', array( 'openai' => 'sk-mm-key' ), array( 'enabled' => true ) )
		);
		$this->run_migration();
		$this->assertFalse( Settings::pluginConfig( 'mail-mint' )['enabled'] );
		$this->assertTrue( Settings::pluginConfig( 'wpfunnels' )['enabled'] );
		$this->assertTrue( Settings::isEnabled() );
	}

	public function test_non_array_legacy_option_treated_as_absent() {
		$GLOBALS['getwpf_test_options'][ Migration::MAIL_MINT_OPTION ] = 'garbage';
		$this->assertTrue( $this->run_migration() );
		$this->assertSame( array(), Settings::all()['profiles'] );
		$this->assertFalse( Settings::all()['migration']['from_mail_mint'] );
	}
}
