<?php
/**
 * AISettings — WPFunnels' view of the shared AI settings in ai-core.
 *
 * Since ai-core, the AI connection is stored once per site in
 * `getwpf_ai_settings` (getwpf/ai-core) and can be shared with Mail Mint or
 * kept separate. This class keeps WPFunnels' original static API so existing
 * callers (REST controllers, settings screen, MCP tools, agent loop) work
 * unchanged; every method reads or writes WPFunnels' profile in ai-core.
 *
 * The old `_wpfnl_ai_settings` option is no longer written. ai-core migrates
 * it once and leaves it untouched so a downgrade keeps working.
 *
 * @package WPFunnels\AI
 * @since 3.13.0
 */

namespace WPFunnels\AI\Settings;

defined( 'ABSPATH' ) || exit;

use GetWPF\AICore\Providers\Models;
use GetWPF\AICore\Rest\SettingsController;
use GetWPF\AICore\Settings\Settings;

/**
 * Class AISettings
 */
class AISettings {

	/**
	 * Slug WPFunnels is registered under in ai-core.
	 */
	public const PLUGIN = 'wpfunnels';

	/**
	 * Legacy option, read once by ai-core's migration.
	 */
	public const OPTION_KEY = '_wpfnl_ai_settings';

	public const PROVIDERS      = Models::PROVIDERS;
	public const REQUIRES_KEY   = Models::REQUIRES_KEY;
	public const DEFAULT_MODELS = Models::DEFAULT_MODELS;
	public const MODEL_LISTS    = Models::MODEL_LISTS;

	/**
	 * Legacy plaintext key options written by WPFunnels Pro 2.6–2.8.
	 *
	 * @var array<string, string>
	 */
	private const LEGACY_KEY_OPTIONS = [
		'openai'    => '_wpfunnels_ai_openai_api_key',
		'anthropic' => '_wpfunnels_ai_anthropic_api_key',
	];

	/**
	 * Whether ai-core has booted (its classes exist from plugins_loaded:1).
	 *
	 * @return bool
	 * @since 3.13.11
	 */
	public static function coreReady() {
		return class_exists( Settings::class );
	}

	/**
	 * WPFunnels' connection profile: shared, or its own separate one.
	 *
	 * @return \GetWPF\AICore\Settings\Profile|null
	 * @since 3.13.11
	 */
	public static function profile() {
		return self::coreReady() ? Settings::profileFor( self::PLUGIN ) : null;
	}

	/**
	 * Legacy-shaped settings array, for code that still reads it.
	 *
	 * @return array
	 */
	public static function all() {
		$profile = self::profile();
		if ( ! $profile ) {
			return [];
		}
		return [
			'enabled'                  => self::isEnabled(),
			'active_provider'          => $profile->getActiveProvider(),
			'custom_instructions'      => self::pluginInstructions(),
			'use_mail_mint_connection' => self::usesMailMintConnection(),
		];
	}

	/**
	 * Active provider slug, or '' when none is usable.
	 *
	 * @return string
	 */
	public static function getActiveProvider() {
		$profile = self::profile();
		return $profile ? $profile->getActiveProvider() : '';
	}

	/**
	 * Assistant on/off for WPFunnels: the site-wide AI switch and WPFunnels'
	 * own switch must both be on.
	 *
	 * @return bool
	 */
	public static function isEnabled() {
		return self::coreReady() && Settings::isPluginEnabled( self::PLUGIN );
	}

	/**
	 * Turning WPFunnels' assistant on also turns the site-wide AI switch on.
	 * Turning it off affects WPFunnels only, never Mail Mint.
	 *
	 * @param bool $enabled On/off.
	 * @return void
	 */
	public static function setEnabled( $enabled ) {
		if ( ! self::coreReady() ) {
			return;
		}
		Settings::updatePluginConfig( self::PLUGIN, [ 'enabled' => (bool) $enabled ] );
		if ( $enabled && ! Settings::isEnabled() ) {
			Settings::setEnabled( true );
		}
	}

	/**
	 * Whether a provider is connected in WPFunnels' profile.
	 *
	 * @param string $provider Provider slug.
	 * @return bool
	 */
	public static function isConnected( $provider ) {
		$profile = self::profile();
		return $profile ? $profile->isConnected( (string) $provider ) : false;
	}

	/**
	 * Model for a provider (retired models remapped).
	 *
	 * @param string $provider Provider slug.
	 * @return string
	 */
	public static function getModel( $provider ) {
		$profile = self::profile();
		return $profile ? $profile->getModel( (string) $provider ) : '';
	}

	/**
	 * Plain API key, or '' when not connected / no key needed.
	 *
	 * @param string $provider Provider slug.
	 * @return string
	 */
	public static function getApiKey( $provider ) {
		$profile = self::profile();
		return $profile ? $profile->getApiKey( (string) $provider ) : '';
	}

	/**
	 * Instructions injected into every system prompt: the site-wide
	 * instructions first, then WPFunnels' own.
	 *
	 * @return string
	 */
	public static function getCustomInstructions() {
		return self::coreReady() ? Settings::instructionsFor( self::PLUGIN ) : '';
	}

	/**
	 * Save WPFunnels' own instructions.
	 *
	 * @param string $text Instructions.
	 * @return void
	 */
	public static function saveCustomInstructions( $text ) {
		if ( self::coreReady() ) {
			Settings::updatePluginConfig( self::PLUGIN, [ 'instructions' => sanitize_textarea_field( (string) $text ) ] );
		}
	}

	/**
	 * Whether WPFunnels shares its AI connection (with Mail Mint and any
	 * other ai-core plugin). Kept for backward compatibility: the old
	 * "use Mail Mint's connection" switch now means "use the shared one".
	 *
	 * @return bool
	 */
	public static function usesMailMintConnection() {
		return self::coreReady() && ! Settings::usesSeparateProfile( self::PLUGIN );
	}

	/**
	 * Use the shared connection (true) or a separate one (false).
	 *
	 * @param bool $use Shared or separate.
	 * @return void
	 */
	public static function setUsesMailMintConnection( $use ) {
		if ( self::coreReady() ) {
			Settings::updatePluginConfig( self::PLUGIN, [ 'profile' => $use ? Settings::SHARED : 'own' ] );
		}
	}

	/**
	 * Store a provider connection in WPFunnels' profile and make it active.
	 *
	 * @param string $provider Provider slug.
	 * @param string $api_key  Plain key ('' for WordPress AI).
	 * @param string $model    Model ('' = default).
	 * @return true|\WP_Error
	 */
	public static function connect( $provider, $api_key, $model = '' ) {
		$profile = self::profile();
		if ( ! $profile ) {
			return new \WP_Error( 'ai_core_missing', __( 'The AI module is not loaded.', 'wpfnl' ) );
		}
		$result = $profile->connect( (string) $provider, (string) $api_key, sanitize_text_field( (string) $model ) );
		if ( true !== $result ) {
			return $result;
		}
		Settings::saveProfile( $profile );
		self::setEnabled( true );
		return true;
	}

	/**
	 * Remove a provider from WPFunnels' profile.
	 *
	 * @param string $provider Provider slug.
	 * @return void
	 */
	public static function disconnect( $provider ) {
		$profile = self::profile();
		if ( $profile ) {
			$profile->disconnect( (string) $provider );
			Settings::saveProfile( $profile );
		}
	}

	/**
	 * Make a connected provider active.
	 *
	 * @param string $provider Provider slug.
	 * @return bool
	 */
	public static function setActiveProvider( $provider ) {
		$profile = self::profile();
		if ( ! $profile || ! $profile->setActiveProvider( (string) $provider ) ) {
			return false;
		}
		Settings::saveProfile( $profile );
		self::setEnabled( true );
		return true;
	}

	/**
	 * Change the model of a connected provider.
	 *
	 * @param string $provider Provider slug.
	 * @param string $model    Model id.
	 * @return bool
	 */
	public static function updateModel( $provider, $model ) {
		$profile = self::profile();
		if ( ! $profile || ! $profile->isConnected( (string) $provider ) || ! $profile->updateModel( (string) $provider, sanitize_text_field( (string) $model ) ) ) {
			return false;
		}
		Settings::saveProfile( $profile );
		return true;
	}

	/**
	 * Frontend-safe view: connection status + masked key tail per provider,
	 * plus whether the connection is shared and with which plugins.
	 *
	 * @return array
	 */
	public static function publicState() {
		$profile = self::profile();
		if ( ! $profile ) {
			return [
				'enabled'                  => false,
				'active_provider'          => '',
				'providers'                => [],
				'custom_instructions'      => '',
				'connection'               => 'shared',
				'shared_with'              => [],
				'use_mail_mint_connection' => true,
				'mail_mint_available'      => false,
				'core_ready'               => false,
			];
		}

		$state   = $profile->publicState();
		$plugins = SettingsController::plugins();
		unset( $plugins[ self::PLUGIN ] );

		return [
			'enabled'                  => self::isEnabled(),
			'active_provider'          => $state['active_provider'],
			'providers'                => $state['providers'],
			'custom_instructions'      => self::pluginInstructions(),
			'global_instructions'      => Settings::globalInstructions(),
			'connection'               => Settings::usesSeparateProfile( self::PLUGIN ) ? 'own' : 'shared',
			'shared_with'              => array_values( $plugins ),
			'outdated_plugins'         => method_exists( SettingsController::class, 'outdatedPlugins' ) ? SettingsController::outdatedPlugins() : [],
			'use_mail_mint_connection' => self::usesMailMintConnection(),
			'mail_mint_available'      => isset( SettingsController::plugins()['mail-mint'] ),
			'killed'                   => method_exists( Settings::class, 'isKilled' ) && Settings::isKilled(),
			'killed_by_constant'       => method_exists( Settings::class, 'killedByConstant' ) && Settings::killedByConstant(),
			'core_ready'               => true,
		];
	}

	/**
	 * Move the plaintext API keys written by WPFunnels Pro 2.6–2.8 into
	 * WPFunnels' encrypted profile, then delete the plaintext options.
	 *
	 * Never overwrites a provider that is already connected.
	 *
	 * @return bool True when a key was migrated.
	 */
	public static function migrateLegacyKeys() {
		if ( ! self::coreReady() ) {
			return false;
		}

		$migrated = false;

		foreach ( self::LEGACY_KEY_OPTIONS as $provider => $option_name ) {
			$legacy_key = get_option( $option_name, '' );

			if ( is_string( $legacy_key ) && '' !== trim( $legacy_key ) && ! self::isConnected( $provider ) ) {
				$legacy_model = get_option( '_wpfunnels_ai_' . $provider . '_text_model', '' );
				if ( true === self::connect( $provider, trim( $legacy_key ), is_string( $legacy_model ) ? $legacy_model : '' ) ) {
					$migrated = true;
					// The legacy enable flag decides whether the feature stays on.
					self::setEnabled( (bool) get_option( '_wpfunnels_ai_enabled', false ) );
				}
			}

			// Plaintext keys must not survive the migration, migrated or not.
			if ( false !== get_option( $option_name, false ) ) {
				delete_option( $option_name );
			}
		}

		// Carry the legacy active provider over when it is usable.
		$legacy_provider = get_option( '_wpfunnels_ai_provider', '' );
		if ( $migrated && is_string( $legacy_provider ) && self::isConnected( $legacy_provider ) ) {
			self::setActiveProvider( $legacy_provider );
		}

		return $migrated;
	}

	/**
	 * WPFunnels' own instructions (without the site-wide ones).
	 *
	 * @return string
	 */
	private static function pluginInstructions() {
		return self::coreReady() ? Settings::pluginConfig( self::PLUGIN )['instructions'] : '';
	}
}
