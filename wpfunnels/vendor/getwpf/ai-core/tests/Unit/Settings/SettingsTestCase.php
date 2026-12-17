<?php
/**
 * Base case for settings tests: clean option store, hooks and cache.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Settings;

use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\HttpFake;
use PHPUnit\Framework\TestCase;

/**
 * Shared reset.
 */
abstract class SettingsTestCase extends TestCase {

	/**
	 * Reset option store, request cache, hooks and fake HTTP.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		HttpFake::reset();
		getwpf_test_reset_wp();
		$GLOBALS['getwpf_test_option_autoload'] = array();
		$GLOBALS['getwpf_test_hooks']           = array();
		$GLOBALS['getwpf_test_routes']          = array();
		$GLOBALS['getwpf_test_caps']            = array();
		Settings::flush();
	}

	/**
	 * Clear the cache so later tests start clean.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Settings::flush();
	}

	/**
	 * Register consumer plugins through the filter.
	 *
	 * @param array $plugins Slug => label.
	 * @return void
	 */
	protected function registerPlugins( array $plugins ): void {
		add_filter(
			'getwpf_ai/plugins',
			static function ( $list ) use ( $plugins ) {
				return array_merge( $list, $plugins );
			}
		);
	}
}
