<?php
/**
 * Crypto + KeyResolver.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Security;

use GetWPF\AICore\Security\Crypto;
use GetWPF\AICore\Security\KeyResolver;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'AUTH_KEY' ) ) {
	define( 'AUTH_KEY', 'test-auth-key-0123456789' );
}
if ( ! defined( 'SECURE_AUTH_KEY' ) ) {
	define( 'SECURE_AUTH_KEY', 'test-secure-auth-key-9876543210' );
}

require_once dirname( __DIR__, 3 ) . '/src/Security/Crypto.php';
require_once dirname( __DIR__, 3 ) . '/src/Security/KeyResolver.php';

class CryptoTest extends TestCase {

	public function test_roundtrip() {
		$crypto = new Crypto();
		$stored = $crypto->encrypt( 'sk-ant-secret-1234' );

		$this->assertStringStartsWith( 'v2:', $stored );
		$this->assertStringNotContainsString( 'sk-ant', $stored );
		$this->assertSame( 'sk-ant-secret-1234', $crypto->decrypt( $stored ) );
	}

	public function test_each_encryption_uses_a_fresh_iv() {
		$crypto = new Crypto();
		$this->assertNotSame( $crypto->encrypt( 'same' ), $crypto->encrypt( 'same' ) );
	}

	public function test_empty_values() {
		$crypto = new Crypto();
		$this->assertSame( '', $crypto->encrypt( '' ) );
		$this->assertSame( '', $crypto->decrypt( '' ) );
	}

	public function test_tampered_ciphertext_is_rejected() {
		$crypto                    = new Crypto();
		$raw                       = base64_decode( substr( $crypto->encrypt( 'sk-secret' ), 3 ) );
		$raw[ strlen( $raw ) - 1 ] = chr( ord( $raw[ strlen( $raw ) - 1 ] ) ^ 1 );

		$this->assertNull( $crypto->decrypt( 'v2:' . base64_encode( $raw ) ) );
	}

	public function test_tampered_iv_is_rejected() {
		$crypto = new Crypto();
		$raw    = base64_decode( substr( $crypto->encrypt( 'sk-secret' ), 3 ) );
		$raw[0] = chr( ord( $raw[0] ) ^ 1 );

		$this->assertNull( $crypto->decrypt( 'v2:' . base64_encode( $raw ) ) );
	}

	public function test_truncated_and_malformed_values_are_rejected() {
		$crypto = new Crypto();
		$stored = $crypto->encrypt( 'sk-secret' );

		$this->assertNull( $crypto->decrypt( substr( $stored, 0, 20 ) ) );
		$this->assertNull( $crypto->decrypt( 'v2:not-base64!!' ) );
		$this->assertNull( $crypto->decrypt( 'plain-text-key' ) );
	}

	public function test_value_from_another_context_is_rejected() {
		$stored = ( new Crypto( 'getwpf-ai' ) )->encrypt( 'sk-secret' );
		$this->assertNull( ( new Crypto( 'other' ) )->decrypt( $stored ) );
	}

	public function test_legacy_mail_mint_and_wpfunnels_values_decrypt() {
		foreach ( array( Crypto::LEGACY_MAIL_MINT, Crypto::LEGACY_WPFUNNELS ) as $context ) {
			$legacy = $this->legacyEncrypt( 'sk-proj-legacy-key', $context );
			$this->assertSame( 'sk-proj-legacy-key', Crypto::decryptLegacy( $legacy, $context ), $context );
		}
	}

	public function test_legacy_value_with_wrong_context_never_returns_garbage() {
		for ( $i = 0; $i < 50; $i++ ) {
			$legacy = $this->legacyEncrypt( 'sk-proj-legacy-key-' . $i, Crypto::LEGACY_MAIL_MINT );
			$this->assertNull( Crypto::decryptLegacy( $legacy, Crypto::LEGACY_WPFUNNELS ) );
		}
	}

	public function test_legacy_value_that_decrypts_to_non_key_bytes_is_rejected() {
		// Decrypts cleanly with the right context, but is not a usable key.
		$this->assertNull( Crypto::decryptLegacy( $this->legacyEncrypt( "sk-\x00\x01\xff", Crypto::LEGACY_MAIL_MINT ), Crypto::LEGACY_MAIL_MINT ) );
		$this->assertNull( Crypto::decryptLegacy( $this->legacyEncrypt( 'sk key with spaces', Crypto::LEGACY_MAIL_MINT ), Crypto::LEGACY_MAIL_MINT ) );
	}

	public function test_format_known_answer_with_separate_enc_and_mac_keys() {
		// Builds a v2 value from the documented derivation. If encryption and
		// MAC ever share a key, or the layout changes, stored keys stop
		// decrypting and this test fails.
		$master = hash( 'sha256', 'getwpf-ai-core|getwpf-ai|' . AUTH_KEY . SECURE_AUTH_KEY, true );
		$enc    = hash_hmac( 'sha256', 'enc', $master, true );
		$mac    = hash_hmac( 'sha256', 'mac', $master, true );
		$this->assertNotSame( $enc, $mac );

		$iv     = str_repeat( "\x07", 16 );
		$cipher = openssl_encrypt( 'sk-known-answer', 'aes-256-cbc', $enc, OPENSSL_RAW_DATA, $iv );
		$stored = 'v2:' . base64_encode( $iv . hash_hmac( 'sha256', $iv . $cipher, $mac, true ) . $cipher );

		$this->assertSame( 'sk-known-answer', ( new Crypto() )->decrypt( $stored ) );

		$same_key = 'v2:' . base64_encode( $iv . hash_hmac( 'sha256', $iv . $cipher, $enc, true ) . $cipher );
		$this->assertNull( ( new Crypto() )->decrypt( $same_key ) );
	}

	/**
	 * Defines a constant, so it must not leak into other tests.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_resolver_prefers_wp_config_constant() {
		define( 'GETWPF_AI_ANTHROPIC_KEY', 'sk-ant-from-config' );
		$stored = ( new Crypto() )->encrypt( 'sk-ant-from-db' );

		$this->assertSame( 'GETWPF_AI_ANTHROPIC_KEY', KeyResolver::constantName( 'anthropic' ) );
		$this->assertSame(
			array(
				'key'    => 'sk-ant-from-config',
				'source' => 'constant',
				'status' => 'ok',
			),
			( new KeyResolver() )->resolve( 'anthropic', $stored )
		);
	}

	public function test_resolver_uses_stored_key_then_flags_reconnect() {
		$resolver = new KeyResolver();
		$stored   = ( new Crypto() )->encrypt( 'sk-openai-db' );

		$this->assertSame(
			array(
				'key'    => 'sk-openai-db',
				'source' => 'stored',
				'status' => 'ok',
			),
			$resolver->resolve( 'openai', $stored )
		);
		$this->assertSame(
			array(
				'key'    => '',
				'source' => 'none',
				'status' => 'missing',
			),
			$resolver->resolve( 'openai', '' )
		);

		$foreign = ( new Crypto( 'salts-changed' ) )->encrypt( 'sk-openai-db' );
		$this->assertSame(
			array(
				'key'    => '',
				'source' => 'stored',
				'status' => 'reconnect',
			),
			$resolver->resolve( 'openai', $foreign )
		);
	}

	public function test_mask() {
		$this->assertSame( '••••1234', KeyResolver::mask( 'sk-abc-1234' ) );
		$this->assertSame( '', KeyResolver::mask( '' ) );
	}

	/**
	 * The exact algorithm Mail Mint / WPFunnels used before ai-core.
	 */
	private function legacyEncrypt( $plain, $context ) {
		$key = hash( 'sha256', $context . '|' . AUTH_KEY . SECURE_AUTH_KEY, true );
		$iv  = random_bytes( 16 );
		return base64_encode( $iv . openssl_encrypt( $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv ) );
	}
}
