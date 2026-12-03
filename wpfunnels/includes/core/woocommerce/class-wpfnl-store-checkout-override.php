<?php
/**
 * Store Checkout Override
 *
 * Replaces the default WooCommerce checkout page with the WPFunnels
 * Store Checkout step, mirroring the CartFlows global-checkout approach.
 *
 * Multiple store-checkout funnels are supported.  The override evaluates
 * each funnel's configured conditions (products, categories, tags, date range,
 * or no condition) and overrides with the first funnel whose conditions match
 * the current cart.  When several funnels match, the one created earliest wins.
 *
 * @package WPFunnels\WooCommerce
 * @since   3.5.0
 */

namespace WPFunnels\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WPFunnels\Traits\SingletonTrait;
use WPFunnels\Wpfnl_functions;

/**
 * Class Wpfnl_Store_Checkout_Override
 *
 * @since 3.5.0
 */
class Wpfnl_Store_Checkout_Override {

	use SingletonTrait;

	/**
	 * Constructor — registers all public-facing hooks.
	 *
	 * @since 3.5.0
	 */
	public function __construct() {
		// Priority 1: run after CartFlows (priority 0) so our post-swap wins,
		// but before FunnelKit's page-detection (priority 5).
		add_action( 'wp', array( $this, 'override_wc_checkout' ), 1 );
		add_action( 'admin_notices', array( $this, 'maybe_show_unrenderable_notice' ) );
	}

	// =========================================================================
	// Public helpers
	// =========================================================================

	/**
	 * Return the best-matching Store Checkout step ID for the current request,
	 * or null if no store-checkout funnel matches.
	 *
	 * Uses the condition evaluator to find the earliest-created funnel whose
	 * checkout conditions match the current WooCommerce cart.
	 *
	 * @return int|null
	 * @since 3.5.0 (updated 3.6.0 to support multiple funnels with conditions)
	 */
	public static function get_checkout_step_id() {
		// Load conditions class if not yet available.
		if ( ! class_exists( 'WPFunnels\\WooCommerce\\Wpfnl_Store_Checkout_Conditions' ) ) {
			require_once __DIR__ . '/class-wpfnl-store-checkout-conditions.php';
		}
		return Wpfnl_Store_Checkout_Conditions::get_matching_checkout_step_id();
	}

	/**
	 * Persist the checkout step ID for a Store Checkout funnel.
	 *
	 * Kept for backwards compatibility — no-op since 3.6.0 as the step is
	 * resolved dynamically at runtime via condition evaluation.
	 *
	 * @param int $funnel_id The WPFunnels funnel post ID.
	 * @return int|null       The checkout step ID, or null if not found.
	 * @since 3.5.0
	 */
	public static function save_checkout_step_id( $funnel_id ) {
		$funnel_id = absint( $funnel_id );
		if ( ! $funnel_id ) {
			return null;
		}
		if ( ! class_exists( 'WPFunnels\\WooCommerce\\Wpfnl_Store_Checkout_Conditions' ) ) {
			require_once __DIR__ . '/class-wpfnl-store-checkout-conditions.php';
		}
		return Wpfnl_Store_Checkout_Conditions::get_checkout_step_id_for_funnel( $funnel_id );
	}

	/**
	 * Clear the saved checkout step ID.
	 *
	 * Kept for backwards compatibility — the single-option approach is no longer
	 * used since 3.6.0 (multi-checkout).
	 *
	 * @since 3.5.0
	 */
	public static function clear_checkout_step_id() {
		delete_option( '_wpfunnels_store_checkout_step_id' );
	}

	/**
	 * Whether a Store Checkout step can render its checkout on this site.
	 *
	 * @param int|\WP_Post $step Step id or post.
	 * @return bool
	 * @since 3.13.10
	 */
	public static function can_render_step( $step ) {
		$step = $step ? get_post( $step ) : null;
		if ( ! $step ) {
			return false;
		}

		$reason = self::get_unrenderable_reason( $step );

		/**
		 * Filters whether a Store Checkout step may replace the WooCommerce checkout.
		 *
		 * @param bool     $can_render True when the step can render.
		 * @param \WP_Post $step       The checkout step.
		 * @param string   $reason     Why it can't render: a builder slug, 'empty', or '' when it can.
		 *
		 * @since 3.13.10
		 */
		return (bool) apply_filters( 'wpfunnels/store_checkout/can_render_step', '' === $reason, $step, $reason );
	}

	/**
	 * Why a Store Checkout step can't render, if it can't.
	 *
	 * A step built with a page builder needs that builder to be active: without it the
	 * step's checkout widget/module never runs. A step with no builder needs content.
	 *
	 * @param int|\WP_Post $step Step id or post.
	 * @return string '' when the step can render, the inactive builder's slug
	 *                (elementor|divi|bricks|oxygen), 'empty' for no content, 'missing' for no post.
	 * @since 3.13.10
	 */
	public static function get_unrenderable_reason( $step ) {
		$step = $step ? get_post( $step ) : null;
		if ( ! $step ) {
			return 'missing';
		}

		$builder = self::get_step_builder( $step->ID );
		if ( $builder ) {
			return self::is_builder_active( $builder ) ? '' : $builder;
		}

		return '' === trim( (string) $step->post_content ) ? 'empty' : '';
	}

	/**
	 * The page builder a step was built with, from the builder's own meta.
	 *
	 * @param int $step_id Step id.
	 * @return string elementor|divi|bricks|oxygen, or '' for the block editor / none.
	 * @since 3.13.10
	 */
	private static function get_step_builder( $step_id ) {
		if ( 'builder' === get_post_meta( $step_id, '_elementor_edit_mode', true ) ) {
			return 'elementor';
		}
		if ( 'on' === get_post_meta( $step_id, '_et_pb_use_builder', true ) ) {
			return 'divi';
		}
		if ( 'bricks' === get_post_meta( $step_id, '_bricks_editor_mode', true ) ) {
			return 'bricks';
		}
		if ( ! empty( get_post_meta( $step_id, 'ct_builder_shortcodes', true ) ) ) {
			return 'oxygen';
		}
		return '';
	}

	/**
	 * Whether a page builder is running on this request.
	 *
	 * Checks several signals per builder so a working site is never mistaken for a broken one.
	 *
	 * @param string $builder Builder slug from get_step_builder().
	 * @return bool
	 * @since 3.13.10
	 */
	private static function is_builder_active( $builder ) {
		switch ( $builder ) {
			case 'elementor':
				return did_action( 'elementor/loaded' ) > 0 || defined( 'ELEMENTOR_VERSION' );
			case 'divi':
				return defined( 'ET_BUILDER_VERSION' ) || defined( 'ET_BUILDER_PLUGIN_VERSION' ) || defined( 'ET_CORE_VERSION' ) || function_exists( 'et_setup_theme' );
			case 'bricks':
				return defined( 'BRICKS_VERSION' );
			case 'oxygen':
				return defined( 'CT_VERSION' );
		}
		return true;
	}

	// =========================================================================
	// Hook callbacks
	// =========================================================================

	/**
	 * On the `wp` hook — override $GLOBALS['post'] to the best-matching Store
	 * Checkout step so the WooCommerce checkout page renders the WPFunnels step
	 * template instead of the native WC checkout page.
	 *
	 * @since 3.5.0
	 */
	public function override_wc_checkout() {
		if ( ! $this->should_override() ) {
			return;
		}

		$step_id       = self::get_checkout_step_id();
		if ( ! $step_id ) {
			return;
		}

		$checkout_post = get_post( $step_id );
		if ( ! $checkout_post ) {
			return;
		}

		// A step that can't render (builder deactivated, no content) would replace the
		// whole store checkout with an empty page. Keep WooCommerce's checkout instead.
		if ( ! self::can_render_step( $checkout_post ) ) {
			return;
		}

		if ( isset( $GLOBALS['posts'][0] ) ) {
			$GLOBALS['posts'][0] = $checkout_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
		if ( isset( $GLOBALS['wp_the_query']->post ) ) {
			$GLOBALS['wp_the_query']->post = $checkout_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
		$GLOBALS['post'] = $checkout_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		// Prevent FunnelKit (WFACP) from redirecting to its own global checkout
		// when WPFunnels has already claimed this request.
		\add_filter( 'wfacp_do_not_check_for_global_checkout', '__return_true' );

		// Prevent CartFlows from redirecting to its global checkout via template_redirect.
		\add_filter( 'cartflows_allow_display_global_checkout', '__return_true' );
	}

	/**
	 * Tell admins when a published Store Checkout step can't render, so the store
	 * is quietly using WooCommerce's checkout instead.
	 *
	 * Shown on the Plugins, Dashboard and WPFunnels screens.
	 *
	 * @since 3.13.10
	 */
	public function maybe_show_unrenderable_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( ! in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) && false === strpos( (string) $screen->id, 'wp_funnels' ) && 'wp_funnels' !== $screen->parent_base ) ) {
			return;
		}

		if ( ! class_exists( 'WPFunnels\\WooCommerce\\Wpfnl_Store_Checkout_Conditions' ) ) {
			require_once __DIR__ . '/class-wpfnl-store-checkout-conditions.php';
		}

		$labels = array(
			'elementor' => 'Elementor',
			'divi'      => 'Divi',
			'bricks'    => 'Bricks',
			'oxygen'    => 'Oxygen',
		);

		foreach ( Wpfnl_Store_Checkout_Conditions::get_all_store_checkout_funnels() as $funnel ) {
			if ( 'publish' !== $funnel->post_status ) {
				continue;
			}
			$step_id = Wpfnl_Store_Checkout_Conditions::get_checkout_step_id_for_funnel( $funnel->ID );
			if ( ! $step_id || self::can_render_step( $step_id ) ) {
				continue;
			}

			$reason = self::get_unrenderable_reason( $step_id );
			if ( isset( $labels[ $reason ] ) ) {
				/* translators: 1: checkout step title, 2: page builder name */
				$why = sprintf( __( 'Its checkout step "%1$s" was built with %2$s, which is not active.', 'wpfnl' ), get_the_title( $step_id ), $labels[ $reason ] );
			} else {
				/* translators: %s: checkout step title */
				$why = sprintf( __( 'Its checkout step "%s" has no content.', 'wpfnl' ), get_the_title( $step_id ) );
			}

			printf(
				'<div class="notice notice-warning wpfnl-notice"><p><strong>%1$s</strong> %2$s %3$s <a href="%4$s">%5$s</a></p></div>',
				/* translators: %s: funnel title */
				esc_html( sprintf( __( 'WPFunnels Store Checkout "%s" is not in use.', 'wpfnl' ), get_the_title( $funnel ) ) ),
				esc_html( $why ),
				esc_html__( 'Shoppers see the default WooCommerce checkout until this is fixed.', 'wpfnl' ),
				esc_url( admin_url( 'post.php?post=' . $step_id . '&action=edit' ) ),
				esc_html__( 'Edit the step', 'wpfnl' )
			);
		}
	}

	// =========================================================================
	// Private helpers
	// =========================================================================

	/**
	 * Decide whether the Store Checkout override should run on the current request.
	 *
	 * @return bool
	 * @since 3.5.0
	 */
	private function should_override() {
		// Skip if already on a WPFunnels funnel step.
		if ( Wpfnl_functions::is_funnel_step_page() ) {
			return false;
		}

		// Only intercept on the standard WC checkout page.
		if (
			is_product() ||
			! is_checkout() ||
			is_order_received_page() ||
			is_checkout_pay_page()
		) {
			return false;
		}

		// Payment-gateway return / order-received: must not redirect.
		if (
			isset( $_GET['key'] ) || // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			isset( $_GET['order'] )  // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		) {
			return false;
		}

		return true;
	}
}
