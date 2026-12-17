<?php
/**
 * A person's funnel journey: the funnels their orders came through and the
 * offers they took.
 *
 * @package WPFunnels\AI
 * @since 3.13.11
 */

namespace WPFunnels\AI;

defined( 'ABSPATH' ) || exit;

use GetWPF\AICore\People\PersonDataProvider;

/**
 * Class FunnelProvider
 */
class FunnelProvider implements PersonDataProvider {

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function id(): string {
		return 'wpfunnels';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return bool
	 */
	public function isAvailable(): bool {
		return function_exists( 'wc_get_orders' ) && PeopleBridge::canRead() && ( current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' ) );
	}

	/**
	 * Funnels and offers from the person's orders (latest 200).
	 *
	 * @param array $identity Identity.
	 * @return array
	 */
	public function summary( array $identity ): array {
		$match = array_values( array_filter( isset( $identity['emails'] ) ? (array) $identity['emails'] : [] ) );
		if ( ! empty( $identity['user_id'] ) ) {
			$match[] = (int) $identity['user_id'];
		}
		if ( empty( $match ) ) {
			return [];
		}
		$funnels = [];
		$offers  = [];
		foreach ( wc_get_orders(
			[
				'type'     => 'shop_order',
				'customer' => $match,
				'limit'    => 200,
			]
		) as $order ) {
			$funnel_id = (int) $order->get_meta( '_wpfunnels_funnel_id' );
			if ( ! $funnel_id ) {
				continue;
			}
			if ( ! isset( $funnels[ $funnel_id ] ) ) {
				$funnels[ $funnel_id ] = [
					'funnel_id' => $funnel_id,
					'name'      => get_the_title( $funnel_id ),
					'orders'    => 0,
					'revenue'   => 0.0,
				];
			}
			++$funnels[ $funnel_id ]['orders'];
			$funnels[ $funnel_id ]['revenue'] = round( $funnels[ $funnel_id ]['revenue'] + (float) $order->get_total(), 2 );
			$offer                            = (string) $order->get_meta( '_wpfunnels_offer_type' );
			if ( '' !== $offer ) {
				$offers[ $offer ] = isset( $offers[ $offer ] ) ? $offers[ $offer ] + 1 : 1;
			}
		}
		if ( empty( $funnels ) ) {
			return [];
		}
		return [
			'funnels'         => array_values( $funnels ),
			'offers_accepted' => $offers,
		];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string|null
	 */
	public function toolset() {
		return 'wpfunnels.reports';
	}
}
