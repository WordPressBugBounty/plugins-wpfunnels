<?php
/**
 * Checkout module
 *
 * @package
 * @since 2.7.9
 */

namespace WPFunnels\Modules\Frontend\Checkout;

use Error;
use WPFunnels\Data_Store\Wpfnl_Steps_Store_Data;
use WPFunnels\Frontend\Module\Wpfnl_Frontend_Module;
use WPFunnels\Frontend\Wpfnl_Public;
use WPFunnels\Meta\Wpfnl_Default_Meta;
use WPFunnels\Wpfnl;
use WPFunnels\Wpfnl_functions;
use WPFunnels\lms\helper\Wpfnl_lms_learndash_functions;
use WPFunnels\Modules\Frontend\Checkout\Variable\Wpfnl_Variable_Product;
use WPFunnels\Modules\Frontend\Checkout\Single\Wpfnl_Single_Product;
use function cli\err;
use Wpfnl_Public_Type_Factory;
use WPFunnels\Conditions\Wpfnl_Condition_Checker;
use WPFunnels\Discount\WpfnlDiscount;
use WPFunnels\Modules\Frontend\CheckoutHelper\CheckoutHelper;

// Include Product Selection class
require_once WPFNL_DIR . 'public/modules/checkout/class-wpfnl-product-selection.php';

class Module extends Wpfnl_Frontend_Module
{
	public $funnel_id;

	public $step_id;

	/**
	 * Whether the funnel hidden fields have already been printed for this request.
	 *
	 * @var bool
	 */
	private $checkout_metas_rendered = false;

	/**
	 * Whether the additional information (order notes) block has already rendered.
	 *
	 * @var bool
	 */
	private $additional_fields_rendered = false;

	/**
	 * Whether wpfnl_update_checkout_fragments() is rebuilding the customer details.
	 *
	 * @var bool
	 */
	private $rendering_checkout_fragments = false;

	// const CHECKOUT = "";

	public function __construct()
	{

		/* set checkout flag */
		add_filter('woocommerce_is_checkout', [$this, 'checkout_flag'], 9999);

		/* suppress WC "session expired" AJAX response when rendering checkout with empty cart for preview */
		add_filter('woocommerce_checkout_update_order_review_expired', [$this, 'allow_empty_cart_order_review']);

		if( !defined('WCML_VERSION') ){
			add_action('woocommerce_checkout_update_order_meta', [$this, 'save_checkout_fields'], 10, 2);
		}

		/* initialize cart data */
		add_action( 'wp', [ $this, 'initialize_cart_data' ] );

		/* init WooCommerce action */
		add_action( 'wp', [$this, 'init_actions']);

		/* Exclude Funnel Builder hooks when WPFunnels checkout is active */
		add_action( 'wp', [$this, 'exclude_funnel_builder_hooks'], 1 );

		/* Remove CartFlows global checkout override before it fires on 'wp' priority 0 */
		add_action( 'template_redirect', [$this, 'exclude_funnel_builder_hooks'], 0 );

		/* Exclude conflicting hooks during checkout AJAX (update_order_review) */
		add_action( 'woocommerce_checkout_update_order_review', [$this, 'exclude_funnel_builder_hooks_on_ajax'], -1 );

		/*
		 * Prevent CartFlows from overriding the global checkout on WPFunnels step pages.
		 * CartFlows calls should_show_global_checkout() inside override_global_checkout()
		 * and global_checkout_template_redirect() — returning true from this filter
		 * makes both methods bail out immediately, regardless of object reference issues.
		 */
		add_filter( 'cartflows_allow_display_global_checkout', [$this, 'prevent_cartflows_global_checkout_override'], 10, 2 );

		/*
		 * Prevent FunnelKit from redirecting to its own global checkout on WPFunnels
		 * store checkout pages. fk_checkout_redirect_resolve fires on this filter and
		 * WFACP_Common caches the result — intercept early at priority 5 (before FK's
		 * priority 8 and 10) and return 0 to signal "no override" when on a WPFunnels page.
		 */
		add_filter( 'wfacp_global_checkout_page_id', [$this, 'prevent_funnelkit_global_checkout_override'], 5, 1 );

		/* register checkout shortcode */
		add_shortcode('wpfunnels_checkout', array($this, 'render_checkout_shortcode'));
		add_action('wp_ajax_wpfnl_next_button_ajax', [$this, 'wpfnl_next_button_ajax']);
		add_action('wp_ajax_nopriv_wpfnl_next_button_ajax', [$this, 'wpfnl_next_button_ajax']);

		add_action( 'wp_ajax_wpfnl_order_bump_ajax', [$this, 'wpfnl_order_bump_ajax']);
		add_action( 'wp_ajax_nopriv_wpfnl_order_bump_ajax', [$this, 'wpfnl_order_bump_ajax']);
		add_action( 'wp_ajax_wpfnl_get_course_details', [$this, 'wpfnl_get_course_details']);
		add_action( 'wp_ajax_nopriv_wpfnl_get_course_details', [$this, 'wpfnl_get_course_details']);

		add_action( 'wp_ajax_wpfnl_update_variation', [$this, 'wpfnl_update_variation']);
		add_action( 'wp_ajax_nopriv_wpfnl_update_variation', [$this, 'wpfnl_update_variation']);
		add_action( 'wp_ajax_wpfnl_apply_checkout_coupon', [$this, 'wpfnl_apply_checkout_coupon'] );
		add_action( 'wp_ajax_nopriv_wpfnl_apply_checkout_coupon', [$this, 'wpfnl_apply_checkout_coupon'] );
		add_action( 'wp_ajax_wpfnl_remove_checkout_coupon', [$this, 'wpfnl_remove_checkout_coupon'] );
		add_action( 'wp_ajax_nopriv_wpfnl_remove_checkout_coupon', [$this, 'wpfnl_remove_checkout_coupon'] );

		// Email existence checker for modern checkout customer-info flow.
		add_action( 'wp_ajax_wpf_check_email_exists', [$this, 'wpfnl_check_email_exists'] );
		add_action( 'wp_ajax_nopriv_wpf_check_email_exists', [$this, 'wpfnl_check_email_exists'] );
		add_action( 'wp_ajax_wpfnl_check_email_exists', [$this, 'wpfnl_check_email_exists'] );
		add_action( 'wp_ajax_nopriv_wpfnl_check_email_exists', [$this, 'wpfnl_check_email_exists'] );

		// Login button in the modern checkout customer-info section.
		add_action( 'wp_ajax_wpfnl_customer_login', [$this, 'wpfnl_customer_login'] );
		add_action( 'wp_ajax_nopriv_wpfnl_customer_login', [$this, 'wpfnl_customer_login'] );

		add_action( 'woocommerce_before_calculate_totals', [$this, 'custom_price_to_cart_item'], 9999);
		add_filter( 'wpfunnels/modify_order_bump_product_price', [ __CLASS__, 'convert_order_bump_display_price' ] );
		add_action( 'woocommerce_before_checkout_form', [$this, 'apply_auto_coupon'], 9999);

		add_action( 'wp_ajax_nopriv_wpfnl_checkout_cart', [$this, 'wpfnl_checkout_cart']);
		add_filter('woocommerce_cart_product_out_of_stock_message', [$this,'wpfnl_out_of_stock_message_in_checkout'], 10, 2);

		add_action( 'wpfunnels/before_checkout_form', array($this, 'before_checkout_form_actions') );

		add_action( 'woocommerce_after_order_notes', array( $this, 'wpfnl_set_checkout_id' ), 999 );
		add_action( 'woocommerce_login_form_end', array( $this, 'wpfnl_set_checkout_id' ), 999 );
		add_filter( 'woocommerce_login_redirect', [$this,'wpfnl_redirect_after_login'], 10, 2 );
		add_action( 'woocommerce_before_calculate_totals', [$this,'wpfnl_checkout_discount'], 10);
		add_action( 'woocommerce_cart_calculate_fees', [$this,'wpfnl_checkout_discount'], 10);

		add_action( 'wpfunnels/after_optin_submit', array( $this, 'get_optin_data_checkout' ), 10, 4 );
		// Before the default priority, so a site's own filter still has the last word.
		add_filter( 'wpfunnels_woo_customer_info_text', array( $this, 'filter_customer_info_heading' ), 5 );
		add_filter( 'woocommerce_checkout_fields', array($this, 'set_option_data_in_checkout_filed'),10 );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'copy_shipping_to_billing' ) );
		add_filter( 'woocommerce_available_payment_gateways', array($this, 'conditional_payment_gateways'),10 );
		add_action( 'woocommerce_checkout_after_customer_details', array( $this, 'add_custom_shipping_section' ), 10 );
		add_action( 'wpfunnels/after_order_total', array( $this, 'display_custom_coupon_field' ), 5 );
		// Run last: the express layout (and third parties) overwrite the table fragment with
		// the full review-order buffer at the default priority, which would undo the split.
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'split_after_order_total_fragment' ), PHP_INT_MAX );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'wpfnl_update_checkout_fragments' ), 20 );

		/* Manage Express Checkout buttons visibility dynamically */
		add_filter( 'wc_stripe_show_payment_request_on_checkout', [$this, 'wpfnl_manage_stripe_express_checkout'], 9999, 2 );

		/* Position Express Checkout buttons based on step setting */
		add_action( 'wp', [$this, 'wpfnl_position_stripe_express_checkout'], 5 );

	}

	/**
	 * Manage Stripe Express Checkout buttons visibility based on WPFunnels step settings.
	 *
	 * @param bool $show If it should show
	 * @param \WP_Post $post Current post
	 * @return bool
	 */
	public function wpfnl_manage_stripe_express_checkout( $show, $post = null ) {
		if ( ! Wpfnl_functions::check_if_this_is_step_type('checkout') ) {
			return $show;
		}

		$checkout_id = '';
		if( wp_doing_ajax() ){
			$checkout_id = Wpfnl_functions::get_checkout_id_from_post($_POST);
		} else {
			global $post;
			if ( $post && isset( $post->ID ) ) {
				$checkout_id = $post->ID;
			}
		}

		if ( $checkout_id ) {
			$express_checkout_enabled = get_post_meta( $checkout_id, '_wpfnl_express_checkout_enabled', true );
			if ( 'yes' !== $express_checkout_enabled ) {
				return false; // Hide Stripe Payment Request (Apple Pay / Google Pay)
			}
		}

		return $show;
	}

	/**
	 * Reposition Stripe Express Checkout buttons based on the `_wpfnl_express_checkout_position`
	 * step meta. Detaches Stripe's default hook and re-attaches it to the user-selected position.
	 *
	 * Supported positions:
	 *  - top                    -> woocommerce_checkout_before_customer_details (default Stripe pos)
	 *  - before_product_switcher -> woocommerce_before_order_notes, priority 4
	 *  - after_product_switcher  -> woocommerce_before_order_notes, priority 6
	 *  - before_order_summary   -> woocommerce_checkout_before_order_review
	 *  - after_order_summary    -> woocommerce_checkout_after_order_review
	 *  - above_payment_gateways -> woocommerce_review_order_before_payment
	 *
	 * @return void
	 */
	public function wpfnl_position_stripe_express_checkout() {
		if ( ! Wpfnl_functions::check_if_this_is_step_type('checkout') ) {
			return;
		}

		global $post;
		$checkout_id = $post && isset( $post->ID ) ? $post->ID : 0;
		if ( ! $checkout_id ) {
			return;
		}

		$express_checkout_enabled = get_post_meta( $checkout_id, '_wpfnl_express_checkout_enabled', true );
		// Only reposition when the feature is enabled. 'yes' is the default.
		if ( 'yes' !== $express_checkout_enabled ) {
			return;
		}

		$position = get_post_meta( $checkout_id, '_wpfnl_express_checkout_position', true );
		if ( ! $position ) {
			$position = 'top'; // default
		}

		// No repositioning needed for the default 'top' position — Stripe already hooks there.
		if ( 'top' === $position ) {
			return;
		}

		// Retrieve the Stripe ECE singleton (hooks are already registered since we are on 'wp' action).
		if ( ! class_exists( '\WC_Stripe_Express_Checkout_Element' ) ) {
			return;
		}

		$ece = \WC_Stripe_Express_Checkout_Element::instance();
		if ( ! $ece ) {
			return;
		}

		// Detach from Stripe's default checkout position.
		remove_action( 'woocommerce_checkout_before_customer_details', [ $ece, 'display_express_checkout_button_html' ], 1 );

		// Map setting → hook name + priority.
		$hook_map = array(
			'before_product_switcher' => array( 'woocommerce_before_order_notes',           4  ),
			'after_product_switcher'  => array( 'woocommerce_before_order_notes',           6  ),
			'before_order_summary'    => array( 'woocommerce_checkout_before_order_review', 10 ),
			'after_order_summary'     => array( 'woocommerce_checkout_after_order_review',  10 ),
			'above_payment_gateways'  => array( 'woocommerce_review_order_before_payment',  10 ),
		);

		if ( isset( $hook_map[ $position ] ) ) {
			list( $hook, $priority ) = $hook_map[ $position ];
			add_action( $hook, [ $ece, 'display_express_checkout_button_html' ], $priority );
		}
	}




	/**
	 * Set checkout flag to true if this is checkout step type
	 *
	 * @param $is_checkout
	 *
	 * @return bool
	 *
	 * @since 1.0.0
	 */
	public function checkout_flag($is_checkout)
	{
		if (Wpfnl_functions::check_if_this_is_step_type('checkout') && ! Wpfnl_functions::check_if_this_is_lms_step() ) {
			$is_checkout = true;
		}
		return $is_checkout;
	}


	/**
	 * Prevent WooCommerce from returning "session expired" on the update_order_review
	 * AJAX when the cart is empty because we're rendering a Store Checkout preview.
	 *
	 * @param bool $expired
	 * @return bool
	 */
	public function allow_empty_cart_order_review( $expired ) {
		if ( ! WC()->session || ! WC()->session->get( 'wpfnl_checkout_preview_mode' ) ) {
			return $expired;
		}

		// Only an editor previewing the step keeps the empty order review.
		if ( Wpfnl_functions::can_preview_empty_checkout( Wpfnl_functions::get_checkout_id_from_post() ) ) {
			return false;
		}

		Wpfnl_functions::clear_checkout_preview_mode();
		return $expired;
	}

	/**
	 * Prevent CartFlows from overriding the global checkout page when the current
	 * page is a WPFunnels step. CartFlows checks this filter inside both
	 * override_global_checkout() and global_checkout_template_redirect() — returning
	 * true makes both bail out immediately without touching $GLOBALS['post'].
	 *
	 * @param bool $is_allow
	 * @param int  $checkout_id  Current post ID passed by CartFlows.
	 * @return bool
	 * @since 3.10.6
	 */
	public function prevent_cartflows_global_checkout_override( $is_allow, $checkout_id ) {
		if ( $is_allow ) {
			return $is_allow;
		}

		// If the current post is a WPFunnels step, tell CartFlows to skip its override.
		if ( $checkout_id && Wpfnl_functions::is_funnel_step_page() ) {
			return true;
		}

		return $is_allow;
	}

	/**
	 * Prevent FunnelKit from redirecting to its own global checkout on WPFunnels
	 * store checkout pages.
	 *
	 * fk_checkout_redirect_resolve (priority 10) and maybe_override_global_checkout_id
	 * (priority 8) both fire on wfacp_global_checkout_page_id after this callback.
	 * WordPress passes each callback's return value to the next, so returning 0 here
	 * is not enough — priority 8/10 will overwrite it with a real step ID.
	 *
	 * The fix: when on a WPFunnels step page, remove those downstream filters from
	 * inside this callback (they haven't run yet at priority 5), then return 0.
	 * WFACP_Common treats 0 as "no global checkout configured" → skips the redirect.
	 *
	 * @param int $checkout_page_id
	 * @return int
	 * @since 3.10.6
	 */
	public function prevent_funnelkit_global_checkout_override( $checkout_page_id ) {
		if ( ! Wpfnl_functions::is_funnel_step_page() ) {
			return $checkout_page_id;
		}

		// Remove FunnelKit's downstream filters before they run (we are at priority 5).
		if ( class_exists( 'WFFN_Step_WC_Checkout' ) ) {
			$wffn_checkout = \WFFN_Step_WC_Checkout::get_instance();
			if ( $wffn_checkout ) {
				remove_filter( 'wfacp_global_checkout_page_id', array( $wffn_checkout, 'maybe_override_global_checkout_id' ), 8 );
				remove_filter( 'wfacp_global_checkout_page_id', array( $wffn_checkout, 'fk_checkout_redirect_resolve' ), 10 );
			}
		}

		// Return 0 — WFACP_Common treats 0 as "no global checkout configured".
		return 0;
	}


	/**
	 * Remove conflicting hooks from Funnel Builder (WFACP/FunnelKit) and CartFlows
	 * that interfere with WPFunnels checkout pages.
	 *
	 * Two entry points:
	 *  1. 'template_redirect' (priority -1) — fires before 'wp', catches CartFlows
	 *     global checkout override which runs at wp priority 0.
	 *  2. 'wp' (priority 1) — catches remaining hooks that need $post to be set.
	 *
	 * @since 3.10.6
	 */
	public function exclude_funnel_builder_hooks() {
		// Bail early if not a WPFunnels step page at all
		if ( ! Wpfnl_functions::is_funnel_step_page() ) {
			return;
		}

		$this->remove_conflicting_plugin_hooks();
	}

	/**
	 * Exclude conflicting hooks during the woocommerce_checkout_update_order_review
	 * AJAX call, where is_funnel_step_page() cannot rely on get_post_type().
	 * Uses _wpfunnels_checkout_id in POST data to detect WPFunnels context.
	 *
	 * @since 3.10.6
	 */
	public function exclude_funnel_builder_hooks_on_ajax() {
		$checkout_id = Wpfnl_functions::get_checkout_id_from_post( $_POST );
		if ( ! $checkout_id ) {
			return;
		}
		if ( ! Wpfnl_functions::check_if_this_is_step_type_by_id( $checkout_id, 'checkout' ) ) {
			return;
		}

		$this->remove_conflicting_plugin_hooks();
	}

	/**
	 * Core removal logic shared by both page-load and AJAX entry points.
	 *
	 * @since 3.10.6
	 */
	private function remove_conflicting_plugin_hooks() {
		// --- FunnelKit (WFACP) ---
		if ( class_exists( 'WFFN_Step_WC_Checkout' ) ) {
			$wffn_checkout = \WFFN_Step_WC_Checkout::get_instance();
			if ( $wffn_checkout ) {
				// Prevents FunnelKit store checkout from overriding WPFunnels checkout page ID
				remove_filter( 'wfacp_global_checkout_page_id', array( $wffn_checkout, 'maybe_override_global_checkout_id' ), 8 );
				// Prevents FK cart-based checkout redirect from firing on WPFunnels pages
				remove_filter( 'wfacp_global_checkout_page_id', array( $wffn_checkout, 'fk_checkout_redirect_resolve' ), 10 );
				// Prevents FunnelKit from setting up its own funnel session on WPFunnels AJAX
				remove_action( 'woocommerce_checkout_update_order_review', array( $wffn_checkout, 'setup_funnel_on_update_order' ), 99 );
			}
		}

		// --- FunnelKit (WFSWT) ---
		if ( class_exists( 'WFFN_Step_WC_Thankyou' ) ) {
			$wffn_thankyou = \WFFN_Step_WC_Thankyou::get_instance();
			if ( $wffn_thankyou ) {
				// Prevents FunnelKit store checkout from overriding WPFunnels checkout page ID
				remove_filter( 'wffn_wfty_filter_page_ids', array( $wffn_thankyou, 'maybe_filter_thankyou' ), 10 );
			}
		}

		// --- CartFlows: global checkout page override ---
		if ( class_exists( 'Cartflows_Global_Checkout' ) ) {
			$cartflows_global = \Cartflows_Global_Checkout::get_instance();
			if ( $cartflows_global ) {
				// Prevents CartFlows from replacing $GLOBALS['post'] with its own checkout
				remove_action( 'wp', array( $cartflows_global, 'override_global_checkout' ), 0 );
				remove_action( 'wp', array( $cartflows_global, 'maybe_override_order_pay_page' ), 0 );
				// Prevents CartFlows from redirecting to its global checkout URL
				remove_action( 'template_redirect', array( $cartflows_global, 'global_checkout_template_redirect' ), 1 );
			}
		}

		// --- CartFlows: checkout markup hooks ---
		if ( class_exists( 'Cartflows_Checkout_Markup' ) ) {
			$cartflows_markup = \Cartflows_Checkout_Markup::get_instance();
			if ( $cartflows_markup ) {
				// Prevents CartFlows from hijacking the woocommerce_is_checkout flag
				remove_filter( 'woocommerce_is_checkout', array( $cartflows_markup, 'woo_checkout_flag' ), 9999 );
				// Prevents CartFlows from emptying and repopulating the cart with its own products
				remove_action( 'wp', array( $cartflows_markup, 'preconfigured_cart_data' ), 1 );
				// Prevents CartFlows from loading its scripts/hooks on WPFunnels pages
				remove_action( 'wp', array( $cartflows_markup, 'shortcode_load_data' ), 999 );
				// Prevents CartFlows from restoring a different checkout's cart during AJAX
				remove_action( 'woocommerce_checkout_update_order_review', array( $cartflows_markup, 'restore_cart_data' ) );
				// Prevents CartFlows from overwriting WPFunnels cart item prices
				remove_action( 'woocommerce_before_calculate_totals', array( $cartflows_markup, 'custom_price_to_cart_item' ), 9999 );
			}
		}
	}


	/**
	 * Init necessary actions related Checkout step
	 */
	public function init_actions() {
		add_action( 'woocommerce_after_order_notes', [$this, 'checkout_shortcode_metas']);
		add_action( 'woocommerce_before_order_notes', [$this, 'mark_additional_fields_rendered'], 1 );
		// form-shipping.php only renders on carts that need a shipping address; without this
		// fallback a virtual cart lost the order notes and `woocommerce_after_order_notes`
		// (and with it every "After Customer Details" order bump). Render it at the end of
		// #customer_details: placed after that column it pushes the order review below the
		// form. Multi-step only fires the WooCommerce hook; the rendered flag stops a repeat.
		add_action( 'wpfunnels/after_customer_details', [$this, 'maybe_render_additional_fields'], 15 );
		add_action( 'woocommerce_checkout_after_customer_details', [$this, 'maybe_render_additional_fields'], 15 );
		add_action( 'woocommerce_checkout_after_customer_details', [$this, 'maybe_render_checkout_metas'], 20 );
		$this->display_coupon_field();
		$this->enable_checkout_hook();

		if ( Wpfnl_functions::check_if_this_is_step_type( 'checkout' ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'load_checkout_step_scripts' ) );
		}
	}


	/**
	 * Load script/styles related to checkout step
	 *
	 * @since 3.1.3
	 */
	public function load_checkout_step_scripts() {
		$this->load_google_map_api_scripts();
		$this->load_tokenization_form_script();
	}


	/**
	 * Load WooCommerce's saved payment method (tokenization) script on checkout steps.
	 *
	 * WooCommerce enqueues `woocommerce-tokenization-form` from inside
	 * WC_Payment_Gateway::payment_fields(). On a funnel checkout the payment box is often
	 * rendered for the first time by wc-ajax=update_order_review, where wp_enqueue_script()
	 * is a no-op, so the saved payment method markup arrives without the script that selects
	 * "Use a new payment method". Stripe's UPE script then reads the unchecked
	 * #wc-stripe-payment-token-new radio as "customer picked a saved card", never creates a
	 * PaymentMethod, and the order is placed with an empty wc-stripe-payment-method field.
	 *
	 * Enqueueing it up front on every checkout step keeps the AJAX rendered markup working.
	 *
	 * @since 3.13.2
	 */
	private function load_tokenization_form_script() {
		if ( ! Wpfnl_functions::is_wc_active() || ! function_exists( 'WC' ) ) {
			return;
		}

		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : [];

		foreach ( $gateways as $gateway ) {
			if ( 'yes' === $gateway->enabled && $gateway->supports( 'tokenization' ) ) {
				// Also localises wc_tokenization_form_params, which the script reads.
				$gateway->tokenization_script();
				break;
			}
		}
	}


	/**
	 * Load google map places script on checkout page
	 *
	 * @since 3.1.3
	 */
	public function load_google_map_api_scripts() {
		$google_map_api_key = Wpfnl_functions::get_google_map_api_key();
		if ( !$google_map_api_key ) {
			return;
		}

		if( !Wpfnl_functions::validate_google_places_api_key($google_map_api_key) ){
			return;
		}

		wp_enqueue_script(
			'wpfnl-google-places-api',
			'https://maps.googleapis.com/maps/api/js?key=' . $google_map_api_key . '&libraries=places',
			array(),
			WPFNL_VERSION,
			true
		);

		wp_enqueue_script(
			'wpfnl-google-places',
			WPFNL_DIR_URL.'public/assets/js/google-places-auto-complete.js',
			array( 'wpfnl-google-places-api' ),
			WPFNL_VERSION,
			true
		);

	}


	/**
	 * Enable checkout hook
	 */
	private function enable_checkout_hook(){

		if ( Wpfnl_functions::check_if_this_is_step_type('checkout') ) {

			if( is_plugin_active( 'woocommerce-german-market/WooCommerce-German-Market.php' )){
				add_action( 'woocommerce_checkout_order_review','woocommerce_checkout_payment' );
			}
		}
	}


	/**
	 * Save checkout metas
	 *
	 * @param $order_id
	 * @param $posted
	 *
	 * @since 1.0.0
	 */
	public function save_checkout_fields( $order_id, $posted )
	{
		if ( ! isset( $_POST['_wpfunnels_checkout_id'] ) || ! Wpfnl_functions::is_wc_active() ) {
			return;
		}

		$checkout_id = sanitize_text_field( wp_unslash( $_POST['_wpfunnels_checkout_id'] ) );
		$funnel_id   = isset( $_POST['_wpfunnels_funnel_id'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpfunnels_funnel_id'] ) ) : '';

		// The step and funnel ids are form values. Link the order to a funnel step
		// only when it is the checkout page this session loaded, in its own funnel;
		// otherwise it stays an ordinary WooCommerce order.
		if ( ! Wpfnl_functions::is_expected_checkout( $checkout_id, $funnel_id ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || is_wp_error( $order ) ) {
			return;
		}

		$unique_identifier = isset( $_POST['_wpfunnels_order_unique_identifier'] ) ? wc_clean( sanitize_text_field( wp_unslash( $_POST['_wpfunnels_order_unique_identifier'] ) ) ) : '';

		// Order bumps the shopper ticked, as the form posts them.
		$bump_products = array();
		$bump_settings = get_post_meta( $checkout_id, 'order-bump-settings', true );
		if ( is_array( $bump_settings ) ) {
			foreach ( array_keys( $bump_settings ) as $key ) {
				if ( isset( $_POST[ '_wpfunnels_order_bump_product_' . $key ] ) ) {
					$bump_products[] = wc_clean( sanitize_text_field( wp_unslash( $_POST[ '_wpfunnels_order_bump_product_' . $key ] ) ) );
				}
			}
		}

		self::link_order_to_funnel( $order, $checkout_id, $funnel_id, $unique_identifier, $bump_products );
	}


	/**
	 * Link an order to the funnel checkout step it was placed on.
	 *
	 * Saves the funnel meta, marks order bump lines, applies the step discount,
	 * remembers the order in the session and fires `wpfunnels/funnel_order_placed`.
	 * Shared by the classic checkout form and Store API (Checkout block, express
	 * payment) orders; the caller has already checked the step is this session's.
	 *
	 * @param \WC_Order $order             Order.
	 * @param int|string $checkout_id       Checkout step ID.
	 * @param int|string $funnel_id         Funnel ID.
	 * @param string     $unique_identifier Order unique identifier, if the form sent one.
	 * @param array      $bump_products     Product or variation IDs of the order bumps taken.
	 *
	 * @return void
	 * @since 3.13.12
	 */
	public static function link_order_to_funnel( $order, $checkout_id, $funnel_id, $unique_identifier = '', $bump_products = array() ) {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$order_id = $order->get_id();

		$order->update_meta_data( '_wpfunnels_checkout_id', wc_clean( $checkout_id ) );

		if ( $funnel_id ) {
			$order->update_meta_data( '_wpfunnels_funnel_id', $funnel_id );
			$order->update_meta_data( '_wpfunnels_order', 'yes' );
		}

		if ( '' !== (string) $unique_identifier ) {
			$order->update_meta_data( '_wpfunnels_order_unique_identifier', $unique_identifier );
		}

		$ob_products = array();
		foreach ( (array) $bump_products as $ob_product_id ) {
			$order->update_meta_data( '_wpfunnels_order_bump_product', $ob_product_id );
			foreach ( $order->get_items() as $order_item ) {
				$product_id = $order_item->get_variation_id() ? $order_item->get_variation_id() : $order_item->get_product_id();
				if ( (int) $ob_product_id === (int) $product_id ) {
					$ob_products[] = $ob_product_id;
					$order_item->update_meta_data( '_wpfunnels_order_bump', 'yes' );
					$order_item->save();
				}
			}
		}
		if ( ! empty( $ob_products ) ) {
			$order->update_meta_data( '_wpfunnels_order_bump_products', array_values( array_unique( $ob_products ) ) );
		}

		// Single save for all meta accumulated above.
		$order->save();

		if ( ! $funnel_id ) {
			return;
		}

		$helper            = CheckoutHelper::getInstance();
		$discount_instance = new WpfnlDiscount();
		$is_time_bound     = $discount_instance->maybe_time_bound_discount( $checkout_id );

		if ( ! $is_time_bound || $discount_instance->maybe_validate_discount_time( $checkout_id ) ) {
			$discount      = $discount_instance->get_discount_settings( $checkout_id );
			$main_products = $helper->get_main_products( $checkout_id, $funnel_id );

			$variable_product_check  = $helper->variable_product_check( $order->get_items(), $main_products, false );
			$main_products           = isset( $variable_product_check['main_products'] ) ? $variable_product_check['main_products'] : $main_products;
			$is_main_product_in_cart = isset( $variable_product_check['is_main_product_in_cart'] ) ? $variable_product_check['is_main_product_in_cart'] : false;
			$is_regular              = isset( $discount['discountOptions'], $discount['discountapplyto'] )
				&& 'original' !== $discount['discountOptions']
				&& 'sale' !== $discount['discountapplyto'];

			$total = $helper->get_step_products_subtotal( $checkout_id, $funnel_id, $is_regular );
			$helper->apply_discount_and_update_total( $order, $total, $discount, $is_main_product_in_cart );
		}

		if ( function_exists( 'WC' ) && WC()->session ) {
			$user_id                = $order->get_user_id();
			$orders                 = array( $checkout_id => $order_id );
			WC()->session->set( 'wpfnl_orders_' . $user_id . '_' . $funnel_id, $orders );
		}

		Wpfnl_functions::mark_order_owned_by_session( $order_id );

		/**
		 * Fires after a funnel order is placed.
		 *
		 * @since 1.0.0
		 *
		 * @param int    $order_id    The ID of the order.
		 * @param string $funnel_id   The ID of the funnel.
		 * @param string $checkout_id The checkout step ID associated with the order.
		 */
		do_action( 'wpfunnels/funnel_order_placed', $order_id, $funnel_id, $checkout_id );
	}


	/**
	 * Automatically add products to funnel checkout
	 *
	 * @throws \Exception
	 *
	 * @since 1.0.0
	 */
    public function initialize_cart_data() {
        global $post;

		// Never reset the cart on AJAX requests (add_to_cart, get_refreshed_fragments, update_order_review,
		// checkout, gateway endpoints...). The cart is set up when the checkout step page loads. On wc-ajax
		// the global $post is the front page, so a checkout step used as the homepage replaced the shopper's
		// cart on every shop AJAX call, and reset a chosen quantity on its own order review refresh.
		if ( wp_doing_ajax() || isset( $_REQUEST['wc-ajax'] ) ) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

        if(
            is_admin()
            || isset( $_GET[ 'removed_item' ] )
            || !$post
        ) {
            return;
        }

		if(!Wpfnl_functions::is_wc_active() ){
			return;
		}

		$checkout_id = $post->ID;

		// This session is on this funnel checkout: its posted step id is trusted
		// for the step discount only when it matches.
		if ( Wpfnl_functions::check_if_this_is_step_type_by_id( $checkout_id, 'checkout' ) && Wpfnl_functions::check_if_this_is_step_type( 'checkout' ) ) {
			Wpfnl_functions::remember_checkout_step( $checkout_id );

			// A checkout step is per shopper, like WooCommerce's checkout page, but page
			// caches only know that page. Served from a cache, this code never runs, the
			// session never learns the step, and the order is not linked to the funnel
			// (no offers, no funnel thank-you page, no step discount).
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			if ( ! headers_sent() ) {
				nocache_headers();
			}
		}

        // Returns if the post id is not funnel checkout type.
        if(
            !Wpfnl_functions::check_if_this_is_step_type_by_id( $checkout_id, 'checkout' )
            || !Wpfnl_functions::check_if_this_is_step_type( 'checkout' )
			|| Wpfnl_functions::is_orderbump_clicked_from_post_data()
			|| Wpfnl_functions::is_checkoutify_orderbump_clicked_from_post_data()
			|| Wpfnl_functions::is_product_option_from_post_data()
			|| Wpfnl_functions::is_variation_selected_from_post_data()
			|| Wpfnl_functions::maybe_select_quantity_from_post_data()
			|| Wpfnl_functions::is_order_bump_already_accepted_from_cookie( $checkout_id )
			// || Wpfnl_functions::is_coupon_applied_from_post_data()
        ) {
            return;
        }


        $funnel_id = get_post_meta( $checkout_id, '_funnel_id', true );

        // Returns in case of invalid funnel id or if the funnel id is `lms` type.
        if( !$funnel_id || 'lms' === get_post_meta( $funnel_id, '_wpfnl_funnel_type', true ) ) {
            return;
        }

        $this->render_express_checkout( $checkout_id );

        // Bumps accepted on another checkout leave the cart with this reset.
        Wpfnl_functions::clear_order_bump_cookie();

        $this->add_funnel_products_to_cart( $checkout_id, $funnel_id );
    }


    /**
     * "Use same address for billing": copy the shipping address into billing on the server.
     *
     * The funnel checkout shows the shipping address and hides billing behind that box. The
     * script copies the values as the buyer types, but only on the page; doing it here too makes
     * the order right without JavaScript and for every field that has a shipping twin (extra
     * fields included). Billing-only fields are left as posted.
     *
     * @param array $data Posted checkout data.
     *
     * @return array
     * @since 3.13.10
     */
    public function copy_shipping_to_billing( $data ) {
        if ( ! is_array( $data ) || empty( $_POST['billing_same_as_shipping'] ) || ! Wpfnl_functions::get_checkout_id_from_post_data() ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce.
            return $data;
        }

        foreach ( $data as $key => $value ) {
            if ( 0 !== strpos( $key, 'shipping_' ) ) {
                continue;
            }
            $billing_key = 'billing_' . substr( $key, strlen( 'shipping_' ) );
            if ( array_key_exists( $billing_key, $data ) ) {
                $data[ $billing_key ] = $value;
            }
        }

        return $data;
    }


    /**
     * Use the "Customer information" heading set on the checkout widget.
     *
     * The widget saves it on the checkout step, so it holds when the checkout
     * refreshes over AJAX as well as when the page renders. Empty keeps the
     * translated default.
     *
     * @param string $text Heading.
     * @return string
     *
     * @since 3.13.5
     */
    public function filter_customer_info_heading( $text ) {
        $checkout_id = Wpfnl_functions::get_checkout_id_from_post( $_POST );
        if ( ! $checkout_id ) {
            $checkout_id = get_the_ID();
        }

        $heading = $checkout_id ? trim( (string) get_post_meta( $checkout_id, '_wpfnl_customer_info_heading', true ) ) : '';

        return '' !== $heading ? $heading : $text;
    }


    /**
     * Fill the cart with a funnel checkout step's products.
     *
     * Empties the cart (except for a store checkout), then adds the step's
     * products at the funnel's price type and its coupons. Used for the
     * funnel checkout page and to render the checkout in the Elementor editor.
     *
     * @param int|string $checkout_id Checkout step ID.
     * @param int|string $funnel_id   Funnel ID.
     *
     * @throws \Exception
     *
     * @since 3.13.5
     */
    public function add_funnel_products_to_cart( $checkout_id, $funnel_id ) {
        /**
         * Filter hook to modify funnel products
         *
         * @param array $product_array Products selected for funnel checkout.
         * @param string|int $funnel_id Funnel ID.
         * @param string|int $checkout_id Checkout ID.
         *
         * @since 2.7.11
         */
        $product_array = apply_filters(
            'wpfunnels/funnel_products',
            get_post_meta( $checkout_id, '_wpfnl_checkout_products', true ),
            $funnel_id,
            $checkout_id
        );

		/**
		 * This line of code applies a filter to determine if initiating a funnel checkout is allowed.
		 *
		 * @param bool $is_allow The current value indicating if initiating a funnel checkout is allowed.
		 * @param int $funnel_id The ID of the funnel being checked.
		 * @return bool The filtered value indicating if initiating a funnel checkout is allowed.
		 *
		 * @since 3.3.2
		 */
		$is_allow = apply_filters('wpfunnels/allow_initiate_funnel_checkout', true, $funnel_id );
		if( !$is_allow ){
			return;
		}

		$is_store_checkout = 'store_checkout' === get_post_meta( $funnel_id, '_wpfnl_funnel_type', true );

		if( !$is_store_checkout ) {
			\WC()->cart->empty_cart();
		}

        if( !$is_store_checkout && ( !is_array( $product_array ) || empty( $product_array[ 0 ][ 'id' ] ) )) {
            wc_clear_notices();
            wc_add_notice( __( 'No product is added to the funnel. Please add product from checkout step settings.', 'wpfnl' ), 'error' );
            return;
        }
		$price_type = $this->get_product_price_type( $funnel_id, $checkout_id );

        if( $product_array && is_array( $product_array )) {
            // Product options "select one": the buyer picks one product, so start with the first.
            $product_array = $this->limit_to_selectable_product( $product_array, $checkout_id );
            foreach( $product_array as $product ) {
                $this->add_funnel_product_to_cart( $product, $funnel_id, $checkout_id, $price_type );
            }
        }

        //Add coupons for funnel checkout.
        $this->add_coupons( $checkout_id );

		/**
		 * After initialize funnels checkout
		 *
		 * This hook will trigger in checkout page
		 *
		 * @param init $funnel_id Funnel ID
		 *
		 * @since 2.7.19
		 */
		do_action( 'wpfunnels/after_init_checkout', $funnel_id );
    }


    /**
     * Add one checkout step product to the cart the way the funnel checkout does: variable
     * products get a buyable variation, and the funnel price data (custom price, product
     * type) is attached so the step's discount applies.
     *
     * Used to fill the funnel checkout and by the product options switcher.
     *
     * @param array      $product     Step product data (id, quantity, optional variation_id / funnel_id).
     * @param int|string $funnel_id   Funnel ID.
     * @param int|string $checkout_id Checkout step ID.
     * @param string     $price_type  Funnel price type; looked up when empty.
     *
     * @return bool Whether the product was handed to the cart.
     * @since 3.13.10
     */
    public function add_funnel_product_to_cart( $product, $funnel_id, $checkout_id, $price_type = '' ) {
        if ( ! isset( $product['id'], $product['quantity'] ) ) {
            return false;
        }
        if ( isset( $product['funnel_id'] ) && (int) $funnel_id !== (int) $product['funnel_id'] ) {
            return false;
        }
        if ( ! $price_type ) {
            $price_type = $this->get_product_price_type( $funnel_id, $checkout_id );
        }

        $product_id = ! empty( $product['variation_id'] ) ? $product['variation_id'] : $product['id'];
        $quantity   = $product['quantity'];
        $_product   = $product_id ? wc_get_product( $product_id ) : null;

        if ( ! $_product instanceof \WC_Product ) {
            return false;
        }

        if ( 'variable' === $_product->get_type() || 'variable-subscription' === $_product->get_type() ) {
            $this->add_default_variation( $product_id, $_product, $quantity, $price_type );
            return true;
        }

        $product_type = $_product->get_type();

        if ( 'variation' === $product_type || 'subscription_variation' === $product_type ) {
            $is_perfect_variation = Wpfnl_functions::is_perfect_variations( $product_id );
            $type                 = empty( $is_perfect_variation['status'] ) ? 'single-variation' : 'variation';
            $this->add_variaiton_product_in_cart( $product_id, $quantity, $price_type, $type, [], null );
            return true;
        }

        $product_object = $_product;

        if ( is_a( $product_object, 'WC_Product_Bundle' ) ) {
            if ( $price_type == 'original' || $price_type == 'sale' ) {
                $custom_data = [
                    'custom_price' => $product_object->get_bundle_price( 'min' ) || 0 == $product_object->get_bundle_price( 'min' ) ? $product_object->get_bundle_price( 'min' ) : $product_object->get_bundle_regular_price( 'min' ),
                    'product_type' => $product_type,
                ];
            } else {
                $custom_data = [
                    'custom_price' => $product_object->get_bundle_regular_price( 'min' ) ? $product_object->get_bundle_regular_price( 'min' ) : $product_object->get_bundle_price( 'min' ),
                    'product_type' => $product_type,
                ];
            }
            $is_bundle_exist = true;
        } else {
            $is_bundle_exist = false;
            if ( $price_type == 'original' || $price_type == 'sale' ) {
                $custom_data = [
                    'custom_price' => $this->get_product_base_price( $product_object ),
                    'product_type' => $product_type,
                ];
            } else {
                $custom_data = [
                    'custom_price' => get_post_meta( $product_id, '_regular_price', true ) ? get_post_meta( $product_id, '_regular_price', true ) : get_post_meta( $product_id, '_price', true ),
                    'product_type' => $product_type,
                ];
            }
        }

        /**
         * Apply filters to modify the product price data.
         *
         * @param float $custom_price The custom price of the product.
         * @return float The modified custom price.
         *
         * @since 3.1.2
         */
        $custom_data['custom_price'] = apply_filters( 'wpfunnels/modify_main_product_price_data', $custom_data['custom_price'] );
        if ( wp_doing_ajax() && $is_bundle_exist ) {
            $custom_data = [];
        }
        if ( 'composite' === $product_object->get_type() ) {
            $is_regular = $price_type == 'original' || $price_type == 'sale' ? false : true;
            Wpfnl_functions::add_composite_product_to_cart_with_defaults( $product_id, $quantity, $is_regular );
        } else {
            WC()->cart->add_to_cart( $product_id, $quantity, '', array(), $custom_data );
        }

        return true;
    }


    /**
     * With product options set to "select one", keep only the first step product.
     *
     * @param array      $product_array Step products.
     * @param int|string $checkout_id   Checkout step ID.
     *
     * @return array
     * @since 3.13.10
     */
    private function limit_to_selectable_product( $product_array, $checkout_id ) {
        $options = get_post_meta( $checkout_id, '_wpfnl_checkout_product_options', true );
        if ( ! is_array( $options ) || 'yes' !== ( isset( $options['isEnabled'] ) ? $options['isEnabled'] : '' ) || 'select_one' !== ( isset( $options['condition'] ) ? $options['condition'] : '' ) ) {
            return $product_array;
        }
        foreach ( $product_array as $product ) {
            if ( ! empty( $product['id'] ) ) {
                return array( $product );
            }
        }
        return $product_array;
    }

	public function add_bundle_product_in_cart( $product_id,$quantity, $custom_data , $bundled_items_data ){
		/**
		 * Apply filters to modify the product price data.
		 *
		 * @param float $custom_price The custom price of the product.
		 * @return float The modified custom price.
		 *
		 * @since 3.1.2
		 */
		$custom_data['custom_price'] = apply_filters( 'wpfunnels/modify_main_product_price_data', $custom_data['custom_price'] );


		WC()->cart->add_to_cart( $product_id, $quantity, '' , array(), $custom_data, $bundled_items_data );
	}


    /**
     * Checks if a variation is incomplete based on its attributes.
     *
     * @param int           $variation_id     The ID of the variation.
     * @param \WC_Product   $parent_product  (Optional) The parent product object. If not provided, it will be retrieved based on the variation ID.
     *
     * @return bool  True if the variation is incomplete, false otherwise.
     */
    private function is_variation_incomplete( $variation_id, $parent_product = null ) {
        if( !$parent_product ) {
            $parent_product = wc_get_product( $variation_id );
        }

        $var_product    = wc_get_product( $variation_id );
        $attributes     = $parent_product->get_attributes();
        $var_attributes = $var_product->get_attributes();

        return sizeof( $attributes ) !== sizeof( array_filter( $var_attributes ) );
    }


    /**
     * Adds coupons to the funnel checkout
     *
     * @param int|string $checkout_id Funnel checkout ID.
     *
     * @since 2.7.11
     */
    private function add_coupons( $checkout_id ) {
        $coupon = get_post_meta( $checkout_id, '_wpfnl_checkout_discount', true );
        if( is_array( $coupon ) && !empty( $coupon ) ) {
            $coupon = reset( $coupon );
        }
        WC()->session->set( 'order_bump_accepted', 'no' );

        if( !empty( $coupon ) ) {
            WC()->cart->add_discount( $coupon );
        }
    }

    /**
     * Renders express funnel checkout
     *
     * @param int|string $checkout_id Funnel checkout ID.
     *
     * @since 2.7.11
     */
    private function render_express_checkout( $checkout_id ) {
        // Only for express checkout
        if( \WPFunnels\Wpfnl_functions::is_wpfnl_pro_activated() && Wpfnl_functions::maybe_express_checkout( $checkout_id ) ) {
            remove_action( 'woocommerce_checkout_order_review', 'woocommerce_order_review' );
            add_filter( 'woocommerce_update_order_review_fragments', [ $this, 'wpfnl_express_checkout_shipping_table_update' ], 10, 1 );
        }
    }

    /**
     * Get the first id of available product variations by parent id
     *
     * @param int|string $parent_id Parent product id.
     *
     * @return int|string|null
     * @since 2.7.11
     */
    private function get_first_variation_id( $parent_id ) {
        $parent = wc_get_product( $parent_id );
        if ( ! $parent instanceof \WC_Product ) {
            return null;
        }

        // The first variation a buyer can actually buy: a disabled (private), out-of-stock or
        // unpriced first variation left the funnel checkout empty.
        foreach ( $parent->get_children() as $child_id ) {
            $variation = wc_get_product( $child_id );
            if ( $variation && 'publish' === $variation->get_status() && $variation->is_purchasable() && $variation->is_in_stock() ) {
                return $child_id;
            }
        }
        return null;
    }

	/**
	 * Get the product price to store as the funnel cart item custom price.
	 *
	 * The price is read in 'edit' context, i.e. the raw store (base) currency value,
	 * because it is later re-applied with set_price() and then read back through the
	 * price getters. Reading it in 'view' context would store a price that is already
	 * converted by a multi-currency switcher (e.g. WooPayments Multi-Currency) and it
	 * would get converted a second time on the checkout refresh.
	 *
	 * @param \WC_Product $product Product or variation.
	 *
	 * @return string
	 * @since 3.13.4
	 */
	private function get_product_base_price( \WC_Product $product ) {
		$price = $product->is_on_sale() ? $product->get_sale_price( 'edit' ) : $product->get_regular_price( 'edit' );
		return '' !== $price ? $price : $product->get_price( 'edit' );
	}

    /**
     * Add default variation to funnel checkout
     *
     * @param string|int $product_id Variable parent ID.
     * @param \WC_Product $product Variable parent product.
     * @param string|int $quantity Product quantity.
     *
     * @return void
     * @since 2.7.11
     * @throws \Exception
     */
    private function add_default_variation( $product_id, \WC_Product $product, $quantity, $price_type ) {
        $attributes          = $product->get_attributes();
        $variation_id        = null;
        $default_variation   = $product->get_default_attributes();
        $formatted_variation = [];

        if( sizeof( $attributes ) === sizeof( $default_variation ) ) {
            $formatted_variation = $this->get_formatted_variation( $default_variation );
            if( !empty( $formatted_variation ) ) {
                $variation_id = ( new \WC_Product_Data_Store_CPT() )->find_matching_product_variation(
                    $product,
                    $formatted_variation
                );
            }
        }
        else {
            $variation_id = $this->get_first_variation_id( $product_id );
        }

        if( $variation_id ) {
            $this->add_variaiton_product_in_cart( $variation_id, $quantity, $price_type, 'variable', $formatted_variation, $product);
        }
    }

    /**
     * Adds a variation product to the cart.
     *
     * @param int           $variation_id        The ID of the variation.
     * @param int           $quantity            The quantity of the product to add to the cart.
     * @param array         $formatted_variation The formatted variation array with attribute keys and values.
     * @param \WC_Product   $parent_product      (Optional) The parent product object. If not provided, it will be retrieved based on the variation ID.
     *
     * @return void
     * @since 2.7.11
     */
    private function add_variaiton_product_in_cart( $variation_id, $quantity, $price_type, $product_type, $formatted_variation = [], $parent_product = null ) {
        if( !$quantity || !$variation_id ) {
            return;
        }

        $variation_object = wc_get_product( $variation_id );
        $parent_id = $variation_object->get_parent_id();
        if( !$parent_product ) {
            $parent_product = wc_get_product( $parent_id );
        }

        if( empty( $formatted_variation ) ) {
            $is_var_incomplete   = $this->is_variation_incomplete( $variation_id, $parent_product );
            $formatted_variation = $is_var_incomplete ? $this->get_complete_variation_format( $variation_id, $parent_product ) : $formatted_variation;
        }
		$custom_data = [];
		if( $price_type == 'original' ||  $price_type == 'sale' ){
			$custom_data = [
				'custom_price' 	=> $this->get_product_base_price( $variation_object ),
				'product_type'  => $product_type
			];
		}else{
			$custom_data = [
				'custom_price' 	=> get_post_meta($variation_id, '_regular_price', true) ? get_post_meta($variation_id, '_regular_price', true) : get_post_meta($variation_id, '_price', true),
				'product_type'  => $product_type
			];

		}

		/**
		 * Apply filters to modify the product price data.
		 *
		 * @param float $custom_price The custom price of the product.
		 * @return float The modified custom price.
		 *
		 * @since 3.1.2
		 */
		$custom_data['custom_price'] = apply_filters( 'wpfunnels/modify_main_product_price_data', $custom_data['custom_price'] );

        WC()->cart->add_to_cart( $parent_id, $quantity, $variation_id, $formatted_variation, $custom_data );
    }



    /**
     * Formats the variation attributes into a formatted variation array.
     *
     * @param array  $var_attributes  The variation attributes.
     *
     * @return array  The formatted variation array with attribute keys and values.
     * @since 2.7.11
     */
    private function get_formatted_variation( array $var_attributes ) {
        $formatted_variation = [];

        foreach( $var_attributes as $key => $value ) {
            $formatted_variation[ "attribute_{$key}" ] = $value;
        }
        return $formatted_variation;
    }

    /**
     * Retrieves the complete variation format for a given variation ID and parent product.
     *
     * @param int           $variation_id     The variation ID.
     * @param \WC_Product   $parent_product  (Optional) The parent product object. If not provided, it will be retrieved based on the variation ID.
     *
     * @return array  The formatted variation array with attribute keys and values.
     * @since 2.7.11
     */
    private function get_complete_variation_format( $variation_id, $parent_product = null ) {
        if( !$variation_id ) {
            return [];
        }
        if( !$parent_product ) {
            $parent_product = wc_get_product( $variation_id );
        }
        $var_product    = wc_get_product( $variation_id );
        $var_attributes = $var_product instanceof \WC_Product ? $var_product->get_attributes() : [];
        $formatted_variation = [];

        foreach( $var_attributes as $key => $value ) {
            $value = '' !== (string) $value ? $value : $this->get_first_attribute_slug( $key, $parent_product );
            $formatted_variation[ "attribute_{$key}" ] = $value;
        }
        return $formatted_variation;
    }

    /**
     * The first value WooCommerce accepts for a variation attribute of a product.
     *
     * @param string       $key      The attribute key (e.g. "pa_color" or "colour").
     * @param \WC_Product  $product  The variable (parent) product.
     *
     * @return string
     * @since 3.13.10
     */
    private function get_first_attribute_slug( $key, \WC_Product $product ) {
        // WooCommerce only accepts one of the attribute's slugs for an "any" attribute: the term
        // slug for a taxonomy attribute ("dark-blue"), the option as entered for a custom one
        // ("Blue"). A lower-cased display value failed with "Invalid value posted".
        $attributes = $product->get_attributes();
        if ( isset( $attributes[ $key ] ) && $attributes[ $key ] instanceof \WC_Product_Attribute ) {
            $slugs = $attributes[ $key ]->get_slugs();
            if ( ! empty( $slugs ) ) {
                return (string) reset( $slugs );
            }
        }
        return strtolower( $this->get_first_attribute_value( $key, $product ) );
    }

    /**
     * Retrieves the first value of a specified attribute from a WooCommerce product.
     *
     * @param string       $key      The attribute key.
     * @param \WC_Product  $product  The WooCommerce product object.
     *
     * @return string  The first attribute value, or an empty string if not found.
     * @since 2.7.11
     */
    private function get_first_attribute_value( $key, \WC_Product $product ) {
        $attribute = $product->get_attribute( $key );
        if( strpos( $attribute, '|' ) ) {
            $attribute = explode( '|', $attribute );
        }
        else {
            $attribute = explode( ',', $attribute );
        }
        return !empty( $attribute[ 0 ] ) ? trim( $attribute[ 0 ] ) : '';
    }

    /*============*/

	/**
	 * Update shiiping markup for express checkout
	 *
	 * @since 2.4.18
	 */
	public function wpfnl_express_checkout_shipping_table_update( $fragments ) {
		ob_start();
		require WPFNL_DIR.'/woocommerce/templates/checkout/review-order.php';
		$woocommerce_shipping_methods = ob_get_clean();
		$fragments['.woocommerce-checkout-review-order-table'] = $woocommerce_shipping_methods;
		return $fragments;
	}

	/**
	 * Render content for wpfunnels_checkout shortcode
	 *
	 * @param $atts
	 *
	 * @return string
	 *
	 * @since 2.0.3
	 */
	public function render_checkout_shortcode($atts)
	{
		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			$atts
		);
		$checkout_id = intval($atts['id']);
		if (is_admin()) {
			if (0 === $checkout_id && isset($_POST['id'])) {
				$checkout_id = intval($_POST['id']);
			}
		}

		if (empty($checkout_id)) {
			global $post;
			if(is_object($post)) {
				$checkout_id = intval($post->ID);
			}
		}
		if(!$checkout_id) {
			return '';
		}
		$checkout_layout = Wpfnl_functions::get_checkout_layout($checkout_id);

		$floating_label = Wpfnl_functions::get_checkout_step_setting($checkout_id, 'wpfnl_floating_label', '');

		$output = '';
		ob_start();

		do_action('wpfunnels/before_gb_checkout_form', $checkout_id);

		$template_file = WPFNL_DIR . "public/modules/checkout/templates/checkout-template.php";
		include $template_file;

		do_action('wpfunnels/after_checkout_form', $checkout_id);

		$output .= ob_get_clean();
		return $output;

	}


	public function custom_price_to_cart_item($cart)
	{
		// Classic checkout refreshes through admin-ajax; the Checkout block through the Store API.
		$is_cart_refresh = wp_doing_ajax() || \WPFunnels\WooCommerce\Wpfnl_Block_Checkout::is_store_api_request();
		if ( $is_cart_refresh && WC()->session && ! WC()->session->__isset( 'reload_checkout' ) ) {
			foreach ($cart->cart_contents as $key => $value) {
				// No stored base price ('' when the product's price only exists through a filter,
				// e.g. a currency or price plugin): keep the product's own price. floatval( '' )
				// used to set the line to 0.
				if ( isset( $value['custom_price'] ) && ! is_numeric( $value['custom_price'] ) ) {
					continue;
				}
				if (isset($value['custom_price'])) {
					/**
					 * Filter the custom price applied to a funnel cart item during the
					 * update_order_review AJAX refresh.
					 *
					 * This callback overrides the cart item price at a very late priority
					 * (9999), i.e. after multi-currency switchers have already converted it.
					 * Compatibility layers can hook here to adjust the value, or return
					 * `false`/`null` to skip the override entirely and keep the converted price.
					 *
					 * @param float $custom_price The stored custom price for the cart item.
					 * @param array $value        The cart item.
					 * @param object $cart        The cart object.
					 *
					 * @since 3.12.7
					 */
					$custom_price = apply_filters( 'wpfunnels/checkout_ajax_custom_price', floatval($value['custom_price']), $value, $cart );

					if ( false === $custom_price || null === $custom_price ) {
						continue;
					}

					if ( null !== self::get_priced_line( $value['data'] ) ) {
						// Already priced by this callback earlier in the request and nothing changed it since.
						continue;
					}

					list( $custom_price, $rate ) = $this->convert_custom_price_for_line( $value['data'], floatval( $custom_price ) );
					$value['data']->set_price( $custom_price );
					self::$priced_lines[ spl_object_id( $value['data'] ) ] = array(
						'line'  => \WeakReference::create( $value['data'] ),
						'price' => (float) $value['data']->get_price( 'edit' ),
						'rate'  => $rate,
					);
				}
			}
		}
	}

	/**
	 * Cart line objects this module priced in the current request, keyed by spl_object_id():
	 * the object (weakly held, since PHP reuses an id once its object is freed), the price set
	 * and the currency rate used.
	 *
	 * @var array[]
	 * @since 3.13.10
	 */
	private static $priced_lines = array();

	/**
	 * What this module recorded when it priced a cart line object, or null when it hasn't, or
	 * something changed the line's price since.
	 *
	 * @param \WC_Product $product Cart line product.
	 *
	 * @return array|null
	 * @since 3.13.10
	 */
	private static function get_priced_line( \WC_Product $product ) {
		$line_id = spl_object_id( $product );
		if ( ! isset( self::$priced_lines[ $line_id ] ) ) {
			return null;
		}

		$entry = self::$priced_lines[ $line_id ];
		if ( $entry['line']->get() !== $product || (float) $product->get_price( 'edit' ) !== $entry['price'] ) {
			return null;
		}

		return $entry;
	}

	/**
	 * Whether the shopper sees a currency other than the store currency (a currency switcher is active).
	 *
	 * @return bool
	 * @since 3.13.10
	 */
	public static function is_foreign_currency() {
		return get_woocommerce_currency() !== get_option( 'woocommerce_currency' );
	}

	/**
	 * Convert a funnel line's store-currency price into the shopper's currency, the way the
	 * active currency switcher converts that line.
	 *
	 * Switchers work in one of three ways:
	 *  - early: set_price( converted ) in woocommerce_before_calculate_totals, before this runs.
	 *    The line's price no longer matches the product's stored price; use that rate.
	 *  - on read, for any price (e.g. CURCY): set_price( base ) is converted when read. Keep it.
	 *  - on read, but not a price changed with set_price() (e.g. Price Based on Country):
	 *    convert here with the rate the switcher gives the unchanged product.
	 *
	 * Only runs when the shopper's currency differs from the store currency, so price changes by
	 * other plugins in the store currency are still replaced as before.
	 *
	 * @param \WC_Product $product      Cart line product.
	 * @param float       $custom_price Funnel price in the store currency.
	 *
	 * @return array { 0: float price to set on the line, 1: float currency rate }
	 * @since 3.13.10
	 */
	private function convert_custom_price_for_line( \WC_Product $product, $custom_price ) {
		if ( ! self::is_foreign_currency() || $custom_price <= 0 ) {
			return array( $custom_price, 1.0 );
		}

		$early_rate = self::get_early_switcher_rate( $product );
		if ( null !== $early_rate ) {
			return array( $custom_price * $early_rate, $early_rate );
		}

		// Does the switcher convert a price set with set_price() when it is read?
		$product->set_price( $custom_price );
		$read_price = (float) $product->get_price();
		if ( abs( $read_price - $custom_price ) > 0.0001 ) {
			return array( $custom_price, $read_price / $custom_price );
		}

		$rate = self::get_product_currency_rate( $product );
		return array( $custom_price * $rate, $rate );
	}

	/**
	 * Rate an early switcher applied to a cart line with set_price(), or null if the line still
	 * has the product's stored price.
	 *
	 * @param \WC_Product $product Cart line product.
	 *
	 * @return float|null
	 * @since 3.13.10
	 */
	private static function get_early_switcher_rate( \WC_Product $product ) {
		$data    = $product->get_data();
		$stored  = isset( $data['price'] ) ? (float) $data['price'] : 0.0;
		$current = (float) $product->get_price( 'edit' );
		if ( $stored <= 0 || $current <= 0 || abs( $current - $stored ) <= 0.0001 ) {
			return null;
		}

		return $current / $stored;
	}

	/**
	 * Rate the active currency switcher gives a product: its displayed price over its stored
	 * price, read from a fresh copy so cart price changes don't count.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return float 1.0 in the store currency or when no rate can be read.
	 * @since 3.13.10
	 */
	public static function get_product_currency_rate( \WC_Product $product ) {
		if ( ! self::is_foreign_currency() ) {
			return 1.0;
		}

		$fresh = wc_get_product( $product->get_id() );
		if ( ! $fresh ) {
			return 1.0;
		}

		$stored    = (float) $fresh->get_price( 'edit' );
		$displayed = (float) $fresh->get_price();

		return $stored > 0 && $displayed > 0 ? $displayed / $stored : 1.0;
	}

	/**
	 * Rate between the store currency and the shopper's currency, taken from the cart lines.
	 *
	 * Used to convert store-currency amounts the switcher never sees: the step's fixed discount
	 * and the order bump's stored discount price.
	 *
	 * @return float 1.0 in the store currency or when no rate can be read.
	 * @since 3.13.10
	 */
	public static function get_cart_currency_rate() {
		if ( ! self::is_foreign_currency() || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return 1.0;
		}

		$products = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( isset( $item['data'] ) && $item['data'] instanceof \WC_Product ) {
				$products[] = $item['data'];
			}
		}

		foreach ( $products as $product ) {
			$entry = self::get_priced_line( $product );
			if ( null !== $entry ) {
				return $entry['rate'];
			}
		}

		foreach ( $products as $product ) {
			$rate = self::get_early_switcher_rate( $product );
			$rate = null !== $rate ? $rate : self::get_product_currency_rate( $product );
			if ( 1.0 !== $rate ) {
				return $rate;
			}
		}

		return 1.0;
	}

	/**
	 * Show the order bump's stored discount price (a store-currency amount) in the shopper's currency.
	 *
	 * WOOCS converts it in its own compatibility class.
	 *
	 * @param float|string $price Discount price in the store currency.
	 *
	 * @return float|string
	 * @since 3.13.10
	 */
	public static function convert_order_bump_display_price( $price ) {
		if ( ! is_numeric( $price ) || class_exists( 'WOOCS' ) ) {
			return $price;
		}

		$rate = self::get_cart_currency_rate();
		return 1.0 === $rate ? $price : (float) $price * $rate;
	}

	/**
	 * Auto apply coupon on funnel checkout
	 *
	 * @param object $cart_object
	 *
	 * @since 2.7.9
	 * @return void
	 */
	public function apply_auto_coupon($cart_object)
	{
		global $post;
		if( !$post ){
			return false;
		}
		$checkout_id = '';
		if ( wp_doing_ajax() || isset( $_GET['wc-ajax'] ) ) {
			$checkout_id = Wpfnl_functions::get_checkout_id_from_post($_POST);
		} else {
			$checkout_id = $post->ID;
		}
		if( $checkout_id ){
			$coupon = Wpfnl_functions::get_applied_coupon( $checkout_id );
			if( $coupon ){
				if ( WC()->cart->has_discount( $coupon ) ) return;
				WC()->cart->apply_coupon( $coupon );
				add_action( 'woocommerce_after_order_notes', [$this, 'add_coupon_field']);
				wc_print_notices();
			}
		}

	}

	public function render_order_bump_popup()
	{
		$step_id = get_the_ID();
		$order_bump = get_post_meta($step_id, 'order-bump', true);
		$order_bump_settings = get_post_meta($step_id, 'order-bump-settings', true);
		require_once WPFNL_DIR . 'public/modules/checkout/templates-style/order-bump-template-style3.php';
	}



	/**
	 * Insert helper hidden ids
	 *
	 * @since 1.0.0
	 */
	public function checkout_shortcode_metas()
	{
		if ($this->checkout_metas_rendered) {
			return;
		}

		if (Wpfnl_functions::check_if_this_is_step_type('checkout')) {
			global $post;
			$this->checkout_metas_rendered = true;
			$this->step_id = $post->ID;
			$step = new Wpfnl_Steps_Store_Data();
			$step->read($this->step_id);
			$this->funnel_id = $step->get_funnel_id();
			echo '<input type="hidden" class="input-hidden _wpfunnels_funnel_id" name="_wpfunnels_funnel_id" value="' . intval($this->funnel_id) . '">';
			echo '<input type="hidden" class="input-hidden _wpfunnels_checkout_id" name="_wpfunnels_checkout_id" value="' . intval($post->ID) . '">';
			echo '<input type="hidden" class="input-hidden _wpfunnels_order_unique_identifier" name="_wpfunnels_order_unique_identifier" value="' . uniqid() . '">';
			echo '<input type="hidden" class="input-hidden _wpfunnels_select_quantity" name="_wpfunnels_select_quantity" value="no">';
		}
	}


	/**
	 * Print the funnel hidden fields when the shipping section is skipped.
	 *
	 * The checkout layouts only run `woocommerce_checkout_shipping` when the cart
	 * needs a shipping address, so a cart holding only virtual/downloadable
	 * products never renders form-shipping.php and `woocommerce_after_order_notes`
	 * never fires. Without the hidden fields the placed order gets no funnel meta,
	 * and the customer lands on the WooCommerce order-received page instead of the
	 * funnel thankyou step.
	 *
	 * @since 3.13.2
	 */
	public function maybe_render_checkout_metas()
	{
		$this->checkout_shortcode_metas();
	}


	/**
	 * Record that the additional information block has rendered.
	 *
	 * Hooked as early as possible on `woocommerce_before_order_notes` so the
	 * fallback below knows form-shipping.php already produced the section.
	 *
	 * @since 3.13.2
	 */
	public function mark_additional_fields_rendered()
	{
		$this->additional_fields_rendered = true;
	}


	/**
	 * Render the additional information (order notes) block.
	 *
	 * WooCommerce ships this block inside form-shipping.php, which the checkout
	 * layouts only render when the cart needs a shipping address — so a cart of
	 * virtual/downloadable products lost the order notes field along with the
	 * `woocommerce_before_order_notes` / `woocommerce_after_order_notes` hooks that
	 * custom checkout fields rely on, and on shippable carts the block landed above
	 * the "Use same address for billing" toggle. Rendering it here, on
	 * `woocommerce_checkout_after_customer_details`, puts it after both address
	 * forms for every cart.
	 *
	 * @since 3.13.2
	 */
	public function maybe_render_additional_fields()
	{
		if ( $this->additional_fields_rendered ) {
			return;
		}

		// The update_order_review fragments have no global $post; they only run for a
		// WPFunnels checkout step, see wpfnl_update_checkout_fragments().
		if ( ! $this->rendering_checkout_fragments && ! Wpfnl_functions::check_if_this_is_step_type( 'checkout' ) ) {
			return;
		}

		if ( ! Wpfnl_functions::is_wc_active() || ! function_exists( 'WC' ) ) {
			return;
		}

		$checkout = WC()->checkout();
		if ( ! $checkout ) {
			return;
		}

		$this->additional_fields_rendered = true;
		?>
		<div class="woocommerce-additional-fields">
			<?php do_action( 'woocommerce_before_order_notes', $checkout ); ?>

			<?php if ( apply_filters( 'woocommerce_enable_order_notes_field', 'yes' === get_option( 'woocommerce_enable_order_comments', 'yes' ) ) ) : ?>
				<h3><?php esc_html_e( 'Additional information', 'woocommerce' ); ?></h3>

				<div class="woocommerce-additional-fields__field-wrapper">
					<?php foreach ( $checkout->get_checkout_fields( 'order' ) as $key => $field ) : ?>
						<?php woocommerce_form_field( $key, $field, $checkout->get_value( $key ) ); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php do_action( 'woocommerce_after_order_notes', $checkout ); ?>
		</div>
		<?php
	}


	/**
	 * Insert helper hidden ids
	 *
	 * @since 1.0.0
	 */
	public function add_coupon_field()
	{
		if (Wpfnl_functions::check_if_this_is_step_type('checkout')) {
			echo '<input type="hidden" class="input-hidden _wpfunnels_funnel_id" name="_wpfunnels_auto_coupon" value="yes">';
		}
	}


	/**
	 * Next step button ajax
	 *
	 * @since 1.0.0
	 */
	public function wpfnl_next_button_ajax()
	{
		// Guests can call this: it fires wpfunnels/trigger_cta (CTA stats, automations).
		if ( ! check_ajax_referer( 'wpfnl', 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'wpfnl' ) ), 403 );
		}


		$step_id 	= sanitize_text_field($_POST['step_id']);
		$funnel_id 	= get_post_meta($step_id, '_funnel_id', true);
		$parent_step_id = get_post_meta($step_id, '_parent_step_id', true);
		$step_id= $parent_step_id ? $parent_step_id : $step_id;
		$next_step 				= Wpfnl_functions::get_next_conditional_step( $funnel_id, $step_id );
		$url 	= isset($_POST['url']) ? $_POST['url'] : '';
		$parts = parse_url($url);
		$query = [];
		if( isset($parts['query']) ){
			parse_str($parts['query'], $query);
		}

		$next_step       = apply_filters( 'wpfunnels/next_step_data', $next_step );

		if ( $next_step ) {

			$custom_url = Wpfnl_functions::custom_url_for_thankyou_page( $next_step['step_id'] );
            if( $custom_url ){
                $response =  $custom_url;
            }else{
				$redirect_url = add_query_arg( $this->prepare_query_param($query), get_the_permalink($next_step['step_id']));
				if ($redirect_url) {
					$response = $redirect_url;
				} else {
					$response = 'error';
				}
			}

			ob_start();
			do_action( 'wpfunnels/trigger_cta', $step_id, $funnel_id );
			ob_get_clean();

			wp_send_json($response);
		}
		return false;
	}


	/**
	 * Check if an email exists and return CartFlows-compatible response shape.
	 *
	 * @return void
	 */
	public function wpfnl_check_email_exists() {

		if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'wpfnl' ) ) {
			wp_send_json_error(
				array(
					'success'          => false,
					'is_login_allowed' => false,
					'msg'              => __( 'Invalid request.', 'wpfnl' ),
				)
			);
		}

		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

		if ( empty( $email ) || ! is_email( $email ) ) {
			wp_send_json_success(
				array(
					'success'          => false,
					'is_login_allowed' => 'yes' === get_option( 'woocommerce_enable_checkout_login_reminder' ),
					'msg'              => __( 'Invalid email address.', 'wpfnl' ),
				)
			);
		}

		$is_login_allowed = 'yes' === get_option( 'woocommerce_enable_checkout_login_reminder' );

		// This endpoint is unauthenticated, so it must not become an account
		// enumeration oracle. Only reveal whether an email has an account when
		// the checkout login prompt is actually enabled (the one flow that needs
		// the answer); otherwise report "not found" without touching the user table.
		$email_exists = $is_login_allowed ? (bool) email_exists( $email ) : false;

		wp_send_json_success(
			array(
				'success'          => $email_exists,
				'is_login_allowed' => $is_login_allowed,
				'msg'              => $email_exists ? __( 'Email exists', 'wpfnl' ) : __( 'Email not exist', 'wpfnl' ),
			)
		);
	}


	/**
	 * Log a returning customer in from the modern checkout layouts.
	 *
	 * Posted by the Login button in the customer-info section with the
	 * billing email (or username) and the password typed in the password row.
	 * Uses wp_signon(), so login security plugins hooked into WordPress
	 * authentication still apply.
	 *
	 * @return void
	 * @since  3.13.8
	 */
	public function wpfnl_customer_login() {
		$nonce = isset( $_POST['security'] ) ? sanitize_text_field( wp_unslash( $_POST['security'] ) ) : '';

		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wpfnl' ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page and try again.', 'wpfnl' ) ) );
		}

		if ( 'yes' !== get_option( 'woocommerce_enable_checkout_login_reminder' ) ) {
			wp_send_json_error( array( 'message' => __( 'Logging in during checkout is not allowed.', 'wpfnl' ) ) );
		}

		if ( is_user_logged_in() ) {
			wp_send_json_success( array( 'message' => __( 'You are already logged in.', 'wpfnl' ) ) );
		}

		$username = isset( $_POST['username'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['username'] ) ) ) : '';
		$password = isset( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords are not sanitized.

		if ( '' === $username || '' === trim( $password ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter your email address and password.', 'wpfnl' ) ) );
		}

		$credentials = apply_filters(
			'woocommerce_login_credentials',
			array(
				'user_login'    => $username,
				'user_password' => $password,
				'remember'      => true,
			)
		);

		$user = wp_signon( $credentials, is_ssl() );

		if ( is_wp_error( $user ) ) {
			wp_send_json_error( array( 'message' => $this->get_customer_login_error_message( $user ) ) );
		}

		wp_set_current_user( $user->ID );

		wp_send_json_success( array( 'message' => __( 'You are now logged in.', 'wpfnl' ) ) );
	}


	/**
	 * Turn a failed wp_signon() into a short message for the checkout.
	 *
	 * Core's messages start with "Error:", end with a "Lost your password?"
	 * link that the checkout already shows beside the button, and suggest
	 * usernames in a field that asks for an email. Wrong password, unknown
	 * email and unknown username all get one message. Anything else, such as
	 * a lockout from a login security plugin, keeps its own text without the
	 * "Error:" prefix.
	 *
	 * @param \WP_Error $error Login error.
	 *
	 * @return string
	 * @since  3.13.8
	 */
	private function get_customer_login_error_message( $error ) {
		$generic = __( 'The email address or password is incorrect.', 'wpfnl' );

		if ( in_array( $error->get_error_code(), array( 'incorrect_password', 'invalid_username', 'invalid_email' ), true ) ) {
			return $generic;
		}

		if ( in_array( $error->get_error_code(), array( 'empty_password', 'empty_username' ), true ) ) {
			return __( 'Please enter your email address and password.', 'wpfnl' );
		}

		$message = preg_replace( '#^\s*<strong>[^<]*</strong>\s*#i', '', (string) $error->get_error_message() );
		$message = trim( wp_strip_all_tags( html_entity_decode( $message, ENT_QUOTES, get_bloginfo( 'charset' ) ) ) );

		return $message ? $message : $generic;
	}


	/**
	 * Text for the customer-info heading label once the entered email has no account.
	 *
	 * "Already have an account? Log in" makes no sense for a first-time buyer.
	 * When an account is required, tell them it is created with the order;
	 * otherwise return an empty string, which hides the label.
	 *
	 * @param \WC_Checkout $checkout WooCommerce checkout.
	 *
	 * @return string
	 * @since  3.13.8
	 */
	public function get_new_customer_login_label( $checkout ) {
		$label = '';

		if ( $checkout && $checkout->is_registration_enabled() && $checkout->is_registration_required() ) {
			$label = __( 'New here? Your account will be created when you place your order.', 'wpfnl' );
		}

		return (string) apply_filters( 'wpfunnels/modern_checkout_new_customer_login_label', $label, $checkout );
	}


	/**
	 * Prepare query param for redirect url
	 *
	 * @param String $name
	 * @param Array  $query
	 *
	 * @return Array
	 * @since  2.5.9
	 */
	private function prepare_query_param( $query ){
        $query_param = [];
		if( isset( $query['optin'], $query['uname'] ) ){
			$query_param['optin'] = $query['optin'];
			$query_param['uname'] = $query['uname'];
		}

		if( isset($query['wpfnl-order'], $query['wpfnl-key']) ){
			$query_param['wpfnl-order'] = $query['wpfnl-order'];
			$query_param['wpfnl-key'] = $query['wpfnl-key'];
		}

		/**
		 * Filter to change the query parameter of the redirect URL of funnel's steps.
		 * Returns the query parameter after applying the 'wpfunnels/prepare_query_param' filter.
		 *
		 * @param array $query_param
		 * @return array $query_param
		 *
		 * @since 3.4.13
		 */
		return apply_filters( 'wpfunnels/prepare_query_param', $query_param );
	}


	/**
	 * Calculate Discount.
     *
	 * @since 1.1.5
	 */
	public function calculate_custom_price($discount_type, $discount_value, $product_price)
	{
		$custom_price = $product_price;

		if (!empty($discount_type)) {
			if ('discount-percentage' === $discount_type) {
				if ( $discount_value > 0 && $discount_value <= 100) {
					$custom_price = $product_price - (($product_price * $discount_value) / 100);
				}else{
					$custom_price = $product_price;
				}
			} elseif ('discount-price' === $discount_type) {
				if ($discount_value > 0 && $product_price >= $discount_value ) {
					$custom_price = $product_price - $discount_value;
				}else{
					$custom_price = $product_price;
				}
			}
		}

		return number_format($custom_price, 2);
	}

	/**
	 * Swap a checkout item to the variation the buyer picked.
	 *
	 * Fired by the attribute selects Pro renders for an imperfect variation
	 * (one with "any" attributes) already in the cart. The request may only
	 * change that item: the product and variation must match a cart item, the
	 * picked attributes must resolve to a real variation of the same product,
	 * and the quantity comes from the cart rather than the request.
	 *
	 * @since 2.0.0
	 * @since 3.13.9 Verifies the nonce and limits the request to an item in the cart.
	 */
	public function wpfnl_update_variation(){

		if ( ! check_ajax_referer( 'wpfnl', 'security', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid request.', 'wpfnl' ) ], 403 );
		}

		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			wp_send_json_error( [ 'message' => __( 'Cart is not available.', 'wpfnl' ) ], 400 );
		}

		$variations = isset( $_POST['variations'] ) && is_array( $_POST['variations'] ) ? wp_unslash( $_POST['variations'] ) : []; //phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized below.
		$first      = isset( $variations[0] ) && is_array( $variations[0] ) ? $variations[0] : [];

		$product_id   = isset( $first['product_id'] ) ? absint( $first['product_id'] ) : 0;
		$variation_id = isset( $first['variation_id'] ) ? absint( $first['variation_id'] ) : 0;

		if ( ! $product_id || ! $variation_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid product.', 'wpfnl' ) ], 400 );
		}

		// The request may only change a variation that is already in the cart.
		$current_item_key = '';
		$quantity         = 0;
		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( absint( $cart_item['product_id'] ) === $product_id && absint( $cart_item['variation_id'] ) === $variation_id ) {
				$current_item_key = $cart_item_key;
				$quantity         = (int) $cart_item['quantity'];
				break;
			}
		}

		if ( ! $current_item_key || $quantity < 1 ) {
			wp_send_json_error( [ 'message' => __( 'This product is not in your cart.', 'wpfnl' ) ], 400 );
		}

		$parent  = wc_get_product( $product_id );
		$current = wc_get_product( $variation_id );

		if ( ! $parent || ! $current || ! $parent->is_type( [ 'variable', 'variable-subscription' ] ) || $current->get_parent_id() !== $product_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid product.', 'wpfnl' ) ], 400 );
		}

		// Keep the attributes the variation fixes; take the buyer's pick only for the "any" ones,
		// and only when it is one of the product's own options for that attribute.
		//
		// Pro's selects send lower-cased names ("dark blue", "yes please"), while the product holds
		// slugs for global attributes ("dark-blue") and the exact text for custom ones ("Yes Please"),
		// and WooCommerce only accepts those. So the pick is matched through sanitize_title() and the
		// product's own value is stored. get_variation_attributes() also keys custom attributes by
		// their display name ("Gift Wrap") where the variation uses the slug ("gift-wrap").
		$options = [];
		foreach ( $parent->get_variation_attributes() as $attribute_name => $attribute_options ) {
			foreach ( (array) $attribute_options as $option ) {
				$options[ sanitize_title( $attribute_name ) ][ sanitize_title( (string) $option ) ] = (string) $option;
			}
		}
		$formatted_variation = [];
		foreach ( $current->get_attributes() as $key => $value ) {
			if ( $value ) {
				$formatted_variation[ 'attribute_' . $key ] = $value;
				continue;
			}
			foreach ( $variations as $variation ) {
				if ( is_array( $variation ) && isset( $variation['attr'], $variation['value'] ) && (string) $variation['attr'] === (string) $key ) {
					$picked = sanitize_title( wc_clean( $variation['value'] ) );
					if ( '' === $picked || ! isset( $options[ $key ][ $picked ] ) ) {
						wp_send_json_error( [ 'message' => __( 'Please choose a valid option.', 'wpfnl' ) ], 400 );
					}
					$formatted_variation[ 'attribute_' . $key ] = $options[ $key ][ $picked ];
				}
			}
		}

		$matched_id = absint( ( new \WC_Product_Data_Store_CPT() )->find_matching_product_variation( $parent, $formatted_variation ) );
		$matched    = $matched_id ? wc_get_product( $matched_id ) : false;

		if ( ! $matched || $matched->get_parent_id() !== $product_id || ! $matched->is_purchasable() ) {
			wp_send_json_error( [ 'message' => __( 'Please choose a valid option.', 'wpfnl' ) ], 400 );
		}

		$price = get_post_meta( $matched_id, '_price', true );
		if ( '' === $price || null === $price ) {
			$price = get_post_meta( $matched_id, '_regular_price', true );
		}

		if ( '' === $price || null === $price || ! is_numeric( $price ) ) {
			wp_send_json_error( [ 'message' => __( 'This option has no price.', 'wpfnl' ) ], 400 );
		}

		$cart_item_data = [
			'custom_price' 	=> $price,
			'product_type'  => 'single-variation'
		];

		// Add the new item before removing the old one, so a rejected add leaves the cart as it was.
		$new_key = WC()->cart->find_product_in_cart( WC()->cart->generate_cart_id( $product_id, $matched_id, $formatted_variation, $cart_item_data ) );
		if ( ! $new_key ) {
			$new_key = WC()->cart->add_to_cart( $product_id, $quantity, $matched_id, $formatted_variation, $cart_item_data );
		}

		if ( ! $new_key ) {
			wp_send_json_error( [ 'message' => __( 'This option could not be added to your cart.', 'wpfnl' ) ], 400 );
		}

		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( $cart_item_key === $new_key ) {
				continue;
			}
			if( !isset($cart_item['product_type'])|| (isset($cart_item['product_type']) && 'single-variation' === $cart_item['product_type']) ){
				if ( absint( $cart_item['product_id'] ) === $product_id ) {
					WC()->cart->remove_cart_item($cart_item_key);
				}
			}
		}

		wp_send_json_success();
	}





	/**
	 * Order Bump Ajax Initialized
	 * When you click on add order bump button it will add the product to cart and click again to recover cart
	 *
	 * @since 1.1.
	 */
	public function wpfnl_get_course_details()
	{
		if ( ! check_ajax_referer( 'wpfnl', 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'wpfnl' ) ), 403 );
		}

		// This LearnDash helper ships with the LMS add-on, not with the free
		// plugin. The handler is hooked unconditionally, so without that guard an
		// unauthenticated request fatals (500) and floods the error log. Bail
		// cleanly when the add-on is not present.
		if ( ! class_exists( '\WPFunnels\lms\helper\Wpfnl_lms_learndash_functions' ) ) {
			wp_send_json_error( array( 'message' => __( 'Course details are not available.', 'wpfnl' ) ), 400 );
		}

		$course_id 		= filter_input(INPUT_POST, 'course_id', FILTER_VALIDATE_INT);
		$course_meta = Wpfnl_lms_learndash_functions::get_course_details_by_id($course_id);
		// ld_update_course_access( 1, $course_id, false );
		$data = [
			'status'  => 'success',
			'course'  => $course_meta,
		];

		wp_send_json( $data );

	}


	/**
	 * Order Bump Ajax Initialized
	 * When you click on add order bump button it will add the product to cart and click again to recover cart
	 *
	 * @since 1.1.
	 */
	public function wpfnl_order_bump_ajax() {
		if ( ! check_ajax_referer( 'wpfnl', 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized request', 'wpfnl' ) ), 403 );
		}

		$step_id      = filter_input( INPUT_POST, 'step_id', FILTER_VALIDATE_INT );
		$product_id   = filter_input( INPUT_POST, 'product', FILTER_VALIDATE_INT );
		$variation_id = filter_input( INPUT_POST, 'variation_id', FILTER_VALIDATE_INT );
		$checker      = filter_input( INPUT_POST, 'checker', FILTER_SANITIZE_SPECIAL_CHARS );
		$quantity     = filter_input( INPUT_POST, 'quantity', FILTER_SANITIZE_SPECIAL_CHARS );
		$key          = filter_input( INPUT_POST, 'key', FILTER_SANITIZE_SPECIAL_CHARS );
		$is_lms       = filter_input( INPUT_POST, 'is_lms', FILTER_SANITIZE_SPECIAL_CHARS );
		$user_id      = filter_input( INPUT_POST, 'user_id', FILTER_SANITIZE_SPECIAL_CHARS );
		$funnel_id    = Wpfnl_functions::get_funnel_id_from_step( $step_id );
		$type         = get_post_meta( $funnel_id, '_wpfnl_funnel_type', true );
		$type         = !$type ? 'wc' : $type;

		// The bump's discount is pinned to the product it was configured for, and
		// the quantity is the merchant's. Otherwise any step's offer could be
		// borrowed and applied to any product.
		if ( 'lms' !== $type ) {
			$is_accept      = 'true' === $checker;
			$variation_data = self::get_posted_variation_data();

			$bump = Wpfnl_functions::resolve_order_bump_item( $step_id, $key, $product_id, $variation_id, $variation_data, $is_accept );

			if ( is_wp_error( $bump ) ) {
				wp_send_json_error( array( 'message' => $bump->get_error_message() ), 400 );
			}

			$product_id      = $bump['product_id'];
			$variation_id    = $bump['variation_id'];
			$quantity        = $bump['quantity'];
			// Removing a bump only needs the configured product. The variation the customer last
			// looked at in the modal is not necessarily the one that is in the cart.
			$cart_product_id = $is_accept ? $bump['cart_product_id'] : $product_id;
			$variation_data  = $bump['variation_data'];
		} else {
			// Validate quantity - must be a positive integer
			$quantity = absint( $quantity );
			if ( $quantity < 1 ) {
				$quantity = 1;
			}

			// If variation_id exists, use it as product_id for cart functions.
			$cart_product_id = $variation_id ? $variation_id : $product_id;
			$variation_data  = array();
		}

		$class_object = Wpfnl_Public_Type_Factory::build( $type );
		if( $class_object ) {
			$data = $class_object->wpfnl_order_bump_trigger( $step_id, $cart_product_id, $quantity, $key, $user_id, $funnel_id, $checker, $variation_data );
			if( $type === 'lms' ) {
				wp_send_json( $data );
			}
			elseif( $type === 'wc' ) {
				if ( isset( $data['status'] ) && 'fail' === $data['status'] ) {
					wp_send_json_error( array( 'message' => isset( $data['message'] ) ? $data['message'] : '' ), 400 );
				}
				add_filter( 'woocommerce_locate_template', [ new Wpfnl_Public(), 'wpfunnels_woocommerce_locate_template' ], 20, 3 );
				wp_send_json( Wpfnl_functions::get_wc_fragments( $data ) );
			}
		}
	}


	/**
	 * Read the attribute values the customer picked in the order bump modal.
	 *
	 * Only `attribute_*` keys are kept, and the values are cleaned here. The
	 * variation they belong to is validated when the bump is resolved.
	 *
	 * @return array attribute_* => value
	 * @since 3.13.5
	 */
	private static function get_posted_variation_data() {
		$posted = isset( $_POST['variation_data'] ) ? wp_unslash( $_POST['variation_data'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is checked in wpfnl_order_bump_ajax().
		$data   = array();

		if ( ! is_array( $posted ) ) {
			return $data;
		}

		foreach ( $posted as $name => $value ) {
			$name = sanitize_text_field( $name );
			if ( 0 !== strpos( $name, 'attribute_' ) || ! is_scalar( $value ) ) {
				continue;
			}
			$data[ $name ] = sanitize_text_field( $value );
		}

		return $data;
	}

	/**
	 * Get replaceable orderbump products
	 */
	private function get_replaceable_ob_products( $ob_settings ){


		$replaceable_ob = [];
		foreach( $ob_settings as $key=>$settings ){
			if( $settings['isReplace'] ===  'yes' ){
				$replaceable_ob[] = [
					'id'       => $settings['product'],
					'quantity' => $settings['quantity'],
				];
			}
		}

		return $replaceable_ob;

	}


	/**
	 * Get calculable price
	 *
	 * @param \WC_Product $product
	 * @param $discount_apply
	 *
	 * @return string
	 *
	 * @since 2.0.5
	 */
	private function get_product_price( \WC_Product $product, $discount_apply = 'regular' ) {
		$price = $product->get_regular_price();
//		if( is_plugin_active( 'woocommerce-subscriptions/woocommerce-subscriptions.php' ) ){
//			$signUpFee 	= \WC_Subscriptions_Product::get_sign_up_fee( $product );
//			$price 		= $price + $signUpFee;
//		}
		return $discount_apply === 'sale' && $product->get_sale_price() ? $product->get_sale_price() : $price;
	}


	/**
	 * Add checkout products to cart
	 *
	 * @param $checkout_id
	 *
	 * @throws \Exception
	 */
	private function add_checkout_products($checkout_id)
	{
		$checkout_products = get_post_meta( $checkout_id, '_wpfnl_checkout_products', true );
		foreach ($checkout_products as $product) {
			$_product_id = $product['id'];
			$_qty = $product['quantity'];
			WC()->cart->add_to_cart($_product_id, $_qty);
		}
	}

	/**
	 * Add last updated checkout products to cart
	 *
	 * @param $updated_cart
	 *
	 * @throws \Exception
	 */
	private function update_checkout_with_last_updated_cart($updated_cart){
		foreach ($updated_cart as $cart) {
			WC()->cart->add_to_cart( $cart['product_id'], $cart['quantity'], $cart['variation_id'], $cart['variation'], $cart['line_total']);
		}
	}


	public function wpfnl_checkout_cart()
	{
		if ( ! check_ajax_referer( 'wpfnl', 'security', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid request.', 'wpfnl' ) ], 403 );
		}

		if ( ! function_exists( 'WC' ) || ! WC()->cart || empty( $_POST['post_data'] ) ) {
			wp_die();
		}

		$values = [];
		wp_parse_str( wp_unslash( $_POST['post_data'] ), $values ); //phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- keys are matched against the cart and quantities normalised below.
		$cart = isset( $values['cart'] ) && is_array( $values['cart'] ) ? $values['cart'] : [];

		$updated = false;
		foreach ( $cart as $cart_key => $cart_value ) {
			$cart_key  = sanitize_text_field( (string) $cart_key );
			$cart_item = WC()->cart->get_cart_item( $cart_key );

			// Only lines already in the cart, with a whole quantity, as the cart page allows.
			if ( ! $cart_item || ! is_array( $cart_value ) || ! isset( $cart_value['qty'] ) || ! is_numeric( $cart_value['qty'] ) ) {
				continue;
			}

			$quantity = wc_stock_amount( wc_clean( $cart_value['qty'] ) );
			if ( $quantity < 0 || ! apply_filters( 'woocommerce_update_cart_validation', true, $cart_key, $cart_item, $quantity ) ) {
				continue;
			}

			WC()->cart->set_quantity( $cart_key, $quantity, false );
			$updated = true;
		}

		if ( $updated ) {
			WC()->cart->calculate_totals();
		}
		if ( function_exists( 'woocommerce_cart_totals' ) ) {
			woocommerce_cart_totals();
		}
		wp_die();
	}


	/**
	 * Order Bump Templates
	 *
	 * @param $settings
	 *
	 * @since 1.0.0
	 */
	public function render_order_bump_template($settings)
	{
		if (!empty($settings['selectedStyle'])) {
			require_once WPFNL_DIR . 'public/modules/checkout/templates-style/order-bump-template-' . $settings['selectedStyle'] . '.php';
		}
	}


	/**
	 * Display coupon field or not
	 *
	 * @since 2.0.5
	 */
	public function display_coupon_field() {
		if ( Wpfnl_functions::check_if_this_is_step_type('checkout') ) {
			global $post;
			$checkout_id = $post->ID;
			$show_coupon = Wpfnl::get_instance()->meta->get_checkout_meta_value( $checkout_id, '_wpfnl_checkout_coupon' );
			if( 'no' === $show_coupon ) {
				remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form' );
			}
		}
	}

	/**
	 * Out of Stock message in checkout page
     *
	 * @param $message
	 * @param $product_data
	 *
	 * @return string
	 */

	public function wpfnl_out_of_stock_message_in_checkout( $message, $product_data ){
		$message = __( 'Sorry, the following product(s) that you are willing to purchase is out of stock at the moment.', 'wpfnl' );
		$image = wp_get_attachment_image_src( get_post_thumbnail_id( $product_data->get_id() ), array( 100, 100) );
		$message .= '<div class="wpfnl-checkout-stock-message"><img src="'.$image[0].'"><h4>'.$product_data->get_title().' </h4></div>';
		return $message;
	}


	/**
	 * Remove Astra theme checkout shipping hook
	 */
	public function remove_astra_theme_checkout_shipping_hook(){
		return true;
	}


	/**
	 * Update quantity from checkout page
	 *
	 * @param $quantity, $cart_item, $cart_item_key
	 */
	public function wpfnl_checkout_cart_item_quantity( $quantity, $cart_item, $cart_item_key ) {

		$step_id = 0;
		$isQuantity = 'no';

		if( wp_doing_ajax() ) {
			$step_id        = isset($_POST['step_id']) ? $_POST['step_id'] : 0;
		} else {
			$step_id = get_the_ID();
		}


		$isQuantity = get_post_meta($step_id, '_wpfnl_quantity_support',true);
		$quantityLimit 	=  get_post_meta($step_id, '_wpfnl_quantity_limit', true);
		$order_bump_product = get_post_meta($step_id,'order-bump-settings',true);

		if($isQuantity === 'yes'){
			if(isset($order_bump_product['product']) && isset($order_bump_product['isEnabled'])){

				$variations = json_encode($cart_item['variation']);
				$product_id = $cart_item["product_id"];
				$quantity = $cart_item["quantity"];
				$variation_id = $cart_item["variation_id"];
				$isQuantityLimit = false;
				$set_quantity = 0;

				if( isset($quantityLimit['isEnabled']) && $quantityLimit['isEnabled'] === 'yes' ){
					$set_quantity = $quantityLimit['quantity'];
					$isQuantityLimit = true;
				}

			if( $isQuantityLimit ){
				$quantity = "× <input type='number' min='1' step='1' max='".$set_quantity."'  value='".$quantity."' class='wpfnl-quantity-setect' data-product-id='".$product_id."' data-variation='".$variations."' data-variation-id='".$variation_id."' data-quantity-limit='".$set_quantity."' data-set-quantity='yes'/>";
			}else{
				$quantity = "× <input type='number' min='1' step='1' value='".$quantity."' class='wpfnl-quantity-setect' data-product-id='".$product_id."' data-variation='".$variations."' data-variation-id='".$variation_id."' data-set-quantity='no' />";
			}			}
		}
		return $quantity;

	}


	public function before_checkout_form_actions( $checkout_id ) {

		if( Wpfnl_functions::is_wc_active() ){

			remove_all_actions( 'woocommerce_checkout_billing' );
			remove_all_actions( 'woocommerce_checkout_shipping' );

			add_action( 'woocommerce_checkout_billing', array( WC()->checkout, 'checkout_form_billing' ) );
			add_action( 'woocommerce_checkout_shipping', array( WC()->checkout, 'checkout_form_shipping' ) );
		}

	}


	/**
	 * Render custom shipping section for modern checkout only.
	 *
	 * @return void
	 */
	public function add_custom_shipping_section() {
		if ( ! $this->is_modern_checkout_layout() || ! apply_filters( 'wpfunnels_should_render_custom_shipping', true ) ) {
			return;
		}
		if ( ! Wpfnl_functions::is_wc_active() || ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->cart->needs_shipping() ) {
			return;
		}
		ob_start();
		echo '<div class="wpfnl-customer-shipping">';
		$this->wpfnl_cart_totals_shipping_html();
		echo '</div>';
		ob_end_flush();
	}


	/**
	 * Give the `wpfunnels/after_order_total` block its own order-review fragment.
	 *
	 * WooCommerce's update_order_review AJAX returns the entire review-order template
	 * under the `.woocommerce-checkout-review-order-table` key, and checkout.js runs
	 * `$( key ).replaceWith( value )`. That selector matches only the <table>, so the
	 * coupon field, order bumps and testimonials that our template appends after it
	 * were injected again on every refresh while the previous copies remained as
	 * siblings — one extra copy per AJAX call.
	 *
	 * Split the buffer at the wrapper emitted by review-order.php so each key matches
	 * the outermost node of its own value, which makes both replacements idempotent.
	 *
	 * If the wrapper is missing — a theme or plugin overriding review-order.php with
	 * its own copy — leave the fragments untouched and keep the previous behaviour.
	 *
	 * @param array $fragments Fragments keyed by CSS selector.
	 *
	 * @return array
	 * @since  3.13.2
	 */
	public function split_after_order_total_fragment( $fragments ) {
		$table_key = '.woocommerce-checkout-review-order-table';

		if ( ! is_array( $fragments ) || empty( $fragments[ $table_key ] ) || ! is_string( $fragments[ $table_key ] ) ) {
			return $fragments;
		}

		$wrapper = '<div class="wpfnl-after-order-total">';
		// The wrapper is the last thing review-order.php prints; search from the end so
		// markup echoed by a hooked callback can never be mistaken for it.
		$position = strrpos( $fragments[ $table_key ], $wrapper );

		if ( false !== $position ) {
			$fragments['.wpfnl-after-order-total']  = substr( $fragments[ $table_key ], $position );
			$fragments[ $table_key ]                = substr( $fragments[ $table_key ], 0, $position );
		}

		return $this->split_before_order_review_fragment( $fragments );
	}


	/**
	 * Give the `wpfunnels/before_order_review_table` block its own order-review fragment.
	 *
	 * review-order.php prints it right before the table, so like the after-order-total
	 * block it would be re-inserted beside the old copy on every refresh. Cut it out of
	 * the table fragment between its opening tag and the closing marker the template
	 * prints; leave the fragments untouched when either is missing.
	 *
	 * @param array $fragments Fragments keyed by CSS selector.
	 *
	 * @return array
	 * @since  3.13.4
	 */
	private function split_before_order_review_fragment( $fragments ) {
		$table_key = '.woocommerce-checkout-review-order-table';
		$open      = '<div class="wpfnl-before-order-review">';
		$close     = '</div><!-- /.wpfnl-before-order-review -->';

		$start = strpos( $fragments[ $table_key ], $open );
		$end   = false === $start ? false : strpos( $fragments[ $table_key ], $close, $start );

		if ( false === $end ) {
			return $fragments;
		}

		$end += strlen( $close );

		$fragments['.wpfnl-before-order-review'] = substr( $fragments[ $table_key ], $start, $end - $start );
		$fragments[ $table_key ]                 = substr( $fragments[ $table_key ], 0, $start ) . substr( $fragments[ $table_key ], $end );

		return $fragments;
	}


	/**
	 * Update checkout fragments for customer details and multistep navigation
	 * when cart items (or order bumps) change during update_order_review AJAX.
	 *
	 * @param array $fragments
	 * @return array
	 */
	public function wpfnl_update_checkout_fragments( $fragments ) {
		if ( ! Wpfnl_functions::is_wc_active() || ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->checkout() ) {
			return $fragments;
		}

		// These fragments re-render WPFunnels' own checkout markup. A theme or page
		// builder that ships its own form-checkout.php lays the region out differently
		// and can park the order notes block -- and anything hooked to
		// `woocommerce_after_order_notes`, such as a relocated payment box -- inside
		// #customer_details. Replacing that node with our markup deletes it on the first
		// update_order_review, so only rebuild what we rendered ourselves.
		if ( ! $this->is_wpfnl_checkout_template_request() ) {
			return $fragments;
		}

		$checkout_id = Wpfnl_functions::get_checkout_id_from_post( $_POST );
		if ( ! $checkout_id && ! empty( $_POST['wpfnl_step_id'] ) ) {
			$checkout_id = absint( $_POST['wpfnl_step_id'] );
		}
		if ( ! $checkout_id && ! empty( $_POST['step_id'] ) ) {
			$checkout_id = absint( $_POST['step_id'] );
		}
		if ( ! $checkout_id && ! empty( $_POST['post_data'] ) ) {
			$post_data = array();
			wp_parse_str( wp_unslash( $_POST['post_data'] ), $post_data );
			if ( ! empty( $post_data['wpfnl_step_id'] ) ) {
				$checkout_id = absint( $post_data['wpfnl_step_id'] );
			} elseif ( ! empty( $post_data['_wpfunnels_checkout_id'] ) ) {
				$checkout_id = absint( $post_data['_wpfunnels_checkout_id'] );
			}
		}

		if ( ! $checkout_id ) {
			return $fragments;
		}

		// The customer details only need rebuilding when the cart starts or stops needing
		// a shipping address, which adds or removes the shipping form and checkout steps.
		// Replacing them on every refresh throws away the fields' DOM, so field plugins
		// lose their state and bindings, such as the Checkout Field Editor conditional
		// rules. The form's `wpfnl_needs_shipping` input holds the state it was rendered
		// with, and its fragment carries the current state forward.
		$needs_shipping                     = WC()->cart->needs_shipping_address() ? '1' : '0';
		$fragments['.wpfnl-needs-shipping'] = '<input type="hidden" name="wpfnl_needs_shipping" class="wpfnl-needs-shipping" value="' . esc_attr( $needs_shipping ) . '" />';

		if ( $needs_shipping === $this->get_posted_needs_shipping() ) {
			return $fragments;
		}

		// Re-initialize actions for billing and shipping form rendering
		add_filter( 'woocommerce_locate_template', array( new Wpfnl_Public(), 'wpfunnels_woocommerce_locate_template' ), 20, 3 );
		remove_all_actions( 'woocommerce_checkout_billing' );
		remove_all_actions( 'woocommerce_checkout_shipping' );
		add_action( 'woocommerce_checkout_billing', array( WC()->checkout(), 'checkout_form_billing' ) );
		add_action( 'woocommerce_checkout_shipping', array( WC()->checkout(), 'checkout_form_shipping' ) );

		$checkout_layout = get_post_meta( $checkout_id, '_wpfnl_checkout_layout', true );
		if ( empty( $checkout_layout ) && isset( $_SESSION['checkout_layout'] ) ) {
			$checkout_layout = $_SESSION['checkout_layout'];
		}

		// Each fragment below re-fires the checkout form hooks, so the one-shot
		// guard in checkout_shortcode_metas() has to be cleared before every render.
		// Without this only the first fragment carries _wpfunnels_funnel_id and the
		// placed order loses its funnel, so the buyer never reaches the offer step.
		$this->checkout_metas_rendered      = false;
		$this->additional_fields_rendered   = false;
		$this->rendering_checkout_fragments = true;

		// update_order_review is posted to `/?wc-ajax=...`, so the global $post is the
		// site front page. When the front page is another funnel step, the hidden
		// fields below printed its ID as _wpfunnels_checkout_id and checkout validation
		// loaded that step's (empty) field settings. Render as the checkout step instead.
		global $post;
		$original_post = $post;
		if ( Wpfnl_functions::check_if_this_is_step_type_by_id( $checkout_id, 'checkout' ) ) {
			$post = get_post( $checkout_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		// 1. Render #customer_details for default, express, 2-step, modern-one-column
		if ( 'wpfnl-modern-one-column' === $checkout_layout ) {
			ob_start();
			?>
			<div class="col2-set" id="customer_details">
				<?php do_action( 'wpfunnels/before_customer_details' ); ?>
				<?php if ( WC()->cart && WC()->cart->needs_shipping_address() ) : ?>
					<div class="wpfnl-modern-section wpfnl-modern-section--shipping" data-section="shipping">
						<div class="wpfnl-modern-section__content">
							<div class="col-2" id="wpfnl_checkout_shipping">
								<?php do_action( 'woocommerce_checkout_shipping' ); ?>
							</div>
						</div>
					</div>
				<?php endif; ?>
				<div class="wpfnl-modern-section wpfnl-modern-section--billing" data-section="billing">
					<div class="wpfnl-modern-section__content">
						<div class="col-1" id="wpfnl_checkout_billing">
							<?php do_action( 'woocommerce_checkout_billing' ); ?>
						</div>
					</div>
				</div>
				<?php do_action( 'wpfunnels/after_customer_details' ); ?>
			</div>
			<?php
			$fragments['#customer_details'] = ob_get_clean();
		} else {
			ob_start();
			?>
			<div class="col2-set" id="customer_details">
				<?php do_action( 'wpfunnels/before_customer_details' ); ?>

				<?php
				/*
				 * The classic layouts render the contact card as the first child of
				 * #customer_details, so this fragment has to reproduce it - replacing the node
				 * without it would take the required email field off the page on the first
				 * cart update. form-billing.php drops billing_email from the billing fieldset
				 * unconditionally, so this stays the only copy of it.
				 */
				$checkout = WC()->checkout();
				include WPFNL_DIR . 'public/modules/checkout/templates/parts/customer-information.php';
				?>

				<?php if ( WC()->cart && WC()->cart->needs_shipping_address() ) : ?>
					<div class="col-1" id="wpfnl_checkout_shipping">
						<?php do_action( 'woocommerce_checkout_shipping' ); ?>
					</div>
					<div class="col-2" id="wpfnl_checkout_billing">
						<?php do_action( 'woocommerce_checkout_billing' ); ?>
					</div>
				<?php else : ?>
					<div class="col-1" id="wpfnl_checkout_billing">
						<?php do_action( 'woocommerce_checkout_billing' ); ?>
					</div>
				<?php endif; ?>
				<?php do_action( 'wpfunnels/after_customer_details' ); ?>
			</div>
			<?php
			$fragments['#customer_details'] = ob_get_clean();
		}

		$this->checkout_metas_rendered    = false;
		$this->additional_fields_rendered = false;

		// 2. Render #wpfnl_modern_customer_details for modern 2-column and modern multistep
		ob_start();
		?>
		<div id="wpfnl_modern_customer_details" class="wpfnl-modern-customer-details">
			<?php do_action( 'wpfunnels/before_customer_details' ); ?>
			<?php if ( WC()->cart && WC()->cart->needs_shipping_address() ) : ?>
				<?php do_action( 'woocommerce_checkout_shipping' ); ?>
			<?php endif; ?>
			<?php do_action( 'woocommerce_checkout_billing' ); ?>
			<?php do_action( 'wpfunnels/after_customer_details' ); ?>
		</div>
		<?php
		$fragments['#wpfnl_modern_customer_details'] = ob_get_clean();
		$this->rendering_checkout_fragments = false;
		$post = $original_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		// 3. Render .wpfnl-multistep-wizard for multistep/express/2-step layouts
		ob_start();
		if ( 'wpfnl-2-step' === $checkout_layout ) {
			// The 2-step layout has its own wizard shape: Login (optional) / Information / Payment.
			// Information covers both shipping and billing; Payment covers the order review.
			$two_step_billing_active_cls = is_user_logged_in() || 'no' === get_option( 'woocommerce_enable_checkout_login_reminder' ) ? 'current' : '';
			?>
			<ul class="wpfnl-multistep-wizard">
				<?php if ( ! is_user_logged_in() && 'yes' === get_option( 'woocommerce_enable_checkout_login_reminder' ) ) { ?>
					<li class="login current">
						<button type="button" data-target="login">
							<span class="step-icon">
								<?php include WPFNL_DIR . 'public/assets/icons/icon-login.php'; ?>
							</span>
							<span class="step-title">
								<?php esc_html_e( 'Login', 'wpfnl' ); ?>
							</span>
						</button>
					</li>
				<?php } ?>

				<li class="billing <?php echo esc_attr( $two_step_billing_active_cls ); ?>">
					<button type="button" class="two-step" data-target="billing">
						<span class="step-icon">
							<?php include WPFNL_DIR . 'public/assets/icons/icon-billing.php'; ?>
						</span>
						<span class="step-title">
							<?php esc_html_e( 'Information', 'wpfnl' ); ?>
						</span>
					</button>
				</li>

				<li class="order-review">
					<button type="button" class="two-step" data-target="order-review">
						<span class="step-icon">
							<?php include WPFNL_DIR . 'public/assets/icons/icon-order-review.php'; ?>
						</span>
						<span class="step-title">
							<?php esc_html_e( 'Payment', 'wpfnl' ); ?>
						</span>
					</button>
				</li>
			</ul>
			<?php
		} else {
			?>
			<ul class="wpfnl-multistep-wizard">
				<?php if ( ! is_user_logged_in() && 'yes' === get_option( 'woocommerce_enable_checkout_login_reminder' ) ) { ?>
					<li class="login current">
						<button type="button" data-target="login">
							<span class="step-icon">
								<?php include WPFNL_DIR . 'public/assets/icons/icon-login.php'; ?>
							</span>
							<span class="step-title">
								<?php esc_html_e( 'Login', 'wpfnl' ); ?>
							</span>
						</button>
					</li>
				<?php } ?>

				<?php
				$shipping_active_cls = ( is_user_logged_in() || 'no' === get_option( 'woocommerce_enable_checkout_login_reminder' ) ) ? 'current' : '';
				$billing_active_cls  = ( ( ! is_user_logged_in() && 'yes' === get_option( 'woocommerce_enable_checkout_login_reminder' ) ) || ( WC()->cart && ! WC()->cart->needs_shipping_address() ) ) ? 'current' : '';
				?>
				<?php if ( is_user_logged_in() || 'no' === get_option( 'woocommerce_enable_checkout_login_reminder' ) ) { ?>
					<?php if ( WC()->cart && WC()->cart->needs_shipping_address() ) { ?>
						<li class="shipping <?php echo esc_attr( $shipping_active_cls ); ?>">
							<button type="button" data-target="shipping">
								<span class="step-icon">
									<?php include WPFNL_DIR . 'public/assets/icons/icon-shipping.php'; ?>
								</span>
								<span class="step-title">
									<?php esc_html_e( 'Shipping', 'wpfnl' ); ?>
								</span>
							</button>
						</li>
					<?php } ?>
					<li class="billing <?php echo esc_attr( $billing_active_cls ); ?>">
						<button type="button" data-target="billing">
							<span class="step-icon">
								<?php include WPFNL_DIR . 'public/assets/icons/icon-billing.php'; ?>
							</span>
							<span class="step-title">
								<?php esc_html_e( 'Billing', 'wpfnl' ); ?>
							</span>
						</button>
					</li>
					<li class="order-review">
						<button type="button" data-target="order-review">
							<span class="step-icon">
								<?php include WPFNL_DIR . 'public/assets/icons/icon-order-review.php'; ?>
							</span>
							<span class="step-title">
								<?php esc_html_e( 'Your Order', 'wpfnl' ); ?>
							</span>
						</button>
					</li>
				<?php } ?>
			</ul>
			<?php
		}
		$fragments['.wpfnl-multistep-wizard'] = ob_get_clean();

		// 4. Render .wpfnl-modern-multistep-nav and .wpfnl-modern-multistep-navigation for modern multistep
		ob_start();
		?>
		<nav class="wpfnl-modern-multistep-nav" aria-label="<?php esc_attr_e( 'Checkout steps', 'wpfnl' ); ?>">
			<ul class="wpfnl-modern-multistep-nav-steps" role="tablist" aria-orientation="horizontal">
				<li class="wpfnl-modern-multistep-nav-step active" role="presentation" data-step="information">
					<button
						type="button"
						class="wpfnl-modern-multistep-nav-step-btn"
						role="tab"
						id="wpfnl-step-tab-information"
						aria-controls="wpfnl-step-panel-information"
						aria-selected="true"
						data-step="information"
					>
						<?php esc_html_e( 'Information', 'wpfnl' ); ?>
					</button>
				</li>

				<?php if ( WC()->cart && WC()->cart->needs_shipping_address() ) : ?>
					<li class="wpfnl-modern-multistep-nav-sep" aria-hidden="true" role="presentation">
						<svg width="7" height="11" viewBox="0 0 7 11" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false" aria-hidden="true">
							<path d="M1 1L6 5.5L1 10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
						</svg>
					</li>

					<li class="wpfnl-modern-multistep-nav-step" role="presentation" data-step="billing">
						<button
							type="button"
							class="wpfnl-modern-multistep-nav-step-btn"
							role="tab"
							id="wpfnl-step-tab-billing"
							aria-controls="wpfnl-step-panel-billing"
							aria-selected="false"
							data-step="billing"
						>
							<?php esc_html_e( 'Billing', 'wpfnl' ); ?>
						</button>
					</li>
				<?php endif; ?>

				<li class="wpfnl-modern-multistep-nav-sep" aria-hidden="true" role="presentation">
					<svg width="7" height="11" viewBox="0 0 7 11" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false" aria-hidden="true">
						<path d="M1 1L6 5.5L1 10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
				</li>

				<li class="wpfnl-modern-multistep-nav-step" role="presentation" data-step="payment">
					<button
						type="button"
						class="wpfnl-modern-multistep-nav-step-btn"
						role="tab"
						id="wpfnl-step-tab-payment"
						aria-controls="wpfnl-step-panel-payment"
						aria-selected="false"
						data-step="payment"
					>
						<?php esc_html_e( 'Payment', 'wpfnl' ); ?>
					</button>
				</li>
			</ul>
		</nav>
		<?php
		$fragments['.wpfnl-modern-multistep-nav'] = ob_get_clean();

		ob_start();
		?>
		<div class="wpfnl-modern-multistep-navigation">
			<button
				type="button"
				class="next-step-btn"
				aria-label="Proceed to the next step"
				current-step="information"
				next-step="<?php echo ( WC()->cart && WC()->cart->needs_shipping_address() ) ? 'billing' : 'payment'; ?>"
			>
				<?php esc_html_e( 'Proceed to Next Step', 'wpfnl' ); ?>
			</button>
		</div>
		<?php
		$fragments['.wpfnl-modern-multistep-navigation'] = ob_get_clean();

		// 5. Render #rex-checkout-tabs for multi-step-checkout layout
		if ( 'wpfnl-multistep' === $checkout_layout ) {
			ob_start();
			?>
			<div class="multistep-wrapper" id="rex-checkout-tabs">
				<?php if ( WC()->cart && WC()->cart->needs_shipping_address() ) : ?>
					<div class="single-step" id="shipping">
						<?php
						if ( WC()->checkout()->get_checkout_fields() ) {
							do_action( 'woocommerce_checkout_before_customer_details' );
							do_action( 'woocommerce_checkout_shipping' );
						}
						?>
						<div class="navigation">
							<button type="button" id="shippingNext"><?php echo __( 'Next', 'wpfnl' ); ?></button>
						</div>
					</div>

					<div class="single-step" id="billing">
						<?php
						if ( WC()->checkout()->get_checkout_fields() ) {
							do_action( 'woocommerce_checkout_billing' );
							do_action( 'woocommerce_checkout_after_customer_details' );
						}
						?>
						<div class="navigation">
							<button type="button" id="billingPrevious"><?php echo __( 'Previous', 'wpfnl' ); ?></button>
							<button type="button" id="billingNext"><?php echo __( 'Next', 'wpfnl' ); ?></button>
						</div>
					</div>
				<?php else : ?>
					<div class="single-step" id="billing">
						<?php
						if ( WC()->checkout()->get_checkout_fields() ) {
							do_action( 'woocommerce_checkout_before_customer_details' );
							do_action( 'woocommerce_checkout_billing' );
							do_action( 'woocommerce_checkout_after_customer_details' );
						}
						?>
						<div class="navigation">
							<button type="button" id="billingNext"><?php echo __( 'Next', 'wpfnl' ); ?></button>
						</div>
					</div>
				<?php endif; ?>

				<div class="single-step" id="review">
					<?php do_action( 'woocommerce_checkout_before_order_review' ); ?>
					<div id="order_review" class="woocommerce-checkout-review-order">
						<?php do_action( 'woocommerce_checkout_order_review' ); ?>
					</div>
					<?php do_action( 'woocommerce_checkout_after_order_review' ); ?>
					<div class="navigation">
						<button type="button" id="reviewPrevious"><?php echo __( 'Previous', 'wpfnl' ); ?></button>
					</div>
				</div>
			</div>
			<?php
			$fragments['#rex-checkout-tabs'] = ob_get_clean();
		}

		return $fragments;
	}


	/**
	 * Check that the posted checkout form was rendered by a WPFunnels checkout template.
	 *
	 * Every WPFunnels checkout form template prints a `wpfnl_step_id` hidden input inside
	 * the form, so finding it in the serialized `post_data` is what separates our own
	 * markup from a theme or page builder checkout that merely runs on a funnel step.
	 *
	 * @return bool
	 * @since 3.14.0
	 */
	private function is_wpfnl_checkout_template_request() {
		if ( ! empty( $_POST['wpfnl_step_id'] ) ) {
			return true;
		}

		if ( empty( $_POST['post_data'] ) ) {
			return false;
		}

		$post_data = array();
		wp_parse_str( wp_unslash( $_POST['post_data'] ), $post_data );

		return ! empty( $post_data['wpfnl_step_id'] );
	}


	/**
	 * Get the shipping address state the posted checkout form was last rendered with.
	 *
	 * @return string|null '1' or '0' from the `wpfnl_needs_shipping` input, or null when the form has none.
	 * @since 3.14.0
	 */
	private function get_posted_needs_shipping() {
		if ( empty( $_POST['post_data'] ) ) {
			return null;
		}

		$post_data = array();
		wp_parse_str( wp_unslash( $_POST['post_data'] ), $post_data );

		if ( ! isset( $post_data['wpfnl_needs_shipping'] ) ) {
			return null;
		}

		return '1' === $post_data['wpfnl_needs_shipping'] ? '1' : '0';
	}


	/**
	 * Display custom coupon field in modern checkout order review section.
	 *
	 * @return void
	 */
	public function display_custom_coupon_field() {
		if ( ! $this->is_modern_checkout_layout() || ! $this->is_custom_coupon_field_enabled() ) {
			return;
		}

		$is_collapsible = $this->is_collapsible_coupon_enabled();

		$coupon_field = apply_filters(
			'wpfunnels_coupon_field_options',
			array(
				'field_text'  => __( 'Coupon Code', 'wpfnl' ),
				'button_text' => __( 'Apply', 'wpfnl' ),
				'class'       => '',
			)
		);

		do_action( 'wpfunnels_before_custom_coupon_field_html', $coupon_field );

		if ( $is_collapsible ) {
		?>
		<div class="wpfnl-coupon-toggle-wrapper">
			<div class="wpfnl-coupon-toggle-notice">
				<?php echo wp_kses_post( apply_filters( 'wpfunnels_coupon_toggle_text', __( 'Have a coupon?', 'wpfnl' ) ) ); ?>
				<a href="#!" class="wpfnl-coupon-toggle-link"><?php echo esc_html( apply_filters( 'wpfunnels_coupon_toggle_link_text', __( 'Click here to enter your code', 'wpfnl' ) ) ); ?></a>
			</div>
			<div class="wpfnl-custom-coupon-field wpfnl-coupon-collapsible <?php echo esc_attr( $coupon_field['class'] ); ?>" id="wpfnl_custom_coupon_field" style="display: none;">
				<div class="wpfnl-coupon-col-1">
					<span>
						<input type="text" name="coupon_code" class="input-text wpfnl-coupon-code-input" placeholder="<?php echo esc_attr( $coupon_field['field_text'] ); ?>" id="wpfnl_coupon_code" value="">
					</span>
				</div>
				<div class="wpfnl-coupon-col-2">
					<span>
						<button type="button" class="button wpfnl-submit-coupon wpfnl-btn-small" name="apply_coupon" value="Apply"><?php echo esc_html( $coupon_field['button_text'] ); ?></button>
					</span>
				</div>
			</div>
		</div>
		<?php
		} else {
		?>
		<div class="wpfnl-custom-coupon-field <?php echo esc_attr( $coupon_field['class'] ); ?>" id="wpfnl_custom_coupon_field">
			<div class="wpfnl-coupon-col-1">
				<span>
					<input type="text" name="coupon_code" class="input-text wpfnl-coupon-code-input" placeholder="<?php echo esc_attr( $coupon_field['field_text'] ); ?>" id="wpfnl_coupon_code" value="">
				</span>
			</div>
			<div class="wpfnl-coupon-col-2">
				<span>
					<button type="button" class="button wpfnl-submit-coupon wpfnl-btn-small" name="apply_coupon" value="Apply"><?php echo esc_html( $coupon_field['button_text'] ); ?></button>
				</span>
			</div>
		</div>
		<?php
		}
		do_action( 'wpfunnels_after_custom_coupon_field_html', $coupon_field );
	}


	/**
	 * Check if custom coupon field is enabled for this checkout.
	 *
	 * @return bool
	 */
	private function is_custom_coupon_field_enabled() {
		if ( ! apply_filters( 'woocommerce_coupons_enabled', true ) ) {
			return false;
		}

		$checkout_id = 0;
		if ( wp_doing_ajax() ) {
			$checkout_id = Wpfnl_functions::get_checkout_id_from_post( $_POST );
		}

		if ( ! $checkout_id ) {
			$checkout_id = get_the_ID();
		}

		if ( ! $checkout_id ) {
			return false;
		}

		$show_coupon = Wpfnl::get_instance()->meta->get_checkout_meta_value( $checkout_id, '_wpfnl_checkout_coupon' );

		return 'no' !== $show_coupon;
	}


	/**
	 * Check if collapsible coupon field is enabled for this checkout.
	 *
	 * @return bool
	 */
	private function is_collapsible_coupon_enabled() {
		$checkout_id = 0;
		if ( wp_doing_ajax() ) {
			$checkout_id = Wpfnl_functions::get_checkout_id_from_post( $_POST );
		}

		if ( ! $checkout_id ) {
			$checkout_id = get_the_ID();
		}

		if ( ! $checkout_id ) {
			return false;
		}

		$collapsible = get_post_meta( $checkout_id, '_wpfnl_checkout_collapsible_coupon', true );

		return 'yes' === $collapsible;
	}


	/**
	 * Apply checkout coupon via AJAX.
	 *
	 * @return void
	 */
	public function wpfnl_apply_checkout_coupon() {
		if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'wpfnl' ) ) {
			wp_send_json_error( array( 'messages' => '<ul class="woocommerce-error" role="alert"><li>' . esc_html__( 'Invalid request.', 'wpfnl' ) . '</li></ul>' ) );
		}

		$coupon_code = isset( $_POST['coupon_code'] ) ? wc_format_coupon_code( sanitize_text_field( wp_unslash( $_POST['coupon_code'] ) ) ) : '';
		if ( empty( $coupon_code ) ) {
			wp_send_json_error( array( 'messages' => '<ul class="woocommerce-error" role="alert"><li>' . esc_html__( 'Please enter a coupon code.', 'wpfnl' ) . '</li></ul>' ) );
		}

		if ( ! WC()->cart ) {
			wp_send_json_error( array( 'messages' => '<ul class="woocommerce-error" role="alert"><li>' . esc_html__( 'Cart is not available.', 'wpfnl' ) . '</li></ul>' ) );
		}

		$applied = WC()->cart->apply_coupon( $coupon_code );
		WC()->cart->calculate_totals();

		ob_start();
		wc_print_notices();
		$messages = ob_get_clean();

		if ( $applied ) {
			wp_send_json_success( array( 'messages' => $messages ) );
		}

		wp_send_json_error( array( 'messages' => $messages ) );
	}


	/**
	 * Remove checkout coupon via AJAX.
	 *
	 * @return void
	 */
	public function wpfnl_remove_checkout_coupon() {
		if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'wpfnl' ) ) {
			wp_send_json_error( array( 'messages' => '<ul class="woocommerce-error" role="alert"><li>' . esc_html__( 'Invalid request.', 'wpfnl' ) . '</li></ul>' ) );
		}

		$coupon_code = isset( $_POST['coupon_code'] ) ? wc_format_coupon_code( sanitize_text_field( wp_unslash( $_POST['coupon_code'] ) ) ) : '';
		if ( empty( $coupon_code ) ) {
			wp_send_json_error( array( 'messages' => '<ul class="woocommerce-error" role="alert"><li>' . esc_html__( 'Invalid coupon code.', 'wpfnl' ) . '</li></ul>' ) );
		}

		if ( ! WC()->cart ) {
			wp_send_json_error( array( 'messages' => '<ul class="woocommerce-error" role="alert"><li>' . esc_html__( 'Cart is not available.', 'wpfnl' ) . '</li></ul>' ) );
		}

		WC()->cart->remove_coupon( $coupon_code );
		WC()->cart->calculate_totals();

		ob_start();
		wc_print_notices();
		$messages = ob_get_clean();

		wp_send_json_success( array( 'messages' => $messages ) );
	}


	/**
	 * Render shipping methods HTML for modern checkout custom section.
	 *
	 * @return void
	 */
	public function wpfnl_cart_totals_shipping_html() {
		if ( ! Wpfnl_functions::is_wc_active() || ! function_exists( 'WC' ) ) {
			return;
		}

		$packages = WC()->shipping()->get_packages();
		if ( empty( $packages ) ) {
			WC()->cart->calculate_totals();
			$packages = WC()->shipping()->get_packages();
		}

		$first = true;
		foreach ( $packages as $i => $package ) {
			$chosen_method = isset( WC()->session->chosen_shipping_methods[ $i ] ) ? WC()->session->chosen_shipping_methods[ $i ] : '';
			$product_names = array();

			if ( count( $packages ) > 1 ) {
				foreach ( $package['contents'] as $item_id => $values ) {
					$product_names[ $item_id ] = $values['data']->get_name() . ' &times;' . $values['quantity'];
				}
				$product_names = apply_filters( 'woocommerce_shipping_package_details_array', $product_names, $package );
			}

			include WPFNL_DIR . 'public/modules/checkout/templates/checkout/shipping-methods.php';
			do_action( 'woocommerce_review_order_after_shipping' );
			$first = false;
		}
	}


	/**
	 * Check if current checkout uses modern templates.
	 *
	 * @return bool
	 */
	private function is_modern_checkout_layout() {
		$checkout_id = 0;

		if ( wp_doing_ajax() ) {
			$checkout_id = Wpfnl_functions::get_checkout_id_from_post( $_POST );
		}

		if ( ! $checkout_id ) {
			$checkout_id = get_the_ID();
		}

		if ( ! $checkout_id ) {
			return false;
		}

		$checkout_layout = Wpfnl_functions::get_checkout_layout( $checkout_id );

		return ( false !== strpos( $checkout_layout, 'modern' ) ) || in_array( $checkout_layout, array( 'wpfnl-modern-checkout', 'wpfnl-modern-one-column', 'wpfnl-modern-multistep' ), true );
	}


	/**
	 * Set checkout ID hidden field in checkout page.
	 *
	 * @param array $checkout
	 *
	 * @return void
	 */
	public function wpfnl_set_checkout_id( $checkout ) {
		// checkout_shortcode_metas() already printed the field in the checkout form.
		// The login form is a separate <form>, so it still needs its own.
		if ( $this->checkout_metas_rendered && 'woocommerce_login_form_end' !== current_action() ) {
			return;
		}

		global $post;
		$checkout_id = 0;
		if ( Wpfnl_functions::is_funnel_checkout_page() ) {
			if( isset($post->ID) ){
				$checkout_id = $post->ID;
			}else{
				$checkout_id = isset($_POST['step_id']) ? $_POST['step_id'] : '';
			}

		}
		// is_funnel_checkout_page() returns an array, so the check above always passes.
		// Only print a real checkout step: any other ID makes validation load the wrong field settings.
		if( $checkout_id && Wpfnl_functions::check_if_this_is_step_type_by_id( intval( $checkout_id ), 'checkout' ) ){
			echo '<input type="hidden" class="input-hidden _wpfunnels_checkout_id" name="_wpfunnels_checkout_id" value="' . intval( $checkout_id ) . '">';
		}
	}


	/**
	 * Redirect funnel checkout after login in checkout page
	 *
	 * @param $redirect_url
	 * @param $user
	 *
	 * @return false|string
	 */
	public function wpfnl_redirect_after_login( $redirect_url, $user ) {

		if (isset($_POST['_wpfunnels_checkout_id'])) {
			$funnel_checkout_id = $_POST['_wpfunnels_checkout_id'];
			$redirect_url = get_the_permalink($funnel_checkout_id);
		}
		return $redirect_url;

	}


	/**
     * Get Custom  Woocommerce template
     *
     * @param $template
     * @param $template_name
     * @param $template_path
	 *
     * @return mixed|string
     */

    public static function wpfunnels_woocommerce_locate_template($template, $template_name, $template_path)
    {
		/***
		 * Fires when change the wc template
		 *
		 * @since 2.8.21
		 */
		if( apply_filters( 'wpfunnels/maybe_locate_template', true ) ){
			global $woocommerce;
			$_template 		= $template;
			$plugin_path 	= WPFNL_DIR . '/woocommerce/templates/';

			if (file_exists($plugin_path . $template_name)) {
				$template = $plugin_path . $template_name;
			}

			if ( ! $template ) {
				$template = $_template;
			}
		}
        return $template;
    }


	/**
	 * Discount on checkout
	 *
	 * @param $cart_object
	 */
	public function wpfnl_checkout_discount( $cart_object ){

		if( !$this->is_funnel_checkout_product_available_on_cart() ){
			return;
		}

		if ( is_admin() && wp_doing_ajax() ){
			return;
		}
		if( isset( $_POST['wpfnl_offer_page'] ) ){
			return;
		}

		$step_id = Wpfnl_functions::get_checkout_id_from_post( $_POST );

		if( !$step_id ){
			$step_id = isset($_POST['step_id']) ? $_POST['step_id'] : '';
		}

		if( !$step_id ){
			$step_id = isset($_POST['_wpfunnels_checkout_id']) ? $_POST['_wpfunnels_checkout_id'] : '';
		}

		// The Checkout block posts no step id: its Store API requests, and the
		// cart it is drawn with, belong to the step this session loaded.
		if ( ! $step_id ) {
			$step_id = \WPFunnels\WooCommerce\Wpfnl_Block_Checkout::cart_step_id();
		}

		if( !$step_id ) {
			return;
		}

		// The step id is a form value; its discount only applies on the checkout
		// page this session actually loaded.
		if ( ! Wpfnl_functions::is_checkout_step_of_session( $step_id ) ) {
			return;
		}

		$funnel_id = Wpfnl_functions::get_funnel_id_from_step( $step_id );

		if( !$funnel_id ){
			return;
		}

		$discount_instance = new WpfnlDiscount();

		if( $discount_instance->maybe_time_bound_discount( $step_id ) && !$discount_instance->maybe_validate_discount_time( $step_id )) {
			return;
		}

		$discount = $discount_instance->get_discount_settings( $step_id );

		if( !is_array($discount) ){
			return;
		}

		if( (isset($discount['discountOptions']) &&  $discount['discountOptions'] !== 'original') ){
			if( 'regular' === $discount['discountapplyto'] ){
				foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
					$product = $cart_item['data'];
					if (isset($cart_item['bundled_by']) || $product->is_type('bundle') ) { // 'bundled_by' is a common meta key used for bundled items
						$regular_price = $product->get_regular_price();
						$regular_price = $regular_price ? $regular_price : $product->get_price();
						$cart_item['data']->set_price($regular_price);
					}
				}
			}

			$helper = CheckoutHelper::getInstance();
			// Only the step's own products are discounted, never others added to the cart.
			$total = $helper->get_step_products_subtotal( $step_id, $funnel_id );
			if ( (float) $total <= 0 ) {
				return;
			}
			$discount_value = $discount['mutedDiscountValue'];
			if ( 'discount-price' === $discount['discountOptions'] && is_numeric( $discount_value ) ) {
				// A fixed amount is in the store currency; the subtotal is in the shopper's currency.
				$discount_value = (float) $discount_value * self::get_cart_currency_rate();
			}
			$discount_amount = $discount_instance->get_discount_amount( $discount['discountOptions'], $discount_value, $total );
			$discount_amount = filter_var($discount_amount, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
			$discount_amount = apply_filters('wpfunnels/checkout_discount_amount', $discount_amount);
			$discount_amount = floatval($discount_amount);
			$cart_object->add_fee( __('Discount','wpfnl'), -$discount_amount,  true,'standard');
		}
	}


	/**
	 * Check whether funnel checkout product is available on cart or not
	 *
	 * @return boolean true if funnel checkout product is available on cart, false otherwise
	 *
	 * @access public
	 * @since 3.4.15
	 */
	public function is_funnel_checkout_product_available_on_cart() {
		if( WC()->cart->is_empty() ){
			return false;
		}
		$is_available = false;
		foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
			if( !isset( $cart_item['wpfnl_order_bump']) ){
				$is_available = true;
				break;
			}
		}
		return $is_available;
	}


	/**
	 * Get price type
	 */
	public function get_product_price_type( $funnel_id, $step_id ){

		$is_gbf = get_post_meta( $funnel_id, 'is_global_funnel', true );
		if( $is_gbf == 'no' || !$is_gbf ){
			$discount_instance = new WpfnlDiscount();
			if( $discount_instance->maybe_time_bound_discount( $step_id ) && !$discount_instance->maybe_validate_discount_time( $step_id ) ) {
				return 'original';
			}

			$discount = $discount_instance->get_discount_settings( $step_id );
			if( is_array($discount) ){
				if( $discount['discountOptions'] !== 'original' ){
					if( $discount['discountapplyto'] == 'regular' ){
						return 'regular';
					}else{
						return 'sale';
					}
				}
			}
		}
		return 'original';
	}

	/**
	 * After optin form submition set cookie data
	 * Use cookes data for checkout billings fields
     *
	 * @param $step_id
	 * @param $post_action
	 * @param $action_type
	 * @param $record
	 */

	public function get_optin_data_checkout($step_id, $post_action, $action_type, $record){
		if(isset($record->form_data['data_to_checkout']) && 'yes' == $record->form_data['data_to_checkout']){
			/**
			 * Set Cookie Data
			*/
			$cookie_name        = 'wpfunnels_send_data_checkout';
			$cookie             = isset( $_COOKIE[$cookie_name] ) ? json_decode( wp_unslash( $_COOKIE[$cookie_name] ), true ) : array();
			$cookie['after_optin_submit_send_for_checkout']   = ( isset($record->form_data['email']) && $record->form_data['email'] ) ? $record->form_data : false;
			ob_start();
			setcookie( $cookie_name, wp_json_encode( $cookie ), time() + 3600 * 6, '/', COOKIE_DOMAIN );
			ob_end_flush();
		}
	}

	/**
	 * Get Optin cookes data in checkout fields
  	 *
	 * @param $fields
	 *
	 * @return array
	 */
	public function set_option_data_in_checkout_filed($fields)
	{
		$cookie_name        = 'wpfunnels_send_data_checkout';
		$cookie             = isset( $_COOKIE[$cookie_name] ) ? json_decode( wp_unslash( $_COOKIE[$cookie_name] ), true ) : array();
		if(!empty($cookie)){
			if(isset($cookie['after_optin_submit_send_for_checkout'])){
				$first_name  	= isset($cookie['after_optin_submit_send_for_checkout']['first_name']) ? $cookie['after_optin_submit_send_for_checkout']['first_name'] : '';
				$last_name  	= isset($cookie['after_optin_submit_send_for_checkout']['last_name']) ? $cookie['after_optin_submit_send_for_checkout']['last_name'] : '';
				$phone   		= isset($cookie['after_optin_submit_send_for_checkout']['phone']) ? $cookie['after_optin_submit_send_for_checkout']['phone'] : '';
				$email   		= isset($cookie['after_optin_submit_send_for_checkout']['email']) ? $cookie['after_optin_submit_send_for_checkout']['email'] : '';
				$fields['billing']['billing_first_name']['default'] = $first_name;
				$fields['billing']['billing_last_name']['default'] 	= $last_name;
				$fields['billing']['billing_phone']['default'] 		= $phone;
				$fields['billing']['billing_email']['default'] 		= $email;
			}
		}

		$checkout_id = 0;

		if ( wp_doing_ajax() ) {
			if ( isset( $_POST['step_id'] ) ) {
				$checkout_id = intval( wp_unslash( $_POST['step_id'] ) );
			} elseif ( isset( $_POST['_wpfunnels_checkout_id'] ) ) {
				$checkout_id = intval( wp_unslash( $_POST['_wpfunnels_checkout_id'] ) );
			} elseif ( isset( $_POST['post_data'] ) ) {
				$post_data = array();
				parse_str( wp_unslash( $_POST['post_data'] ), $post_data );
				if ( isset( $post_data['_wpfunnels_checkout_id'] ) ) {
					$checkout_id = intval( $post_data['_wpfunnels_checkout_id'] );
				}
			}
		}

		if ( ! $checkout_id ) {
			$checkout_id = get_the_ID();
		}

		if ( $checkout_id ) {
			if (
				Wpfnl_functions::check_if_this_is_step_type_by_id( $checkout_id, 'checkout' ) &&
				isset( $fields['order']['order_comments']['placeholder'] )
			) {
				$fields['order']['order_comments']['placeholder'] = esc_attr__( 'Notes about your order', 'wpfnl' );
			}

			$checkout_layout = Wpfnl_functions::get_checkout_layout( $checkout_id );

			if ( 'wpfnl-modern-checkout' === $checkout_layout ) {
				if ( isset( $fields['account']['account_username'] ) ) {
					unset( $fields['account']['account_username'] );
				}
				if ( isset( $fields['account']['account_password'] ) ) {
					unset( $fields['account']['account_password'] );
				}
			}
		}

		return $fields;
	}



	/**
	 * Modifies the available payment gateways based on certain conditions.
	 *
	 * @param array $available_gateways The array of available payment gateways.
	 * @return array The modified array of available payment gateways.
	 *
	 * @since 3.1.8
	 */
	public function conditional_payment_gateways( $available_gateways ){
		if( defined('WPFNL_PRO_VERSION') ){
			$is_checkout = Wpfnl_functions::is_funnel_checkout_page();
			if( $is_checkout['status'] ){
				$is_funnel_checkout = Wpfnl_functions::check_if_this_is_step_type_by_id( $is_checkout['id'], 'checkout' );
				if( $is_funnel_checkout ){
					$disableGateways 		=  get_post_meta($is_checkout['id'], '_wpfnl_disabled_payemnts', true);
					if( is_array($disableGateways) && !empty($disableGateways ) ){
						foreach( $available_gateways as $key=>$gateway ){
							if (in_array($key, $disableGateways)){
								unset($available_gateways[$key]);
							}
						}
					}

				}
			}
		}
		return $available_gateways;
	}
}
