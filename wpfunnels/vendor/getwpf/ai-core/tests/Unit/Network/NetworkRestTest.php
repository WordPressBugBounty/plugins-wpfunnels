<?php
/**
 * Network REST routes and managed-profile guard.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Network;

use GetWPF\AICore\Rest\SettingsController;
use GetWPF\AICore\Settings\Profile;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\HttpFake;
use GetWPF\AICore\Tests\Unit\Rest\FakeRequest;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

class NetworkRestTest extends SettingsTestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->registerPlugins( array( 'mail-mint' => 'Mail Mint' ) );
	}

	private function req( array $params = array(), $json = null, string $route = '' ): FakeRequest {
		return new FakeRequest( $params, $json, $route );
	}

	private function assertError( $result, string $code, int $status ): void {
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $status, $result->get_error_data()['status'] );
	}

	private function multisiteWithNetwork( string $key = 'sk-net-key-7777' ): array {
		$GLOBALS['getwpf_test_multisite'] = true;
		$p                                = new Profile( 'network', array() );
		$p->connect( 'openai', $key );
		$data = array( 'profile' => $p->toArray() );
		update_site_option( Settings::NETWORK_OPTION, $data );
		return $data;
	}

	public function test_can_manage_network() {
		$GLOBALS['getwpf_test_caps'] = array( 'manage_network_options' );
		$this->assertFalse( SettingsController::canManageNetwork(), 'single site' );

		$GLOBALS['getwpf_test_multisite'] = true;
		$this->assertTrue( SettingsController::canManageNetwork() );

		$GLOBALS['getwpf_test_caps'] = array( 'manage_options' );
		$this->assertFalse( SettingsController::canManageNetwork(), 'site admin only' );
	}

	public function test_network_connect_valid_key_stores_encrypted_in_site_option() {
		$GLOBALS['getwpf_test_multisite'] = true;
		HttpFake::queueJson( array( 'id' => 'x' ) );
		$state = SettingsController::networkConnect(
			$this->req(
				array(),
				array(
					'provider' => 'openai',
					'api_key'  => 'sk-net-abcd1234',
				)
			)
		);

		$this->assertSame( 'openai', $state['active_provider'] );
		$this->assertStringNotContainsString( 'sk-net-abcd1234', (string) json_encode( $state ) );
		$stored = get_site_option( Settings::NETWORK_OPTION );
		$this->assertSame( 0, strpos( $stored['profile']['providers']['openai']['key'], 'v2:' ) );
		$this->assertStringNotContainsString( 'sk-net-abcd1234', (string) json_encode( $stored ) );
		$this->assertSame( 'sk-net-abcd1234', Settings::networkProfile()->getApiKey( 'openai' ) );
		$this->assertFalse( get_option( Settings::OPTION ), 'site option untouched' );
	}

	public function test_network_connect_invalid_key_stores_nothing() {
		$GLOBALS['getwpf_test_multisite'] = true;
		HttpFake::queueJson( array( 'error' => array( 'message' => 'bad key' ) ), 401 );
		$result = SettingsController::networkConnect(
			$this->req(
				array(),
				array(
					'provider' => 'openai',
					'api_key'  => 'sk-bad-0000',
				)
			)
		);
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( array(), $GLOBALS['getwpf_test_site_options'] );
	}

	public function test_network_connect_rejects_unknown_provider_and_missing_key() {
		$GLOBALS['getwpf_test_multisite'] = true;
		$this->assertError(
			SettingsController::networkConnect(
				$this->req(
					array(),
					array(
						'provider' => 'nope',
						'api_key'  => 'k',
					)
				)
			),
			'invalid_provider',
			400
		);
		$this->assertError( SettingsController::networkConnect( $this->req( array(), array( 'provider' => 'openai' ) ) ), 'missing_key', 400 );
		$this->assertSame( array(), $GLOBALS['getwpf_test_site_options'] );
	}

	public function test_network_state_and_disconnect() {
		$this->multisiteWithNetwork();
		$state = SettingsController::networkState();
		$this->assertSame( 'openai', $state['active_provider'] );
		$this->assertSame( '7777', substr( $state['providers']['openai']['masked_key'], -4 ) );

		$after = SettingsController::networkDisconnect( $this->req( array(), array( 'provider' => 'openai' ) ) );
		$this->assertSame( '', $after['active_provider'] );
		$this->assertSame( '', Settings::networkProfile()->getActiveProvider() );
		$this->assertArrayNotHasKey( 'openai', get_site_option( Settings::NETWORK_OPTION )['profile']['providers'] );
	}

	public function test_site_routes_on_managed_shared_return_403() {
		$data = $this->multisiteWithNetwork();
		$site = array( 'id' => 'shared' );
		$this->assertError(
			SettingsController::connect(
				$this->req(
					$site,
					array(
						'provider' => 'openai',
						'api_key'  => 'sk-x-1234',
					)
				)
			),
			'network_managed',
			403
		);
		$this->assertError( SettingsController::updateProfile( $this->req( $site, array( 'active_provider' => 'openai' ) ) ), 'network_managed', 403 );
		$this->assertError( SettingsController::disconnect( $this->req( $site, array( 'provider' => 'openai' ) ) ), 'network_managed', 403 );
		$this->assertCount( 0, HttpFake::$log, 'no provider call for a refused connect' );
		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertSame( $data, get_site_option( Settings::NETWORK_OPTION ) );
	}

	public function test_test_route_allowed_on_managed_shared() {
		$this->multisiteWithNetwork();
		HttpFake::queueJson( array( 'id' => 'x' ) );
		$result = SettingsController::test( $this->req( array( 'id' => 'shared' ), array(), '/getwpf/v1/ai/profiles/shared/test' ) );
		$this->assertSame(
			array(
				'ok'       => true,
				'provider' => 'openai',
			),
			$result
		);
		$this->assertSame( 'Bearer sk-net-key-7777', HttpFake::last()['headers']['Authorization'] ?? null );
	}

	public function test_own_profile_routes_work_on_multisite_with_network() {
		$this->multisiteWithNetwork();
		HttpFake::queueJson( array( 'id' => 'x' ) );
		$state = SettingsController::connect(
			$this->req(
				array( 'id' => 'mail-mint' ),
				array(
					'provider' => 'openai',
					'api_key'  => 'sk-own-5555',
				)
			)
		);
		$this->assertIsArray( $state );
		$this->assertFalse( $state['managed_by_network'] );
	}

	public function test_shared_routes_work_on_multisite_without_network_connection() {
		$GLOBALS['getwpf_test_multisite'] = true;
		HttpFake::queueJson( array( 'id' => 'x' ) );
		$state = SettingsController::connect(
			$this->req(
				array( 'id' => 'shared' ),
				array(
					'provider' => 'openai',
					'api_key'  => 'sk-site-6666',
				)
			)
		);
		$this->assertIsArray( $state );
		$this->assertSame( 'openai', Settings::profile( 'shared' )->getActiveProvider() );
	}

	public function test_get_settings_state_marks_shared_managed() {
		$this->multisiteWithNetwork();
		$state = SettingsController::getSettings( $this->req( array( 'plugin' => 'mail-mint' ) ) );
		$this->assertSame( 'shared', $state['plugin']['connection'] );
		$this->assertTrue( $state['profile']['managed_by_network'] );
	}
}
