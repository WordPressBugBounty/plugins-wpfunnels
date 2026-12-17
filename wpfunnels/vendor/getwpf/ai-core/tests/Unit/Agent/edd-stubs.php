<?php
/**
 * Minimal EDD 3 function fakes for EddTest.
 *
 * @package GetWPF\AICore\Tests
 */

if ( ! function_exists( 'edd_get_orders' ) ) {
	/**
	 * Orders matching args from $GLOBALS['getwpf_test_edd_orders'].
	 *
	 * @param array $args Args.
	 * @return array
	 */
	function edd_get_orders( $args = array() ) {
		$GLOBALS['getwpf_test_edd_args'][] = $args;
		$rows                              = array_values(
			array_filter(
				$GLOBALS['getwpf_test_edd_orders'] ?? array(),
				static function ( $o ) use ( $args ) {
					if ( isset( $args['type'] ) && $o->type !== $args['type'] ) {
						return false;
					}
					if ( isset( $args['email'] ) && $o->email !== $args['email'] ) {
						return false;
					}
					if ( isset( $args['parent'] ) && (int) $o->parent !== (int) $args['parent'] ) {
						return false;
					}
					if ( isset( $args['status__in'] ) && ! in_array( $o->status, $args['status__in'], true ) ) {
						return false;
					}
					return true;
				}
			)
		);
		$offset                            = $args['offset'] ?? 0;
		return array_slice( $rows, $offset, $args['number'] ?? 30 );
	}
	/**
	 * Count.
	 *
	 * @param array $args Args.
	 * @return int
	 */
	function edd_count_orders( $args = array() ) {
		unset( $args['number'], $args['offset'] );
		return count( edd_get_orders( $args + array( 'number' => 9999 ) ) );
	}
	/**
	 * One order.
	 *
	 * @param int $id Id.
	 * @return object|false
	 */
	function edd_get_order( $id ) {
		foreach ( $GLOBALS['getwpf_test_edd_orders'] ?? array() as $o ) {
			if ( (int) $o->id === (int) $id ) {
				return $o;
			}
		}
		return false;
	}
	/**
	 * Complete statuses.
	 *
	 * @return array
	 */
	function edd_get_complete_order_statuses() {
		return array( 'complete' );
	}
	/**
	 * Currency.
	 *
	 * @return string
	 */
	function edd_get_currency() {
		return 'USD';
	}
}
