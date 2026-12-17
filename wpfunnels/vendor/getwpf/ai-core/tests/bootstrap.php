<?php
/**
 * PHPUnit bootstrap: minimal WordPress hook stubs, no WordPress needed.
 *
 * @package GetWPF\AICore\Tests
 */

define( 'ABSPATH', __DIR__ . '/' );

// Salts for Crypto, as wp-config.php would define them.
if ( ! defined( 'AUTH_KEY' ) ) {
	define( 'AUTH_KEY', 'test-auth-key-0123456789' );
}
if ( ! defined( 'SECURE_AUTH_KEY' ) ) {
	define( 'SECURE_AUTH_KEY', 'test-secure-auth-key-9876543210' );
}

require dirname( __DIR__ ) . '/vendor/autoload.php';
require __DIR__ . '/wp-stubs.php';

// In production the Loader autoloads src/ on boot; unit tests of the provider
// classes load them directly, without booting a copy.
spl_autoload_register(
	static function ( $class ) {
		foreach ( array( 'Providers', 'Settings', 'Rest', 'Security', 'Policy', 'Audit', 'Usage', 'Privacy', 'Agent', 'Toolsets', 'People', 'Commerce', 'Abilities', 'Integrations', 'Mcp', 'Admin' ) as $namespace ) {
			$prefix = 'GetWPF\\AICore\\' . $namespace . '\\';
			if ( 0 === strpos( $class, $prefix ) ) {
				$file = dirname( __DIR__ ) . '/src/' . $namespace . '/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
				if ( is_readable( $file ) ) {
					require_once $file;
				}
			}
		}
	}
);

$GLOBALS['getwpf_test_hooks']   = array();
$GLOBALS['getwpf_test_actions'] = array();

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
		$GLOBALS['getwpf_test_hooks'][ $hook ][ $priority ][] = array( $callback, $args );
		return true;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
		return add_action( $hook, $callback, $priority, $args );
	}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( $hook, ...$args ) {
		$GLOBALS['getwpf_test_actions'][] = array( $hook, $args );
		if ( empty( $GLOBALS['getwpf_test_hooks'][ $hook ] ) ) {
			return;
		}
		ksort( $GLOBALS['getwpf_test_hooks'][ $hook ] );
		foreach ( $GLOBALS['getwpf_test_hooks'][ $hook ] as $callbacks ) {
			foreach ( $callbacks as $cb ) {
				call_user_func_array( $cb[0], array_slice( $args, 0, $cb[1] ) );
			}
		}
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) {
		if ( empty( $GLOBALS['getwpf_test_hooks'][ $hook ] ) ) {
			return $value;
		}
		ksort( $GLOBALS['getwpf_test_hooks'][ $hook ] );
		foreach ( $GLOBALS['getwpf_test_hooks'][ $hook ] as $callbacks ) {
			foreach ( $callbacks as $cb ) {
				$value = call_user_func_array( $cb[0], array_slice( array_merge( array( $value ), $args ), 0, $cb[1] ) );
			}
		}
		return $value;
	}
}
