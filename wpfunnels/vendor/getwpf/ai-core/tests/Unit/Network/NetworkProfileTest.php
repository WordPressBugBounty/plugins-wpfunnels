<?php
/**
 * Network connection in Settings.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Network;

use GetWPF\AICore\Settings\Profile;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

class NetworkProfileTest extends SettingsTestCase {

	private function networkData( string $key = 'sk-network-secret9999' ): array {
		$p = new Profile( 'network', array() );
		$p->connect( 'openai', $key );
		return $p->toArray();
	}

	private function siteShared( string $key = 'sk-site-secret1111' ): void {
		$p = Settings::profile( 'shared' );
		$p->connect( 'anthropic', $key );
		Settings::saveProfile( $p );
		Settings::flush();
	}

	public function test_single_site_has_no_network_profile() {
		$this->assertNull( Settings::networkProfile() );
		$this->siteShared();
		$shared = Settings::profile( 'shared' );
		$this->assertFalse( $shared->isManaged() );
		$this->assertSame( 'anthropic', $shared->getActiveProvider() );
		$this->assertFalse( $shared->publicState()['managed_by_network'] );
	}

	public function test_single_site_ignores_stray_network_option() {
		$GLOBALS['getwpf_test_site_options'][ Settings::NETWORK_OPTION ] = array( 'profile' => $this->networkData() );
		$this->assertNull( Settings::networkProfile() );
		$this->assertFalse( Settings::profile( 'shared' )->isManaged() );
	}

	public function test_multisite_active_network_profile_manages_shared() {
		$this->siteShared();
		$GLOBALS['getwpf_test_multisite'] = true;
		update_site_option( Settings::NETWORK_OPTION, array( 'profile' => $this->networkData() ) );

		$shared = Settings::profile( 'shared' );
		$this->assertTrue( $shared->isManaged() );
		$this->assertSame( 'openai', $shared->getActiveProvider() );
		$state = $shared->publicState();
		$this->assertTrue( $state['managed_by_network'] );
		$this->assertStringNotContainsString( 'sk-network-secret9999', (string) json_encode( $state ) );
		$this->assertSame( '9999', substr( $state['providers']['openai']['masked_key'], -4 ) );
	}

	public function test_save_profile_on_managed_is_noop() {
		$this->siteShared();
		$GLOBALS['getwpf_test_multisite'] = true;
		$network                          = array( 'profile' => $this->networkData() );
		update_site_option( Settings::NETWORK_OPTION, $network );
		$site_before = get_option( Settings::OPTION );

		$shared = Settings::profile( 'shared' );
		$shared->disconnect( 'openai' );
		$shared->connect( 'gemini', 'g-key-0000' );
		Settings::saveProfile( $shared );
		Settings::flush();

		$this->assertSame( $site_before, get_option( Settings::OPTION ) );
		$this->assertSame( $network, get_site_option( Settings::NETWORK_OPTION ) );
	}

	public function test_own_profile_is_unaffected_by_network() {
		$GLOBALS['getwpf_test_multisite'] = true;
		update_site_option( Settings::NETWORK_OPTION, array( 'profile' => $this->networkData() ) );
		$own = Settings::profile( 'mail-mint' );
		$this->assertFalse( $own->isManaged() );
		$this->assertSame( '', $own->getActiveProvider() );
		$own->connect( 'gemini', 'g-own-key-4321' );
		Settings::saveProfile( $own );
		Settings::flush();
		$this->assertSame( 'gemini', Settings::profile( 'mail-mint' )->getActiveProvider() );
		$this->assertFalse( Settings::profile( 'mail-mint' )->isManaged() );
	}

	public function test_multisite_with_empty_network_uses_site_shared() {
		$GLOBALS['getwpf_test_multisite'] = true;
		$this->assertInstanceOf( Profile::class, Settings::networkProfile() );
		$this->assertSame( '', Settings::networkProfile()->getActiveProvider() );
		$this->siteShared();
		$shared = Settings::profile( 'shared' );
		$this->assertFalse( $shared->isManaged() );
		$this->assertSame( 'anthropic', $shared->getActiveProvider() );
	}

	public function test_malformed_network_option_is_safe() {
		$GLOBALS['getwpf_test_multisite'] = true;
		foreach ( array( 'junk', array( 'profile' => 'x' ), 5 ) as $bad ) {
			update_site_option( Settings::NETWORK_OPTION, $bad );
			$this->assertSame( '', Settings::networkProfile()->getActiveProvider() );
		}
	}

	public function test_save_network_profile_round_trip() {
		$GLOBALS['getwpf_test_multisite'] = true;
		$p                                = Settings::networkProfile();
		$p->connect( 'openai', 'sk-rt-abcd' );
		Settings::saveNetworkProfile( $p );
		$this->assertSame( 'openai', Settings::networkProfile()->getActiveProvider() );
		$this->assertSame( 'sk-rt-abcd', Settings::networkProfile()->getApiKey( 'openai' ) );
	}
}
