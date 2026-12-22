<?php
/**
 * The draft Store Checkout the setup wizard builds without a template.
 *
 * "Start from scratch", "Skip for now" and "Save draft & exit" on the
 * wizard's template step all end here, so leaving that step never leaves the
 * site without a funnel. Nothing here talks to the template server: the
 * checkout and thank-you steps get the plugin's own shortcodes, which render
 * with every builder, so the draft works even when the server is down.
 *
 * The funnel is a draft, so shoppers keep the WooCommerce checkout until the
 * admin publishes it (see Wpfnl_Store_Checkout_Conditions). Admins who can
 * edit it already see it in place of the checkout, as a preview.
 *
 * @package WPFunnels\Activation
 * @since   3.14.0
 */

namespace WPFunnels\Activation;

use WPFunnels\Admin\Module\Layout\TemplateLayout;
use WPFunnels\Wpfnl;
use WPFunnels\Wpfnl_functions;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Builds, or finds again, the wizard's draft Store Checkout.
 */
class Wizard_Draft_Checkout {

	/**
	 * Marks a funnel as the wizard's draft, so running the wizard again
	 * reuses it rather than piling up drafts.
	 */
	const META_KEY = '_wpfnl_wizard_draft';

	/**
	 * Where the draft was asked for.
	 */
	const SOURCES = array( 'scratch', 'skip', 'exit' );

	/**
	 * Free plan cap on Store Checkouts, as the template importer enforces it
	 * (admin/modules/template-library/sources/remote.php).
	 */
	const FREE_LIMIT = 3;

	/**
	 * Content of each step: the checkout form and the order details.
	 */
	const STEP_CONTENT = array(
		'checkout' => "<!-- wp:shortcode -->\n[wpf_checkout]\n<!-- /wp:shortcode -->",
		'thankyou' => "<!-- wp:shortcode -->\n[wpfunnels_order_details]\n<!-- /wp:shortcode -->",
	);

	/**
	 * Build the draft, or return the one an earlier run built.
	 *
	 * @param string $source One of SOURCES.
	 * @return array|WP_Error `funnel_id`, `edit_url` and `reused`, or why not.
	 */
	public static function create( $source ) {
		$source = in_array( $source, self::SOURCES, true ) ? $source : 'scratch';

		$existing = self::find_existing();
		if ( $existing ) {
			return self::result( $existing, true );
		}

		if ( ! Wpfnl_functions::is_wc_active() ) {
			return new WP_Error(
				'wpfunnels_woocommerce_inactive',
				__( 'WooCommerce needs to be active to create a store checkout.', 'wpfnl' ),
				array( 'status' => 409 )
			);
		}

		$is_pro = apply_filters( 'wpfunnels/is_pro_license_activated', false );
		if ( ! $is_pro && Wpfnl_functions::count_store_checkout_funnels() >= self::FREE_LIMIT ) {
			return new WP_Error(
				'wpfunnels_store_checkout_limit',
				__( 'You have reached the maximum limit of 3 store checkouts on the free plan. Upgrade to Pro for unlimited store checkouts.', 'wpfnl' ),
				array( 'status' => 409 )
			);
		}

		$funnel    = Wpfnl::get_instance()->funnel_store;
		$funnel_id = self::insert_draft_funnel( $funnel );
		if ( ! $funnel_id ) {
			return new WP_Error(
				'wpfunnels_draft_failed',
				__( 'The draft checkout could not be created.', 'wpfnl' ),
				array( 'status' => 500 )
			);
		}

		update_post_meta( $funnel_id, '_wpfnl_funnel_type', 'store_checkout' );
		update_post_meta( $funnel_id, self::META_KEY, '1' );

		$layout = new TemplateLayout( $funnel, $funnel_id, 'store_checkout', self::default_steps() );
		$layout->create_step();
		$layout->save_funnel_data();

		self::fill_steps( $funnel_id );

		if ( ! class_exists( 'WPFunnels\\WooCommerce\\Wpfnl_Store_Checkout_Override' ) ) {
			require_once WPFNL_DIR . 'includes/core/woocommerce/class-wpfnl-store-checkout-override.php';
		}
		\WPFunnels\WooCommerce\Wpfnl_Store_Checkout_Override::save_checkout_step_id( $funnel_id );

		/** This action is documented in admin/modules/createFunnel/class-wpfnl-create-funnel.php */
		do_action( 'wpfunnels_after_funnel_created', $funnel_id, 'store_checkout' );

		/**
		 * Fires once the setup wizard has built its draft Store Checkout.
		 *
		 * @since 3.14.0
		 *
		 * @param int    $funnel_id Funnel ID.
		 * @param string $source    scratch, skip or exit.
		 */
		do_action( 'wpfunnels/setup_wizard/draft_created', $funnel_id, $source );

		// New step permalinks must resolve straight away, as create_funnel does.
		flush_rewrite_rules();

		return self::result( $funnel_id, false );
	}

	/**
	 * The wizard's earlier draft, while it is still a draft.
	 *
	 * Once published, trashed or deleted it is the admin's own and a new run
	 * builds a fresh one.
	 *
	 * @return int Funnel ID, or 0.
	 */
	public static function find_existing() {
		$ids = get_posts(
			array(
				'post_type'              => WPFNL_FUNNELS_POST_TYPE,
				'post_status'            => 'draft',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- one indexed key, LIMIT 1, only on a wizard click.
					array(
						'key'   => self::META_KEY,
						'value' => '1',
					),
				),
			)
		);

		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Insert the funnel post as a draft from the start.
	 *
	 * Inserting it published and drafting it after would report a published
	 * funnel to telemetry and let the checkout override see it for a moment.
	 *
	 * @param object $funnel Funnel store.
	 * @return int Funnel ID, or 0.
	 */
	private static function insert_draft_funnel( $funnel ) {
		$as_draft = static function ( $params ) {
			$params['post_status'] = 'draft';
			return $params;
		};

		add_filter( 'wpfunnels/wpfunnels_new_funnel_params', $as_draft, PHP_INT_MAX );
		$funnel_id = $funnel->create( __( 'Store Checkout', 'wpfnl' ) );
		remove_filter( 'wpfunnels/wpfunnels_new_funnel_params', $as_draft, PHP_INT_MAX );

		return ( $funnel_id && ! is_wp_error( $funnel_id ) ) ? (int) $funnel_id : 0;
	}

	/**
	 * Give each blank step the shortcode that makes it work.
	 *
	 * Without content a checkout step cannot replace the WooCommerce checkout
	 * (Wpfnl_Store_Checkout_Override::get_unrenderable_reason()).
	 *
	 * @param int $funnel_id Funnel ID.
	 */
	private static function fill_steps( $funnel_id ) {
		foreach ( Wpfnl_functions::get_steps( $funnel_id ) as $step ) {
			$step_id = is_array( $step ) && isset( $step['id'] ) ? (int) $step['id'] : 0;
			$type    = $step_id ? get_post_meta( $step_id, '_step_type', true ) : '';

			if ( $step_id && isset( self::STEP_CONTENT[ $type ] ) ) {
				wp_update_post(
					array(
						'ID'           => $step_id,
						'post_content' => self::STEP_CONTENT[ $type ],
					)
				);
			}
		}
	}

	/**
	 * Checkout, then thank you: what a Store Checkout always has.
	 *
	 * @return array Steps as TemplateLayout reads them.
	 */
	private static function default_steps() {
		return array(
			array(
				'name'  => __( 'Checkout', 'wpfnl' ),
				'value' => 'checkout',
				'pos_x' => 156,
				'pos_y' => 258,
			),
			array(
				'name'  => __( 'Thank You', 'wpfnl' ),
				'value' => 'thankyou',
				'pos_x' => 399,
				'pos_y' => 258,
			),
		);
	}

	/**
	 * What the wizard is told.
	 *
	 * @param int  $funnel_id Funnel ID.
	 * @param bool $reused    Whether an earlier draft was found.
	 * @return array
	 */
	private static function result( $funnel_id, $reused ) {
		return array(
			'success'   => true,
			'funnel_id' => (int) $funnel_id,
			'edit_url'  => Wpfnl_functions::get_funnel_edit_url( $funnel_id ),
			'reused'    => (bool) $reused,
		);
	}
}
