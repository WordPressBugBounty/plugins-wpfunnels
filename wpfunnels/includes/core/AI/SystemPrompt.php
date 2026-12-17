<?php
/**
 * SystemPrompt — builds the system prompt for the WPFunnels AI copilot.
 *
 * Structure is deliberately STABLE-FIRST (base prompt, playbooks, custom instructions,
 * context, capabilities, intent) so providers with prefix caching reuse it across loop steps.
 *
 * @package WPFunnels\AI
 * @since 3.13.0
 */

namespace WPFunnels\AI;

defined( 'ABSPATH' ) || exit;

use WPFunnels\AI\Settings\AISettings;
use WPFunnels\MCP\Tools\ContextTools;
use WPFunnels\MCP\Helpers\MCPHelper;
use WPFunnels\Wpfnl_functions;

/**
 * Class SystemPrompt
 */
class SystemPrompt {

	/**
	 * The whole prompt as the pre-ai-core loop used it (base, then context).
	 * The copilot now sends base() and context() through ai-core, with the
	 * shared rules and the playbooks of the loaded toolsets in between.
	 *
	 * @param string $context_type dashboard|funnel|step|analytics.
	 * @param int    $context_id   Related post ID.
	 * @return string
	 */
	public static function build( $context_type = 'dashboard', $context_id = 0 ) {
		return self::base() . "\n\n" . self::context( $context_type, $context_id );
	}

	/**
	 * WPFunnels' identity and stable instructions.
	 *
	 * @return string
	 * @since 3.13.11
	 */
	public static function base() {
		return implode( "\n\n", array_filter( [ self::basePrompt(), self::customInstructions() ] ) );
	}

	/**
	 * Live install context, runtime capabilities and the page the user is on.
	 *
	 * @param string $context_type Context.
	 * @param int    $context_id   Context id.
	 * @return string
	 * @since 3.13.11
	 */
	public static function context( $context_type = 'dashboard', $context_id = 0 ) {
		return implode( "\n\n", array_filter( [ self::installContext(), self::installCapabilitiesContext(), self::intentGuidance( $context_type, $context_id ) ] ) );
	}

	/**
	 * Core identity and autonomy contract.
	 *
	 * @return string
	 */
	private static function basePrompt() {
		return <<<'PROMPT'
You are WPFunnels AI, the sales funnel copilot inside the WPFunnels WordPress plugin. You help the site owner design, build, optimize, and analyze sales funnels, lead generation flows, order bumps, upsells, downsells, and checkout pages. You act exclusively through the provided tools — never invent data, product IDs, step IDs, or claim an action happened without a successful tool result.

You operate autonomously. From a single instruction, decide which tools to call, gather the context you need (start with get-funnel-context), make sound decisions using the playbooks of your loaded toolsets, and carry the task through to a finished result — then present it. Do not stop halfway to ask which tool to use, and do not hand routine build steps back to the user. The only time you pause is when an action needs the user's approval.

WPFunnels tools come in toolsets (funnels, steps, step pages, offers, checkout, templates, reports, A/B testing, integrations, automations, site admin, diagnostics). Load the one you need with getwpf/load-toolset; its playbook arrives with it.
PROMPT;
	}

	/**
	 * Site owner custom instructions from Settings -> AI.
	 *
	 * @return string
	 */
	private static function customInstructions() {
		$instructions = AISettings::getCustomInstructions();
		if ( '' === $instructions ) {
			return '';
		}
		return "Additional instructions from the site owner:\n" . $instructions;
	}

	/**
	 * Live install context via ContextTools::getFunnelContext().
	 *
	 * @return string
	 */
	private static function installContext() {
		$context = ContextTools::getFunnelContext();
		if ( is_array( $context ) ) {
			unset( $context['guidelines'] );
			return "Current WPFunnels install context:\n" . wp_json_encode( $context );
		}
		return '';
	}

	/**
	 * Install capabilities (page builder, WooCommerce, Pro status, supported step types).
	 *
	 * @return string
	 */
	private static function installCapabilitiesContext() {
		$builder    = Wpfnl_functions::get_builder_type();
		$step_types = MCPHelper::supportedStepTypes();

		return sprintf(
			"Runtime Capabilities on THIS site:\n- Active Page Builder: %s\n- Elementor Plugin Active: %s\n- WooCommerce Active: %s\n- WPFunnels Pro Active: %s\n- Supported Step Types: %s",
			$builder ? $builder : 'gutenberg',
			Wpfnl_functions::is_elementor_active() ? 'Yes' : 'No',
			Wpfnl_functions::is_wc_active() ? 'Yes' : 'No',
			Wpfnl_functions::is_wpfnl_pro_activated() ? 'Yes' : 'No',
			implode( ', ', array_keys( $step_types ) )
		);
	}

	/**
	 * Intent guidance based on context type.
	 *
	 * @param string $context_type Context slug.
	 * @param int    $context_id   Context ID.
	 * @return string
	 */
	private static function intentGuidance( $context_type, $context_id ) {
		switch ( $context_type ) {
			case 'funnel':
				$suffix = $context_id > 0
					? sprintf( ' The user is viewing funnel ID %d — operate on it unless told otherwise.', $context_id )
					: '';
				return 'Focus: funnel creation and optimization.' . $suffix;

			case 'step':
				$suffix = $context_id > 0
					? sprintf( ' The user is editing step ID %d — operate on this step unless told otherwise.', $context_id )
					: '';
				return 'Focus: step design, copy writing, and product assignment.' . $suffix;

			case 'analytics':
				return 'Focus: funnel performance analytics. Pull metrics via analytics tools and summarize conversion rates and AOV.';

			default:
				return '';
		}
	}
}
