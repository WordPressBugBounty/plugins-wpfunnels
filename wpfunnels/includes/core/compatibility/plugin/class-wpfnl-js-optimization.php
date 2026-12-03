<?php
/**
 * JavaScript optimisation plugins compatibility
 *
 * @package WPFunnels\Compatibility\Plugin
 */
namespace WPFunnels\Compatibility\Plugin;

use WPFunnels\Wpfnl_functions;
use WPFunnels\Traits\SingletonTrait;

/**
 * Keep funnel step scripts out of "delay / defer / combine JavaScript".
 *
 * WP Rocket, LiteSpeed Cache, Autoptimize, SiteGround Optimizer and Perfmatters can hold every
 * script until the visitor's first interaction, defer it, or combine it. On a funnel step that
 * leaves the checkout (order review refresh, field validation, Place Order handling, order bump,
 * offer buttons, opt-in forms) dead until the buyer scrolls or clicks, and lets inline data such
 * as wpfnl_obj or wc_checkout_params run before the script that needs it. The exclusions are only
 * added on funnel steps; the rest of the site keeps its optimisation.
 *
 * @since 3.13.10
 */
class JsOptimization extends PluginCompatibility {
	use SingletonTrait;

	/**
	 * Script URLs and inline-script markers to leave alone on funnel steps.
	 */
	const PATTERNS = array(
		'wpfunnels/public/assets/js/',
		'wpfunnels-pro/public/assets/js/',
		'/jquery.min.js',
		'/jquery.js',
		'jquery-migrate',
		'jquery-core',
		'woocommerce/assets/js/frontend/checkout',
		'woocommerce/assets/js/frontend/woocommerce',
		'woocommerce/assets/js/frontend/cart-fragments',
		'woocommerce/assets/js/frontend/address-i18n',
		'woocommerce/assets/js/jquery-blockui',
		'woocommerce/assets/js/selectWoo',
		'wpfnl_obj',
		'wc_checkout_params',
		'wc_cart_fragments_params',
		'wc_address_i18n_params',
	);

	/**
	 * Script handles, for plugins that exclude by handle (SiteGround Optimizer).
	 */
	const HANDLES = array(
		'jquery',
		'jquery-core',
		'jquery-migrate',
		'jquery-blockui',
		'selectWoo',
		'wpfnl-public',
		'wc-checkout',
		'woocommerce',
		'wc-cart-fragments',
		'wc-address-i18n',
		'wc-country-select',
	);

	/**
	 * Register the exclusion filters. They are harmless when the plugin is not installed.
	 *
	 * @since 3.13.10
	 */
	public function init() {
		foreach ( array( 'rocket_delay_js_exclusions', 'rocket_exclude_defer_js', 'litespeed_optm_js_defer_exc', 'perfmatters_delay_js_exclusions' ) as $filter ) {
			add_filter( $filter, array( $this, 'exclude_patterns' ) );
		}
		foreach ( array( 'sgo_js_async_exclude', 'sgo_javascript_combine_exclude', 'sgo_js_minify_exclude' ) as $filter ) {
			add_filter( $filter, array( $this, 'exclude_handles' ) );
		}
		add_filter( 'autoptimize_filter_js_exclude', array( $this, 'exclude_autoptimize' ) );
	}

	/**
	 * Always active: the filters only exist when an optimisation plugin applies them.
	 *
	 * @return bool
	 */
	public function maybe_activate() {
		return true;
	}

	/**
	 * Add the funnel script patterns to an exclusion list.
	 *
	 * @param array $excluded Exclusions.
	 * @return array
	 */
	public function exclude_patterns( $excluded ) {
		return $this->is_funnel_step() ? array_values( array_unique( array_merge( (array) $excluded, self::PATTERNS ) ) ) : $excluded;
	}

	/**
	 * Add the funnel script handles to an exclusion list.
	 *
	 * @param array $excluded Excluded handles.
	 * @return array
	 */
	public function exclude_handles( $excluded ) {
		return $this->is_funnel_step() ? array_values( array_unique( array_merge( (array) $excluded, self::HANDLES ) ) ) : $excluded;
	}

	/**
	 * Autoptimize keeps its exclusions as a comma-separated string.
	 *
	 * @param string $excluded Exclusions.
	 * @return string
	 */
	public function exclude_autoptimize( $excluded ) {
		if ( ! $this->is_funnel_step() ) {
			return $excluded;
		}
		$excluded = trim( (string) $excluded );
		return ( '' !== $excluded ? $excluded . ', ' : '' ) . implode( ', ', self::PATTERNS );
	}

	/**
	 * Whether the current request renders a funnel step.
	 *
	 * @return bool
	 */
	private function is_funnel_step() {
		return did_action( 'wp' ) && Wpfnl_functions::is_funnel_step_page();
	}
}
