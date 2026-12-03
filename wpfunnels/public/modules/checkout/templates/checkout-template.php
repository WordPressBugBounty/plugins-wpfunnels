<?php
// Exit if accessed directly.
use WPFunnels\Wpfnl;
use WPFunnels\Wpfnl_functions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$checkout_layout = Wpfnl_functions::get_checkout_layout( $checkout_id );

$floating_label = Wpfnl_functions::get_checkout_step_setting( $checkout_id, 'wpfnl_floating_label', 'wpfnl-col-2' );

if( PHP_SESSION_DISABLED == session_status() ) {
	session_start();
}
$_SESSION[ 'checkout_layout' ] = $checkout_layout;

if( \WPFunnels\Wpfnl_functions::is_wpfnl_pro_activated() && 'wpfnl-express-checkout' === $checkout_layout ) {
	$checkout_layout .= ' wpfnl-multistep';
}

if( \WPFunnels\Wpfnl_functions::is_wpfnl_pro_activated() && 'wpfnl-2-step' === $checkout_layout ) {
	$checkout_layout .= ' wpfnl-multistep';
}

// Add shared modern checkout class for both modern layouts
if( 'wpfnl-modern-one-column' === $checkout_layout || 'wpfnl-modern-checkout' === $checkout_layout ) {
	if( false === strpos( $checkout_layout, 'wpfnl-modern-checkout' ) ) {
		$checkout_layout .= ' wpfnl-modern-checkout';
	}
}

if( 'wpfnl-modern-multistep' === $checkout_layout ) {
	$checkout_layout .= ' wpfnl-modern-checkout';
}

?>

<div id="wpfnl-checkout-form" class="wpfnl-checkout  <?php echo esc_attr( $checkout_layout ); ?>  <?php echo esc_attr( $floating_label ); ?> ">
	<?php
	if ( WC()->cart && WC()->cart->is_empty() ) {
		// Editors see the design preview; buyers see why there is nothing to buy.
		\WPFunnels\Wpfnl_functions::render_empty_funnel_checkout( $checkout_id );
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
