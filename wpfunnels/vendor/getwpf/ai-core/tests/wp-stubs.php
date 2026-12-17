<?php
/**
 * Minimal WordPress stand-ins for the provider tests.
 *
 * @package GetWPF\AICore\Tests
 */

use GetWPF\AICore\Tests\HttpFake;

$GLOBALS['getwpf_test_options'] = array();

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Minimal WP_Error.
	 */
	class WP_Error {

		/**
		 * Code.
		 *
		 * @var string
		 */
		private $code;

		/**
		 * Message.
		 *
		 * @var string
		 */
		private $message;

		/**
		 * Data.
		 *
		 * @var mixed
		 */
		private $data;

		/**
		 * Constructor.
		 *
		 * @param string $code    Code.
		 * @param string $message Message.
		 * @param mixed  $data    Data.
		 */
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		/**
		 * Code.
		 *
		 * @return string
		 */
		public function get_error_code() {
			return $this->code;
		}

		/**
		 * Message.
		 *
		 * @return string
		 */
		public function get_error_message() {
			return $this->message;
		}

		/**
		 * Data.
		 *
		 * @return mixed
		 */
		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		return htmlspecialchars( $text, ENT_QUOTES );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $flags = 0, $depth = 512 ) {
		return json_encode( $data, $flags, $depth );
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'wp_remote_post' ) ) {
	function wp_remote_post( $url, $args = array() ) {
		return HttpFake::request( 'POST', $url, $args );
	}
}

if ( ! function_exists( 'wp_remote_get' ) ) {
	function wp_remote_get( $url, $args = array() ) {
		return HttpFake::request( 'GET', $url, $args );
	}
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $response ) {
		return $response['response']['code'] ?? '';
	}
}

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $response ) {
		return $response['body'] ?? '';
	}
}

if ( ! function_exists( 'wp_remote_retrieve_header' ) ) {
	function wp_remote_retrieve_header( $response, $header ) {
		return $response['headers'][ strtolower( $header ) ] ?? '';
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return array_key_exists( $name, $GLOBALS['getwpf_test_options'] ) ? $GLOBALS['getwpf_test_options'][ $name ] : $default;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( $name, $value, $autoload = null ) {
		$GLOBALS['getwpf_test_option_autoload'][ $name ] = $autoload;
		$GLOBALS['getwpf_test_options'][ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $name ) {
		unset( $GLOBALS['getwpf_test_options'][ $name ] );
		return true;
	}
}

if ( ! function_exists( 'absint' ) ) {
	function absint( $value ) {
		return abs( (int) $value );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $text ) {
		return trim( strip_tags( (string) $text ) );
	}
}

if ( ! function_exists( 'remove_action' ) ) {
	function remove_action( $hook, $callback, $priority = 10 ) {
		return true;
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $text ) {
		return trim( strip_tags( (string) $text ) );
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $text ) {
		return trim( strip_tags( (string) $text ) );
	}
}

if ( ! function_exists( 'register_rest_route' ) ) {
	function register_rest_route( $namespace, $route, $args = array() ) {
		$GLOBALS['getwpf_test_routes'][] = array( $namespace, $route, $args );
		return true;
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability ) {
		// Assistant access is granted unless a test sets getwpf_test_deny_ai_use.
		if ( 'getwpf_ai_use' === $capability && empty( $GLOBALS['getwpf_test_deny_ai_use'] ) ) {
			return true;
		}
		return in_array( $capability, $GLOBALS['getwpf_test_caps'] ?? array(), true );
	}
}

if ( ! function_exists( 'user_can' ) ) {
	/**
	 * Capabilities per user id come from $GLOBALS['getwpf_test_user_caps'][ id ].
	 *
	 * @param int    $user_id    User id.
	 * @param string $capability Capability.
	 * @return bool
	 */
	function user_can( $user_id, $capability ) {
		if ( 'getwpf_ai_use' === $capability && empty( $GLOBALS['getwpf_test_deny_ai_use'] ) ) {
			return true;
		}
		$caps = $GLOBALS['getwpf_test_user_caps'][ (int) $user_id ] ?? array();
		return in_array( $capability, $caps, true );
	}
}

// ---- Multisite, plugins and $wpdb stand-ins (network and uninstall tests). ----

$GLOBALS['getwpf_test_multisite']    = false;
$GLOBALS['getwpf_test_site_options'] = array();
$GLOBALS['getwpf_test_sites']        = array();
$GLOBALS['getwpf_test_blogs']        = array();
$GLOBALS['getwpf_test_blog_stack']   = array();
$GLOBALS['getwpf_test_blog_id']      = 1;
$GLOBALS['getwpf_test_plugins']      = array();

if ( ! defined( 'WP_PLUGIN_DIR' ) ) {
	define( 'WP_PLUGIN_DIR', sys_get_temp_dir() . '/getwpf-ai-core-plugins-' . getmypid() );
}

/**
 * Reset the multisite, plugin list and options fakes.
 *
 * @return void
 */
function getwpf_test_reset_wp() {
	$GLOBALS['getwpf_test_multisite']    = false;
	$GLOBALS['getwpf_test_site_options'] = array();
	$GLOBALS['getwpf_test_sites']        = array();
	$GLOBALS['getwpf_test_blogs']        = array();
	$GLOBALS['getwpf_test_blog_stack']   = array();
	$GLOBALS['getwpf_test_blog_id']      = 1;
	$GLOBALS['getwpf_test_plugins']      = array();
	$GLOBALS['getwpf_test_options']      = array();
}

if ( ! function_exists( 'is_multisite' ) ) {
	function is_multisite() {
		return ! empty( $GLOBALS['getwpf_test_multisite'] );
	}
}

if ( ! function_exists( 'get_site_option' ) ) {
	function get_site_option( $name, $default = false ) {
		return array_key_exists( $name, $GLOBALS['getwpf_test_site_options'] ) ? $GLOBALS['getwpf_test_site_options'][ $name ] : $default;
	}
}

if ( ! function_exists( 'update_site_option' ) ) {
	function update_site_option( $name, $value ) {
		$GLOBALS['getwpf_test_site_options'][ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_site_option' ) ) {
	function delete_site_option( $name ) {
		unset( $GLOBALS['getwpf_test_site_options'][ $name ] );
		return true;
	}
}

if ( ! function_exists( 'get_sites' ) ) {
	function get_sites( $args = array() ) {
		return $GLOBALS['getwpf_test_sites'];
	}
}

if ( ! function_exists( 'switch_to_blog' ) ) {
	function switch_to_blog( $id ) {
		$GLOBALS['getwpf_test_blog_stack'][] = array( $GLOBALS['getwpf_test_blog_id'], $GLOBALS['getwpf_test_options'] );
		$GLOBALS['getwpf_test_blog_id']      = $id;
		$GLOBALS['getwpf_test_options']      = $GLOBALS['getwpf_test_blogs'][ $id ] ?? array();
		return true;
	}
}

if ( ! function_exists( 'restore_current_blog' ) ) {
	function restore_current_blog() {
		$GLOBALS['getwpf_test_blogs'][ $GLOBALS['getwpf_test_blog_id'] ] = $GLOBALS['getwpf_test_options'];
		list( $id, $options ) = array_pop( $GLOBALS['getwpf_test_blog_stack'] );
		$GLOBALS['getwpf_test_blog_id'] = $id;
		$GLOBALS['getwpf_test_options'] = $options;
		return true;
	}
}

if ( ! function_exists( 'get_plugins' ) ) {
	function get_plugins() {
		return $GLOBALS['getwpf_test_plugins'];
	}
}

if ( ! class_exists( 'GetWPF_Test_WPDB' ) ) {
	/**
	 * Fake $wpdb: only the option-name LIKE query of the uninstall helper.
	 */
	class GetWPF_Test_WPDB {

		/**
		 * Options table name.
		 *
		 * @var string
		 */
		public $options = 'wp_options';

		/**
		 * Table prefix of the current site.
		 *
		 * @var string
		 */
		public $prefix = 'wp_';

		/**
		 * Queries passed to query(), in order.
		 *
		 * @var string[]
		 */
		public $queries = array();

		/**
		 * Record a query.
		 *
		 * @param string $query Query.
		 * @return bool
		 */
		public function query( $query ) {
			$this->queries[] = $query;
			return true;
		}

		/**
		 * Substitute %s placeholders.
		 *
		 * @param string $query Query.
		 * @param mixed  ...$args Values.
		 * @return string
		 */
		public function prepare( $query, ...$args ) {
			foreach ( $args as $arg ) {
				$query = preg_replace( '/%s/', "'" . addslashes( $arg ) . "'", $query, 1 );
			}
			return $query;
		}

		/**
		 * Escape LIKE wildcards.
		 *
		 * @param string $text Text.
		 * @return string
		 */
		public function esc_like( $text ) {
			return addcslashes( $text, '_%\\' );
		}

		/**
		 * Option names of the current blog matching the LIKE prefix.
		 *
		 * @param string $query Prepared query.
		 * @return array
		 */
		public function get_col( $query ) {
			if ( ! preg_match( "/LIKE '(.*)%'/", $query, $m ) ) {
				return array();
			}
			$prefix = stripslashes( str_replace( array( '\\\\_', '\\\\%' ), array( '_', '%' ), $m[1] ) );
			$prefix = str_replace( array( '\_', '\%' ), array( '_', '%' ), $prefix );
			$names  = array();
			foreach ( array_keys( $GLOBALS['getwpf_test_options'] ) as $name ) {
				if ( 0 === strpos( (string) $name, $prefix ) ) {
					$names[] = $name;
				}
			}
			return $names;
		}
	}
}

if ( ! isset( $GLOBALS['wpdb'] ) ) {
	$GLOBALS['wpdb'] = new GetWPF_Test_WPDB();
}

foreach ( array( 'MINUTE_IN_SECONDS' => 60, 'HOUR_IN_SECONDS' => 3600, 'DAY_IN_SECONDS' => 86400 ) as $getwpf_const => $getwpf_value ) {
	if ( ! defined( $getwpf_const ) ) {
		define( $getwpf_const, $getwpf_value );
	}
}

$GLOBALS['getwpf_test_transients'] = array();

if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $name ) {
		return array_key_exists( $name, $GLOBALS['getwpf_test_transients'] ) ? $GLOBALS['getwpf_test_transients'][ $name ] : false;
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $name, $value, $expiration = 0 ) {
		$GLOBALS['getwpf_test_transients'][ $name ] = $value;
		$GLOBALS['getwpf_test_transient_ttl'][ $name ] = $expiration;
		return true;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $name ) {
		$had = array_key_exists( $name, $GLOBALS['getwpf_test_transients'] );
		unset( $GLOBALS['getwpf_test_transients'][ $name ] );
		return $had;
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
	}
}

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES );
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		return (int) ( $GLOBALS['getwpf_test_user_id'] ?? 0 );
	}
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

if ( ! function_exists( 'get_user_by' ) ) {
	/**
	 * Fake user lookup by email: $GLOBALS['getwpf_test_users'][ email ] = id.
	 */
	function get_user_by( $field, $value ) {
		$users = $GLOBALS['getwpf_test_users'] ?? array();
		return 'email' === $field && isset( $users[ $value ] ) ? (object) array( 'ID' => $users[ $value ] ) : false;
	}
}

if ( ! function_exists( 'wp_get_abilities' ) ) {
	/**
	 * Fake abilities registry: $GLOBALS['getwpf_test_abilities'] = list of ability objects.
	 */
	function wp_get_abilities() {
		return $GLOBALS['getwpf_test_abilities'] ?? array();
	}
}

if ( ! function_exists( '__return_true' ) ) {
	/**
	 * Always true.
	 */
	function __return_true() {
		return true;
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * Lowercase a-z0-9_- only.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}

if ( ! function_exists( '__return_false' ) ) {
	/**
	 * Always false.
	 */
	function __return_false() {
		return false;
	}
}

if ( ! function_exists( 'current_time' ) ) {
	/**
	 * Site time.
	 *
	 * @param string $type Format or 'mysql'.
	 * @return string
	 */
	function current_time( $type ) {
		return gmdate( 'mysql' === $type ? 'Y-m-d H:i:s' : $type );
	}
}

// M5 approval queue.
if ( ! function_exists( 'wp_generate_uuid4' ) ) {
	function wp_generate_uuid4() {
		return sprintf( '%04x%04x-%04x-4%03x-a%03x-%04x%04x%04x', mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xfff ), mt_rand( 0, 0xfff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ) );
	}
}
if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
	}
}
if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $key, $value, $url ) {
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $key . '=' . $value;
	}
}

if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $number, $decimals = 0 ) {
		return number_format( (float) $number, (int) $decimals );
	}
}
