<?php
/**
 * Tests for the webhook domain allowlist.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Security;

use GetWPF\AICore\Rest\SettingsController;
use GetWPF\AICore\Security\UrlAllowlist;
use GetWPF\AICore\Privacy\Privacy;
use GetWPF\AICore\Tests\Unit\Rest\FakeRequest;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

/**
 * Allowlist tests.
 */
class UrlAllowlistTest extends SettingsTestCase {

	/**
	 * Register plugins for the REST tests.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->registerPlugins( array( 'mail-mint' => 'Mail Mint' ) );
		add_filter(
			'getwpf_ai/url_checked_tools',
			static function ( $t ) {
				return $t + array( 'x/hook' => array( 'url', 'other' ) );
			}
		);
	}

	/**
	 * Normalisation of entries.
	 */
	public function test_set_domains_normalises(): void {
		$saved = UrlAllowlist::setDomains(
			array(
				'https://Hooks.Example.com/path?x=1',
				' Zapier.COM ',
				'api.test.io:8443/x',
				'.lead.example.org.',
				'zapier.com',
				'localhost',
				'not a domain',
				'',
				42,
				'ftp://files.example.net/a',
				'https://',
			)
		);
		$this->assertSame( array( 'hooks.example.com', 'zapier.com', 'api.test.io', 'lead.example.org', 'files.example.net' ), $saved );
		$this->assertSame( $saved, UrlAllowlist::domains() );
	}

	/**
	 * Empty list refuses everything.
	 */
	public function test_empty_list_refuses_all(): void {
		$this->assertSame( array(), UrlAllowlist::domains() );
		$this->assertFalse( UrlAllowlist::allows( 'https://example.com/x' ) );
		$this->assertFalse( UrlAllowlist::allows( 'http://localhost/x' ) );
	}

	/**
	 * Matching rules.
	 */
	public function test_allows(): void {
		UrlAllowlist::setDomains( array( 'example.com' ) );
		$this->assertTrue( UrlAllowlist::allows( 'https://example.com/hook' ) );
		$this->assertTrue( UrlAllowlist::allows( 'http://EXAMPLE.com' ) );
		$this->assertTrue( UrlAllowlist::allows( 'https://hooks.example.com/a?b=c' ) );
		$this->assertTrue( UrlAllowlist::allows( 'https://a.b.example.com:8443/' ) );
		$this->assertTrue( UrlAllowlist::allows( 'https://example.com./x' ) );

		$this->assertFalse( UrlAllowlist::allows( 'https://evilexample.com/' ), 'suffix trick' );
		$this->assertFalse( UrlAllowlist::allows( 'https://example.com.evil.net/' ) );
		$this->assertFalse( UrlAllowlist::allows( 'https://evil.net/?u=example.com' ) );
		$this->assertFalse( UrlAllowlist::allows( 'https://evil.net/example.com' ) );
		$this->assertFalse( UrlAllowlist::allows( 'ftp://example.com/x' ) );
		$this->assertFalse( UrlAllowlist::allows( 'javascript://example.com/x' ) );
		$this->assertFalse( UrlAllowlist::allows( '//example.com/x' ) );
		$this->assertFalse( UrlAllowlist::allows( 'example.com/x' ) );
		$this->assertFalse( UrlAllowlist::allows( 'https:///x' ) );
		$this->assertFalse( UrlAllowlist::allows( '' ) );
	}

	/**
	 * Userinfo trick: host is what follows the at-sign.
	 */
	public function test_userinfo_trick(): void {
		UrlAllowlist::setDomains( array( 'example.com' ) );
		$this->assertFalse( UrlAllowlist::allows( 'https://example.com@evil.net/' ) );
		$this->assertTrue( UrlAllowlist::allows( 'https://user:pw@example.com/' ) );
	}

	/**
	 * Validation passes through unlisted tools and prior errors.
	 */
	public function test_validate_pass_through(): void {
		$err = new \WP_Error( 'prior', 'x' );
		$this->assertSame( $err, UrlAllowlist::validate( $err, array( 'url' => 'https://evil.net' ), 'x/hook' ) );
		$this->assertTrue( UrlAllowlist::validate( true, array( 'url' => 'https://evil.net' ), 'x/other' ) );
		$this->assertTrue( UrlAllowlist::validate( true, 'str', 'x/hook' ) );
		$this->assertTrue( UrlAllowlist::validate( true, array(), 'x/hook' ) );
		$this->assertTrue( UrlAllowlist::validate( true, array( 'url' => '' ), 'x/hook' ) );
		$this->assertTrue( UrlAllowlist::validate( true, array( 'url' => 5 ), 'x/hook' ) );
	}

	/**
	 * Listed tool: bad url refused with 403, good url passes, any listed arg checked.
	 */
	public function test_validate_listed_tool(): void {
		UrlAllowlist::setDomains( array( 'example.com' ) );
		$bad = UrlAllowlist::validate( true, array( 'url' => 'https://evil.net/h' ), 'x/hook' );
		$this->assertInstanceOf( \WP_Error::class, $bad );
		$this->assertSame( 'url_not_allowed', $bad->get_error_code() );
		$this->assertSame( 403, $bad->get_error_data()['status'] );
		$this->assertStringContainsString( 'evil.net', $bad->get_error_message() );

		$this->assertTrue( UrlAllowlist::validate( true, array( 'url' => 'https://hooks.example.com/h' ), 'x/hook' ) );
		$second = UrlAllowlist::validate(
			true,
			array(
				'url'   => 'https://example.com',
				'other' => 'https://evil.net',
			),
			'x/hook'
		);
		$this->assertSame( 'url_not_allowed', $second->get_error_code() );
	}

	/**
	 * Listed tool with an empty allowlist refuses.
	 */
	public function test_validate_empty_list_refuses(): void {
		$r = UrlAllowlist::validate( true, array( 'url' => 'https://example.com' ), 'x/hook' );
		$this->assertSame( 'url_not_allowed', $r->get_error_code() );
	}

	/**
	 * Register hooks validation at priority 20.
	 */
	public function test_register_hooks_validate(): void {
		UrlAllowlist::register();
		$this->assertArrayHasKey( 20, $GLOBALS['getwpf_test_hooks']['wp_ability_validate_input'] );
	}

	/**
	 * REST: save and read webhook_domains.
	 */
	public function test_rest_webhook_domains(): void {
		$state = SettingsController::saveSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ), array( 'webhook_domains' => array( 'https://Hooks.Example.com/x', 'bad entry' ) ) ) );
		$this->assertSame( array( 'hooks.example.com' ), $state['webhook_domains'] );
		$this->assertSame( array( 'hooks.example.com' ), UrlAllowlist::domains() );

		$state = SettingsController::saveSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ), array( 'webhook_domains' => array() ) ) );
		$this->assertSame( array(), $state['webhook_domains'] );
	}

	/**
	 * REST: wrong types are 400 and keep the saved value.
	 */
	public function test_rest_webhook_domains_invalid_type(): void {
		UrlAllowlist::setDomains( array( 'keep.example.com' ) );
		foreach ( array( 'example.com', 5, true ) as $bad ) {
			$r = SettingsController::saveSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ), array( 'webhook_domains' => $bad ) ) );
			$this->assertInstanceOf( \WP_Error::class, $r );
			$this->assertSame( 'invalid_webhook_domains', $r->get_error_code() );
			$this->assertSame( 400, $r->get_error_data()['status'] );
		}
		$this->assertSame( array( 'keep.example.com' ), UrlAllowlist::domains() );
	}

	/**
	 * REST: a bad later field saves nothing of the earlier valid ones.
	 */
	public function test_rest_validates_before_saving(): void {
		Privacy::setLevel( 'mask' );
		Privacy::setRetentionDays( 90 );
		$r = SettingsController::saveSettings(
			new FakeRequest(
				array( 'plugin' => 'mail-mint' ),
				array(
					'privacy_level'   => 'full',
					'retention_days'  => 7,
					'webhook_domains' => array( 'a.example.com' ),
				)
			)
		);
		$this->assertSame( 'invalid_retention_days', $r->get_error_code() );
		$this->assertSame( 400, $r->get_error_data()['status'] );
		$this->assertSame( 'mask', Privacy::level() );
		$this->assertSame( 90, Privacy::retentionDays() );
		$this->assertSame( array(), UrlAllowlist::domains() );

		$r = SettingsController::saveSettings(
			new FakeRequest(
				array( 'plugin' => 'mail-mint' ),
				array(
					'webhook_domains' => array( 'a.example.com' ),
					'limits'          => 'nope',
				)
			)
		);
		$this->assertSame( 'invalid_limits', $r->get_error_code() );
		$this->assertSame( array(), UrlAllowlist::domains() );

		$r = SettingsController::saveSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ), array( 'privacy_level' => 'bogus' ) ) );
		$this->assertSame( 'invalid_privacy_level', $r->get_error_code() );
		$this->assertSame( 'mask', Privacy::level() );
	}
}
