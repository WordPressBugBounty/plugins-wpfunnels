<?php
/**
 * MCP tools about one person and about connected CRMs:
 *   - get-person-funnel-journey: the funnels and steps a person went
 *     through, offers taken, opt-ins, funnel orders.
 *   - list-crm-connections: which CRMs WPFunnels Pro is connected to,
 *     status only. Credentials are never read out.
 *
 * @package WPFunnels\MCP\Tools
 * @since 3.13.11
 */

namespace WPFunnels\MCP\Tools;

defined( 'ABSPATH' ) || exit;

use WPFunnels\MCP\Helpers\MCPHelper;

/**
 * Class PersonTools
 */
class PersonTools {

	/**
	 * CRM keys of `_wpfnl_addons_cred` and their display names.
	 */
	const CRMS = array(
		'mailchimp'    => 'Mailchimp',
		'activecamp'   => 'ActiveCampaign',
		'cc'           => 'Constant Contact',
		'zoho'         => 'Zoho CRM',
		'aweber'       => 'AWeber',
		'getresponse'  => 'GetResponse',
		'encharge'     => 'Encharge',
		'sendinblue'   => 'Brevo (Sendinblue)',
		'hubspot'      => 'HubSpot',
		'omnisend'     => 'Omnisend',
		'convertkit'   => 'Kit (ConvertKit)',
		'pabbly'       => 'Pabbly Connect',
		'pabbly_email' => 'Pabbly Email Marketing',
		'mailpoet'     => 'MailPoet',
		'mailerlite'   => 'MailerLite',
		'zapier'       => 'Zapier',
		'drip'         => 'Drip',
		'wpfusion'     => 'WP Fusion',
	);

	/**
	 * Tool definitions.
	 *
	 * @return array
	 */
	public static function definitions() {
		return array(
			'wpfunnels/get-person-funnel-journey' => array(
				'description' => 'The funnels one person went through (by customer_email or user_id): steps visited with dates and conversions, offers accepted (order bump, upsell, downsell), opt-in submissions and funnel orders with revenue.',
				'category'    => 'reports',
				'readonly'    => true,
				'destructive' => false,
				'parameters'  => array(
					'type'       => 'object',
					'properties' => array(
						'customer_email' => array(
							'type'   => 'string',
							'format' => 'email',
						),
						'user_id'        => array( 'type' => 'integer' ),
						'funnel_id'      => array(
							'type'        => 'integer',
							'description' => 'Only this funnel.',
						),
					),
				),
				'callback'    => array( __CLASS__, 'personJourney' ),
			),
			'wpfunnels/list-crm-connections'      => array(
				'description'         => 'CRMs WPFunnels Pro can send leads to and whether each is connected. Status only: credentials are never returned.',
				'category'            => 'integrations',
				'readonly'            => true,
				'destructive'         => false,
				'parameters'          => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
				'callback'            => array( __CLASS__, 'crmConnections' ),
				'permission_callback' => array( __CLASS__, 'canManage' ),
			),
		);
	}

	/**
	 * CRM status needs manage_options.
	 *
	 * @return bool|\WP_Error
	 */
	public static function canManage() {
		return current_user_can( 'manage_options' ) ? true : MCPHelper::error( 'forbidden', 'You are not allowed to view CRM connections.', array( 'status' => 403 ) );
	}

	/**
	 * One person's funnel journey.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function personJourney( $input = array() ) {
		global $wpdb;
		$email     = isset( $input['customer_email'] ) ? sanitize_email( $input['customer_email'] ) : '';
		$user_id   = isset( $input['user_id'] ) ? (int) $input['user_id'] : 0;
		$funnel_id = isset( $input['funnel_id'] ) ? (int) $input['funnel_id'] : 0;
		if ( ! $email && ! $user_id ) {
			return MCPHelper::error( 'missing_param', 'Give customer_email or user_id.' );
		}
		if ( $user_id && ! $email ) {
			$user = get_userdata( $user_id );
			if ( ! $user ) {
				return MCPHelper::error( 'not_found', sprintf( 'WordPress user %d not found.', $user_id ) );
			}
			$email = $user->user_email;
		}
		if ( $email && ! $user_id ) {
			$user    = get_user_by( 'email', $email );
			$user_id = $user ? (int) $user->ID : 0;
		}

		// Orders of the person (billing email or customer id).
		$order_ids = array();
		if ( function_exists( 'wc_get_orders' ) ) {
			$order_ids = array_map(
				'intval',
				wc_get_orders(
					array(
						'customer' => array_filter( array( $email, $user_id ) ),
						'limit'    => 500,
						'return'   => 'ids',
					)
				)
			);
		}

		$funnel_sql = $funnel_id ? $wpdb->prepare( ' AND funnel_id = %d', $funnel_id ) : '';

		// Step visits: logged-in visits, and visits tied to the person's orders.
		$visit_ids = array();
		if ( $user_id ) {
			$visit_ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}wpfnl_analytics WHERE user_id = %d{$funnel_sql} ORDER BY id DESC LIMIT 300", $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		if ( $order_ids ) {
			$by_order  = $wpdb->get_col( "SELECT analytics_id FROM {$wpdb->prefix}wpfnl_analytics_meta WHERE meta_key = 'wpfunnel_order_id' AND meta_value IN ('" . implode( "','", $order_ids ) . "') LIMIT 300" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$visit_ids = array_unique( array_merge( $visit_ids, $by_order ) );
		}
		$visits = array();
		if ( $visit_ids ) {
			$ids  = implode( ',', array_map( 'intval', $visit_ids ) );
			$rows = $wpdb->get_results( "SELECT id, funnel_id, step_id, date_created FROM {$wpdb->prefix}wpfnl_analytics WHERE id IN ({$ids}){$funnel_sql} ORDER BY date_created ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$meta = array();
			foreach ( (array) $wpdb->get_results( "SELECT analytics_id, meta_key, meta_value FROM {$wpdb->prefix}wpfnl_analytics_meta WHERE analytics_id IN ({$ids}) AND meta_key IN ('conversion','offer-type','wpfunnel_order_id','wpfunnel_optin_submit')", ARRAY_A ) as $m ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$meta[ (int) $m['analytics_id'] ][ $m['meta_key'] ] = $m['meta_value'];
			}
			foreach ( (array) $rows as $row ) {
				$m        = isset( $meta[ (int) $row['id'] ] ) ? $meta[ (int) $row['id'] ] : array();
				$visits[] = array(
					'funnel_id'  => (int) $row['funnel_id'],
					'step_id'    => (int) $row['step_id'],
					'step'       => get_the_title( (int) $row['step_id'] ),
					'step_type'  => (string) get_post_meta( (int) $row['step_id'], '_step_type', true ),
					'date'       => $row['date_created'],
					'converted'  => isset( $m['conversion'] ) && 'yes' === $m['conversion'],
					'offer_type' => isset( $m['offer-type'] ) ? $m['offer-type'] : null,
					'order_id'   => isset( $m['wpfunnel_order_id'] ) ? (int) $m['wpfunnel_order_id'] : null,
				);
			}
		}

		// Funnel orders with offer revenue.
		$orders = array();
		if ( $order_ids || $user_id ) {
			$where = array();
			if ( $order_ids ) {
				$where[] = 'order_id IN (' . implode( ',', $order_ids ) . ')';
			}
			if ( $user_id ) {
				$where[] = $wpdb->prepare( 'customer_id = %d', $user_id );
			}
			$orders = $wpdb->get_results( "SELECT order_id, funnel_id, parent_id, total_sales, orderbump_sales, upsell_sales, downsell_sales, status, date_created FROM {$wpdb->prefix}wpfnl_stats WHERE (" . implode( ' OR ', $where ) . "){$funnel_sql} ORDER BY date_created DESC LIMIT 100", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		// Opt-ins.
		$optins = $email ? $wpdb->get_results( $wpdb->prepare( "SELECT funnel_id, step_id, date_created FROM {$wpdb->prefix}wpfnl_optin_entries WHERE email = %s{$funnel_sql} ORDER BY id DESC LIMIT 50", $email ), ARRAY_A ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Group by funnel.
		$funnels = array();
		$touch   = static function ( $id ) use ( &$funnels ) {
			if ( ! isset( $funnels[ $id ] ) ) {
				$funnels[ $id ] = array(
					'funnel_id' => $id,
					'funnel'    => get_the_title( $id ),
					'steps'     => array(),
					'orders'    => array(),
					'optins'    => array(),
					'revenue'   => 0.0,
					'offers'    => array(
						'orderbump' => 0.0,
						'upsell'    => 0.0,
						'downsell'  => 0.0,
					),
				);
			}
		};
		foreach ( $visits as $visit ) {
			$touch( $visit['funnel_id'] );
			$funnels[ $visit['funnel_id'] ]['steps'][] = array_diff_key( $visit, array( 'funnel_id' => true ) );
		}
		foreach ( (array) $orders as $order ) {
			$id = (int) $order['funnel_id'];
			$touch( $id );
			$funnels[ $id ]['orders'][]            = array(
				'order_id'        => (int) $order['order_id'],
				'parent_order_id' => (int) $order['parent_id'],
				'total'           => (float) $order['total_sales'],
				'status'          => $order['status'],
				'date'            => $order['date_created'],
			);
			$funnels[ $id ]['revenue']             = round( $funnels[ $id ]['revenue'] + (float) $order['total_sales'], 2 );
			$funnels[ $id ]['offers']['orderbump'] = round( $funnels[ $id ]['offers']['orderbump'] + (float) $order['orderbump_sales'], 2 );
			$funnels[ $id ]['offers']['upsell']    = round( $funnels[ $id ]['offers']['upsell'] + (float) $order['upsell_sales'], 2 );
			$funnels[ $id ]['offers']['downsell']  = round( $funnels[ $id ]['offers']['downsell'] + (float) $order['downsell_sales'], 2 );
		}
		foreach ( (array) $optins as $optin ) {
			$id = (int) $optin['funnel_id'];
			$touch( $id );
			$funnels[ $id ]['optins'][] = array(
				'step_id' => (int) $optin['step_id'],
				'date'    => $optin['date_created'],
			);
		}
		foreach ( $funnels as $id => $funnel ) {
			$funnels[ $id ]['steps'] = array_slice( $funnel['steps'], -30 );
		}

		return array(
			'person'  => array(
				'email'   => $email,
				'user_id' => $user_id ? $user_id : null,
			),
			'funnels' => array_values( $funnels ),
			'note'    => empty( $funnels ) ? 'No funnel activity found. Guest visits can only be linked through the person\'s orders or opt-ins.' : '',
		);
	}

	/**
	 * CRM connections, status only.
	 *
	 * @return array
	 */
	public static function crmConnections() {
		if ( ! defined( 'WPFNL_PRO_VERSION' ) && ! class_exists( 'WPFunnelsPro\\Wpfnl_Pro' ) ) {
			return array(
				'available'   => false,
				'connections' => array(),
				'note'        => 'CRM integrations need WPFunnels Pro.',
			);
		}
		$stored = get_option( '_wpfnl_addons_cred', array() );
		$stored = is_array( $stored ) ? $stored : array();
		$rows   = array();
		foreach ( self::CRMS as $key => $label ) {
			$entry  = isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array();
			$status = isset( $entry['status'] ) ? (string) $entry['status'] : '';
			$rows[] = array(
				'crm'       => $key,
				'name'      => $label,
				'connected' => in_array( strtolower( $status ), array( 'connected', 'active', '1', 'yes', 'true', 'on' ), true ),
				'status'    => '' !== $status ? $status : 'not connected',
			);
		}
		return array(
			'available'   => true,
			'connections' => $rows,
		);
	}
}
