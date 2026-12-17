<?php
/**
 * Outdated-plugin detection.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Network;

use GetWPF\AICore\Rest\SettingsController;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

class OutdatedPluginsTest extends SettingsTestCase {

	private function known( array $known ): void {
		add_filter(
			'getwpf_ai/known_plugins',
			static function () use ( $known ) {
				return $known;
			}
		);
	}

	public function test_constant_defined_and_not_registered_is_listed() {
		define( 'GETWPF_TEST_OLD_VERSION', '1.0' );
		$this->known(
			array(
				'old-plugin' => array(
					'label'    => 'Old Plugin',
					'constant' => 'GETWPF_TEST_OLD_VERSION',
				),
			)
		);
		$this->assertSame( array( 'Old Plugin' ), SettingsController::outdatedPlugins() );
	}

	public function test_registered_plugin_is_not_listed() {
		define( 'GETWPF_TEST_NEW_VERSION', '2.0' );
		$this->known(
			array(
				'new-plugin' => array(
					'label'    => 'New Plugin',
					'constant' => 'GETWPF_TEST_NEW_VERSION',
				),
			)
		);
		$this->registerPlugins( array( 'new-plugin' => 'New Plugin' ) );
		$this->assertSame( array(), SettingsController::outdatedPlugins() );
	}

	public function test_undefined_constant_is_not_listed() {
		$this->known(
			array(
				'ghost' => array(
					'label'    => 'Ghost',
					'constant' => 'GETWPF_TEST_NEVER_DEFINED',
				),
			)
		);
		$this->assertSame( array(), SettingsController::outdatedPlugins() );
	}

	public function test_mixed_list_and_missing_constant_key() {
		define( 'GETWPF_TEST_MIX_A', '1' );
		define( 'GETWPF_TEST_MIX_B', '1' );
		$this->known(
			array(
				'a'  => array(
					'label'    => 'A',
					'constant' => 'GETWPF_TEST_MIX_A',
				),
				'b'  => array(
					'label'    => 'B',
					'constant' => 'GETWPF_TEST_MIX_B',
				),
				'nc' => array( 'label' => 'No constant' ),
			)
		);
		$this->registerPlugins( array( 'b' => 'B' ) );
		$this->assertSame( array( 'A' ), SettingsController::outdatedPlugins() );
	}

	public function test_non_array_filter_result_is_safe() {
		add_filter(
			'getwpf_ai/known_plugins',
			static function () {
				return 'junk';
			}
		);
		$this->assertSame( array(), SettingsController::outdatedPlugins() );
	}

	public function test_known_plugins_default_and_state_exposes_outdated() {
		$known = SettingsController::knownPlugins();
		$this->assertSame( 'MRM_VERSION', $known['mail-mint']['constant'] );
		$this->assertSame( 'WPFNL_VERSION', $known['wpfunnels']['constant'] );

		define( 'GETWPF_TEST_STATE_VERSION', '1' );
		$this->known(
			array(
				'st' => array(
					'label'    => 'St',
					'constant' => 'GETWPF_TEST_STATE_VERSION',
				),
			)
		);
		$this->registerPlugins( array( 'mail-mint' => 'Mail Mint' ) );
		$state = SettingsController::getSettings( new \GetWPF\AICore\Tests\Unit\Rest\FakeRequest( array( 'plugin' => 'mail-mint' ) ) );
		$this->assertSame( array( 'St' ), $state['outdated_plugins'] );
	}
}
