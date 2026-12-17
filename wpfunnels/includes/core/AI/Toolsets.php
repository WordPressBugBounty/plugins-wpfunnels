<?php
/**
 * WPFunnels' toolsets for the shared AI layer (Free + Pro abilities).
 *
 * The copilot sends the model only the toolsets a conversation needs: the
 * ones its context preloads, and the ones the model loads with
 * getwpf/load-toolset. Pro abilities are listed here too; names that are not
 * registered on a site are skipped by the registry.
 *
 * @package WPFunnels\AI
 * @since 3.13.11
 */

namespace WPFunnels\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Class Toolsets
 */
class Toolsets {

	/**
	 * Toolset definitions: id => [ label, summary, contexts, abilities ].
	 */
	public const TOOLSETS = [
		'wpfunnels.funnels'      => [
			'label'     => 'Funnels',
			'summary'   => 'List, view, create, update, duplicate, trash, delete, export and import funnels.',
			'contexts'  => [ 'dashboard', 'funnel' ],
			'abilities' => [
				'wpfunnels/list-funnels',
				'wpfunnels/get-funnel',
				'wpfunnels/get-funnel-context',
				'wpfunnels/create-funnel',
				'wpfunnels/update-funnel',
				'wpfunnels/duplicate-funnel',
				'wpfunnels/trash-funnel',
				'wpfunnels/restore-funnel',
				'wpfunnels/delete-funnel',
				'wpfunnels/bulk-funnel-action',
				'wpfunnels/export-funnel',
				'wpfunnels/import-funnel',
				'wpfunnels/get-funnel-preview-links',
			],
		],
		'wpfunnels.steps'        => [
			'label'     => 'Steps',
			'summary'   => 'Add, edit, copy, reorder and delete funnel steps; step settings, conditions and products.',
			'contexts'  => [ 'funnel', 'step' ],
			'abilities' => [
				'wpfunnels/list-steps',
				'wpfunnels/get-step',
				'wpfunnels/create-step',
				'wpfunnels/update-step',
				'wpfunnels/copy-step',
				'wpfunnels/delete-step',
				'wpfunnels/reorder-steps',
				'wpfunnels/get-step-settings',
				'wpfunnels/update-step-settings',
				'wpfunnels/get-step-conditions',
				'wpfunnels/upsert-step-conditions',
				'wpfunnels/get-step-capabilities',
				'wpfunnels/assign-products-to-step',
				'wpfunnels/get-product',
				'wpfunnels/search-products',
				'wpfunnels/search-coupons',
			],
		],
		'wpfunnels.pages'        => [
			'label'     => 'Step pages',
			'summary'   => 'Build and rewrite step pages: layouts, copy, images, opt-in forms, design tokens.',
			'contexts'  => [ 'step' ],
			'abilities' => [
				'wpfunnels/compose-step-page',
				'wpfunnels/compose-step-layout',
				'wpfunnels/rewrite-step-copy',
				'wpfunnels/list-gutenberg-text',
				'wpfunnels/update-gutenberg-text',
				'wpfunnels/generate-step-image',
				'wpfunnels/get-funnel-step-page',
				'wpfunnels/get-step-outline',
				'wpfunnels/get-site-design-tokens',
				'wpfunnels/detect-page-builder',
				'wpfunnels/get-optin-form',
				'wpfunnels/upsert-optin-form',
			],
		],
		'wpfunnels.offers'       => [
			'label'     => 'Offers',
			'summary'   => 'Order bumps, upsells, downsells, offer routing, skip offer and offer performance.',
			'contexts'  => [ 'funnel', 'step' ],
			'abilities' => [
				'wpfunnels/get-order-bump',
				'wpfunnels/upsert-order-bump',
				'wpfunnels/delete-order-bump',
				'wpfunnels/upsert-upsell-offer',
				'wpfunnels/upsert-downsell-offer',
				'wpfunnels/get-offer-step-settings',
				'wpfunnels/set-offer-routing',
				'wpfunnels/configure-skip-offer',
				'wpfunnels/calculate-offer-discount',
				'wpfunnels/get-offer-performance',
			],
		],
		'wpfunnels.checkout'     => [
			'label'     => 'Checkout',
			'summary'   => 'Store checkout, checkout settings and checkout fields.',
			'contexts'  => [],
			'abilities' => [
				'wpfunnels/get-store-checkout',
				'wpfunnels/configure-store-checkout',
				'wpfunnels/get-checkout-settings',
				'wpfunnels/update-checkout-settings',
				'wpfunnels/list-checkout-fields',
				'wpfunnels/list-checkout-field-sections',
				'wpfunnels/add-checkout-field',
				'wpfunnels/upsert-checkout-field',
				'wpfunnels/update-checkout-field',
				'wpfunnels/delete-checkout-field',
				'wpfunnels/remove-checkout-field',
				'wpfunnels/reorder-checkout-fields',
				'wpfunnels/toggle-checkout-field-enabled',
				'wpfunnels/toggle-checkout-field-required',
				'wpfunnels/restore-default-checkout-fields',
			],
		],
		'wpfunnels.templates'    => [
			'label'     => 'Templates',
			'summary'   => 'Browse and import funnel and step templates.',
			'contexts'  => [],
			'abilities' => [
				'wpfunnels/list-funnel-templates',
				'wpfunnels/get-funnel-template',
				'wpfunnels/import-funnel-template',
				'wpfunnels/import-step-template',
			],
		],
		'wpfunnels.reports'      => [
			'label'     => 'Reports',
			'summary'   => 'Dashboard overview, funnel analytics, top funnels, funnel orders, leads and store analysis.',
			'contexts'  => [ 'dashboard', 'analytics' ],
			'abilities' => [
				'wpfunnels/get-dashboard-overview',
				'wpfunnels/get-report-stats',
				'wpfunnels/get-funnel-analytics',
				'wpfunnels/get-top-funnels',
				'wpfunnels/list-funnel-orders',
				'wpfunnels/get-person-funnel-journey',
				'wpfunnels/get-lead-summary',
				'wpfunnels/get-store-analysis',
			],
		],
		'wpfunnels.ab-testing'   => [
			'label'     => 'A/B testing',
			'summary'   => 'Step variants, traffic split, A/B report and declaring a winner.',
			'contexts'  => [],
			'abilities' => [
				'wpfunnels/list-variants',
				'wpfunnels/create-variant',
				'wpfunnels/duplicate-variant',
				'wpfunnels/archive-variant',
				'wpfunnels/delete-variant',
				'wpfunnels/update-variant-traffic',
				'wpfunnels/declare-winner',
				'wpfunnels/get-ab-test-report',
			],
		],
		'wpfunnels.integrations' => [
			'label'     => 'Integrations',
			'summary'   => 'Webhooks and tracking (Facebook Pixel, GTM) settings.',
			'contexts'  => [],
			'abilities' => [
				'wpfunnels/list-crm-connections',
				'wpfunnels/list-webhooks',
				'wpfunnels/upsert-webhook',
				'wpfunnels/delete-webhook',
				'wpfunnels/test-webhook',
				'wpfunnels/get-tracking-settings',
				'wpfunnels/update-tracking-settings',
			],
		],
		'wpfunnels.automations'  => [
			'label'     => 'Automations',
			'summary'   => 'Funnel automations and legacy automations.',
			'contexts'  => [],
			'abilities' => [
				'wpfunnels/upsert-automation',
				'wpfunnels/delete-automation',
				'wpfunnels/list-step-automations',
				'wpfunnels/list-legacy-automations',
				'wpfunnels/create-legacy-automation',
				'wpfunnels/update-legacy-automation',
				'wpfunnels/toggle-legacy-automation',
				'wpfunnels/bulk-delete-legacy-automations',
			],
		],
		'wpfunnels.admin'        => [
			'label'     => 'Site admin',
			'summary'   => 'Global and permalink settings, settings groups, licenses, plugins, onboarding, resetting funnel analytics.',
			'contexts'  => [],
			'abilities' => [
				'wpfunnels/get-settings-group',
				'wpfunnels/update-settings-group',
				'wpfunnels/update-global-settings',
				'wpfunnels/update-permalink-settings',
				'wpfunnels/get-license-status',
				'wpfunnels/activate-license',
				'wpfunnels/deactivate-license',
				'wpfunnels/activate-plugin',
				'wpfunnels/activate-mail-mint',
				'wpfunnels/list-recommended-addons',
				'wpfunnels/get-onboarding-status',
				'wpfunnels/dismiss-onboarding',
				'wpfunnels/reset-funnel-analytics',
			],
		],
		'wpfunnels.diagnostics'  => [
			'label'     => 'Diagnostics',
			'summary'   => 'Setup status, compatibility checks, recent logs, payment gateway status, report cache sync.',
			'contexts'  => [],
			'abilities' => [
				'wpfunnels/check-setup-status',
				'wpfunnels/sync-report-cache',
				'wpfunnels/run-compat-diagnostics',
				'wpfunnels/get-recent-logs',
				'wpfunnels/get-payment-gateway-status',
			],
		],
	];

	/**
	 * Register on getwpf_ai/register_toolsets.
	 *
	 * @param \GetWPF\AICore\Toolsets\Registry $registry Registry.
	 * @return void
	 */
	public static function register( $registry ) {
		foreach ( self::TOOLSETS as $id => $toolset ) {
			$registry->add(
				$id,
				$toolset + [
					'owner'    => 'wpfunnels',
					'playbook' => Playbooks::get( $id ),
				]
			);
		}
	}
}
