<?php
/**
 * Minimal WooCommerce fakes for WooCustomerStatsTest.
 *
 * Orders live in $GLOBALS['getwpf_test_wc_orders']; wc_get_orders() filters
 * them by `customer` (emails / user ids), `status` and `type` and sorts by date.
 *
 * @package GetWPF\AICore\Tests
 */

if ( ! function_exists( 'wc_get_orders' ) ) {
	/**
	 * Orders matching args.
	 *
	 * @param array $args Args.
	 * @return array
	 */
	function wc_get_orders( $args = array() ) {
		$GLOBALS['getwpf_test_wc_args'][] = $args;
		$customers                       = isset( $args['customer'] ) ? (array) $args['customer'] : null;
		$statuses                        = isset( $args['status'] ) ? array_map(
			static function ( $s ) {
				return preg_replace( '/^wc-/', '', $s );
			},
			(array) $args['status']
		) : null;
		$rows                            = array_values(
			array_filter(
				$GLOBALS['getwpf_test_wc_orders'] ?? array(),
				static function ( $o ) use ( $customers, $statuses ) {
					if ( null !== $statuses && ! in_array( $o->get_status(), $statuses, true ) ) {
						return false;
					}
					if ( null === $customers ) {
						return true;
					}
					foreach ( $customers as $c ) {
						if ( is_int( $c ) && $c && $c === $o->get_customer_id() ) {
							return true;
						}
						if ( is_string( $c ) && strtolower( $c ) === strtolower( $o->get_billing_email() ) ) {
							return true;
						}
					}
					return false;
				}
			)
		);
		usort(
			$rows,
			static function ( $a, $b ) use ( $args ) {
				$cmp = strcmp( $a->get_date_created()->date( 'c' ), $b->get_date_created()->date( 'c' ) );
				return ( isset( $args['order'] ) && 'DESC' === $args['order'] ) ? -$cmp : $cmp;
			}
		);
		$limit = isset( $args['limit'] ) ? (int) $args['limit'] : 10;
		return $limit > 0 ? array_slice( $rows, 0, $limit ) : $rows;
	}
}

if ( ! function_exists( 'wc_get_is_paid_statuses' ) ) {
	/**
	 * Paid statuses.
	 *
	 * @return array
	 */
	function wc_get_is_paid_statuses() {
		return array( 'processing', 'completed' );
	}
}

if ( ! function_exists( 'get_woocommerce_currency' ) ) {
	/**
	 * Store currency.
	 *
	 * @return string
	 */
	function get_woocommerce_currency() {
		return 'USD';
	}
}
