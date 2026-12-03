<?php
/**
 * Twenty Twenty Two Compatibility
 * 
 * @package
 */
namespace WPFunnels\Compatibility\Theme;

use WPFunnels\Wpfnl_functions;
use WPFunnels\Traits\SingletonTrait;

/**
 * Twenty Twenty Two Compatibility
 * 
 * @package WPFunnels\Compatibility\TwentyTwentyTwo
 */
class Wpfnl_Twenty_Twenty_Two_Compatibility{
	
	use SingletonTrait;

	/**
	 * Filters/Hook from Twenty Twenty Two
	 *
	 * @since 2.5.7
	 */
	public function init() {
		// Runs at plugins_loaded: decide once the request is known.
		add_action( 'wp', array( $this, 'maybe_remove_theme_checkout_hooks' ) );
	}

	/**
	 * Drop the theme's WooCommerce checkout hooks on funnel checkouts only.
	 *
	 * This used to test is_funnel_checkout_page(), which returns an array and so was always
	 * true: the store's own checkout lost the theme layout on every page.
	 *
	 * @since 3.13.10
	 */
	public function maybe_remove_theme_checkout_hooks() {
		if ( ! $this->is_theme_active() || ! $this->is_funnel_checkout_request() ) {
			return;
		}
		remove_action( 'woocommerce_checkout_after_order_review', [ 'WC_Twenty_Twenty_Two', 'after_order_review' ] );
		remove_action( 'woocommerce_checkout_before_order_review_heading', [ 'WC_Twenty_Twenty_Two', 'before_order_review' ] );
	}

	/**
	 * @return bool
	 */
	protected function is_theme_active() {
		return 'twentytwentytwo' === wp_get_theme()->get( 'TextDomain' );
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
