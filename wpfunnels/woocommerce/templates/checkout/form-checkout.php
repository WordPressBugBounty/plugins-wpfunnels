<?php
$wpfunnels_dir = dirname( dirname( dirname( __FILE__ ) ) );
if ( ! defined( 'WPFNL_DIR' ) ) {
    define( 'WPFNL_DIR', $wpfunnels_dir );
}


// Layout templates are included, not required once: a page that renders the
// checkout twice (a builder preview, or a second checkout widget) must not get
// an empty form the second time.
$checkout_layout = '';
if( class_exists( '\WPFunnels\Wpfnl_functions' ) && \WPFunnels\Wpfnl_functions::is_wpfnl_pro_activated() && isset( $_SESSION[ 'checkout_layout' ] ) && 'wpfnl-express-checkout' === $_SESSION[ 'checkout_layout' ] ) {
	$checkout_layout = $_SESSION[ 'checkout_layout' ];
	unset( $_SESSION[ 'checkout_layout' ] );
	// load when funnel checkout step is express checkout

	include WPFNL_DIR . '/public/modules/checkout/templates/express-checkout-form.php';

} else if( class_exists( '\WPFunnels\Wpfnl_functions' ) && \WPFunnels\Wpfnl_functions::is_wpfnl_pro_activated() && isset( $_SESSION[ 'checkout_layout' ] ) && 'wpfnl-2-step' === $_SESSION[ 'checkout_layout' ] ) {
	$checkout_layout = $_SESSION[ 'checkout_layout' ];
	unset( $_SESSION[ 'checkout_layout' ] );

	include WPFNL_DIR . '/public/modules/checkout/templates/two-step-checkout.php';

} else if( isset( $_SESSION[ 'checkout_layout' ] ) && in_array( $_SESSION[ 'checkout_layout' ], array( 'wpfnl-modern-checkout', 'wpfnl-modern-one-column' ), true ) ) {
	include WPFNL_DIR . '/public/modules/checkout/templates/modern-checkout-form.php';

} else {

	if ( isset( $_SESSION[ 'checkout_layout' ] ) && ('wpfnl-modern-multistep' === $_SESSION[ 'checkout_layout' ]) ) {
		include WPFNL_DIR . '/public/modules/checkout/templates/modern-checkout-form.php';

	}else {
		include WPFNL_DIR . '/public/modules/checkout/templates/default-checkout-form.php';

	}

}
// session_destroy();
?>
