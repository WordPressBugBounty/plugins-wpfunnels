<?php


namespace WPFunnels\Rest\Controllers;

use WPFunnels\Report\ReportGenerator;
use WPFunnels\Wpfnl_functions;

/**
 *
 *
 * Class DashboardController
 * @package WPFunnels\Rest\Controllers
 * @since 3.2.0
 */
class DashboardController extends Wpfnl_REST_Controller
{

	/**
	 * Transient holding the last known answer to "is the onboarding checklist
	 * on show?", read by the admin page so it can decide whether to hold space
	 * for it while the real status loads.
	 *
	 * @var string
	 * @since 3.13.3
	 */
	const ONBOARDING_VISIBILITY_KEY = 'wpfnl_onboarding_should_show';


	/**
	 * Endpoint namespace.
	 *
	 * @var string
	 * @since 3.2.0
	 */
	protected $namespace = 'wpfunnels/v1';


	/**
	 * Route base.
	 *
	 * @var string
	 * @since 3.2.0
	 */
	protected $rest_base = 'report';


	/**
	 * Makes sure the current user has access to READ the settings APIs.
	 *
	 *
	 * @param $request
	 * @return \WP_Error|boolean
	 * @since  3.2.0
	 */
	public function get_items_permissions_check($request)
	{
		if (!Wpfnl_functions::wpfnl_rest_check_manager_permissions('settings')) {
			return new \WP_Error('wpfunnels_rest_cannot_edit', __('Sorry, you cannot list resources.', 'wpfnl'), array('status' => rest_authorization_required_code()));
		}
		return true;
	}


	/**
	 * Register rest routes
	 *
	 * @since 3.2.0
	 */
	public function register_routes()
	{
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/overview',
			array(
				array(
				'methods' => \WP_REST_Server::READABLE,
				'args' => $this->get_stats_args(),
				'callback' => array($this, 'get_overview'),
				'permission_callback' => array($this, 'get_items_permissions_check'),
			),
		)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/stats',
			array(
				array(
				'methods' => \WP_REST_Server::READABLE,
				'args' => $this->get_stats_args(),
				'callback' => array($this, 'get_stats'),
				'permission_callback' => array($this, 'get_items_permissions_check'),
			),
		)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/top-funnels',
			array(
				array(
				'methods' => \WP_REST_Server::READABLE,
				'args' => $this->get_stats_args(),
				'callback' => array($this, 'get_top_funnels'),
				'permission_callback' => array($this, 'get_items_permissions_check'),
			),
		)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/onboarding-status',
			array(
				array(
				'methods' => \WP_REST_Server::READABLE,
				'callback' => array($this, 'get_onboarding_status'),
				'permission_callback' => array($this, 'get_items_permissions_check'),
			),
		)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/has-funnels',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array($this, 'check_has_funnels'),
					'permission_callback' => array( $this,  'get_items_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/dismiss-onboarding',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array($this, 'dismiss_onboarding'),
					'permission_callback' => array( $this,  'get_items_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/sync-cache',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'sync_cache' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
				),
			)
		);
	}

	/**
	 * Get stats arguments
	 *
	 * @return mixed|void
	 * @since 3.2.0
	 */
	public function get_stats_args()
	{
		return array(
			'after' => array(
				'type' => 'string',
				'format' => 'date-time',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'before' => array(
				'type' => 'string',
				'format' => 'date-time',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'interval' => array(
				'type' => 'string',
				'default' => 'week',
				'enum' => array(
					'hour',
					'day',
					'week',
					'month',
					'quarter',
					'year',
				),
			),
		);
	}


	/**
	 * Cache payload version. Bump whenever the shape or the meaning of a cached
	 * report response changes, so entries written by an older build are ignored
	 * instead of served until they expire.
	 *
	 * @var string
	 * @since 3.13.0
	 */
	const CACHE_VERSION = 'v2';


	/**
	 * Build a cache key from a prefix and parameter array.
	 *
	 * @param string $prefix
	 * @param array  $params
	 * @return string
	 *
	 * @since 3.9.6
	 */
	protected function get_cache_key( $prefix, $params ) {
		return 'wpfnl_dash_' . $prefix . '_' . self::CACHE_VERSION . '_' . md5( serialize( $params ) );
	}


	/**
	 * Delete all dashboard transients from the database.
	 * Called by the sync-cache endpoint or when cache must be invalidated.
	 *
	 * @since 3.9.6
	 */
	public static function delete_dashboard_cache() {
		global $wpdb;
		$wpdb->query(
			"DELETE FROM {$wpdb->options}
			 WHERE option_name LIKE '_transient_wpfnl_dash_%'
			    OR option_name LIKE '_transient_timeout_wpfnl_dash_%'"
		);
	}


	/**
	 * Get overview data of funnels (with 24-hour server-side cache).
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_Error|\WP_REST_Response
	 * @throws \Exception
	 *
	 * @since 3.2.0
	 */
	public function get_overview(\WP_REST_Request $request)
	{
		$params     = $request->get_params();
		$start_date = isset($params['after'])  ? $params['after']  : $this->default_after()->format('Y-m-d H:i:s');
		$end_date   = isset($params['before']) ? $params['before'] : $this->default_before()->format('Y-m-d H:i:s');

		$cache_key = $this->get_cache_key( 'ov', array( $start_date, $end_date ) );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return rest_ensure_response( $cached );
		}

		$response = ReportGenerator::get_overview( $start_date, $end_date );
		set_transient( $cache_key, $response, DAY_IN_SECONDS );

		return rest_ensure_response( $response );
	}


	/**
	 * Get stats of the funnels with intervals period (with 24-hour server-side cache).
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_Error|\WP_REST_Response
	 * @throws \Exception
	 *
	 * @since 3.2.0
	 */
	public function get_stats(\WP_REST_Request $request)
	{
		$params     = $request->get_params();
		$start_date = isset($params['after'])    ? $params['after']    : $this->default_after()->format('Y-m-d H:i:s');
		$end_date   = isset($params['before'])   ? $params['before']   : $this->default_before()->format('Y-m-d H:i:s');
		$interval   = isset($params['interval']) ? $params['interval'] : 'day';

		$cache_key = $this->get_cache_key( 'st', array( $start_date, $end_date, $interval ) );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return rest_ensure_response( $cached );
		}

		$response = ReportGenerator::get_stats( $start_date, $end_date, $interval );
		set_transient( $cache_key, $response, DAY_IN_SECONDS );

		return rest_ensure_response( $response );
	}


	/**
	 * Get 3 top performing funnels
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_Error|\WP_REST_Response
	 *
	 * @since 3.2.0
	 */
	public function get_top_funnels(\WP_REST_Request $request)
	{
		$params     = $request->get_params();
		$start_date = isset( $params['after'] )  ? $params['after']  : $this->default_after()->format( 'Y-m-d H:i:s' );
		$end_date   = isset( $params['before'] ) ? $params['before'] : $this->default_before()->format( 'Y-m-d H:i:s' );

		$response['status'] = true;
		$response['data']   = ReportGenerator::get_top_funnels( $start_date, $end_date );
		return rest_ensure_response( $response );
	}


	/**
	 * Remember whether the checklist was on show, for the next page load.
	 *
	 * Working this out costs several queries, so the admin page cannot ask
	 * before it prints — but it can read the last answer. The React dashboard
	 * uses it for one thing: whether to hold space for the checklist while the
	 * real status loads. Someone who is done with onboarding then sees no
	 * placeholder at all, instead of a skeleton that resolves to nothing.
	 *
	 * Short lived on purpose: it only has to outlive the gap between one page
	 * load and the next, and a stale answer costs at most one wrong placeholder.
	 *
	 * @param bool $is_visible Whether the checklist is on show.
	 *
	 * @return void
	 * @since 3.13.3
	 */
	private function remember_onboarding_visibility( $is_visible )
	{
		set_transient( self::ONBOARDING_VISIBILITY_KEY, $is_visible ? 'yes' : 'no', 15 * MINUTE_IN_SECONDS );
	}


	/**
	 * Get onboarding status: the four activation milestones — funnel created,
	 * checkout added, funnel published, first order — from Activation_State.
	 *
	 * The checklist is shown until every milestone is reached or it is
	 * dismissed. `has_funnel` is always returned, dismissed or not: with no
	 * funnel the dashboard shows its empty state, which cannot be dismissed.
	 *
	 * Before 3.14 this walked every funnel's steps and post meta on each call;
	 * the state is now a few LIMIT 1 queries, cached until something changes.
	 *
	 * @return \WP_REST_Response
	 * @since 3.9.5
	 * @since 3.14.0 Four milestones from Activation_State.
	 */
	public function get_onboarding_status()
	{
		$state        = \WPFunnels\Activation\Activation_State::get();
		$is_dismissed = (bool) get_transient( 'wpfnl_onboarding_dismissed' );
		$show         = ! $is_dismissed && ! $state['is_complete'];

		$this->remember_onboarding_visibility( $show || ! $state['has_funnel'] );

		return rest_ensure_response( array(
			'success'          => true,
			'show_onboarding'  => $show,
			'has_funnel'       => $state['has_funnel'],
			'steps'            => $state['steps'],
			'completed_count'  => $state['completed'],
			'total_steps'      => $state['total'],
			'progress_percent' => $state['total'] > 0 ? (int) round( ( $state['completed'] / $state['total'] ) * 100 ) : 0,
			'urls'             => $state['urls'],
		) );
	}

	/**
	 * Check if there are any funnels
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response
	 *
	 * @since 3.9.5
	 */
	public function check_has_funnels( \WP_REST_Request $request ) {
		global $wpdb;

		// Count only non-store-checkout funnels
		$funnel_count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p
				 LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wpfnl_funnel_type'
				 WHERE p.post_type = %s
				 AND p.post_status IN ('publish', 'draft')
				 AND (pm.meta_value IS NULL OR pm.meta_value != 'store_checkout')",
				'wpfunnels'
			)
		);

		return rest_ensure_response( array(
			'success' => true,
			'has_funnels' => (int) $funnel_count > 0,
			'funnel_count' => (int) $funnel_count
		) );
	}

	/**
	 * Clear all dashboard transient caches so the next request fetches fresh data.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response
	 *
	 * @since 3.9.6
	 */
	public function sync_cache( \WP_REST_Request $request ) {
		self::delete_dashboard_cache();
		return rest_ensure_response( array(
			'success' => true,
			'message' => __( 'Dashboard cache cleared. Data will refresh on next load.', 'wpfnl' ),
		) );
	}


	/**
	 * Dismiss the onboarding checklist
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response
	 *
	 * @since 3.9.5
	 */
	public function dismiss_onboarding( \WP_REST_Request $request ) {
		// Store dismissal in a transient for 30 days
		set_transient( 'wpfnl_onboarding_dismissed', true, 30 * DAY_IN_SECONDS );

		return rest_ensure_response( array(
			'success' => true,
			'message' => 'Onboarding dismissed successfully'
		) );
	}
}
