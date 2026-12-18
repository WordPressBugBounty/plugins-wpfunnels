<?php
/**
 * WooCommerce Checkout block on funnel checkout steps.
 *
 * A funnel checkout step renders WooCommerce's checkout wherever a builder
 * outputs `[woocommerce_checkout]`. When the step uses the Checkout block
 * (see step_uses_block()), that shortcode is answered with the store's
 * Checkout block instead, and the funnel logic that the classic form carries
 * in posted fields runs on the Store API instead:
 *
 * - the order is linked to the funnel step (meta, discount, order bumps,
 *   `wpfunnels/funnel_order_placed`) when the Store API places it, so the
 *   shopper is sent on to the funnel's next step;
 * - the step discount and the step's custom prices apply to Store API cart
 *   requests, so the block shows and charges what the classic form would;
 * - order bumps render around the block and refresh its cart.
 *
 * The step a Store API request belongs to is the one this session last
 * loaded (see Wpfnl_functions::remember_checkout_step()). Loading any other
 * cart or checkout page forgets it, so a later ordinary checkout is never
 * taken for a funnel one.
 *
 * Store API orders from a classic step (express payment buttons such as
 * Apple Pay or Google Pay post to the Store API) are linked the same way.
 *
 * @package WPFunnels\WooCommerce
 * @since   3.13.12
 */

namespace WPFunnels\WooCommerce;

defined( 'ABSPATH' ) || exit;

use WPFunnels\Traits\SingletonTrait;
use WPFunnels\Wpfnl_functions;

/**
 * Class Wpfnl_Block_Checkout
 *
 * @since 3.13.12
 */
class Wpfnl_Block_Checkout {

	use SingletonTrait;

	/**
	 * General setting: which checkout form funnel checkout steps use.
	 *
	 * 'auto' follows the store's checkout page, except on steps that need the
	 * classic form; 'classic' and 'block' force one.
	 */
	const SETTING = 'checkout_form';

	/**
	 * Values of the setting.
	 */
	const MODES = array( 'auto', 'classic', 'block' );

	/**
	 * Checkout layouts the Checkout block can stand in for. Every other layout
	 * (multistep, two-step, express, modern) is drawn by the classic form.
	 */
	const BLOCK_LAYOUTS = array( '', 'wpfnl-col-1', 'wpfnl-col-2' );

	/**
	 * Order item meta marking an order bump line.
	 */
	const BUMP_ITEM_META = '_wpfunnels_order_bump';

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_filter( 'pre_do_shortcode_tag', array( $this, 'maybe_render_block_checkout' ), 10, 2 );
		add_action( 'wp', array( $this, 'forget_step_off_funnel' ), 20 );

		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'mark_order_bump_line' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'link_store_api_order' ), 5, 1 );

		add_action( 'wp_enqueue_scripts', array( $this, 'register_scripts' ) );
		add_action( 'admin_notices', array( $this, 'block_mode_notice' ) );
	}

	/**
	 * Whether this WooCommerce can render the Checkout block.
	 *
	 * @return bool
	 */
	public static function is_supported() {
		return function_exists( 'WC' )
			&& class_exists( '\Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils' )
			&& function_exists( 'do_blocks' );
	}

	/**
	 * The checkout form setting.
	 *
	 * @return string One of self::MODES.
	 */
	public static function mode() {
		$settings = Wpfnl_functions::get_general_settings();
		$mode     = isset( $settings[ self::SETTING ] ) ? (string) $settings[ self::SETTING ] : 'auto';

		return in_array( $mode, self::MODES, true ) ? $mode : 'auto';
	}

	/**
	 * Whether the store's own checkout page uses the Checkout block.
	 *
	 * @return bool
	 */
	public static function store_uses_block() {
		if ( ! self::is_supported() ) {
			return false;
		}

		try {
			return (bool) \Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils::is_checkout_block_default();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Whether a checkout step renders the Checkout block.
	 *
	 * @param int         $step_id Checkout step ID.
	 * @param string|null $layout  The step's layout as its builder chose it; null to read it.
	 * @return bool
	 */
	public static function step_uses_block( $step_id, $layout = null ) {
		$step_id = absint( $step_id );
		$uses    = false;

		if ( $step_id && self::is_supported() && ! self::is_lms_step( $step_id ) ) {
			$mode = self::mode();

			if ( 'block' === $mode ) {
				$uses = true;
			} elseif ( 'auto' === $mode ) {
				$layout = null === $layout ? self::current_layout() : (string) $layout;
				$uses   = self::store_uses_block()
					&& in_array( $layout, self::BLOCK_LAYOUTS, true )
					&& ! self::has_custom_fields( $step_id );
			}
		}

		/**
		 * Filter whether a funnel checkout step renders the WooCommerce Checkout block.
		 *
		 * @param bool   $uses    Whether it does.
		 * @param int    $step_id Checkout step ID.
		 * @param string $mode    The checkout form setting: auto, classic or block.
		 *
		 * @since 3.13.12
		 */
		return (bool) apply_filters( 'wpfunnels/checkout_step_uses_block', $uses, $step_id, self::mode() );
	}

	/**
	 * Why a step that would follow the store's Checkout block keeps the classic form.
	 *
	 * For the admin: '' when the step uses the block, or the store does not.
	 *
	 * @param int $step_id Checkout step ID.
	 * @return string
	 */
	public static function classic_reason( $step_id ) {
		if ( 'auto' !== self::mode() || ! self::store_uses_block() ) {
			return '';
		}
		if ( self::is_lms_step( $step_id ) ) {
			return __( 'LMS funnels use the classic checkout form.', 'wpfnl' );
		}
		if ( self::has_custom_fields( $step_id ) ) {
			return __( 'This step has custom checkout fields, which only the classic checkout form shows.', 'wpfnl' );
		}

		$layout = get_post_meta( $step_id, '_wpfnl_checkout_layout', true );
		if ( $layout && ! in_array( self::layout_session_value( $layout ), self::BLOCK_LAYOUTS, true ) ) {
			return __( 'This step uses a multistep, two-step, express or modern layout, which only the classic checkout form has.', 'wpfnl' );
		}

		return '';
	}

	/**
	 * Answer `[woocommerce_checkout]` on a block checkout step with the Checkout block.
	 *
	 * @param false|string $output Short-circuit output.
	 * @param string       $tag    Shortcode tag.
	 * @return false|string
	 */
	public function maybe_render_block_checkout( $output, $tag ) {
		if ( 'woocommerce_checkout' !== $tag || false !== $output || is_admin() || wp_doing_ajax() ) {
			return $output;
		}

		$step_id = self::current_step_id();
		if ( ! $step_id || ! self::step_uses_block( $step_id ) ) {
			return $output;
		}

		$block = self::checkout_block_markup();
		if ( '' === $block ) {
			return $output;
		}

		// The classic layout templates read and clear this; the block has none.
		if ( isset( $_SESSION['checkout_layout'] ) ) {
			unset( $_SESSION['checkout_layout'] );
		}

		wp_enqueue_script( 'wpfnl-block-checkout' );

		$bumps = $this->render_order_bumps( $step_id );

		return sprintf(
			'<div class="wpfnl-block-checkout" data-step="%1$d">%2$s%3$s%4$s</div>',
			$step_id,
			$bumps['before'],
			do_blocks( $block ),
			$bumps['after']
		);
	}

	/**
	 * On WPFunnels screens, say what forcing the Checkout block leaves out.
	 *
	 * Known limits, kept visible rather than failing quietly: the block has no
	 * WPFunnels layouts and no WPFunnels Pro custom checkout fields.
	 */
	public function block_mode_notice() {
		if ( 'block' !== self::mode() || ! current_user_can( 'wpf_manage_funnels' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || ( false === strpos( (string) $screen->id, 'wp_funnels' ) && false === strpos( (string) $screen->id, 'wpfunnels' ) ) ) {
			return;
		}

		if ( ! self::is_supported() ) {
			$message = __( 'Funnel checkout steps are set to use the WooCommerce Checkout block, but this WooCommerce version cannot render it. Steps use the classic checkout form instead.', 'wpfnl' );
		} else {
			$message = __( 'Funnel checkout steps use the WooCommerce Checkout block. Their WPFunnels layouts (multistep, two-step, express, modern) and WPFunnels Pro custom checkout fields do not apply to it. To keep them, set Settings > Advanced > Checkout Form on Funnel Steps to "Match the store checkout" or "Classic checkout".', 'wpfnl' );
		}

		printf( '<div class="notice notice-info wpfnl-block-checkout-notice"><p>%s</p></div>', esc_html( $message ) );
	}

	/**
	 * Forget the funnel checkout step when the shopper loads another cart or checkout page.
	 */
	public function forget_step_off_funnel() {
		if ( is_admin() || wp_doing_ajax() || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		if ( ! function_exists( 'is_checkout' ) || ! ( is_checkout() || is_cart() ) ) {
			return;
		}
		if ( self::current_step_id() ) {
			return;
		}

		WC()->session->set( 'wpfnl_checkout_step_id', null );
	}

	/**
	 * Mark order bump lines on the order, from the cart item that carried them.
	 *
	 * Runs for classic and Store API orders alike.
	 *
	 * @param \WC_Order_Item_Product $item     Order item.
	 * @param string                 $cart_key Cart item key.
	 * @param array                  $values   Cart item.
	 */
	public function mark_order_bump_line( $item, $cart_key, $values ) {
		if ( ! empty( $values['wpfnl_order_bump'] ) && is_object( $item ) && method_exists( $item, 'update_meta_data' ) ) {
			$item->update_meta_data( self::BUMP_ITEM_META, 'yes' );
		}
	}

	/**
	 * Link a Store API order to the funnel checkout step this session loaded.
	 *
	 * @param \WC_Order $order Order being placed.
	 */
	public function link_store_api_order( $order ) {
		if ( ! $order instanceof \WC_Order || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}

		// Already linked: a retried payment reuses the draft order.
		if ( $order->get_meta( '_wpfunnels_funnel_id' ) ) {
			return;
		}

		$step_id = self::store_api_step_id();
		if ( ! $step_id || ! class_exists( '\WPFunnels\Modules\Frontend\Checkout\Module' ) ) {
			return;
		}

		$funnel_id = Wpfnl_functions::get_funnel_id_from_step( $step_id );
		if ( ! $funnel_id || ! self::order_has_step_product( $order, $step_id ) ) {
			return;
		}

		$bump_products = array();
		foreach ( $order->get_items() as $item ) {
			if ( 'yes' === $item->get_meta( self::BUMP_ITEM_META ) ) {
				$bump_products[] = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
			}
		}

		\WPFunnels\Modules\Frontend\Checkout\Module::link_order_to_funnel( $order, $step_id, $funnel_id, '', $bump_products );
	}

	/**
	 * Whether this request is a WooCommerce Store API request.
	 *
	 * @return bool
	 */
	public static function is_store_api_request() {
		return function_exists( 'WC' ) && method_exists( WC(), 'is_store_api_request' ) && WC()->is_store_api_request();
	}

	/**
	 * The funnel checkout step the cart is being priced for, when the form posts none.
	 *
	 * A Store API request, or the render of a block checkout step (the block is
	 * drawn with a cart computed during the page load).
	 *
	 * @return int
	 */
	public static function cart_step_id() {
		$step_id = self::store_api_step_id();
		if ( $step_id || wp_doing_ajax() || ! did_action( 'wp' ) ) {
			return $step_id;
		}

		$current = self::current_step_id();

		return $current && Wpfnl_functions::is_checkout_step_of_session( $current ) ? $current : 0;
	}

	/**
	 * The funnel checkout step of a Store API request, or 0.
	 *
	 * @return int
	 */
	public static function store_api_step_id() {
		if ( ! self::is_store_api_request() || ! WC()->session ) {
			return 0;
		}

		$step_id = absint( WC()->session->get( 'wpfnl_checkout_step_id' ) );

		return $step_id && Wpfnl_functions::check_if_this_is_step_type_by_id( $step_id, 'checkout' ) ? $step_id : 0;
	}

	/**
	 * Register the script that keeps order bumps and the Checkout block in step.
	 */
	public function register_scripts() {
		wp_register_script(
			'wpfnl-block-checkout',
			WPFNL_URL . 'public/assets/js/wpfnl-block-checkout.js',
			array( 'jquery', 'wp-data' ),
			WPFNL_VERSION,
			true
		);
	}

	/**
	 * Order bumps of a step, rendered for the block: those placed before the
	 * checkout form go above it, the rest below.
	 *
	 * @param int $step_id Checkout step ID.
	 * @return array{before: string, after: string}
	 */
	private function render_order_bumps( $step_id ) {
		$out = array(
			'before' => '',
			'after'  => '',
		);

		$settings = Wpfnl_functions::get_ob_settings( $step_id );
		if ( ! is_array( $settings ) ) {
			return $out;
		}

		$funnel_id = Wpfnl_functions::get_funnel_id_from_step( $step_id );
		$settings  = apply_filters( 'wpfunnels/order_bump_settings', $settings, $funnel_id, $step_id );

		foreach ( $settings as $key => $bump ) {
			if ( ! is_array( $bump ) || empty( $bump['isEnabled'] ) || empty( $bump['product'] ) || empty( $bump['selectedStyle'] ) ) {
				continue;
			}
			if ( class_exists( '\WPFunnels\Rules\Wpfnl_Order_Bump_Rules' ) && ! \WPFunnels\Rules\Wpfnl_Order_Bump_Rules::should_display_order_bump( $bump ) ) {
				continue;
			}

			$style = sanitize_file_name( (string) $bump['selectedStyle'] );
			$file  = WPFNL_DIR . 'public/modules/checkout/templates-style/order-bump-template-' . $style . '.php';
			if ( ! file_exists( $file ) ) {
				continue;
			}

			$where = isset( $bump['position'] ) && in_array( $bump['position'], array( 'before-checkout', 'popup' ), true ) ? 'before' : 'after';

			$out[ $where ] .= self::render_template( $file, $bump, $key, $step_id );
		}

		foreach ( $out as $where => $html ) {
			if ( '' !== $html ) {
				$out[ $where ] = '<div class="wpfnl-block-checkout__order-bumps wpfnl-block-checkout__order-bumps--' . $where . '">' . $html . '</div>';
			}
		}

		return $out;
	}

	/**
	 * Render one order bump template with the variables it expects.
	 *
	 * @param string     $file        Template file.
	 * @param array      $settings    Order bump settings.
	 * @param int|string $key         Order bump key.
	 * @param int        $checkout_id Checkout step ID.
	 * @return string
	 */
	private static function render_template( $file, $settings, $key, $checkout_id ) {
		$type = 'wc';

		ob_start();
		include $file;

		return (string) ob_get_clean();
	}

	/**
	 * The store's Checkout block markup, or WooCommerce's default one.
	 *
	 * @return string
	 */
	public static function checkout_block_markup() {
		$page_id = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'checkout' ) : 0;
		$content = $page_id > 0 ? (string) get_post_field( 'post_content', $page_id ) : '';

		// The store's own Checkout block, when it is laid out; otherwise WooCommerce's default.
		$block  = $content ? self::find_block( parse_blocks( $content ), 'woocommerce/checkout' ) : null;
		$markup = $block && ! empty( $block['innerBlocks'] ) ? serialize_block( $block ) : self::default_checkout_block_content();
		if ( '' === $markup && $block ) {
			$markup = serialize_block( $block );
		}

		/**
		 * Filter the Checkout block markup funnel checkout steps render.
		 *
		 * @param string $markup Block markup.
		 *
		 * @since 3.13.12
		 */
		return (string) apply_filters( 'wpfunnels/checkout_block_markup', $markup );
	}

	/**
	 * WooCommerce's default Checkout block content, as it creates the checkout page with.
	 *
	 * @return string
	 */
	private static function default_checkout_block_content() {
		if ( ! class_exists( 'WC_Install' ) || ! method_exists( 'WC_Install', 'get_checkout_block_content' ) ) {
			return '';
		}

		try {
			$method = new \ReflectionMethod( 'WC_Install', 'get_checkout_block_content' );
			$method->setAccessible( true );

			return (string) $method->invoke( null );
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * First block of a name in a parsed block tree.
	 *
	 * @param array  $blocks Parsed blocks.
	 * @param string $name   Block name.
	 * @return array|null
	 */
	private static function find_block( array $blocks, $name ) {
		foreach ( $blocks as $block ) {
			if ( isset( $block['blockName'] ) && $name === $block['blockName'] ) {
				return $block;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$found = self::find_block( $block['innerBlocks'], $name );
				if ( $found ) {
					return $found;
				}
			}
		}

		return null;
	}

	/**
	 * The funnel checkout step being rendered, or 0.
	 *
	 * @return int
	 */
	private static function current_step_id() {
		$post = get_post();
		if ( ! $post || ! Wpfnl_functions::check_if_this_is_step_type_by_id( $post->ID, 'checkout' ) ) {
			return 0;
		}

		return (int) $post->ID;
	}

	/**
	 * The layout the step's builder chose for this render ('' when none).
	 *
	 * @return string
	 */
	private static function current_layout() {
		return isset( $_SESSION['checkout_layout'] ) ? (string) $_SESSION['checkout_layout'] : '';
	}

	/**
	 * The session value a stored layout setting maps to.
	 *
	 * @param string $layout Stored layout.
	 * @return string
	 */
	private static function layout_session_value( $layout ) {
		$map = array(
			'one-column'             => 'wpfnl-col-1',
			'1col'                   => 'wpfnl-col-1',
			'two-column'             => 'wpfnl-col-2',
			'2col'                   => 'wpfnl-col-2',
			'multistep'              => 'wpfnl-multistep',
			'wpfnl-two-step'         => 'wpfnl-2-step',
			'wpfnl-express-checkout' => 'wpfnl-express-checkout',
		);

		return isset( $map[ $layout ] ) ? $map[ $layout ] : (string) $layout;
	}

	/**
	 * Whether a step has custom checkout fields (WPFunnels Pro field editor).
	 *
	 * @param int $step_id Checkout step ID.
	 * @return bool
	 */
	private static function has_custom_fields( $step_id ) {
		foreach ( array( 'wpfnl_checkout_billing_fields', 'wpfnl_checkout_shipping_fields', 'wpfnl_checkout_additional_fields' ) as $meta_key ) {
			if ( get_post_meta( $step_id, $meta_key, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a step belongs to an LMS funnel.
	 *
	 * @param int $step_id Checkout step ID.
	 * @return bool
	 */
	private static function is_lms_step( $step_id ) {
		$funnel_id = Wpfnl_functions::get_funnel_id_from_step( $step_id );

		return $funnel_id && 'lms' === get_post_meta( $funnel_id, '_wpfnl_funnel_type', true );
	}

	/**
	 * Whether an order holds one of the step's own products.
	 *
	 * @param \WC_Order $order   Order.
	 * @param int       $step_id Checkout step ID.
	 * @return bool
	 */
	private static function order_has_step_product( $order, $step_id ) {
		foreach ( $order->get_items() as $item ) {
			$product_id = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
			if ( Wpfnl_functions::is_checkout_step_product( $step_id, $product_id ) ) {
				return true;
			}
		}

		return false;
	}
}
