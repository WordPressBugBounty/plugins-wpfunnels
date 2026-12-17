<?php
/**
 * Risk tier of every AI tool (ability) this plugin and its Pro add-on register.
 *
 * Feeds the `getwpf_ai/tool_tiers` filter of getwpf/ai-core, which decides per
 * tier whether a tool runs without asking, needs approval, or is off. The Pro
 * tools are listed here too, so an older Pro build still gets tiers; a tool with
 * no tier is treated as admin (most restricted). Tiers: read, write,
 * destructive (deletes or changes live behaviour), egress (sends email or data
 * off the site), admin (site-wide settings, plugins, licences).
 *
 * @package WPFunnels\MCP
 */

namespace WPFunnels\MCP;

defined( 'ABSPATH' ) || exit;

/**
 * Tool tier map.
 */
final class ToolTiers {

	/**
	 * Tools whose results carry text outsiders control (order notes, opt-in
	 * entries): reading them taints the copilot turn.
	 */
	const TAINTING = array(
		'wpfunnels/list-funnel-orders',
		'wpfunnels/get-lead-summary',
	);

	/**
	 * Tools that send data to a URL, and their URL arguments: the URL must be
	 * on the admin's webhook domain allowlist.
	 */
	const URL_CHECKED = array(
		'wpfunnels/upsert-webhook' => array( 'url' ),
		'wpfunnels/test-webhook'   => array( 'url' ),
	);

	/**
	 * Tier used when a tool is not listed.
	 */
	const FALLBACK = 'admin';

	/**
	 * Ability name => tier.
	 */
	const TIERS = array(
		// Free.
		'wpfunnels/calculate-offer-discount'       => 'read',
		'wpfunnels/check-setup-status'             => 'read',
		'wpfunnels/detect-page-builder'            => 'read',
		'wpfunnels/export-funnel'                  => 'read',
		'wpfunnels/get-checkout-settings'          => 'read',
		'wpfunnels/get-dashboard-overview'         => 'read',
		'wpfunnels/get-funnel'                     => 'read',
		'wpfunnels/get-funnel-context'             => 'read',
		'wpfunnels/get-funnel-preview-links'       => 'read',
		'wpfunnels/get-funnel-step-page'           => 'read',
		'wpfunnels/get-funnel-template'            => 'read',
		'wpfunnels/get-lead-summary'               => 'read',
		'wpfunnels/get-onboarding-status'          => 'read',
		'wpfunnels/get-optin-form'                 => 'read',
		'wpfunnels/get-order-bump'                 => 'read',
		'wpfunnels/get-payment-gateway-status'     => 'read',
		'wpfunnels/get-product'                    => 'read',
		'wpfunnels/get-recent-logs'                => 'read',
		'wpfunnels/get-report-stats'               => 'read',
		'wpfunnels/get-settings-group'             => 'read',
		'wpfunnels/get-site-design-tokens'         => 'read',
		'wpfunnels/get-step'                       => 'read',
		'wpfunnels/get-step-capabilities'          => 'read',
		'wpfunnels/get-step-conditions'            => 'read',
		'wpfunnels/get-step-outline'               => 'read',
		'wpfunnels/get-step-settings'              => 'read',
		'wpfunnels/get-store-analysis'             => 'read',
		'wpfunnels/get-store-checkout'             => 'read',
		'wpfunnels/get-top-funnels'                => 'read',
		'wpfunnels/list-funnel-orders'             => 'read',
		'wpfunnels/get-person-funnel-journey'      => 'read',
		'wpfunnels/list-crm-connections'           => 'read',
		'wpfunnels/list-funnel-templates'          => 'read',
		'wpfunnels/list-funnels'                   => 'read',
		'wpfunnels/list-gutenberg-text'            => 'read',
		'wpfunnels/list-legacy-automations'        => 'read',
		'wpfunnels/list-recommended-addons'        => 'read',
		'wpfunnels/list-steps'                     => 'read',
		'wpfunnels/run-compat-diagnostics'         => 'read',
		'wpfunnels/search-coupons'                 => 'read',
		'wpfunnels/search-products'                => 'read',
		'wpfunnels/assign-products-to-step'        => 'write',
		'wpfunnels/compose-step-layout'            => 'write',
		'wpfunnels/compose-step-page'              => 'write',
		'wpfunnels/copy-step'                      => 'write',
		'wpfunnels/create-funnel'                  => 'write',
		'wpfunnels/create-legacy-automation'       => 'write',
		'wpfunnels/create-step'                    => 'write',
		'wpfunnels/dismiss-onboarding'             => 'write',
		'wpfunnels/duplicate-funnel'               => 'write',
		'wpfunnels/import-funnel'                  => 'write',
		'wpfunnels/import-funnel-template'         => 'write',
		'wpfunnels/import-step-template'           => 'write',
		'wpfunnels/reorder-steps'                  => 'write',
		'wpfunnels/restore-funnel'                 => 'write',
		'wpfunnels/rewrite-step-copy'              => 'write',
		'wpfunnels/sync-report-cache'              => 'write',
		'wpfunnels/update-checkout-settings'       => 'write',
		'wpfunnels/update-funnel'                  => 'write',
		'wpfunnels/update-gutenberg-text'          => 'write',
		'wpfunnels/update-legacy-automation'       => 'write',
		'wpfunnels/update-step'                    => 'write',
		'wpfunnels/update-step-settings'           => 'write',
		'wpfunnels/upsert-optin-form'              => 'write',
		'wpfunnels/upsert-order-bump'              => 'write',
		'wpfunnels/upsert-step-conditions'         => 'write',
		'wpfunnels/bulk-delete-legacy-automations' => 'destructive',
		'wpfunnels/bulk-funnel-action'             => 'destructive',
		'wpfunnels/configure-store-checkout'       => 'destructive',
		'wpfunnels/delete-funnel'                  => 'destructive',
		'wpfunnels/delete-order-bump'              => 'destructive',
		'wpfunnels/delete-step'                    => 'destructive',
		'wpfunnels/toggle-legacy-automation'       => 'destructive',
		'wpfunnels/trash-funnel'                   => 'destructive',
		'wpfunnels/generate-step-image'            => 'egress',
		'wpfunnels/activate-mail-mint'             => 'admin',
		'wpfunnels/activate-plugin'                => 'admin',
		'wpfunnels/update-global-settings'         => 'admin',
		'wpfunnels/update-permalink-settings'      => 'admin',
		'wpfunnels/update-settings-group'          => 'admin',
		// Pro add-on.
		'wpfunnels/get-ab-test-report'              => 'read',
		'wpfunnels/get-funnel-analytics'            => 'read',
		'wpfunnels/get-license-status'              => 'read',
		'wpfunnels/get-offer-performance'           => 'read',
		'wpfunnels/get-offer-step-settings'         => 'read',
		'wpfunnels/get-tracking-settings'           => 'read',
		'wpfunnels/list-checkout-field-sections'    => 'read',
		'wpfunnels/list-checkout-fields'            => 'read',
		'wpfunnels/list-step-automations'           => 'read',
		'wpfunnels/list-variants'                   => 'read',
		'wpfunnels/list-webhooks'                   => 'read',
		'wpfunnels/add-checkout-field'              => 'write',
		'wpfunnels/archive-variant'                 => 'write',
		'wpfunnels/configure-skip-offer'            => 'write',
		'wpfunnels/create-variant'                  => 'write',
		'wpfunnels/duplicate-variant'               => 'write',
		'wpfunnels/reorder-checkout-fields'         => 'write',
		'wpfunnels/set-offer-routing'               => 'write',
		'wpfunnels/toggle-checkout-field-enabled'   => 'write',
		'wpfunnels/toggle-checkout-field-required'  => 'write',
		'wpfunnels/update-checkout-field'           => 'write',
		'wpfunnels/update-variant-traffic'          => 'write',
		'wpfunnels/upsert-automation'               => 'write',
		'wpfunnels/upsert-checkout-field'           => 'write',
		'wpfunnels/upsert-downsell-offer'           => 'write',
		'wpfunnels/upsert-upsell-offer'             => 'write',
		'wpfunnels/declare-winner'                  => 'destructive',
		'wpfunnels/delete-automation'               => 'destructive',
		'wpfunnels/delete-checkout-field'           => 'destructive',
		'wpfunnels/delete-variant'                  => 'destructive',
		'wpfunnels/delete-webhook'                  => 'destructive',
		'wpfunnels/remove-checkout-field'           => 'destructive',
		'wpfunnels/reset-funnel-analytics'          => 'destructive',
		'wpfunnels/restore-default-checkout-fields' => 'destructive',
		'wpfunnels/test-webhook'                    => 'egress',
		'wpfunnels/upsert-webhook'                  => 'egress',
		'wpfunnels/activate-license'                => 'admin',
		'wpfunnels/deactivate-license'              => 'admin',
		'wpfunnels/update-tracking-settings'        => 'admin',
	);

	/**
	 * Add this plugin's tiers on `getwpf_ai/tool_tiers` without replacing others'.
	 *
	 * @param array $tiers Name => tier from other plugins.
	 * @return array
	 */
	public static function addTiers( $tiers ) {
		return ( is_array( $tiers ) ? $tiers : array() ) + self::TIERS;
	}

	/**
	 * Add this plugin's tainting tools on `getwpf_ai/tainting_tools`.
	 *
	 * @param array $tools Tools from other plugins.
	 * @return array
	 */
	public static function addTainting( $tools ) {
		return array_merge( is_array( $tools ) ? $tools : array(), self::TAINTING );
	}

	/**
	 * Add this plugin's URL-checked tools on `getwpf_ai/url_checked_tools`.
	 *
	 * @param array $tools Tool => URL argument names, from other plugins.
	 * @return array
	 */
	public static function addUrlChecked( $tools ) {
		return ( is_array( $tools ) ? $tools : array() ) + self::URL_CHECKED;
	}

	/**
	 * Tier of one ability, or admin when it is not listed.
	 *
	 * @param string $name Ability name.
	 * @return string
	 */
	public static function of( $name ) {
		return isset( self::TIERS[ $name ] ) ? self::TIERS[ $name ] : self::FALLBACK;
	}
}
