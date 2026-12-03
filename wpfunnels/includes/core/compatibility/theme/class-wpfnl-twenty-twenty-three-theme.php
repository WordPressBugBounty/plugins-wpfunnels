<?php
/**
 * Twenty Twenty Three Compatibility
 * 
 * @package
 */
namespace WPFunnels\Compatibility\Theme;

use WPFunnels\Wpfnl_functions;
use WPFunnels\Traits\SingletonTrait;

/**
 * Twenty Twenty Three Compatibility
 * 
 * @package WPFunnels\Compatibility\TwentyTwentyThree
 */
class Wpfnl_Twenty_Twenty_Three_Compatibility{
	
	use SingletonTrait;

	/**
	 * Filters/Hook from Twenty Twenty Three
	 *
	 * @since 2.5.7
	 */
	public function init() {
		// Runs at plugins_loaded: decide once the request is known.
		add_action( 'wp', array( $this, 'maybe_remove_theme_checkout_hooks' ) );
	}

	/**
	 * Drop the theme's WooCommerce checkout hooks and styles on funnel checkouts only.
	 *
	 * This used to test is_funnel_checkout_page(), which returns an array and so was always
	 * true: the store's own checkout lost the theme layout and styles on every page.
	 *
	 * @since 3.13.10
	 */
	public function maybe_remove_theme_checkout_hooks() {
		if ( ! $this->is_theme_active() || ! $this->is_funnel_checkout_request() ) {
			return;
		}
		remove_action( 'woocommerce_checkout_before_order_review_heading', array( 'WC_Twenty_Twenty_Three', 'before_order_review' ) );
		remove_action( 'woocommerce_checkout_after_order_review', array( 'WC_Twenty_Twenty_Three', 'after_order_review' ) );
		remove_filter( 'woocommerce_enqueue_styles', array( 'WC_Twenty_Twenty_Three', 'enqueue_styles' ) );
	}

	/**
	 * @return bool
	 */
	protected function is_theme_active() {
		return 'Twenty Twenty-Three' === wp_get_theme()->name;
	}

	/**
	 * A funnel checkout page, or a checkout refresh / submit posted from one.
	 *
	 * @return bool
	 */
	protected function is_funnel_checkout_request() {
		$posted = Wpfnl_functions::is_funnel_checkout_page();
		return ! empty( $posted['status'] ) || Wpfnl_functions::check_if_this_is_step_type( 'checkout' );
	}

}
