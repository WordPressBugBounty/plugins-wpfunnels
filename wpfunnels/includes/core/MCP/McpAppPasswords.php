<?php
/**
 * Application passwords for MCP clients, limited to the WPFunnels MCP endpoint.
 *
 * Settings > MCP creates an application password for an external MCP client.
 * A WordPress application password is accepted by every REST endpoint (and
 * XML-RPC) with all of its user's capabilities, so a password meant for the
 * MCP endpoint would also have worked as an administrator credential for the
 * rest of the site's APIs. This class keeps WPFunnels MCP passwords to the
 * endpoint they were created for:
 *
 * - at authentication, a WPFunnels MCP password is refused for any request
 *   that does not target the WPFunnels MCP endpoint;
 * - at REST dispatch, a request it authenticated is refused for every route
 *   but the MCP route (the same second check OAuth Bearer tokens get).
 *
 * A WPFunnels MCP password carries self::APP_ID, which WordPress only lets a
 * password get when it is created. Passwords created before this class existed
 * are recognised by their name prefix.
 *
 * @package WPFunnels\MCP
 * @since   3.13.13
 */

namespace WPFunnels\MCP;

use WPFunnels\MCP\OAuth\OAuthServer;

defined( 'ABSPATH' ) || exit;

/**
 * Class McpAppPasswords
 *
 * @since 3.13.13
 */
class McpAppPasswords {

	/**
	 * Application ID stored on every WPFunnels MCP application password.
	 *
	 * @var string
	 */
	const APP_ID = '1a8d656c-e840-4380-85c7-cecb649ff746';

	/**
	 * Name prefix of WPFunnels MCP application passwords, for listing and revoking
	 * them, and for recognising ones created before they carried self::APP_ID.
	 *
	 * @var string
	 */
	const NAME_PREFIX = 'WPFunnels · ';

	/**
	 * Whether the hooks are registered.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * User a WPFunnels MCP password authenticated in this request, or 0.
	 *
	 * @var int
	 */
	private static $scoped_user = 0;

	/**
	 * Whether the outer REST dispatch was already checked.
	 *
	 * @var bool
	 */
	private static $dispatch_checked = false;

	/**
	 * Register hooks. Called at plugin load: application passwords are checked on
	 * `determine_current_user`, which can run before `init`.
	 *
	 * The hooks stay registered when MCP is turned off: passwords created earlier
	 * still exist and must stay limited.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_action( 'wp_authenticate_application_password_errors', array( __CLASS__, 'restrict_to_mcp_endpoint' ), 10, 3 );
		add_action( 'application_password_did_authenticate', array( __CLASS__, 'remember_scoped_user' ), 10, 2 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'restrict_dispatch_to_mcp' ), 0, 3 );
	}

	/**
	 * Create a WPFunnels MCP application password for a user.
	 *
	 * @param int    $user_id User ID.
	 * @param string $label   Name shown in the list (the prefix is added).
	 * @return array|\WP_Error `[ $password, $item ]` as WP_Application_Passwords returns it.
	 */
	public static function create( $user_id, $label ) {
		return \WP_Application_Passwords::create_new_application_password(
			$user_id,
			array(
				'name'   => self::NAME_PREFIX . $label,
				'app_id' => self::APP_ID,
			)
		);
	}

	/**
	 * Whether an application password is a WPFunnels MCP one.
	 *
	 * @param array $item Application password item.
	 * @return bool
	 */
	public static function is_mcp_password( $item ) {
		if ( ! is_array( $item ) ) {
			return false;
		}
		if ( ! empty( $item['app_id'] ) && self::APP_ID === $item['app_id'] ) {
			return true;
		}

		return ! empty( $item['name'] ) && 0 === strpos( (string) $item['name'], self::NAME_PREFIX );
	}

	/**
	 * `wp_authenticate_application_password_errors`: refuse a WPFunnels MCP password
	 * outside the WPFunnels MCP endpoint (other REST routes, XML-RPC).
	 *
	 * @param \WP_Error $error Errors; adding one refuses the password.
	 * @param \WP_User  $user  User the password belongs to.
	 * @param array     $item  Application password item.
	 * @return void
	 */
	public static function restrict_to_mcp_endpoint( $error, $user, $item ) {
		if ( ! ( $error instanceof \WP_Error ) || ! self::is_mcp_password( $item ) ) {
			return;
		}

		if ( ! OAuthServer::is_mcp_request( false ) ) {
			$error->add(
				'wpfnl_mcp_app_password_scope',
				__( 'This application password only works with the WPFunnels MCP endpoint.', 'wpfnl' )
			);
		}
	}

	/**
	 * `application_password_did_authenticate`: note that a WPFunnels MCP password
	 * logged this request in, for the dispatch check.
	 *
	 * @param \WP_User $user User.
	 * @param array    $item Application password item.
	 * @return void
	 */
	public static function remember_scoped_user( $user, $item ) {
		if ( $user instanceof \WP_User && self::is_mcp_password( $item ) ) {
			self::$scoped_user = (int) $user->ID;
		}
	}

	/**
	 * `rest_pre_dispatch`: second line of defence. A request a WPFunnels MCP password
	 * authenticated is refused for every route but the WPFunnels MCP route.
	 *
	 * @param mixed            $result  Pre-dispatch result.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function restrict_dispatch_to_mcp( $result, $server, $request ) {
		// Only the outer HTTP request is checked; later rest_do_request() calls made by
		// an MCP tool while it runs are internal.
		if ( ! self::$scoped_user || self::$dispatch_checked || ! ( $request instanceof \WP_REST_Request ) ) {
			return $result;
		}
		self::$dispatch_checked = true;

		if ( OAuthServer::is_mcp_route( $request->get_route(), false ) && get_current_user_id() === self::$scoped_user ) {
			return $result;
		}

		return new \WP_Error(
			'wpfnl_mcp_app_password_scope',
			__( 'This application password only works with the WPFunnels MCP endpoint.', 'wpfnl' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Reset the per-request state. For tests.
	 *
	 * @return void
	 */
	public static function reset() {
		self::$scoped_user      = 0;
		self::$dispatch_checked = false;
	}
}
