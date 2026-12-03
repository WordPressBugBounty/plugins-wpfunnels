<?php
/**
 * Checkout helper class
 *
 * @package
 * @since 2.7.9
 */
namespace WPFunnels\Modules\Frontend\CheckoutHelper;

use Error;
use WPFunnels\Discount\WpfnlDiscount;
use WPFunnels\Modules\Frontend\Checkout\Module;
use WPFunnels\Wpfnl_functions;
use WPFunnels\Traits\SingletonTrait;
class CheckoutHelper extends Module
{

	use SingletonTrait;
    /**
     * Update order bump product and order item meta.
     *
     * @param array  $order_bump_products An array of order bump products.
     * @param int    $orderID             The ID of the order.
     *
     * @return void
     * @since 2.7.9
     */

    public function update_order_bump_product( $order_bump_products, $order_id ) {
        if ( is_array( $order_bump_products ) && $order_id ){
            $ob_products = [];
            foreach( $order_bump_products as $key => $orderBumpProduct ){
                if ( isset( $_POST['_wpfunnels_order_bump_product_'.$key] ) ) {
                    $ob_product_id = wc_clean( sanitize_text_field( wp_unslash( $_POST['_wpfunnels_order_bump_product_'.$key] ) ) );
                    $order = wc_get_order( $order_id );
                    if( $order && !is_wp_error( $order ) ){
                        $order->update_meta_data('_wpfunnels_order_bump_product', $ob_product_id);
                        foreach ($order->get_items() as $order_item_id => $order_item) {
                            $product_id = !empty($order_item['variation_id']) ? $order_item['variation_id'] :$order_item['product_id'];
                            if( $ob_product_id == $product_id ) {
								$ob_products[] = $ob_product_id;
								$order->update_meta_data('_wpfunnels_order_bump_products', $ob_products );
                                wc_add_order_item_meta($order_item_id, '_wpfunnels_order_bump', 'yes');
                            }
                        }
                        $order->save();
                    }
                }
            }
        }
    }

    /**
     * Check if the variable product is in the order items and update the main product flag.
     *
     * @param array   $order_items              An array of order items.
     * @param array   $main_products            An array of main products.
     * @param boolean $is_main_product_in_cart  Flag indicating if the main product is already in the cart.
     *
     * @return array  An array containing the updated main products and the flag indicating if the main product is in the cart.
     * @since 2.7.9
     */
    public function variable_product_check( $order_items, $main_products, $is_main_product_in_cart ) {
        if ( ! is_array( $order_items ) || ! is_array( $main_products ) || empty( $main_products ) ) {
            return [
                'main_products'           => $main_products,
                'is_main_product_in_cart' => $is_main_product_in_cart,
            ];
        }

        // Build a canonical-ID map for order items once (O(n)) instead of inside the inner loop.
        $order_item_canonical = [];
        foreach ( $order_items as $order_item ) {
            $pid = ! empty( $order_item['variation_id'] ) ? $order_item['variation_id'] : ( isset( $order_item['product_id'] ) ? $order_item['product_id'] : 0 );
            if ( $pid && ! isset( $order_item_canonical[ $pid ] ) ) {
                $obj = wc_get_product( $pid );
                $order_item_canonical[ $pid ] = $obj ? ( 'variation' === $obj->get_type() ? $obj->get_parent_id() : $obj->get_id() ) : $pid;
            }
        }

        // Build a canonical-ID map for main products once (O(m)).
        $main_canonical = [];
        foreach ( $main_products as $key => $main_product ) {
            if ( ! isset( $main_product['id'] ) ) {
                continue;
            }
            $mid = $main_product['id'];
            if ( ! isset( $main_canonical[ $mid ] ) ) {
                $obj = wc_get_product( $mid );
                $main_canonical[ $mid ] = $obj ? ( 'variation' === $obj->get_type() ? $obj->get_parent_id() : $obj->get_id() ) : $mid;
            }
        }

        // Match using pre-built maps (O(n*m) comparisons but zero extra DB calls).
        foreach ( $order_item_canonical as $pid => $canonical_pid ) {
            foreach ( $main_products as $key => $main_product ) {
                if ( ! isset( $main_product['id'] ) ) {
                    continue;
                }
                $main_canonical_id = $main_canonical[ $main_product['id'] ] ?? $main_product['id'];
                if ( (int) $main_canonical_id === (int) $canonical_pid ) {
                    $is_main_product_in_cart   = true;
                    $main_products[ $key ]['id'] = $pid;
                    break 2;
                }
            }
        }

        return [
            'main_products'           => $main_products,
            'is_main_product_in_cart' => $is_main_product_in_cart,
        ];
    }

    /**
     * Update tax total and amount for order items and calculate the updated total.
     *
     * @param WC_Order $order       The order object.
     * @param float    $cart_total  The cart total.
     *
     * @return float  The updated total after adding the tax.
     * @since 2.7.9
     */
    protected function update_tax_total_and_calculate_total( $order, $cart_total ) {
        $tax = 0;

        foreach ($order->get_items(array('tax')) as $item_id => $line_item) {
            $order_product_detail = $line_item->get_data();

            if( isset($order_product_detail['tax_total']) &&  isset($order_product_detail['rate_percent']) ){
                $prev_tax = $order_product_detail['tax_total'];
                $tax = ( $cart_total * $order_product_detail['rate_percent'] ) / 100;
                wc_update_order_item_meta($item_id, 'tax_total', $tax);
                wc_update_order_item_meta($item_id, 'tax_amount', $tax);
            }
        }
        $total = $cart_total + $tax;
        return $total;
    }

    /**
     * Update the checkout ID post meta for an order.
     *
     * @param int    $order_id      The order ID.
     * @param string $checkout_id   The checkout ID.
     * @since 2.7.9
     */
    public function update_checkout_id_post_meta($order_id, $checkout_id) {
        if ( $order_id && $checkout_id && Wpfnl_functions::is_wc_active()) {
            $checkout_id = wc_clean($checkout_id);
            $order = wc_get_order($order_id);
            if ($order) {
                $order->update_meta_data('_wpfunnels_checkout_id', $checkout_id);
                $order->save();
            }
        }
    }

    /**
     * Update order meta for a funnel order.
     *
     * This function updates the meta data for a given order to associate it with a funnel.
     * It takes the order ID and funnel ID as parameters and returns the updated funnel ID.
     *
     * @param int    $order_id  The ID of the order.
     * @param string $funnel_id The ID of the associated funnel.
     * @return int|false The updated funnel ID, or false if the update fails.
     * @since 2.7.9
     */
    public function update_order_meta_for_funnel($order_id, $funnel_id) {
        if (!$funnel_id || !$order_id || !Wpfnl_functions::is_wc_active()) {
            return false;
        }

        $funnel_id = sanitize_text_field($funnel_id);
        $order = wc_get_order($order_id);
        if (!$order) {
            return false;
        }

        $order->update_meta_data('_wpfunnels_funnel_id', $funnel_id);
        $order->update_meta_data('_wpfunnels_order', 'yes');
        $order->save();
        return $funnel_id;
    }

    /**
     * Update the unique identifier post meta for an order.
     *
     * @param int    $order_id              The order ID.
     * @param string $unique_identifier     The unique identifier.
     * @since 2.7.9
     */
    public function update_unique_identifier_post_meta($order_id, $unique_identifier) {
        if( $order_id ){
            $order = wc_get_order($order_id);
            if ( false !== is_a( $order, 'WC_Order' ) ) {
                $unique_identifier = wc_clean($unique_identifier);
                $order->update_meta_data( '_wpfunnels_order_unique_identifier', $unique_identifier);
                $order->save();
            }
        }

    }

    /**
     * Apply discount and update order total based on discount settings.
     *
     * @param int    $order_id           The ID of the order.
     * @param array  $discount           The discount settings.
     * @param bool   $is_main_product    Flag indicating if the main product is in the cart.
     * @param array  $main_products      An array of main products.
     * @param string $checkout_id        The checkout ID.
     *
     * @return int|float $total
     * @since 2.7.9
     */
    public function apply_discount_and_update_total( $order, $total, $discount, $is_main_product_in_cart ){
        if ( false === is_a( $order, 'WC_Order' ) || !is_array($discount) || !$is_main_product_in_cart ) {
            return false;
        }

        // Fetch existing fees to check if your discount fee already exists
		$existing_fees = $order->get_items('fee');


		// Initialize a variable to track if the discount fee is found
		$discount_fee_found = false;

		foreach ($existing_fees as $item_id => $item_fee) {

			// if ('Discount' === $item_fee->get_name() || 'wpfnl_discount' === $item_fee->get_meta('discount_type') ) {
			// 	$discount_fee_found = true;
			// 	break;
			// }

            if ( $item_fee->get_name() ) {
				$discount_fee_found = true;
				break;
			}
		}

        if( $discount_fee_found ){
            return false;
        }

        if ( !isset($discount['discountOptions']) || $discount['discountOptions'] === 'original') {
            return false;
        }

        $discount_instance = new WpfnlDiscount();
        $discount_amount = $discount_instance->get_discount_amount($discount['discountOptions'], $discount['mutedDiscountValue'], $total);
		
        $discount_amount = filter_var($discount_amount, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        if (!$discount_amount) {
            return false;
        }
        $discount_amount = apply_filters('wpfunnels/checkout_discount_amount', $discount_amount);
        $coupon_discount = $order->get_meta( '_cart_discount' );
        $cart_discount   = floatval($discount_amount) + floatval($coupon_discount);
        $fee = new \WC_Order_Item_Fee();
        $fee->set_name('Discount');
        $fee->set_total('-'.$cart_discount);
        $order->add_item($fee);

        $fees = $order->get_items('fee');
        $discount_fee = end($fees);
        // Add metadata to the discount fee
        $discount_fee->add_meta_data('discount_type', 'wpfnl_discount');
        $order->calculate_totals();
        $order->save();
        return true;

    }


    /**
     * Get the custom subtotal.
     * This is the subtotal without the order bump products.
     *
     * @return float The custom subtotal.
     * @since 3.0.5
     */
    public function get_custom_subtotal($is_regular = false, $product_ids = null)
	{
		$cart_subtotal = 0;
		if ( is_object( WC()->cart ) && method_exists( WC()->cart, 'get_cart' ) ) {
			$cart = \WC()->cart->get_cart();
			foreach ( $cart as $cart_item ) {
				if ( is_array( $product_ids ) && ! $this->is_cart_item_for_products( $cart_item, $product_ids, $cart ) ) {
					continue;
				}
				if( !isset($cart_item['wpfnl_order_bump']) && isset($cart_item['line_subtotal']) ){

					if( $is_regular && isset($cart_item['bundled_items']) ){
						$product_id = !empty($cart_item['variation_id']) ? $cart_item['variation_id'] : $cart_item['product_id'];
						$product = wc_get_product($product_id);
						$price = $product->get_bundle_regular_price( 'min' ) ? $product->get_bundle_regular_price( 'min' ) : $product->get_bundle_price( 'min' );
						$cart_subtotal += $price;

					}else{
						$cart_subtotal += $cart_item['line_subtotal'];
					}

				}
			}
		}
		return $cart_subtotal;
	}


    /**
     * Subtotal of the cart lines a checkout step's discount applies to.
     *
     * The step discount is for the step's own products. Other products in the
     * same cart are not discounted, except on a store checkout.
     *
     * @param int  $checkout_id Checkout step ID.
     * @param int  $funnel_id   Funnel ID.
     * @param bool $is_regular  Use regular prices for bundles.
     *
     * @return float
     * @since 3.13.10
     */
    public function get_step_products_subtotal( $checkout_id, $funnel_id, $is_regular = false ) {
		// A store checkout is the store's checkout: its discount covers the whole cart.
		if ( 'store_checkout' === get_post_meta( $funnel_id, '_wpfnl_funnel_type', true ) ) {
			return $this->get_custom_subtotal( $is_regular );
		}

		$product_ids = array();
		$products    = $this->get_main_products( $checkout_id, $funnel_id );
		foreach ( is_array( $products ) ? $products : array() as $product ) {
			$id = isset( $product['id'] ) ? absint( $product['id'] ) : 0;
			if ( ! $id ) {
				continue;
			}
			$product_ids[] = $id;
			$object        = wc_get_product( $id );
			// A variation of a configured product, or the parent of a configured variation.
			if ( $object && $object->get_parent_id() ) {
				$product_ids[] = $object->get_parent_id();
			}
		}

		return $product_ids ? $this->get_custom_subtotal( $is_regular, array_unique( $product_ids ) ) : 0;
	}


	/**
	 * Whether a cart line is one of the given products, or bundled/composed into one.
	 *
	 * @param array $cart_item   Cart line.
	 * @param array $product_ids Product, parent or variation IDs.
	 * @param array $cart        The whole cart, to follow bundle/composite parents.
	 *
	 * @return bool
	 * @since 3.13.10
	 */
	private function is_cart_item_for_products( $cart_item, $product_ids, $cart ) {
		foreach ( array( 'bundled_by', 'composite_parent' ) as $parent_key ) {
			if ( ! empty( $cart_item[ $parent_key ] ) && isset( $cart[ $cart_item[ $parent_key ] ] ) ) {
				return $this->is_cart_item_for_products( $cart[ $cart_item[ $parent_key ] ], $product_ids, $cart );
			}
		}

		$ids = array_map( 'absint', $product_ids );

		return in_array( absint( isset( $cart_item['product_id'] ) ? $cart_item['product_id'] : 0 ), $ids, true )
			|| ( ! empty( $cart_item['variation_id'] ) && in_array( absint( $cart_item['variation_id'] ), $ids, true ) );
	}


    /**
     * Retrieve the main products based on the checkout ID and funnel ID.
     *
     * @param int $checkout_id The ID of the checkout.
     * @param int $funnel_id   The ID of the funnel.
     *
     * @return array The main products.
     * @since 2.7.9
     */
    public function get_main_products($checkout_id, $funnel_id) {
        $main_products = get_post_meta($checkout_id, '_wpfnl_checkout_products', true);
        $is_gbf = get_post_meta($funnel_id, 'is_global_funnel', true);

        if ('yes' === $is_gbf) {
            $main_products = WC()->session->get('wpfunnels_global_funnel_product');
        }

        return $main_products;
    }

}
