<?php
/**
 * Tests for assistant access (getwpf_ai_use).
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Security;

use GetWPF\AICore\Policy\Gate;
use GetWPF\AICore\Rest\SettingsController;
use GetWPF\AICore\Security\Access;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Rest\FakeRequest;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

/**
 * Access tests.
 */
class AccessTest extends SettingsTestCase {

	/**
	 * Clean deny flag.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		unset( $GLOBALS['getwpf_test_deny_ai_use'] );
	}

	/**
	 * Remove the deny flag.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['getwpf_test_deny_ai_use'] );
		parent::tearDown();
	}

	/**
	 * Fake WP_User.
	 *
	 * @param string[] $roles Roles.
	 * @return object
	 */
	private function user( array $roles ) {
		return (object) array( 'roles' => $roles );
	}

	/**
	 * Run the filter for the assistant capability.
	 *
	 * @param array    $caps  Caps the user holds.
	 * @param string[] $roles User roles.
	 * @param string   $cap   Capability being checked.
	 * @return array
	 */
	private function grant( array $caps, array $roles, string $cap = 'getwpf_ai_use' ): array {
		return Access::grant( $caps, array( $cap ), array(), $this->user( $roles ) );
	}

	public function test_register_hooks_user_has_cap() {
		Access::register();
		$this->assertArrayHasKey( 'user_has_cap', $GLOBALS['getwpf_test_hooks'] );
	}

	public function test_admin_with_manage_options_is_granted() {
		$out = $this->grant( array( 'manage_options' => true ), array( 'shop_manager' ) );
		$this->assertTrue( $out['getwpf_ai_use'] );
	}

	public function test_manage_options_false_is_not_enough() {
		$out = $this->grant( array( 'manage_options' => false ), array( 'editor' ) );
		$this->assertArrayNotHasKey( 'getwpf_ai_use', $out );
	}

	public function test_allowed_role_is_granted() {
		Access::setRoles( array( 'editor' ) );
		$out = $this->grant( array( 'edit_posts' => true ), array( 'editor' ) );
		$this->assertTrue( $out['getwpf_ai_use'] );
	}

	public function test_other_role_is_not_granted() {
		Access::setRoles( array( 'editor' ) );
		$out = $this->grant( array( 'edit_posts' => true ), array( 'author' ) );
		$this->assertArrayNotHasKey( 'getwpf_ai_use', $out );
	}

	public function test_user_without_roles_or_user_object_is_not_granted() {
		$this->assertArrayNotHasKey( 'getwpf_ai_use', Access::grant( array(), array( 'getwpf_ai_use' ), array(), null ) );
		$this->assertArrayNotHasKey( 'getwpf_ai_use', $this->grant( array(), array() ) );
	}

	public function test_explicit_false_is_kept_even_for_admin_and_allowed_role() {
		Access::setRoles( array( 'editor' ) );
		$out = $this->grant(
			array(
				'manage_options' => true,
				'getwpf_ai_use'  => false,
			),
			array( 'administrator' )
		);
		$this->assertFalse( $out['getwpf_ai_use'] );
		$out = $this->grant( array( 'getwpf_ai_use' => false ), array( 'editor' ) );
		$this->assertFalse( $out['getwpf_ai_use'] );
	}

	public function test_explicit_true_is_kept_for_other_role() {
		$out = $this->grant( array( 'getwpf_ai_use' => true ), array( 'subscriber' ) );
		$this->assertTrue( $out['getwpf_ai_use'] );
	}

	public function test_unrelated_cap_is_untouched() {
		$caps = array( 'manage_options' => true );
		$this->assertSame( $caps, $this->grant( $caps, array( 'administrator' ), 'edit_posts' ) );
	}

	public function test_non_array_caps_pass_through() {
		$this->assertSame( '', Access::grant( '', array( 'getwpf_ai_use' ), array(), $this->user( array() ) ) );
	}

	public function test_roles_default_is_administrator() {
		$this->assertSame( array( 'administrator' ), Access::roles() );
	}

	public function test_roles_always_include_administrator_and_drop_non_strings() {
		Settings::save( array( 'access' => array( 'roles' => array( 'editor', 5, null, array( 'x' ), 'editor' ) ) ) );
		Settings::flush();
		$this->assertSame( array( 'administrator', 'editor' ), Access::roles() );
		Settings::save( array( 'access' => array( 'roles' => array( 'editor' ) ) ) );
		Settings::flush();
		$this->assertContains( 'administrator', Access::roles() );
	}

	public function test_roles_falls_back_when_stored_value_is_not_an_array() {
		Settings::save( array( 'access' => array( 'roles' => 'editor' ) ) );
		Settings::flush();
		$this->assertSame( array( 'administrator' ), Access::roles() );
	}

	/**
	 * Without wp_roles() the known list is empty, so every string role is kept
	 * (non-strings are still dropped). Documented behaviour of the unit harness.
	 */
	public function test_set_roles_without_wp_roles_keeps_all_string_roles() {
		$this->assertSame( array(), Access::availableRoles() );
		$saved = Access::setRoles( array( 'editor', 'bogus', 7 ) );
		$this->assertSame( array( 'administrator', 'editor', 'bogus' ), $saved );
	}

	/**
	 * With wp_roles() available unknown roles are dropped.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_set_roles_drops_unknown_roles_when_wp_roles_exists() {
		eval( 'function wp_roles() { return new class { public function get_names() { return array( "administrator" => "Administrator", "editor" => "Editor" ); } }; }' ); // phpcs:ignore Squiz.PHP.Eval
		$this->assertSame(
			array(
				'administrator' => 'Administrator',
				'editor'        => 'Editor',
			),
			Access::availableRoles()
		);
		$saved = Access::setRoles( array( 'editor', 'bogus' ) );
		$this->assertSame( array( 'administrator', 'editor' ), $saved );
		// Cannot drop administrator.
		$this->assertSame( array( 'administrator' ), Access::setRoles( array() ) );
	}

	public function test_can_use_follows_capability_check() {
		$this->assertTrue( Access::canUse() );
		$this->assertTrue( Access::canUse( 5 ) );
		$GLOBALS['getwpf_test_deny_ai_use'] = true;
		$GLOBALS['getwpf_test_caps']        = array();
		$this->assertFalse( Access::canUse() );
		$this->assertFalse( Access::canUse( 5 ) );
	}

	public function test_denied_error_is_403() {
		$err = Access::denied();
		$this->assertSame( 'ai_access_denied', $err->get_error_code() );
		$this->assertSame( 403, $err->get_error_data()['status'] );
	}

	public function test_gate_refuses_without_access() {
		$GLOBALS['getwpf_test_deny_ai_use'] = true;
		$called                             = false;
		$cb                                 = Gate::permission(
			'mail-mint/list-contacts',
			static function () use ( &$called ) {
				$called = true;
				return true;
			},
			'read'
		);
		$res                                = $cb();
		$this->assertInstanceOf( \WP_Error::class, $res );
		$this->assertSame( 'ai_access_denied', $res->get_error_code() );
		$this->assertFalse( $called, 'original permission callback must not run when access is denied' );
	}

	public function test_gate_kill_switch_takes_precedence_over_access() {
		$GLOBALS['getwpf_test_deny_ai_use'] = true;
		Settings::setKilled( true );
		$res = Gate::permission( 'mail-mint/list-contacts', true, 'read' )();
		$this->assertInstanceOf( \WP_Error::class, $res );
		$this->assertSame( 'ai_disabled', $res->get_error_code() );
	}

	public function test_gate_allows_with_access() {
		$this->assertTrue( Gate::permission( 'mail-mint/list-contacts', true, 'read' )() );
	}

	/**
	 * REST: access_roles valid, invalid, and state keys.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_access_roles_and_state() {
		if ( ! function_exists( 'sanitize_key' ) ) {
			eval( 'function sanitize_key( $k ) { return preg_replace( "/[^a-z0-9_\\-]/", "", strtolower( (string) $k ) ); }' ); // phpcs:ignore Squiz.PHP.Eval
		}
		$this->registerPlugins( array( 'mail-mint' => 'Mail Mint' ) );
		$state = SettingsController::saveSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ), array() ) );
		$this->assertArrayHasKey( 'access', $state );
		$this->assertSame( array( 'administrator' ), $state['access']['roles'] );
		$this->assertArrayHasKey( 'available', $state['access'] );

		$state = SettingsController::saveSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ), array( 'access_roles' => array( 'Editor', 12, 'shop_manager' ) ) ) );
		$this->assertSame( array( 'administrator', 'editor', 'shop_manager' ), $state['access']['roles'] );

		$err = SettingsController::saveSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ), array( 'access_roles' => 'editor' ) ) );
		$this->assertInstanceOf( \WP_Error::class, $err );
		$this->assertSame( 'invalid_access_roles', $err->get_error_code() );
		$this->assertSame( 400, $err->get_error_data()['status'] );
		// Roles unchanged by the rejected request.
		$this->assertSame( array( 'administrator', 'editor', 'shop_manager' ), Access::roles() );

		// Empty list resets to administrator only.
		$state = SettingsController::saveSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ), array( 'access_roles' => array() ) ) );
		$this->assertSame( array( 'administrator' ), $state['access']['roles'] );
	}
}
