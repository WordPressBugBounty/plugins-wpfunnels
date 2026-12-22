<?php
/**
 * Where a site stands on the road to its first selling funnel.
 *
 * @package WPFunnels\Activation
 * @since   3.14.0
 */

namespace WPFunnels\Activation;

use WPFunnels\Menu\Wpfnl_Menus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Computes the four activation milestones — funnel created, checkout added,
 * funnel published, first order — and caches the answer.
 *
 * Every check is a single indexed `LIMIT 1` query, so a cold read costs a
 * handful of milliseconds; warm reads are one transient. The cache is cleared
 * by Activation_Nudges whenever a funnel, step, checkout product list or order
 * changes, and once every milestone is reached the result is stored for good
 * so a mature store never runs these queries again.
 *
 * Store Checkout funnels are left out throughout: they replace the shop's own
 * checkout and are not the "first funnel" the checklist is about.
 *
 * @since 3.14.0
 */
class Activation_State {

	/**
	 * Transient holding the computed state.
	 *
	 * @var string
	 */
	const CACHE_KEY = 'wpfnl_activation_state';

	/**
	 * Option set once every milestone has been reached. Never cleared, so the
	 * checklist stays gone even if the first funnel is later deleted.
	 *
	 * @var string
	 */
	const COMPLETED_OPTION = 'wpfnl_activation_completed';

	/**
	 * Option set the first time a funnel exists. Never cleared: it is what
	 * stops the email sequence, and a user who built a funnel and deleted it
	 * does not need to be told how to build one.
	 *
	 * @var string
	 */
	const HAS_FUNNEL_OPTION = 'wpfnl_activation_has_funnel';

	/**
	 * How long a computed state is trusted when no change clears it first.
	 *
	 * @var int
	 */
	const CACHE_TTL = 6 * HOUR_IN_SECONDS;

	/**
	 * Milestone keys, in the order the checklist shows them.
	 *
	 * @var string[]
	 */
	const STEPS = array( 'funnel_created', 'checkout_added', 'funnel_published', 'first_order' );

	/**
	 * Memoised state for the current request.
	 *
	 * @var array|null
	 */
	private static $memo = null;

	/**
	 * The activation state.
	 *
	 * @return array {
	 *     @type bool   $has_funnel True once a (non Store Checkout) funnel exists.
	 *     @type bool   $needs_wc   Whether the checkout and order milestones apply.
	 *     @type array  $steps      Milestone key => bool, only those that apply.
	 *     @type int    $completed  Number of milestones reached.
	 *     @type int    $total      Number of milestones that apply.
	 *     @type bool   $is_complete True when every milestone is reached.
	 *     @type array  $urls       Milestone key => where to go to do it.
	 * }
	 */
	public static function get() {
		if ( null !== self::$memo ) {
			return self::$memo;
		}

		$cached = get_transient( self::CACHE_KEY );
		// A state computed before WooCommerce was switched on or off is stale.
		if ( is_array( $cached ) && isset( $cached['steps'], $cached['needs_wc'] ) && class_exists( 'WooCommerce' ) === $cached['needs_wc'] ) {
			self::$memo = $cached;
			return $cached;
		}

		$state = self::compute();
		set_transient( self::CACHE_KEY, $state, self::CACHE_TTL );
		self::$memo = $state;

		return $state;
	}

	/**
	 * Whether the site has ever had a funnel. Cheap: an option read in the
	 * common case, and the cached state otherwise.
	 *
	 * @return bool
	 */
	public static function has_funnel() {
		if ( get_option( self::HAS_FUNNEL_OPTION ) ) {
			return true;
		}

		$state = self::get();
		return ! empty( $state['has_funnel'] );
	}

	/**
	 * Forget the cached state, so the next read recomputes it.
	 *
	 * @return void
	 */
	public static function flush() {
		self::$memo = null;
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Work out the state from the database.
	 *
	 * @return array
	 */
	private static function compute() {
		$needs_wc = class_exists( 'WooCommerce' );

		if ( get_option( self::COMPLETED_OPTION ) ) {
			return self::shape( array_fill_keys( self::STEPS, true ), $needs_wc, array() );
		}

		$funnel_id        = self::latest_funnel_id();
		$checkout         = $needs_wc ? self::latest_configured_checkout() : null;
		$published        = $needs_wc ? self::has_published_configured_checkout() : self::has_published_funnel();
		$first_order      = $needs_wc && $published && self::has_funnel_order();

		$steps = array(
			'funnel_created'   => (bool) $funnel_id,
			'checkout_added'   => (bool) $checkout,
			'funnel_published' => $published,
			'first_order'      => $first_order,
		);

		if ( $funnel_id ) {
			update_option( self::HAS_FUNNEL_OPTION, time(), false );
		}

		$urls = self::build_urls( $funnel_id, $needs_wc ? self::latest_checkout_step( $funnel_id ) : 0, $checkout );

		$state = self::shape( $steps, $needs_wc, $urls );

		// Without WooCommerce only two milestones apply. Do not make that
		// permanent: the other two become relevant if it is installed later.
		if ( $state['is_complete'] && $needs_wc ) {
			update_option( self::COMPLETED_OPTION, time(), false );
		}

		return $state;
	}

	/**
	 * Put the milestones into the shape callers read.
	 *
	 * @param array $steps    Milestone key => bool.
	 * @param bool  $needs_wc Whether the WooCommerce milestones apply.
	 * @param array $urls     Milestone key => URL.
	 *
	 * @return array
	 */
	private static function shape( array $steps, $needs_wc, array $urls ) {
		if ( ! $needs_wc ) {
			unset( $steps['checkout_added'], $steps['first_order'] );
		}

		$completed = count( array_filter( $steps ) );

		return array(
			'has_funnel'  => ! empty( $steps['funnel_created'] ),
			'needs_wc'    => (bool) $needs_wc,
			'steps'       => $steps,
			'completed'   => $completed,
			'total'       => count( $steps ),
			'is_complete' => count( $steps ) === $completed,
			'urls'        => $urls,
		);
	}

	/**
	 * Links that drop the user where each milestone gets done.
	 *
	 * @param int        $funnel_id        Newest funnel, 0 when none.
	 * @param int        $checkout_step_id Newest funnel's checkout step, 0 when none.
	 * @param array|null $configured       Newest configured checkout {funnel_id, step_id}.
	 *
	 * @return array
	 */
	private static function build_urls( $funnel_id, $checkout_step_id, $configured ) {
		$base = admin_url( 'admin.php?page=' . WPFNL_MAIN_PAGE_SLUG );

		$urls = array(
			'funnel_created' => $base . '#/funnel-templates',
		);

		if ( $funnel_id ) {
			// Products are picked on the checkout step's Products tab.
			$urls['checkout_added'] = $checkout_step_id
				? Wpfnl_Menus::react_canvas_url( $funnel_id, array( 'step' => $checkout_step_id, 'open' => 'settings', 'tab' => 'product' ) )
				: Wpfnl_Menus::react_canvas_url( $funnel_id );
		}

		// Publishing happens on the funnel that is ready to sell, or failing
		// that the newest one.
		$publish_funnel = $configured ? (int) $configured['funnel_id'] : (int) $funnel_id;
		if ( $publish_funnel ) {
			$urls['funnel_published'] = Wpfnl_Menus::react_canvas_url( $publish_funnel );
		}

		if ( $configured ) {
			$first_step = self::first_step_permalink( (int) $configured['funnel_id'] );
			if ( $first_step ) {
				$urls['first_order'] = $first_step;
			}
		}

		return $urls;
	}

	/**
	 * Newest funnel that is not a Store Checkout.
	 *
	 * @return int Funnel ID, 0 when there is none.
	 */
	private static function latest_funnel_id() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one indexed LIMIT 1 read, cached by the caller.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				 LEFT JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = '_wpfnl_funnel_type'
				 WHERE p.post_type = %s
				   AND p.post_status IN ('publish', 'draft')
				   AND ( t.meta_value IS NULL OR t.meta_value <> 'store_checkout' )
				 ORDER BY p.ID DESC
				 LIMIT 1",
				WPFNL_FUNNELS_POST_TYPE
			)
		);
	}

	/**
	 * Newest checkout step that has products picked, in a funnel that is not a
	 * Store Checkout.
	 *
	 * @param bool $published_only Only count funnels that are published.
	 *
	 * @return array|null { funnel_id, step_id } or null when there is none.
	 */
	private static function latest_configured_checkout( $published_only = false ) {
		global $wpdb;

		$status = $published_only ? "('publish')" : "('publish', 'draft')";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $status is one of two literals above.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT f.ID AS funnel_id, s.ID AS step_id
				 FROM {$wpdb->posts} s
				 INNER JOIN {$wpdb->postmeta} st ON st.post_id = s.ID AND st.meta_key = '_step_type' AND st.meta_value = 'checkout'
				 INNER JOIN {$wpdb->postmeta} sf ON sf.post_id = s.ID AND sf.meta_key = '_funnel_id'
				 INNER JOIN {$wpdb->posts} f ON f.ID = sf.meta_value AND f.post_type = %s AND f.post_status IN {$status}
				 LEFT JOIN {$wpdb->postmeta} ft ON ft.post_id = f.ID AND ft.meta_key = '_wpfnl_funnel_type'
				 LEFT JOIN {$wpdb->postmeta} gb ON gb.post_id = f.ID AND gb.meta_key = 'is_global_funnel'
				 LEFT JOIN {$wpdb->postmeta} pr ON pr.post_id = s.ID AND pr.meta_key = '_wpfnl_checkout_products'
				 WHERE s.post_type = %s
				   AND ( ft.meta_value IS NULL OR ft.meta_value <> 'store_checkout' )
				   AND (
				         ( pr.meta_value IS NOT NULL AND pr.meta_value NOT IN ('', 'a:0:{}') )
				      OR gb.meta_value = 'yes'
				   )
				 ORDER BY s.ID DESC
				 LIMIT 1",
				WPFNL_FUNNELS_POST_TYPE,
				WPFNL_STEPS_POST_TYPE
			),
			ARRAY_A
		);

		return $row ? array_map( 'intval', $row ) : null;
	}

	/**
	 * Whether a published funnel has a checkout that is ready to sell.
	 *
	 * @return bool
	 */
	private static function has_published_configured_checkout() {
		return null !== self::latest_configured_checkout( true );
	}

	/**
	 * Whether any non Store Checkout funnel is published. Used when WooCommerce
	 * is not active, where a lead funnel has no checkout to configure.
	 *
	 * @return bool
	 */
	private static function has_published_funnel() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one indexed LIMIT 1 read, cached by the caller.
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				 LEFT JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = '_wpfnl_funnel_type'
				 WHERE p.post_type = %s
				   AND p.post_status = 'publish'
				   AND ( t.meta_value IS NULL OR t.meta_value <> 'store_checkout' )
				 LIMIT 1",
				WPFNL_FUNNELS_POST_TYPE
			)
		);
	}

	/**
	 * The newest checkout step of a funnel, configured or not.
	 *
	 * @param int $funnel_id Funnel ID.
	 *
	 * @return int Step ID, 0 when the funnel has none.
	 */
	private static function latest_checkout_step( $funnel_id ) {
		if ( ! $funnel_id ) {
			return 0;
		}

		$steps = get_post_meta( $funnel_id, '_steps_order', true );
		if ( ! is_array( $steps ) ) {
			return 0;
		}

		foreach ( $steps as $step ) {
			if ( isset( $step['step_type'], $step['id'] ) && 'checkout' === $step['step_type'] ) {
				return (int) $step['id'];
			}
		}

		return 0;
	}

	/**
	 * Front-end URL of a funnel's first step, where a test order starts.
	 *
	 * @param int $funnel_id Funnel ID.
	 *
	 * @return string Empty when the funnel has no steps.
	 */
	private static function first_step_permalink( $funnel_id ) {
		$steps = get_post_meta( $funnel_id, '_steps_order', true );
		if ( ! is_array( $steps ) || empty( $steps[0]['id'] ) ) {
			return '';
		}

		$url = get_permalink( (int) $steps[0]['id'] );
		return $url ? $url : '';
	}

	/**
	 * Whether a paid order has gone through a funnel other than a Store Checkout.
	 *
	 * @return bool
	 */
	private static function has_funnel_order() {
		global $wpdb;

		$table = $wpdb->prefix . 'wpfnl_stats';

		// The table is created on activation; a site mid-upgrade may not have
		// it yet, and a failed query here must not break the dashboard.
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built from the prefix.
		$found = $wpdb->get_var(
			"SELECT s.id FROM {$table} s
			 LEFT JOIN {$wpdb->postmeta} t ON t.post_id = s.funnel_id AND t.meta_key = '_wpfnl_funnel_type'
			 WHERE s.status IN ('completed', 'processing')
			   AND ( t.meta_value IS NULL OR t.meta_value <> 'store_checkout' )
			 LIMIT 1"
		);
		$wpdb->suppress_errors( $suppress );

		return (bool) $found;
	}
}
