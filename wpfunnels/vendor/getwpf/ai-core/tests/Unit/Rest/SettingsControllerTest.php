<?php
/**
 * SettingsController and Core hook.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Rest;

use GetWPF\AICore\Core;
use GetWPF\AICore\Rest\SettingsController;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\HttpFake;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

class SettingsControllerTest extends SettingsTestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->registerPlugins(
			array(
				'mail-mint' => 'Mail Mint',
				'wpfunnels' => 'WPFunnels',
			)
		);
	}

	private function req( array $params = array(), $json = null ): FakeRequest {
		return new FakeRequest( $params, $json );
	}

	private function assertError( $result, string $code, int $status ): void {
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $status, $result->get_error_data()['status'] );
	}

	private function connectShared( string $key = 'sk-open-abcd1234' ) {
		HttpFake::queueJson( array( 'id' => 'x' ) );
		return SettingsController::connect(
			$this->req(
				array( 'id' => 'shared' ),
				array(
					'provider' => 'openai',
					'api_key'  => $key,
				)
			)
		);
	}

	public function test_register_registers_site_and_network_handlers() {
		SettingsController::register();
		$handlers = array();
		foreach ( $GLOBALS['getwpf_test_routes'] as $route ) {
			$this->assertSame( 'getwpf/v1', $route[0] );
			$args = $route[2];
			$list = isset( $args['methods'] ) ? array( $args ) : $args;
			foreach ( $list as $handler ) {
				$this->assertIsCallable( $handler['callback'] );
				$expected = 0 === strpos( $route[1], '/ai/network' ) ? 'canManageNetwork' : 'canManage';
				$this->assertSame( array( SettingsController::class, $expected ), $handler['permission_callback'], $route[1] );
				$handlers[] = $route[1];
			}
		}
		$this->assertCount( 9, $handlers );
		$this->assertSame(
			array( '/ai/network', '/ai/network/connect', '/ai/network/disconnect', '/ai/settings', '/ai/profiles/(?P<id>[a-z0-9-]+)', '/ai/profiles/(?P<id>[a-z0-9-]+)/connect', '/ai/profiles/(?P<id>[a-z0-9-]+)/disconnect', '/ai/profiles/(?P<id>[a-z0-9-]+)/test' ),
			array_column( $GLOBALS['getwpf_test_routes'], 1 )
		);
	}

	/**
	 * Separate process: loading src/Core.php here would pre-empt the
	 * copy-loading LoaderTest.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_core_boot_hooks_rest_api_init() {
		require_once dirname( __DIR__, 3 ) . '/src/Core.php';
		Core::boot( '1.0.0', '/tmp/x' );
		$this->assertArrayHasKey( 'rest_api_init', $GLOBALS['getwpf_test_hooks'] );
		$cb = $GLOBALS['getwpf_test_hooks']['rest_api_init'][10][0][0];
		$this->assertSame( array( SettingsController::class, 'register' ), $cb );
	}

	public function test_can_manage_follows_capability() {
		$GLOBALS['getwpf_test_caps'] = array();
		$this->assertFalse( SettingsController::canManage() );
		$GLOBALS['getwpf_test_caps'] = array( 'edit_posts' );
		$this->assertFalse( SettingsController::canManage() );
		$GLOBALS['getwpf_test_caps'] = array( 'manage_options' );
		$this->assertTrue( SettingsController::canManage() );
	}

	public function test_get_settings_unknown_plugin() {
		$this->assertError( SettingsController::getSettings( $this->req( array( 'plugin' => 'nope' ) ) ), 'invalid_plugin', 400 );
		$this->assertError( SettingsController::getSettings( $this->req() ), 'invalid_plugin', 400 );
	}

	public function test_get_settings_known_plugin() {
		$state = SettingsController::getSettings( $this->req( array( 'plugin' => 'mail-mint' ) ) );
		$this->assertSame( 'mail-mint', $state['plugin']['slug'] );
		$this->assertSame(
			array(
				'mail-mint' => 'Mail Mint',
				'wpfunnels' => 'WPFunnels',
			),
			$state['plugins']
		);
		$this->assertFalse( $state['enabled'] );
	}

	public function test_save_settings_toggles() {
		$state = SettingsController::saveSettings(
			$this->req(
				array( 'plugin' => 'mail-mint' ),
				array(
					'enabled'             => true,
					'global_instructions' => "Be <b>nice</b>\nplease",
					'plugin_enabled'      => false,
					'tool_scope'          => 'own',
					'instructions'        => 'Plugin text',
				)
			)
		);
		$this->assertTrue( $state['enabled'] );
		$this->assertSame( "Be nice\nplease", $state['global_instructions'] );
		$this->assertFalse( $state['plugin']['enabled'] );
		$this->assertSame( 'own', $state['plugin']['tool_scope'] );
		$this->assertSame( 'Plugin text', $state['plugin']['instructions'] );
		$this->assertFalse( Settings::isPluginEnabled( 'mail-mint' ) );
	}

	public function test_save_settings_connection_own_and_shared() {
		$state = SettingsController::saveSettings( $this->req( array( 'plugin' => 'mail-mint' ), array( 'connection' => 'own' ) ) );
		$this->assertSame( 'own', $state['plugin']['connection'] );
		$this->assertSame( 'mail-mint', Settings::pluginConfig( 'mail-mint' )['profile'] );
		$state = SettingsController::saveSettings( $this->req( array( 'plugin' => 'mail-mint' ), array( 'connection' => 'shared' ) ) );
		$this->assertSame( 'shared', $state['plugin']['connection'] );
	}

	public function test_save_settings_invalid_values() {
		$this->assertError( SettingsController::saveSettings( $this->req( array( 'plugin' => 'mail-mint' ), array( 'connection' => 'wpfunnels' ) ) ), 'invalid_connection', 400 );
		$this->assertError( SettingsController::saveSettings( $this->req( array( 'plugin' => 'mail-mint' ), array( 'tool_scope' => 'bogus' ) ) ), 'invalid_tool_scope', 400 );
		$this->assertError( SettingsController::saveSettings( $this->req( array( 'plugin' => 'zzz' ), array( 'enabled' => true ) ) ), 'invalid_plugin', 400 );
		$this->assertFalse( Settings::exists() );
	}

	public function test_connect_valid_key_is_stored_active_and_enables_ai() {
		$state = $this->connectShared();
		$this->assertIsArray( $state );
		$this->assertSame( 'openai', $state['active_provider'] );
		$this->assertTrue( $state['providers']['openai']['connected'] );
		$this->assertSame( '••••1234', $state['providers']['openai']['masked_key'] );
		$this->assertStringNotContainsString( 'sk-open-abcd1234', json_encode( $state ) );
		$this->assertTrue( Settings::isEnabled() );

		Settings::flush();
		$this->assertSame( 'sk-open-abcd1234', Settings::profile( 'shared' )->getApiKey( 'openai' ) );
		$this->assertSame( 'Bearer sk-open-abcd1234', HttpFake::last()['headers']['Authorization'] );
	}

	public function test_connect_keeps_global_switch_off_choice_only_when_option_exists() {
		// Existing option with AI explicitly off: connect turns it on (current behaviour).
		Settings::setEnabled( false );
		$this->connectShared();
		$this->assertTrue( Settings::isEnabled() );
	}

	public function test_connect_rejected_key_stores_nothing() {
		HttpFake::queueJson( array( 'error' => array( 'message' => 'bad key' ) ), 401 );
		$result = SettingsController::connect(
			$this->req(
				array( 'id' => 'shared' ),
				array(
					'provider' => 'openai',
					'api_key'  => 'sk-bad-0000',
				)
			)
		);
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'ai_auth_error', $result->get_error_code() );
		$this->assertFalse( Settings::exists() );
		$this->assertSame( array(), $GLOBALS['getwpf_test_options'] );
	}

	public function test_connect_unknown_provider_and_missing_key() {
		$this->assertError(
			SettingsController::connect(
				$this->req(
					array( 'id' => 'shared' ),
					array(
						'provider' => 'nope',
						'api_key'  => 'k',
					)
				)
			),
			'invalid_provider',
			400
		);
		// Empty key, no constant: refused before any request to the provider.
		$result = SettingsController::connect(
			$this->req(
				array( 'id' => 'shared' ),
				array(
					'provider' => 'openai',
					'api_key'  => '',
				)
			)
		);
		$this->assertError( $result, 'missing_key', 400 );
		$this->assertSame( array(), HttpFake::$log );
		$this->assertFalse( Settings::exists() );
	}

	public function test_connect_unknown_profile_is_404() {
		$result = SettingsController::connect(
			$this->req(
				array( 'id' => 'ghost' ),
				array(
					'provider' => 'openai',
					'api_key'  => 'k',
				)
			)
		);
		$this->assertError( $result, 'invalid_profile', 404 );
		$this->assertSame( array(), HttpFake::$log );
		$this->assertFalse( Settings::exists() );
	}

	public function test_connect_to_plugin_profile_leaves_shared_untouched() {
		HttpFake::queueJson( array( 'id' => 'x' ) );
		SettingsController::connect(
			$this->req(
				array( 'id' => 'mail-mint' ),
				array(
					'provider' => 'openai',
					'api_key'  => 'sk-own-5555',
				)
			)
		);
		Settings::flush();
		$this->assertTrue( Settings::profile( 'mail-mint' )->isConnected( 'openai' ) );
		$this->assertFalse( Settings::profile( 'shared' )->isConnected( 'openai' ) );
	}

	public function test_disconnect() {
		$this->connectShared();
		$state = SettingsController::disconnect( $this->req( array( 'id' => 'shared' ), array( 'provider' => 'openai' ) ) );
		$this->assertSame( '', $state['active_provider'] );
		$this->assertFalse( $state['providers']['openai']['connected'] );
		Settings::flush();
		$this->assertFalse( Settings::profile( 'shared' )->isConnected( 'openai' ) );
		$this->assertError( SettingsController::disconnect( $this->req( array( 'id' => 'ghost' ), array( 'provider' => 'openai' ) ) ), 'invalid_profile', 404 );
	}

	public function test_update_profile_active_provider_not_connected() {
		$this->connectShared();
		$result = SettingsController::updateProfile( $this->req( array( 'id' => 'shared' ), array( 'active_provider' => 'gemini' ) ) );
		$this->assertError( $result, 'not_connected', 400 );
	}

	public function test_update_profile_active_and_model() {
		$this->connectShared();
		HttpFake::queueJson( array( 'candidates' => array() ) );
		SettingsController::connect(
			$this->req(
				array( 'id' => 'shared' ),
				array(
					'provider' => 'gemini',
					'api_key'  => 'g-key-7777',
				)
			)
		);

		$state = SettingsController::updateProfile(
			$this->req(
				array( 'id' => 'shared' ),
				array(
					'active_provider' => 'openai',
					'provider'        => 'openai',
					'model'           => 'gpt-4.1',
				)
			)
		);
		$this->assertSame( 'openai', $state['active_provider'] );
		$this->assertSame( 'gpt-4.1', $state['providers']['openai']['model'] );

		$this->assertError(
			SettingsController::updateProfile(
				$this->req(
					array( 'id' => 'shared' ),
					array(
						'provider' => 'anthropic',
						'model'    => 'x',
					)
				)
			),
			'invalid_model',
			400
		);
	}

	public function test_test_route_reconnect_needed_for_tampered_key() {
		$settings                       = Settings::all();
		$settings['profiles']['shared'] = array(
			'active_provider' => 'openai',
			'providers'       => array( 'openai' => array( 'key' => 'v2:AAAAbrokenAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA' ) ),
		);
		Settings::save( $settings );

		$result = SettingsController::test( $this->req( array( 'id' => 'shared' ), array( 'provider' => 'openai' ) ) );
		$this->assertError( $result, 'reconnect_needed', 409 );
		$this->assertSame( array(), HttpFake::$log, 'A key that cannot be decrypted is never sent.' );
	}

	public function test_test_route_ok_and_not_connected() {
		$this->connectShared();
		HttpFake::queueJson( array( 'id' => 'x' ) );
		$result = SettingsController::test( $this->req( array( 'id' => 'shared' ), array() ) );
		$this->assertSame(
			array(
				'ok'       => true,
				'provider' => 'openai',
			),
			$result
		);

		$this->assertError( SettingsController::test( $this->req( array( 'id' => 'shared' ), array( 'provider' => 'gemini' ) ) ), 'not_connected', 400 );
		$this->assertError( SettingsController::test( $this->req( array( 'id' => 'mail-mint' ), array() ) ), 'not_connected', 400 );
	}

	public function test_test_route_provider_error_passes_through() {
		$this->connectShared();
		HttpFake::queueJson( array( 'error' => 'denied' ), 401 );
		$result = SettingsController::test( $this->req( array( 'id' => 'shared' ), array() ) );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'ai_auth_error', $result->get_error_code() );
	}
}
