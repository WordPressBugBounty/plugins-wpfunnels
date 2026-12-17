<?php
/**
 * AIInit — resolves the AI provider for WPFunnels' assistant.
 *
 * Provider adapters live in the shared getwpf/ai-core package; this class
 * picks the one for WPFunnels' connection profile, which is shared with
 * Mail Mint unless the admin chose a separate connection.
 *
 * @package WPFunnels\AI
 * @since 3.13.0
 */

namespace WPFunnels\AI;

defined( 'ABSPATH' ) || exit;

use GetWPF\AICore\Providers\ProviderFactory;
use GetWPF\AICore\Providers\ProviderInterface;
use WPFunnels\AI\Settings\AISettings;

/**
 * Class AIInit
 */
class AIInit {

	/**
	 * Provider override (tests, or a caller that already built one).
	 *
	 * @var ProviderInterface|null
	 */
	public static $override_provider = null;

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'getwpf_ai/plugins', [ __CLASS__, 'registerWithCore' ] );
		add_filter( 'getwpf_ai/tool_tiers', [ \WPFunnels\MCP\ToolTiers::class, 'addTiers' ] );
		add_filter( 'getwpf_ai/tainting_tools', [ \WPFunnels\MCP\ToolTiers::class, 'addTainting' ] );
		add_filter( 'getwpf_ai/url_checked_tools', [ \WPFunnels\MCP\ToolTiers::class, 'addUrlChecked' ] );
		add_filter( 'getwpf_ai/conversation_stores', [ __CLASS__, 'registerConversationStore' ] );
		// The copilot runs on ai-core's shared agent loop (getwpf/v1/ai/conversations).
		add_filter( 'getwpf_ai/hosts', [ CopilotHost::class, 'register' ] );
		add_action( 'getwpf_ai/register_toolsets', [ Toolsets::class, 'register' ] );
		add_filter( 'getwpf_ai/ai_created_post_types', [ __CLASS__, 'aiCreatedPostTypes' ] );
		PeopleBridge::register();
		add_action( 'admin_init', [ __CLASS__, 'maybeUpgrade' ] );
	}

	/**
	 * Funnels and steps the assistant creates get ai-core's "AI-created"
	 * mark (post meta _getwpf_ai_created) until a person saves them.
	 *
	 * @param mixed $types Post types.
	 * @return array
	 */
	public static function aiCreatedPostTypes( $types ) {
		$types   = is_array( $types ) ? $types : [];
		$types[] = WPFNL_FUNNELS_POST_TYPE;
		$types[] = WPFNL_STEPS_POST_TYPE;
		return $types;
	}

	/**
	 * Register the AI conversation tables for ai-core's privacy exporter,
	 * eraser and retention.
	 *
	 * @param array $stores Stores.
	 * @return array
	 */
	public static function registerConversationStore( $stores ) {
		$stores['wpfunnels'] = [
			'label'         => 'WPFunnels',
			'conversations' => ConversationStore::CONVERSATIONS_TABLE,
			'messages'      => ConversationStore::MESSAGES_TABLE,
		];
		return $stores;
	}

	/**
	 * Register WPFunnels as a consumer of the shared AI layer.
	 *
	 * @param array $plugins Slug => label.
	 * @return array
	 * @since 3.13.11
	 */
	public static function registerWithCore( $plugins ) {
		$plugins                         = is_array( $plugins ) ? $plugins : [];
		$plugins[ AISettings::PLUGIN ] = 'WPFunnels';
		return $plugins;
	}

	/**
	 * One-time upgrades: legacy plaintext keys, conversation tables.
	 *
	 * @return void
	 */
	public static function maybeUpgrade() {
		AISettings::migrateLegacyKeys();
		ConversationStore::ensureTables();
	}

	/**
	 * Build an adapter for a provider slug, or null for an unknown provider.
	 *
	 * @param string $provider Provider slug.
	 * @param string $api_key  Plain key.
	 * @param string $model    Model ('' = default).
	 * @return ProviderInterface|null
	 */
	public static function makeProvider( $provider, $api_key, $model = '' ) {
		if ( ! AISettings::coreReady() ) {
			return null;
		}
		return ProviderFactory::make( (string) $provider, (string) $api_key, (string) $model );
	}

	/**
	 * Set active provider override.
	 *
	 * @param ProviderInterface|null $provider Provider, or null to clear.
	 * @return void
	 */
	public static function setActiveProvider( $provider ) {
		self::$override_provider = $provider;
	}

	/**
	 * The provider WPFunnels' assistant should use right now.
	 *
	 * @return ProviderInterface|\WP_Error
	 */
	public static function activeProvider() {
		if ( null !== self::$override_provider ) {
			return self::$override_provider;
		}

		if ( ! AISettings::coreReady() ) {
			return new \WP_Error( 'ai_core_missing', __( 'The AI module is not loaded.', 'wpfnl' ) );
		}

		if ( ! AISettings::isEnabled() ) {
			return new \WP_Error(
				'ai_disabled',
				__( 'The AI Assistant is turned off. Enable it under WPFunnels → Settings → AI.', 'wpfnl' )
			);
		}

		$profile = AISettings::profile();
		if ( '' === $profile->getActiveProvider() ) {
			foreach ( AISettings::REQUIRES_KEY as $slug ) {
				if ( $profile->needsReconnect( $slug ) ) {
					return new \WP_Error(
						'ai_reconnect_needed',
						__( 'The saved AI API key can no longer be read (the site security keys changed). Reconnect under WPFunnels → Settings → AI.', 'wpfnl' )
					);
				}
			}
			return new \WP_Error(
				'ai_not_connected',
				__( 'No AI provider is connected. Connect one under WPFunnels → Settings → AI.', 'wpfnl' )
			);
		}

		$adapter = $profile->makeActiveProvider( [], 'wpfunnels' );
		return $adapter ? $adapter : new \WP_Error( 'ai_not_connected', __( 'Unknown AI provider configured.', 'wpfnl' ) );
	}

	/**
	 * Whether the assistant can run.
	 *
	 * @return bool
	 */
	public static function isReady() {
		return ! is_wp_error( self::activeProvider() );
	}
}
