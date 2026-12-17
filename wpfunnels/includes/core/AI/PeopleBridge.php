<?php
/**
 * WPFunnels' part in ai-core's people tools: funnel counts in the site
 * context and a funnel-journey data provider.
 *
 * @package WPFunnels\AI
 * @since 3.13.11
 */

namespace WPFunnels\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Class PeopleBridge
 */
class PeopleBridge {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'getwpf_ai/site_context', [ __CLASS__, 'siteContext' ] );
		add_action( 'getwpf_ai/register_data_providers', [ __CLASS__, 'registerProvider' ] );
	}

	/**
	 * Whether the current user may read funnels.
	 *
	 * @return bool
	 */
	public static function canRead() {
		return current_user_can( 'wpf_manage_funnels' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Funnel counts in the site context.
	 *
	 * @param mixed $context Context.
	 * @return array
	 */
	public static function siteContext( $context ) {
		$context = is_array( $context ) ? $context : [];
		if ( self::canRead() && defined( 'WPFNL_FUNNELS_POST_TYPE' ) ) {
			$counts               = wp_count_posts( WPFNL_FUNNELS_POST_TYPE );
			$context['wpfunnels'] = [
				'funnels_published' => isset( $counts->publish ) ? (int) $counts->publish : 0,
				'funnels_draft'     => isset( $counts->draft ) ? (int) $counts->draft : 0,
			];
		}
		return $context;
	}

	/**
	 * Register the funnel journey provider.
	 *
	 * @param \GetWPF\AICore\People\Providers $providers Registry.
	 * @return void
	 */
	public static function registerProvider( $providers ) {
		$providers->add( new FunnelProvider() );
	}
}
