<?php
/**
 * Checkout template
 * 
 * @package
 */
?>
<div id="wpfunnels-checkout-form" class="wpfunnels-checkout-form">
	<?php
	if ( WC()->cart && WC()->cart->is_empty() ) {
		// Editors see the design preview; buyers see why there is nothing to buy.
		\WPFunnels\Wpfnl_functions::render_empty_funnel_checkout( get_the_ID() );
	} else {
		\WPFunnels\Wpfnl_functions::clear_checkout_preview_mode();
		$checkout_html = do_shortcode( '[woocommerce_checkout]' );
		if ( empty( $checkout_html ) || trim( $checkout_html ) === '<div class="woocommerce"></div>' ) {
			echo esc_html__( 'Your cart is currently empty.', 'wpfnl' );
		} else {
			echo $checkout_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
	?>
</div>
