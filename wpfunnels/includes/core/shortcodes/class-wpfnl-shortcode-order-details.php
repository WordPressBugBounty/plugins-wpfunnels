<?php
/**
 * Order details shortcode class
 * 
 * @package
 */
namespace WPFunnels\Shortcodes;

use WPFunnels\Wpfnl_functions;

/**
 * Class WC_Shortcode_Optin
 *
 * @package WPFunnels\Shortcodes
 */
class Wpfnl_Shortcode_Order_details {

	/**
	 * Attributes
	 *
	 * @var array
	 */
	protected $attributes = array();


	/**
	 * Wpfnl_Shortcode_Order_details constructor.
     *
	 * @param array $attributes
	 */
	public function __construct( $attributes = array() ) {
		$this->attributes = $this->parse_attributes( $attributes );
	}


	/**
	 * Get shortcode attributes.
	 *
	 * @since  3.2.0
	 * @return array
	 */
	public function get_attributes() {
		return $this->attributes;
	}


	/**
	 * Parse attributes
	 *
	 * @param $attributes
	 * 
	 * @return array
	 */
	protected function parse_attributes( $attributes ) {
		$attributes = shortcode_atts(
			array(
				'class'							=> '',
				'child_order_class'				=> '',
				'step_id'						=> '',
			),
			$attributes
		);
		return $attributes;
	}


	/**
	 * Get wrapper classes
	 *
	 * @return array
	 */
	protected function get_wrapper_classes() {
		$classes = array( 'wpfnl', 'wpfnl-order-details-wrapper' );
		return $classes;
	}


	/**
	 * Content of optin form
	 *
	 * @return string
	 */
	public function get_content() {
		$output = '';

		// Default: enable demo mode in admin and REST (Divi VB) contexts.
		// Callers can override via the filter (e.g. Elementor forces false below).
		$in_preview_context = is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		$show_dummy_order_details = (bool) apply_filters(
			'wpfunnels/show_dummy_order_details',
			$in_preview_context
		);

		if(Wpfnl_functions::is_elementor_active()) {
			$elementor_preview_active = \Elementor\Plugin::$instance->preview->is_preview_mode();
			if( $elementor_preview_active ) {
				$show_dummy_order_details = apply_filters( 'wpfunnels/show_dummy_order_details', false );
			}
		}

		// The builder preview (sample data) is only for users who may build
		// funnels or see orders. Anyone else falls through to the normal path,
		// which requires the order id and key in the URL.
		if ( $show_dummy_order_details && ! Wpfnl_functions::can_preview_store_orders() ) {
			$show_dummy_order_details = false;
		}

		$is_funnel_step = $this->attributes['step_id'] ? Wpfnl_functions::maybe_funnel_step( $this->attributes['step_id'] ) : false;
		
		if( Wpfnl_functions::is_wc_active() && Wpfnl_functions::check_if_this_is_step_type('thankyou') || $show_dummy_order_details || $is_funnel_step ) {
			add_filter( 'woocommerce_order_item_permalink', '__return_false' );

			$order = false;

			$id_param  		= 'wpfnl-order';
			$key_param 		= 'wpfnl-key';
			$child_orders 	= null;
			if ( !isset($_GET[$id_param]) && $show_dummy_order_details ) {
				// Builder preview: sample data only. Funnel access can be given to roles
				// that may not see orders, so a real customer order is never shown here.
				$class = isset( $this->attributes['class'] ) ? esc_attr( $this->attributes['class'] ) : '';
				return "<div class='woocommerce'><div class='wpfnl-thankyou-wrapper " . $class . "' id='wpfnl-thankyou-wrapper'>"
					. self::get_preview_markup()
					. '</div></div>';
			}
			else {

				if (!isset($_GET[$id_param])) { //phpcs:ignore
					return '<p class="woocommerce-notice">' . __( 'Order not found. You cannot access this page directly.', 'wpfnl' ) . '</p>';
				}

				$order_id  = empty($_GET[$id_param]) ? 0 : intval($_GET[$id_param]);
				$order_key = empty($_GET[$key_param]) ? '' : wc_clean(wp_unslash($_GET[$key_param]));

				if ( $order_id > 0 ) {
					/**
					 * Fires when the page is the "Thank You" page.
					 *
					 * This hook allows you to perform actions specific to the "Thank You" page,
					 * typically triggered if there is at least one order created
					 *
					 * @param int $order_id The ID of the completed order.
					 * @since 2.0.0
					 */
					do_action('wpfunnels/page_is_thankyou',$order_id);
					$order 			= wc_get_order( $order_id );

					if (!Wpfnl_functions::is_valid_order_owner( $order, $order_key )){
						return '<p class="woocommerce-notice">' . __( 'You are not authorized to view the order details.', 'wpfnl' ) . '</p>';
					}

					$child_orders 	= get_post_meta($order_id, '_wpfnl_offer_child_orders', true);
					if ( ! $order || $order->get_order_key() !== $order_key ) {
						$order = false;
					}
				}
			}

			if( is_a( $order, 'WC_Order' ) ) {
				$class 				= isset($this->attributes['class']) ? esc_html($this->attributes['class']) : '';
				$child_order_class 	= isset($this->attributes['child_order_class']) ? esc_html($this->attributes['child_order_class']) : '';
				// Empty awaiting payment session.
				unset( WC()->session->order_awaiting_payment );
				ob_start();
				echo "<div class='woocommerce'>";
				echo "<div class='wpfnl-thankyou-wrapper ".$class."' id='wpfnl-thankyou-wrapper'>";
				wc_get_template( 'checkout/thankyou.php',
					array(
						'order' => $order
					)
				);
			}
			

			if ( $child_orders ) {
				echo "<div class='wpfnl-child-order-wrapper ".$child_order_class."' id='wpfnl-child-order-wrapper'>";
				foreach ( $child_orders as $order_id => $value) {
					wc_get_template( 'checkout/thankyou.php',
						array(
							'order' => $order
						)
					);
				}
				echo '</div>';
			}
			echo '</div>';
			echo '</div>';
			$output = ob_get_clean();
		}

		return $output;
	}
	/**
	 * Sample order details for builder previews.
	 *
	 * Uses WooCommerce's thank-you and order-details markup (classes included),
	 * so the block, widget and module settings that show or hide sections apply
	 * to the preview as they do on the real page.
	 *
	 * @return string
	 * @since 3.13.10
	 */
	public static function get_preview_markup() {
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
		$price    = function ( $amount ) use ( $currency ) {
			return function_exists( 'wc_price' ) ? wc_price( $amount, array( 'currency' => $currency ) ) : esc_html( number_format_i18n( $amount, 2 ) );
		};
		$address = implode(
			'<br/>',
			array_map(
				'esc_html',
				array(
					__( 'Jane Doe', 'wpfnl' ),
					__( '123 Sample Street', 'wpfnl' ),
					__( 'Sample City, 10001', 'wpfnl' ),
				)
			)
		);

		ob_start();
		?>
		<div class="woocommerce-order wpfnl-order-details-preview">
			<p class="woocommerce-notice woocommerce-notice--success woocommerce-thankyou-order-received"><?php esc_html_e( 'Thank you. Your order has been received.', 'wpfnl' ); ?></p>
			<ul class="woocommerce-order-overview woocommerce-thankyou-order-details order_details">
				<li class="woocommerce-order-overview__order order"><?php esc_html_e( 'Order number:', 'wpfnl' ); ?> <strong>1001</strong></li>
				<li class="woocommerce-order-overview__date date"><?php esc_html_e( 'Date:', 'wpfnl' ); ?> <strong><?php echo esc_html( date_i18n( get_option( 'date_format' ) ) ); ?></strong></li>
				<li class="woocommerce-order-overview__email email"><?php esc_html_e( 'Email:', 'wpfnl' ); ?> <strong>customer@example.com</strong></li>
				<li class="woocommerce-order-overview__total total"><?php esc_html_e( 'Total:', 'wpfnl' ); ?> <strong><?php echo wp_kses_post( $price( 49 ) ); ?></strong></li>
				<li class="woocommerce-order-overview__payment-method method"><?php esc_html_e( 'Payment method:', 'wpfnl' ); ?> <strong><?php esc_html_e( 'Credit card', 'wpfnl' ); ?></strong></li>
			</ul>
			<section class="woocommerce-order-details">
				<h2 class="woocommerce-order-details__title"><?php esc_html_e( 'Order details', 'wpfnl' ); ?></h2>
				<table class="woocommerce-table woocommerce-table--order-details shop_table order_details">
					<thead><tr><th class="woocommerce-table__product-name product-name"><?php esc_html_e( 'Product', 'wpfnl' ); ?></th><th class="woocommerce-table__product-table product-total"><?php esc_html_e( 'Total', 'wpfnl' ); ?></th></tr></thead>
					<tbody>
						<tr class="woocommerce-table__line-item order_item">
							<td class="woocommerce-table__product-name product-name"><?php esc_html_e( 'Sample product', 'wpfnl' ); ?> <strong class="product-quantity">&times;&nbsp;1</strong></td>
							<td class="woocommerce-table__product-total product-total"><?php echo wp_kses_post( $price( 49 ) ); ?></td>
						</tr>
					</tbody>
					<tfoot>
						<tr><th scope="row"><?php esc_html_e( 'Subtotal:', 'wpfnl' ); ?></th><td><?php echo wp_kses_post( $price( 49 ) ); ?></td></tr>
						<tr><th scope="row"><?php esc_html_e( 'Payment method:', 'wpfnl' ); ?></th><td><?php esc_html_e( 'Credit card', 'wpfnl' ); ?></td></tr>
						<tr><th scope="row"><?php esc_html_e( 'Total:', 'wpfnl' ); ?></th><td><?php echo wp_kses_post( $price( 49 ) ); ?></td></tr>
					</tfoot>
				</table>
			</section>
			<section class="woocommerce-customer-details">
				<section class="woocommerce-columns woocommerce-columns--2 woocommerce-columns--addresses col2-set addresses">
					<div class="woocommerce-column woocommerce-column--1 woocommerce-column--billing-address col-1">
						<h2 class="woocommerce-column__title"><?php esc_html_e( 'Billing address', 'wpfnl' ); ?></h2>
						<address><?php echo $address; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
							<p class="woocommerce-customer-details--phone">000-000-0000</p>
							<p class="woocommerce-customer-details--email">customer@example.com</p>
						</address>
					</div>
					<div class="woocommerce-column woocommerce-column--2 woocommerce-column--shipping-address col-2">
						<h2 class="woocommerce-column__title"><?php esc_html_e( 'Shipping address', 'wpfnl' ); ?></h2>
						<address><?php echo $address; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></address>
					</div>
				</section>
			</section>
		</div>
		<?php
		/**
		 * Filters the sample order details shown in builder previews.
		 *
		 * @param string $html Preview markup.
		 * @since 3.13.10
		 */
		return (string) apply_filters( 'wpfunnels/order_details_preview_html', ob_get_clean() );
	}

}
