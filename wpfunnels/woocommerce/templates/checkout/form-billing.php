<?php
/**
 * Checkout billing information form
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/checkout/form-billing.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see     https://docs.woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 3.6.0
 * @global  WC_Checkout $checkout
 */

defined( 'ABSPATH' ) || exit;
$hide_section_settings = \WPFunnels\Wpfnl_functions::get_checkout_section_heading_settings( 'billing' , get_the_ID() );

$fields = $checkout->get_checkout_fields( 'billing' );

/*
 * Every WPFunnels layout renders billing_email up in its contact section — a
 * visible field for guests, a hidden input for logged-in customers — matching how
 * WooCommerce's own checkout keeps the email out of the billing address. Leaving it
 * here too would emit the field twice, producing two inputs sharing
 * id="billing_email", which breaks label association and browser autofill.
 *
 * This is unconditional rather than keyed off
 * did_action( 'wpfunnels/modern_checkout_email_rendered' ): the contact section sits
 * outside #customer_details, so the update_order_review fragment rebuilds the billing
 * fieldset on its own, without the contact section having run in that request.
 *
 * WC_Checkout::get_checkout_fields() caches its result on first call, and the contact
 * section calls it before this template runs, so a late woocommerce_checkout_fields
 * filter cannot remove the field — it has to come out of the local copy here.
 */
// Companion email fields, such as a "Confirm email", render with it in the
// contact section, see Wpfnl_functions::get_contact_section_fields().
$fields = array_diff_key( $fields, \WPFunnels\Wpfnl_functions::get_contact_section_fields( $fields ) );
unset( $fields['billing_email'] );

/*
 * With a shipping address the billing address hides behind "Use same address for billing",
 * which copies each shipping field into its billing twin. A billing field with no shipping
 * twin (billing phone on a store without a shipping phone, VAT number, PO reference...) can't
 * be copied, so it stays visible: a required field the buyer can't see blocks the order.
 */
$wpfnl_billing_only_fields = array();
if ( WC()->cart && WC()->cart->needs_shipping_address() ) {
	$wpfnl_shipping_fields = $checkout->get_checkout_fields( 'shipping' );
	foreach ( $fields as $key => $field ) {
		$twin = 0 === strpos( $key, 'billing_' ) ? 'shipping_' . substr( $key, strlen( 'billing_' ) ) : '';
		if ( '' === $twin || ! isset( $wpfnl_shipping_fields[ $twin ] ) ) {
			$wpfnl_billing_only_fields[ $key ] = $field;
			unset( $fields[ $key ] );
		}
	}
}

?>
<?php if ( WC()->cart && WC()->cart->needs_shipping_address() ) : ?>
	<p class="form-row form-row-wide wpfnl-billing-same-as-shipping">
		<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
			<input class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" id="billing-same-as-shipping-checkbox" type="checkbox" name="billing_same_as_shipping" value="1" checked="checked" />
			<span class="checkbox-text">
				<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 40 40" fill="none"><rect class="check-rect" x="1" y="1" width="38" height="38" rx="9" fill="#fff" stroke="#dedede" stroke-width="2"/><path class="check-tick" d="M12 22.125L16.6452 27L28 14" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>
				<?php esc_html_e( 'Use same address for billing', 'wpfnl' ); ?>
			</span>
		</label>
	</p>
<?php endif; ?>

<?php if ( $wpfnl_billing_only_fields ) : ?>
	<div class="wpfnl-billing-extra-fields woocommerce-billing-fields__field-wrapper">
		<?php
		foreach ( $wpfnl_billing_only_fields as $key => $field ) {
			woocommerce_form_field( $key, $field, $checkout->get_value( $key ) );
		}
		?>
	</div>
<?php endif; ?>

<?php $billing_container_style = ( WC()->cart && WC()->cart->needs_shipping_address() ) ? 'style="display: none;"' : ''; ?>
<div class="wpfnl-billing-fields woocommerce-billing-fields" <?php echo $billing_container_style; ?>>
	<?php if ( wc_ship_to_billing_address_only() && WC()->cart->needs_shipping() ) : ?>
		<?php if( !$hide_section_settings || ( isset($hide_section_settings['custom_heading']) && $hide_section_settings['custom_heading'] != '' )  ) { ?>
			<h3>
				<?php
				   if( isset($hide_section_settings['custom_heading']) && $hide_section_settings['custom_heading'] != '' ){
						esc_html_e( $hide_section_settings['custom_heading'], 'woocommerce' );
				   }else{
						esc_html_e( 'Billing &amp; Shipping', 'woocommerce' );
				   }
				?>
			</h3>
		<?php } ?>
	<?php else : ?>

		<?php if( !$hide_section_settings || ( isset($hide_section_settings['custom_heading']) && $hide_section_settings['custom_heading'] != '' )  ) { ?>
			<h3>
				<?php
				   if( isset($hide_section_settings['custom_heading']) && $hide_section_settings['custom_heading'] != '' ){
						esc_html_e( $hide_section_settings['custom_heading'], 'woocommerce' );
				   }else{
						esc_html_e( 'Billing details', 'woocommerce' );
				   }
				?>
			</h3>
		<?php } ?>

	<?php endif; ?>

	<?php do_action( 'woocommerce_before_checkout_billing_form', $checkout ); ?>

	<div class="woocommerce-billing-fields__field-wrapper">
		<?php
		// $fields: billing fields minus the contact section and billing-only fields (see the top).

		foreach ( $fields as $key => $field ) {
			woocommerce_form_field( $key, $field, $checkout->get_value( $key ) );
		}
		?>
	</div>

	<?php do_action( 'woocommerce_after_checkout_billing_form', $checkout ); ?>
</div>

<?php
/*
 * The modern layouts render "Create an account?" and the account username / password
 * fields in their contact section. Rendering them here too gave two inputs with
 * id="createaccount" and two visible checkboxes for a new email. The contact section sits
 * outside #customer_details, and the update_order_review fragment rebuilds this fieldset
 * without it, so the layout is checked as well as the contact section's signal.
 */
$wpfnl_contact_owns_account = did_action( 'wpfunnels/modern_checkout_account_rendered' )
	|| in_array( \WPFunnels\Wpfnl_functions::get_checkout_layout( get_the_ID() ), array( 'wpfnl-modern-checkout', 'wpfnl-modern-one-column' ), true );
$wpfnl_account_fields       = $checkout->get_checkout_fields( 'account' );
if ( $wpfnl_contact_owns_account ) {
	unset( $wpfnl_account_fields['account_username'], $wpfnl_account_fields['account_password'] );
}
?>
<?php if ( ! is_user_logged_in() && $checkout->is_registration_enabled() ) : ?>
	<div class="woocommerce-account-fields">
		<?php if ( ! $checkout->is_registration_required() && ! $wpfnl_contact_owns_account ) : ?>

			<p class="form-row form-row-wide create-account">
				<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
					<input class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" id="createaccount" <?php checked( ( true === $checkout->get_value( 'createaccount' ) || ( true === apply_filters( 'woocommerce_create_account_default_checked', false ) ) ), true ); ?> type="checkbox" name="createaccount" value="1" /> <span><?php esc_html_e( 'Create an account?', 'woocommerce' ); ?></span>
				</label>
			</p>

		<?php endif; ?>

		<?php do_action( 'woocommerce_before_checkout_registration_form', $checkout ); ?>

		<?php if ( $wpfnl_account_fields ) : ?>

			<div class="create-account">
				<?php foreach ( $wpfnl_account_fields as $key => $field ) : ?>
					<?php woocommerce_form_field( $key, $field, $checkout->get_value( $key ) ); ?>
				<?php endforeach; ?>
				<div class="clear"></div>
			</div>

		<?php endif; ?>

		<?php do_action( 'woocommerce_after_checkout_registration_form', $checkout ); ?>
	</div>
<?php endif; ?>
