<?php
/**
 * Settings + Profile.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Settings;

use GetWPF\AICore\Security\Crypto;
use GetWPF\AICore\Settings\Profile;
use GetWPF\AICore\Settings\Settings;

class SettingsTest extends SettingsTestCase {

	/**
	 * Store a connected anthropic key in a profile and persist.
	 */
	private function connectedProfile( string $id = 'shared', string $provider = 'openai', string $key = 'sk-open-abcd1234' ): Profile {
		$profile = Settings::profile( $id );
		$this->assertTrue( $profile->connect( $provider, $key ) );
		Settings::saveProfile( $profile );
		return Settings::profile( $id );
	}

	private function tamperedProfile( string $id = 'shared' ): void {
		$settings                    = Settings::all();
		$settings['profiles'][ $id ] = array(
			'active_provider' => 'openai',
			'providers'       => array( 'openai' => array( 'key' => 'v2:AAAAnotavalidciphertextAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA' ) ),
		);
		Settings::save( $settings );
	}

	public function test_defaults() {
		$this->assertFalse( Settings::isEnabled() );
		$this->assertFalse( Settings::exists() );
		$config = Settings::pluginConfig( 'mail-mint' );
		$this->assertTrue( $config['enabled'] );
		$this->assertSame( 'shared', $config['profile'] );
		$this->assertSame( 'all', $config['tool_scope'] );
		$this->assertSame( '', $config['instructions'] );
		$this->assertFalse( Settings::usesSeparateProfile( 'mail-mint' ) );
	}

	public function test_update_plugin_config_own_stores_slug() {
		Settings::updatePluginConfig( 'mail-mint', array( 'profile' => 'own' ) );
		$this->assertSame( 'mail-mint', Settings::pluginConfig( 'mail-mint' )['profile'] );
		$this->assertTrue( Settings::usesSeparateProfile( 'mail-mint' ) );
	}

	public function test_profile_of_another_plugin_is_normalised_to_shared() {
		Settings::updatePluginConfig( 'mail-mint', array( 'profile' => 'wpfunnels' ) );
		$this->assertSame( 'shared', Settings::pluginConfig( 'mail-mint' )['profile'] );

		// Also when read back from a stored option.
		update_option( Settings::OPTION, array( 'plugins' => array( 'mail-mint' => array( 'profile' => 'wpfunnels' ) ) ) );
		Settings::flush();
		$this->assertSame( 'shared', Settings::pluginConfig( 'mail-mint' )['profile'] );
	}

	public function test_invalid_tool_scope_becomes_all() {
		Settings::updatePluginConfig( 'mail-mint', array( 'tool_scope' => 'own' ) );
		$this->assertSame( 'own', Settings::pluginConfig( 'mail-mint' )['tool_scope'] );
		Settings::updatePluginConfig( 'mail-mint', array( 'tool_scope' => 'bogus' ) );
		$this->assertSame( 'all', Settings::pluginConfig( 'mail-mint' )['tool_scope'] );
	}

	public function test_plugin_enabled_needs_both_switches() {
		$this->assertFalse( Settings::isPluginEnabled( 'mail-mint' ) );
		Settings::setEnabled( true );
		$this->assertTrue( Settings::isPluginEnabled( 'mail-mint' ) );
		Settings::updatePluginConfig( 'mail-mint', array( 'enabled' => false ) );
		$this->assertFalse( Settings::isPluginEnabled( 'mail-mint' ) );
		Settings::updatePluginConfig( 'mail-mint', array( 'enabled' => true ) );
		Settings::setEnabled( false );
		$this->assertFalse( Settings::isPluginEnabled( 'mail-mint' ) );
	}

	public function test_instructions_global_then_plugin() {
		Settings::setGlobalInstructions( "  Be brief.  \n" );
		Settings::updatePluginConfig( 'mail-mint', array( 'instructions' => ' Use emails. ' ) );
		$this->assertSame( "Be brief.\n\nUse emails.", Settings::instructionsFor( 'mail-mint' ) );
	}

	public function test_instructions_skip_empty_parts() {
		$this->assertSame( '', Settings::instructionsFor( 'mail-mint' ) );
		Settings::setGlobalInstructions( 'Global only' );
		$this->assertSame( 'Global only', Settings::instructionsFor( 'mail-mint' ) );
		Settings::setGlobalInstructions( '   ' );
		Settings::updatePluginConfig( 'mail-mint', array( 'instructions' => 'Plugin only' ) );
		$this->assertSame( 'Plugin only', Settings::instructionsFor( 'mail-mint' ) );
	}

	public function test_connect_unknown_provider_is_wp_error() {
		$result = Settings::profile( 'shared' )->connect( 'nope', 'k' );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'invalid_provider', $result->get_error_code() );
	}

	public function test_connect_key_provider_without_key_or_constant_is_missing_key() {
		$result = Settings::profile( 'shared' )->connect( 'openai', '' );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'missing_key', $result->get_error_code() );
	}

	public function test_connect_stores_encrypted_key_and_activates() {
		$profile = $this->connectedProfile( 'shared', 'openai', 'sk-open-abcd1234' );
		$this->assertTrue( $profile->isConnected( 'openai' ) );
		$this->assertSame( 'openai', $profile->getActiveProvider() );
		$this->assertSame( 'sk-open-abcd1234', $profile->getApiKey( 'openai' ) );
		$raw = wp_json_encode( get_option( Settings::OPTION ) );
		$this->assertStringNotContainsString( 'sk-open-abcd1234', $raw );
	}

	public function test_wordpress_ai_connected_flag() {
		$profile = Settings::profile( 'shared' );
		$this->assertFalse( $profile->isConnected( 'wordpress_ai' ) );
		$this->assertTrue( $profile->connect( 'wordpress_ai', '' ) );
		$this->assertTrue( $profile->isConnected( 'wordpress_ai' ) );
		$this->assertFalse( $profile->needsReconnect( 'wordpress_ai' ) );
		$this->assertSame( 'wordpress_ai', $profile->getActiveProvider() );
		$this->assertSame( '', $profile->getApiKey( 'wordpress_ai' ) );
	}

	/**
	 * Separate process: CryptoTest leaks a GETWPF_AI_ANTHROPIC_KEY constant
	 * into the main process, which would make anthropic count as connected.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_disconnect_active_falls_back_to_next_connected() {
		$profile = Settings::profile( 'shared' );
		$profile->connect( 'openai', 'sk-open-2222' );
		$profile->connect( 'gemini', 'g-key-3333' );
		$profile->connect( 'wordpress_ai', '' );
		$this->assertSame( 'wordpress_ai', $profile->getActiveProvider() );

		$profile->disconnect( 'wordpress_ai' );
		// Next connected in Models::PROVIDERS order.
		$this->assertSame( 'openai', $profile->getActiveProvider() );
		$profile->disconnect( 'openai' );
		$this->assertSame( 'gemini', $profile->getActiveProvider() );
		$profile->disconnect( 'gemini' );
		$this->assertSame( '', $profile->getActiveProvider() );
		$this->assertNull( $profile->makeActiveProvider() );
	}

	public function test_disconnect_inactive_keeps_active() {
		$profile = Settings::profile( 'shared' );
		$profile->connect( 'gemini', 'g-1111' );
		$profile->connect( 'openai', 'sk-open-2222' );
		$profile->disconnect( 'gemini' );
		$this->assertSame( 'openai', $profile->getActiveProvider() );
	}

	public function test_separate_profile_never_falls_back_to_shared() {
		$this->connectedProfile( 'shared' );
		Settings::updatePluginConfig( 'mail-mint', array( 'profile' => 'own' ) );

		$own = Settings::profileFor( 'mail-mint' );
		$this->assertSame( 'mail-mint', $own->id() );
		$this->assertFalse( $own->isConnected( 'openai' ) );
		$this->assertSame( '', $own->getActiveProvider() );
		$this->assertSame( '', $own->getApiKey( 'openai' ) );
		$this->assertNull( $own->makeActiveProvider() );
		$this->assertNull( $own->makeProvider( 'openai' ) );

		// A plugin on shared does get it.
		$this->assertNotNull( Settings::profileFor( 'wpfunnels' )->makeActiveProvider() );
	}

	public function test_tampered_key_needs_reconnect_and_is_never_used() {
		$this->tamperedProfile();
		$profile = Settings::profile( 'shared' );

		$this->assertTrue( $profile->needsReconnect( 'openai' ) );
		$this->assertFalse( $profile->isConnected( 'openai' ) );
		$this->assertSame( '', $profile->getApiKey( 'openai' ) );
		$this->assertSame( '', $profile->getActiveProvider() );
		$this->assertNull( $profile->makeProvider( 'openai' ) );
		$this->assertNull( $profile->makeActiveProvider() );

		$state = $profile->publicState()['providers']['openai'];
		$this->assertTrue( $state['needs_reconnect'] );
		$this->assertFalse( $state['connected'] );
		$this->assertSame( '', $state['masked_key'] );
	}

	public function test_key_encrypted_in_other_context_is_not_decryptable() {
		$foreign  = ( new Crypto( 'other-context' ) )->encrypt( 'sk-foreign-9999' );
		$settings = array(
			'profiles' => array(
				'shared' => array( 'providers' => array( 'openai' => array( 'key' => $foreign ) ) ),
			),
		);
		Settings::save( $settings );
		$this->assertTrue( Settings::profile( 'shared' )->needsReconnect( 'openai' ) );
	}

	public function test_public_state_never_contains_plaintext_key_and_masks_last4() {
		$key = 'sk-SECRETPLAINTEXT-wxyz';
		$this->connectedProfile( 'shared', 'openai', $key );
		Settings::updatePluginConfig( 'mail-mint', array( 'enabled' => true ) );

		$state = Settings::publicState( 'mail-mint' );
		$json  = json_encode( $state );
		$this->assertStringNotContainsString( $key, $json );
		$this->assertStringNotContainsString( 'SECRETPLAINTEXT', $json );
		$this->assertStringNotContainsString( '"key"', $json );
		$this->assertSame( '••••wxyz', $state['profile']['providers']['openai']['masked_key'] );
		$this->assertSame( 'stored', $state['profile']['providers']['openai']['key_source'] );
		$this->assertSame( 'shared', $state['plugin']['connection'] );
	}

	public function test_public_state_connection_own() {
		Settings::updatePluginConfig( 'mail-mint', array( 'profile' => 'own' ) );
		$state = Settings::publicState( 'mail-mint' );
		$this->assertSame( 'own', $state['plugin']['connection'] );
		$this->assertSame( 'mail-mint', $state['profile']['id'] );
	}

	public function test_retired_model_is_remapped() {
		$settings = array(
			'profiles' => array(
				'shared' => array(
					'providers' => array(
						'gemini' => array(
							'model' => 'gemini-2.0-flash',
							'key'   => ( new Crypto() )->encrypt( 'g-1234' ),
						),
					),
				),
			),
		);
		Settings::save( $settings );
		$profile = Settings::profile( 'shared' );
		$this->assertSame( 'gemini-3.6-flash', $profile->getModel( 'gemini' ) );
		$this->assertSame( 'gemini-3.6-flash', $profile->publicState()['providers']['gemini']['model'] );
	}

	public function test_model_defaults_and_update_model() {
		$profile = Settings::profile( 'shared' );
		$profile->connect( 'openai', 'sk-1234', '' );
		$this->assertSame( 'gpt-4o', $profile->getModel( 'openai' ) );
		$this->assertTrue( $profile->updateModel( 'openai', 'gpt-4.1' ) );
		$this->assertSame( 'gpt-4.1', $profile->getModel( 'openai' ) );
		$this->assertFalse( $profile->updateModel( 'openai', '' ) );
		$this->assertFalse( $profile->updateModel( 'gemini', 'x' ) );
	}

	public function test_set_active_provider_requires_connected() {
		$profile = Settings::profile( 'shared' );
		$profile->connect( 'openai', 'sk-1234' );
		$this->assertFalse( $profile->setActiveProvider( 'gemini' ) );
		$this->assertFalse( $profile->setActiveProvider( 'bogus' ) );
		$this->assertSame( 'openai', $profile->getActiveProvider() );
	}

	public function test_option_saved_with_autoload_false() {
		Settings::setEnabled( true );
		$this->assertArrayHasKey( Settings::OPTION, $GLOBALS['getwpf_test_option_autoload'] );
		$this->assertFalse( $GLOBALS['getwpf_test_option_autoload'][ Settings::OPTION ] );
		$this->assertTrue( Settings::exists() );
	}

	public function test_normalise_drops_bad_ids_and_providers() {
		$normalised = Settings::normalise(
			array(
				'profiles' => array(
					'Bad Id' => array(),
					'ok-id'  => array(
						'providers' => array(
							'evil'   => array( 'key' => 'x' ),
							'openai' => array( 'model' => 'm' ),
						),
					),
				),
				'plugins'  => array(
					'UPPER'     => array(),
					'mail-mint' => array(),
				),
			)
		);
		$this->assertSame( array( 'ok-id' ), array_keys( $normalised['profiles'] ) );
		$this->assertSame( array( 'openai' ), array_keys( $normalised['profiles']['ok-id']['providers'] ) );
		$this->assertSame( array( 'mail-mint' ), array_keys( $normalised['plugins'] ) );
		$this->assertSame( Settings::SCHEMA_VERSION, $normalised['schema_version'] );
	}

	public function test_corrupt_option_value_is_tolerated() {
		update_option( Settings::OPTION, 'garbage' );
		Settings::flush();
		$this->assertFalse( Settings::isEnabled() );
	}

	public function test_model_input_is_cleaned() {
		$profile = Settings::profile( 'shared' );
		$profile->connect( 'openai', 'sk-1234', 'gpt 4o<script>' );
		$this->assertSame( 'gpt4oscript', $profile->getModel( 'openai' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_wp_config_constant_wins_and_locks_key() {
		define( 'GETWPF_AI_GEMINI_KEY', 'g-const-ABCD' );
		Settings::flush();

		$profile = Settings::profile( 'shared' );
		$this->assertTrue( $profile->connect( 'gemini', '' ) );
		Settings::saveProfile( $profile );
		$profile = Settings::profile( 'shared' );

		$this->assertTrue( $profile->isConnected( 'gemini' ) );
		$this->assertSame( 'g-const-ABCD', $profile->getApiKey( 'gemini' ) );
		$this->assertArrayNotHasKey( 'key', $profile->toArray()['providers']['gemini'] );

		$state = $profile->publicState()['providers']['gemini'];
		$this->assertSame( 'constant', $state['key_source'] );
		$this->assertSame( '••••ABCD', $state['masked_key'] );
		$this->assertStringNotContainsString( 'g-const-ABCD', json_encode( $profile->publicState() ) );

		// The constant wins over a stored key too.
		$profile->connect( 'gemini', 'stored-key-0000' );
		$this->assertSame( 'g-const-ABCD', $profile->getApiKey( 'gemini' ) );
		$this->assertSame( 'constant', $profile->publicState()['providers']['gemini']['key_source'] );

		// The constant alone does not connect a profile the admin never
		// connected gemini in: no silent use of a site-wide key.
		$separate = Settings::profile( 'mail-mint' );
		$this->assertFalse( $separate->isConnected( 'gemini' ) );
		$this->assertNull( $separate->makeProvider( 'gemini' ) );
		$this->assertTrue( $separate->connect( 'gemini', '' ) );
		$this->assertTrue( $separate->isConnected( 'gemini' ) );

		// Disconnect never falls back to a constant-only provider.
		$shared = Settings::profile( 'shared' );
		$shared->connect( 'openai', 'sk-openai-1111' );
		$shared->disconnect( 'gemini' );
		$shared->disconnect( 'openai' );
		$this->assertSame( '', $shared->getActiveProvider() );
	}
}
