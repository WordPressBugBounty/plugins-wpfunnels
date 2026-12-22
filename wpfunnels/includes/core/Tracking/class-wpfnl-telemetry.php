<?php

namespace WPFunnels\Tracking;

use LinnoSDK\Telemetry\Client;

class Telemetry {

    private const POSTHOG_API_KEY = 'phc_lpaTTy4DiOGImfWtE6NK8puO5dZ9y3lum35BxUledi4';

    /**
     * Events older versions queued that must never be sent.
     *
     * kui_order_received: v3.9.5 gave the SDK a KUI trigger on every funnel
     * order with a "2 a week" threshold. The SDK ignores the period and only
     * resets the counter after a daily flush, so every funnel order after the
     * second each day queued one event. Rows still in the queue when a site
     * upgrades would be sent by the current SDK, which flushes every row of
     * the plugin whatever its name.
     */
    private const RETIRED_QUEUED_EVENTS = [ 'kui_order_received' ];

    /** @var Telemetry|null */
    private static $instance;

    /** @var Client|null */
    private $client;

    /**
     * Initialize or return the singleton.
     *
     * @return Telemetry|null
     */
    public static function init() {
        if ( ! self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Return the already-initialized singleton without creating one.
     *
     * @return Telemetry|null
     */
    public static function instance(): ?self {
        return self::$instance;
    }

    private function __construct() {
        if ( ! class_exists( '\\LinnoSDK\\Telemetry\\Client' ) ) {
            return;
        }

        try {
            $this->client = new Client( [
                'pluginFile'    => WPFNL_FILE,
                'slug'          => 'wpfunnels',
                'pluginName'    => 'WPFunnels',
                'version'       => WPFNL_VERSION,
                'driver'        => 'posthog',
                'driver_config' => [
                    'api_key' => self::POSTHOG_API_KEY,
                    'host'    => 'https://eu.i.posthog.com',
                ],
                'review_prompt' => [
                    'webhook'              => 'https://getwpfunnels.com/wp-json/mrm/v1/form/44/webhook/receive?token=b553ed8f2d6f9ff1612b4fe79c19ff9ee8a30c170eb547f1aba9376eb7ac8039',
                    'min_feedback_length'  => 50,
                    // Progressive snooze: first dismiss → 30 days, second → 90, third+ → 180.
                    'snooze_schedule'      => [ 30, 90, 180 ],
                    'nps_question'         => 'How likely are you to recommend WPFunnels to your friends or colleagues?',
                    'low_score_threshold'  => 7,
                    'review_url'           => 'https://wordpress.org/support/plugin/wpfunnels/reviews/#new-post',
                    'support_url'          => 'https://getwpfunnels.com/support/',
                    'privacy_url'          => 'https://getwpfunnels.com/privacy-policy/',
                    'installed_option_key' => 'wpfunnels_installed_time',
                    'position'             => 'bottom-right',
                    // Matched against `?page=`. WPFNL_MAIN_PAGE_SLUG is the
                    // React admin and covers every hash route on it
                    // (#/integrations among them); the legacy slugs below
                    // cover the PHP pages they still fall back to.
                    'allowed_screens'      => [
                        WPFNL_MAIN_PAGE_SLUG,
                        WPFNL_FUNNEL_PAGE_SLUG,
                        WPFNL_TEMPLATE_PAGE_SLUG,
                        WPFNL_SETTINGS_SLUG,
                        WPFNL_GLOBAL_SETTINGS_SLUG,
                        WPFNL_EDIT_FUNNEL_SLUG,
                        WPFNL_INTEGRATIONS_MAIN_PAGE_SLUG,
                    ],
                ],
            ] );
        } catch ( \Exception $e ) {
            return;
        }

        // Priority 1: must run before the SDK's consent handler (admin_init, priority 10).
        add_action( 'admin_init', [ __CLASS__, 'guard_consent_request' ], 1 );

        $this->register_triggers();
        $this->register_retention_events();

        /*
         * Product activity trail: every screen and REST action, sent daily for
         * opted-in sites and at deactivation for every site.
         */
        ActivityTrail::init( $this->client, self::POSTHOG_API_KEY );
    }

    /**
     * Keep the SDK's opt-in/opt-out handler away from requests that are not an administrator
     * clicking the consent notice.
     *
     * The SDK's Consent::handle_optin_optout() runs on every admin_init and only reads
     * `?action=optin|optout&plugin=<slug>`; it checks no login, capability or nonce. admin_init
     * also fires for unauthenticated admin-ajax.php and admin-post.php requests, so anyone could
     * flip consent. Dropping `plugin` makes the handler return early. This lives in the plugin
     * because another Linno plugin (Mail Mint, WPVR) may load its own, unpatched copy of the SDK
     * first and PHP keeps only the first class definition.
     *
     * The SDK's own fix also requires a nonce; this guard deliberately does not, so the consent
     * notice links of an SDK copy that predates that fix keep working.
     */
    public static function guard_consent_request(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the point is to reject requests before any handler trusts them.
        if ( ! isset( $_GET['action'], $_GET['plugin'] ) || ! is_string( $_GET['action'] ) || ! is_string( $_GET['plugin'] ) ) {
            return;
        }

        if ( 'wpfunnels' !== sanitize_key( wp_unslash( $_GET['plugin'] ) ) ) {
            return;
        }

        if ( ! in_array( sanitize_key( wp_unslash( $_GET['action'] ) ), [ 'optin', 'optout' ], true ) ) {
            return;
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $pagenow = isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '';

        if ( ! wp_doing_ajax() && 'admin-post.php' !== $pagenow && current_user_can( 'manage_options' ) ) {
            return;
        }

        unset( $_GET['plugin'], $_REQUEST['plugin'] );
    }

    /**
     * Wire up all WordPress hooks for event tracking.
     */
    private function register_triggers(): void {
        if ( ! $this->client ) {
            return;
        }

        try {
            $this->client->define_triggers( $this->trigger_config() );
        } catch ( \Exception $e ) {
            // Failure-safe: trigger registration errors must not surface to callers.
        }

        // Drop events older versions queued and must never send (see RETIRED_QUEUED_EVENTS).
        $this->register_retired_event_purge();

        // Admin feature usage → retention/feature_used, at most once a week per feature.
        $this->register_admin_feature_events();

        // Funnel lifecycle → PostHog (once per site). Every way a funnel can be
        // made inserts a funnel post, so that is what is caught; the hooks below
        // only say which way it was, and the event goes out at shutdown, once
        // the funnel's type meta has been written.
        add_action( 'wp_insert_post',                   [ $this, 'note_funnel_inserted' ], 10, 3 );
        add_action( 'wpfunnels_after_funnel_created',   [ $this, 'handle_funnel_created' ], 10, 2 );
        add_action( 'wpfunnels_template_imported',      [ $this, 'note_template_imported' ], 5, 3 );
        add_action( 'wpfunnels/ai/funnel_created',      [ $this, 'note_ai_funnel_created' ], 5, 1 );
        add_action( 'wpfunnels/setup_wizard/draft_created', [ $this, 'note_wizard_draft_created' ], 5, 2 );
        add_action( 'transition_post_status',          [ $this, 'handle_funnel_published' ], 10, 3 );

        // Onboarding step events dispatched from the REST track-step endpoint.
        // add_action( 'wpfunnels_onboarding_step_tracked', [ $this, 'handle_onboarding_step' ], 10, 1 );

        // Unified onboarding outcome event (single-event model).
        add_action( 'wpfunnels_onboarding_progress', [ $this, 'handle_onboarding_progress' ], 10, 1 );

        // NPS contextual triggers.
        add_action( 'wpfunnels_setup_wizard_complete',  [ $this, 'maybe_trigger_onboarding_nps' ],   20, 3 );
        add_action( 'wpfunnels_after_funnel_created',   [ $this, 'maybe_trigger_first_funnel_nps' ], 20, 2 );
        add_action( 'wpfunnels_template_imported',      [ $this, 'maybe_trigger_first_funnel_nps' ], 20, 1 );

        // Funnel order signals: the Aha milestone (once per site) and the weekly
        // order signal. Sent only when WooCommerce marks a funnel order paid, never
        // at checkout submit, so failed payments and card-testing bots never count.
        add_action( 'woocommerce_order_status_changed', [ $this, 'handle_funnel_order_paid' ], 10, 4 );

        // Replace generic SDK deactivation reasons with WPFunnels-specific ones.
        add_filter( 'wpfunnels_telemetry_deactivation_reasons', [ $this, 'filter_deactivation_reasons' ] );

        // Swap the SDK's shared deactivation modal for WPFunnels' own isolated implementation.
        // The SDK's modal uses generic CSS class names (wd-dr-*, wd-de-*) that conflict with
        // mail-mint and wpvr when all plugins are active. WPFunnels' modal uses wpfnl-dr-/wpfnl-de-
        // prefixed classes and one-click behavior, keeping it fully independent.
        //
        // We cannot call $this->client->get_deactivation() because another plugin (mail-mint,
        // wpvr) may load its own Client.php first — only one class definition wins in PHP.
        // Instead we scan $wp_filter at priority 0 and identify WPFunnels' Deactivation
        // instance by the plugin_action_links hook it registers for WPFNL_FILE.
        add_action( 'admin_footer', [ $this, 'remove_sdk_deactivation_modal' ], 0 );
        add_action( 'admin_footer', [ $this, 'render_deactivation_modal' ] );
    }

    /**
     * Triggers handed to the SDK.
     *
     * Never add `kui` or `aha` here: the SDK's KUI threshold fires on every
     * hit once it is reached (see RETIRED_QUEUED_EVENTS). Send milestones from
     * the plugin with a once-per-site claim, like handle_aha_milestone().
     *
     * @return array
     */
    public function trigger_config(): array {
        return [
            'onboarding' => [
                'hook'     => 'wpfunnels_setup_wizard_complete',
                'callback' => [ $this, 'setup_payload' ],
            ],
        ];
    }

    /**
     * Purge retired events right before the SDK flushes its queue (priority 10).
     */
    private function register_retired_event_purge(): void {
        $slug = method_exists( $this->client, 'get_slug' ) ? $this->client->get_slug() : 'wpfunnels';
        $hook = method_exists( $this->client, 'get_cron_hook' ) ? $this->client->get_cron_hook() : $slug . '_telemetry_queue_process';

        add_action(
            $hook,
            function () use ( $slug ) {
                self::purge_retired_queued_events( $slug );
            },
            1
        );
    }

    /**
     * Delete this plugin's queued rows of retired events from the shared Linno queue.
     *
     * @param string $slug Plugin slug the SDK queues under (from the plugin folder).
     * @return int Rows deleted.
     */
    public static function purge_retired_queued_events( string $slug ): int {
        global $wpdb;

        try {
            $table = $wpdb->prefix . 'linno_telemetry_queue';

            if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
                return 0;
            }

            $placeholders = implode( ', ', array_fill( 0, count( self::RETIRED_QUEUED_EVENTS ), '%s' ) );

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- SDK-owned table; only placeholders are interpolated.
            $deleted = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$table} WHERE plugin_slug = %s AND event IN ({$placeholders})",
                    array_merge( [ $slug ], self::RETIRED_QUEUED_EVENTS )
                )
            );

            return (int) $deleted;
        } catch ( \Throwable $e ) {
            // Telemetry clean-up must never break a cron run.
            return 0;
        }
    }

    // -------------------------------------------------------------------------
    // Retention: weekly "value delivered" signals
    // -------------------------------------------------------------------------

    /**
     * Is WPFunnels producing results on this site this week?
     *
     * Every hook below fires on visitor or cron traffic (checkouts, offers,
     * opt-ins), so each feature is sent at most once a week per site through
     * the weekly gate. Properties are non-personal: step or offer type and a
     * value bucket — never order, customer or funnel ids.
     *
     * Hooks were chosen by their call sites, not their names. Left out on
     * purpose: `wpfunnels/update_ab_testing_winner` (fires on every Pro step
     * visit, not when a winner is chosen), `wpfunnels/ab_testing_auto_end`
     * (fires when the auto-end setting is saved) and `wpfunnels/trigger_automation`
     * (fires at the end of every journey whether or not an automation exists).
     */
    private function register_retention_events(): void {
        // funnel_order_placed — sent from handle_funnel_order_paid(), once a funnel order is paid.

        // order_bump_accepted — a shopper ticked an order bump at checkout (before the order).
        add_action(
            'wpfunnels/order_bump_accepted',
            function () {
                $this->send_weekly_feature_used( 'order_bump_accepted' );
            }
        );

        // offer_accepted / offer_rejected — an upsell or downsell was answered.
        foreach ( [ 'wpfunnels/offer_accepted' => 'offer_accepted', 'wpfunnels/offer_rejected' => 'offer_rejected' ] as $hook => $feature ) {
            add_action(
                $hook,
                function ( $order = null, $offer_product = [] ) use ( $feature ) {
                    $this->send_weekly_feature_used(
                        $feature,
                        function () use ( $offer_product ) {
                            $step_id    = is_array( $offer_product ) && isset( $offer_product['step_id'] ) ? absint( $offer_product['step_id'] ) : 0;
                            $properties = [ 'offer_type' => $step_id ? sanitize_key( (string) get_post_meta( $step_id, '_step_type', true ) ) : 'unknown' ];
                            if ( is_array( $offer_product ) && isset( $offer_product['total'] ) && is_numeric( $offer_product['total'] ) ) {
                                $properties['value_bucket'] = self::value_bucket( $offer_product['total'] );
                            }
                            return $properties;
                        }
                    );
                },
                10,
                2
            );
        }

        // optin_submitted — a visitor submitted a funnel opt-in form.
        add_action(
            'wpfunnels/after_optin_submit',
            function ( $step_id = 0, $post_action = '' ) {
                $this->send_weekly_feature_used( 'optin_submitted', [ 'post_action' => sanitize_key( (string) $post_action ) ] );
            },
            10,
            2
        );

        // funnel_visited / funnel_completed — a visitor entered a funnel's first
        // step or reached its last one. Admins previewing their own funnels are skipped.
        foreach ( [ 'wpfunnels/funnel_journey_starts' => 'funnel_visited', 'wpfunnels/funnel_journey_end' => 'funnel_completed' ] as $hook => $feature ) {
            add_action(
                $hook,
                function () use ( $feature ) {
                    if ( current_user_can( 'wpf_manage_funnels' ) ) {
                        return;
                    }
                    $this->send_weekly_feature_used( $feature );
                }
            );
        }

        // checkout_visit_recorded — a unique visitor reached a funnel or store checkout.
        add_action(
            'wpfunnels/checkout_visit_recorded',
            function ( $type = '' ) {
                $this->send_weekly_feature_used( 'checkout_visit_recorded', [ 'checkout_type' => sanitize_key( (string) $type ) ] );
            }
        );

        // offer_subscription_created — an offer created a WooCommerce subscription (Pro).
        add_action(
            'wpfunnels/subscription_created',
            function () {
                $this->send_weekly_feature_used( 'offer_subscription_created' );
            }
        );
    }

    /**
     * Admin actions that count as feature usage.
     *
     * Sent through the same weekly gate as the visitor signals: one
     * `retention/feature_used` per feature per site per week, however often
     * the feature is saved.
     */
    private function register_admin_feature_events(): void {
        $features = [
            // hook => [ feature, payload callback|null, accepted args ]
            'wpfunnels_template_imported'      => [ 'template_library', [ $this, 'template_imported_payload' ], 2 ],
            'wpfunnels_order_bump_added'       => [ 'order_bumps', [ $this, 'feature_usage_payload' ], 2 ],
            'wpfunnels_upsell_configured'      => [ 'upsells_downsells', [ $this, 'feature_usage_payload' ], 2 ],
            'wpfunnels_vertical_mode_used'     => [ 'vertical_canvas_mode', null, 0 ],
            'wpfunnels_ai_funnel_published'    => [ 'ai_funnel_published', null, 0 ],
            'wpfunnels/save_mint_automation'   => [ 'mail_mint_automation_saved', null, 0 ],
            'wpfunnels/after_step_duplicate'   => [ 'step_duplicated', null, 0 ],
        ];

        foreach ( $features as $hook => $feature ) {
            list( $name, $payload, $accepted_args ) = $feature;
            add_action(
                $hook,
                function ( ...$args ) use ( $name, $payload ) {
                    $this->send_weekly_feature_used(
                        $name,
                        $payload ? function () use ( $payload, $args ) {
                            return call_user_func_array( $payload, $args );
                        } : []
                    );
                },
                10,
                $accepted_args
            );
        }

        // template_funnel_imported — a funnel was built from the template library.
        add_action(
            'wpfunnels_after_funnel_imported',
            function ( $funnel_id = 0, $type = '', $builder = '' ) {
                $this->send_weekly_feature_used(
                    'template_funnel_imported',
                    [
                        'template_type' => sanitize_key( (string) $type ),
                        'builder'       => sanitize_key( (string) $builder ),
                    ]
                );
            },
            10,
            3
        );

        // ai_chat_started — the AI assistant was opened for real work.
        add_action(
            'wpfunnels_ai_chat_started',
            function ( $conversation_id = 0, $user_id = 0, $context_type = '' ) {
                $this->send_weekly_feature_used( 'ai_chat_started', [ 'context_type' => sanitize_key( (string) $context_type ) ] );
            },
            10,
            3
        );
    }

    /**
     * Send a `feature_used` event at most once a week per site.
     *
     * These hooks sit on hot visitor paths, so the two cheap checks come first:
     * not opted in (track_feature_used() would drop the event anyway) and
     * already sent this week. Only then does claim_weekly_slot() take the
     * atomic slot. Properties may be a callable, evaluated only when the event
     * is actually sent.
     *
     * @param string         $feature    Feature name.
     * @param array|callable $properties Event properties, or a callable returning them.
     * @return void
     */
    public function send_weekly_feature_used( string $feature, $properties = [] ): void {
        try {
            if ( ! $this->client || 'yes' !== $this->client->get_optin_state() ) {
                return;
            }

            if ( ! self::claim_weekly_slot( 'wpfunnels_telemetry_' . $feature . '_last_sent' ) ) {
                return;
            }

            $properties = is_callable( $properties ) ? call_user_func( $properties ) : $properties;
            $this->client->track_feature_used( $feature, is_array( $properties ) ? $properties : [] );
        } catch ( \Throwable $e ) {
            // Telemetry must never break a checkout or an offer.
        }
    }

    /**
     * Claim this week's send slot for a gate option.
     *
     * Fast path: already sent this week — skips the write for almost every
     * call; a stale read just falls through to the atomic claim. The claim is a
     * conditional UPDATE, so only one of several concurrent requests can flip
     * the value; the rest affect 0 rows.
     *
     * @param string   $option_key Gate option storing the last-sent time.
     * @param int|null $now        Current time (for tests).
     * @return bool True when this call won the slot.
     */
    public static function claim_weekly_slot( string $option_key, ?int $now = null ): bool {
        global $wpdb;

        $now       = null === $now ? time() : $now;
        $threshold = $now - WEEK_IN_SECONDS;

        if ( (int) get_option( $option_key, 0 ) >= $threshold ) {
            return false;
        }

        // Ensure the row exists so the conditional UPDATE has something to claim.
        // add_option is a no-op if it already exists, preserving the last send time.
        add_option( $option_key, '0', '', false );

        $claimed = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %d WHERE option_name = %s AND option_value < %d",
                $now,
                $option_key,
                $threshold
            )
        ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- atomic claim; the options API check-then-set is racy under concurrency.

        if ( empty( $claimed ) ) {
            return false;
        }

        // Keep the options cache in sync with the value just written directly.
        wp_cache_delete( $option_key, 'options' );

        return true;
    }

    /**
     * Claim the one-time send of an event for this site.
     *
     * Only claimed while the site is opted in, so an event dropped for lack of
     * consent can still be sent once the site opts in. The claim is an
     * `INSERT IGNORE` on the unique option name, so only one of several
     * concurrent requests wins it.
     *
     * @param string $event Event key, e.g. `funnel_created`.
     * @return bool True when this call won the claim.
     */
    public function claim_once_per_site( string $event ): bool {
        if ( ! $this->client || 'yes' !== $this->client->get_optin_state() ) {
            return false;
        }

        return self::claim_once( 'wpfunnels_telemetry_once_' . $event );
    }

    /**
     * Atomically claim a one-time gate option.
     *
     * @param string $option_key Gate option name.
     * @return bool True when this call created the option.
     */
    public static function claim_once( string $option_key ): bool {
        global $wpdb;

        if ( false !== get_option( $option_key, false ) ) {
            return false;
        }

        $claimed = $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
                $option_key,
                (string) time()
            )
        ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- atomic claim; add_option() is check-then-set.

        // Keep the options cache in sync with the row just written directly.
        wp_cache_delete( $option_key, 'options' );
        wp_cache_delete( 'notoptions', 'options' );

        return ! empty( $claimed );
    }

    /**
     * Bucket a money amount so no exact order value is sent. Store currency
     * is not converted; the buckets only tell small from large orders.
     *
     * @param mixed $amount Amount.
     * @return string
     */
    public static function value_bucket( $amount ): string {
        $amount = (float) $amount;

        if ( $amount <= 0 ) {
            return '0';
        }

        foreach ( [ 50 => '1-49', 100 => '50-99', 250 => '100-249', 500 => '250-499', 1000 => '500-999' ] as $limit => $bucket ) {
            if ( $amount < $limit ) {
                return $bucket;
            }
        }

        return '1000+';
    }

    // -------------------------------------------------------------------------
    // Public API — called from REST controllers
    // -------------------------------------------------------------------------

    /**
     * Persist the user's consent decision and sync the telemetry client.
     *
     * Must be called as early as possible (Welcome step proceed) so subsequent
     * step-tracking calls pass the opt-in gate inside the SDK.
     *
     * @param bool $consented True when the user checked the data-sharing box.
     */
    public function save_consent( bool $consented ): void {
        if ( ! $this->client ) {
            return;
        }
        $this->client->set_optin_state( $consented ? 'yes' : 'no' );
    }

    /**
     * Read the stored consent decision.
     *
     * Delegates to the SDK, which also migrates the pre-Linno Appsero keys
     * (`wpfunnels_allow_tracking` and friends) onto the shared Linno option — so
     * a site that consented through an older setup wizard still reports 'yes'
     * here. When the SDK is unavailable we read those same keys directly rather
     * than reporting "no decision" and silently losing an existing opt-in.
     *
     * @return string|null 'yes', 'no', or null when the user has never decided.
     */
    public function get_consent_state(): ?string {
        if ( $this->client ) {
            return $this->client->get_optin_state();
        }

        foreach ( [ 'linno_telemetry_allow_tracking', WPFNL_SLUG . '_allow_tracking' ] as $option_key ) {
            $value = get_option( $option_key, null );

            if ( is_string( $value ) ) {
                $value = strtolower( trim( $value ) );

                if ( 'yes' === $value || 'no' === $value ) {
                    return $value;
                }
            }
        }

        return null;
    }

    /**
     * Whether the user has actively opted in to usage tracking.
     *
     * @return bool
     */
    public function has_consent(): bool {
        return 'yes' === $this->get_consent_state();
    }

    /**
     * Dispatch a step-view or step-completion event from the REST layer.
     *
     * @param array $data Keys: event_type (viewed|completed), step_name, step_index, goal, time_on_step.
     */
    public function track_onboarding_step( array $data ): void {
        do_action( 'wpfunnels_onboarding_step_tracked', $data );
    }

    /**
     * Dispatch the unified onboarding outcome event from the REST layer.
     *
     * @param array $data Keys: outcome, last_step_name, last_step_index, total_steps, goal, funnel_id.
     */
    public function track_onboarding_progress( array $data ): void {
        do_action( 'wpfunnels_onboarding_progress', $data );
    }

    // -------------------------------------------------------------------------
    // Payload callbacks
    // -------------------------------------------------------------------------

    /**
     * Onboarding completion payload — sent once when the wizard finishes.
     *
     * @param int    $funnel_id Funnel ID created during setup.
     * @param string $action    Button clicked at the Complete step (e.g. goToDashboard).
     * @param string $goal      Goal the user chose (order-value | improve-checkout | sales).
     *
     * @return array<string,mixed>
     */
    public function setup_payload( int $_funnel_id = 0, string $action = '', string $goal = '' ): array {
        $start_time = (int) get_option( 'wpfunnels_onboarding_start_time', 0 );
        $elapsed    = $start_time ? ( time() - $start_time ) : 0;

        return [
            'action'                    => sanitize_text_field( $action ),
            'goal'                      => sanitize_text_field( $goal ),
            'time_to_complete_seconds'  => $elapsed,
            '__timestamp'               => $this->current_timestamp(),
        ];
    }

    /**
     * Feature usage payload for order bumps and upsells.
     *
     * @param int|string $funnel_id Funnel ID.
     * @param int|string $step_id   Step ID (0 when not applicable).
     * @param mixed      ...$_extra Additional hook args silently ignored.
     *
     * @return array<string,mixed>
     */
    public function feature_usage_payload( $funnel_id = 0, $step_id = 0, ...$_extra ): array {
        return [
            'funnel_id'   => absint( $funnel_id ),
            '__timestamp' => $this->current_timestamp(),
        ];
    }

    /**
     * Feature usage payload for template imports — includes template context.
     *
     * @param int|string $funnel_id   Funnel ID.
     * @param int|string $template_id Template ID.
     * @param mixed      ...$_extra   Additional hook args silently ignored.
     *
     * @return array<string,mixed>
     */
    public function template_imported_payload( $funnel_id = 0, $template_id = 0, ...$_extra ): array {
        return [
            'funnel_id'   => absint( $funnel_id ),
            'template_id' => absint( $template_id ),
            '__timestamp' => $this->current_timestamp(),
        ];
    }

    // -------------------------------------------------------------------------
    // Funnel lifecycle handlers
    // -------------------------------------------------------------------------

    /**
     * Funnels inserted during this request, funnel ID => how it was made.
     *
     * @var array<int,string>
     */
    private $pending_funnels = [];

    /**
     * Option holding the last nudge a user clicked: nudge, time.
     *
     * @var string
     */
    const LAST_NUDGE_OPTION = 'wpfnl_last_nudge';

    /**
     * Nudge attribution window: a funnel created later than this after the
     * click is not credited to it.
     *
     * @var int
     */
    const NUDGE_ATTRIBUTION_WINDOW = 30 * DAY_IN_SECONDS;

    /**
     * Remember a newly inserted funnel post, to report at shutdown.
     *
     * @param int      $post_id Post ID.
     * @param \WP_Post $post    Post.
     * @param bool     $update  Whether this updated an existing post.
     */
    public function note_funnel_inserted( $post_id, $post, $update ): void {
        if ( $update || ! $post instanceof \WP_Post || WPFNL_FUNNELS_POST_TYPE !== $post->post_type ) {
            return;
        }
        if ( in_array( $post->post_status, [ 'auto-draft', 'trash', 'inherit' ], true ) ) {
            return;
        }
        // Nothing to send once the one-time event has gone out.
        if ( false !== get_option( 'wpfunnels_telemetry_once_funnel_created', false ) ) {
            return;
        }

        if ( empty( $this->pending_funnels ) ) {
            add_action( 'shutdown', [ $this, 'flush_funnel_created' ] );
        }
        $this->pending_funnels[ (int) $post_id ] = $this->detect_request_source();
    }

    /**
     * Mark a funnel as created from scratch or a layout in the Create Funnel
     * modal.
     *
     * @param int|string $funnel_id   Funnel ID.
     * @param string     $funnel_type Funnel type identifier (unused: read at shutdown).
     */
    public function handle_funnel_created( $funnel_id, $funnel_type = '' ): void {
        $this->set_pending_source( $funnel_id, 'scratch' );
    }

    /**
     * Mark a funnel as imported from the template library.
     *
     * @param int|string $funnel_id   Funnel ID.
     * @param int        $template_id Template ID.
     * @param string     $source      Template source, e.g. remote.
     */
    public function note_template_imported( $funnel_id, $template_id = 0, $source = '' ): void {
        $this->set_pending_source( $funnel_id, 'template' );
    }

    /**
     * Mark a funnel as built by the AI assistant.
     *
     * @param int|string $funnel_id Funnel ID.
     */
    public function note_ai_funnel_created( $funnel_id ): void {
        $this->set_pending_source( $funnel_id, 'ai' );
    }

    /**
     * Mark a funnel as the setup wizard's draft Store Checkout.
     *
     * @param int|string $funnel_id Funnel ID.
     * @param string     $source    scratch, skip or exit.
     */
    public function note_wizard_draft_created( $funnel_id, $source = '' ): void {
        $this->set_pending_source( $funnel_id, 'wizard_' . sanitize_key( (string) $source ) );
    }

    /**
     * Template step events most one admin can send in an hour. The wizard
     * sends a handful per visit; this only stops a broken client flooding.
     */
    const TEMPLATE_EVENT_HOURLY_CAP = 40;

    /**
     * Send a setup wizard template step event.
     *
     * - `onboarding/template_viewed`: the grid shown (with how long it took)
     *   or one template's preview opened.
     * - `onboarding/template_selected`: the choice the step was left with.
     * - `onboarding/template_load_failed`: templates, a picture or an import
     *   that did not work, and why.
     *
     * Only the allow-listed properties below are sent. The REST route has
     * already sanitized and enum-checked each.
     *
     * @param array $data Event data from SetupWizardController::track_template().
     */
    public function track_template_event( array $data ): void {
        if ( ! $this->client || ! $this->has_consent() ) {
            return;
        }

        $names = [
            'viewed'      => 'onboarding/template_viewed',
            'selected'    => 'onboarding/template_selected',
            'load_failed' => 'onboarding/template_load_failed',
        ];
        $event = sanitize_key( $data['event'] ?? '' );
        if ( ! isset( $names[ $event ] ) ) {
            return;
        }

        $user_id   = get_current_user_id();
        $cap_key   = 'wpfnl_tpl_events_' . $user_id;
        $sent      = (int) get_transient( $cap_key );
        if ( $sent >= self::TEMPLATE_EVENT_HOURLY_CAP ) {
            return;
        }
        set_transient( $cap_key, $sent + 1, HOUR_IN_SECONDS );

        $properties = [
            'builder'     => sanitize_key( $data['builder'] ?? '' ),
            '__timestamp' => $this->current_timestamp(),
        ];

        switch ( $event ) {
            case 'viewed':
                $properties['context'] = sanitize_key( $data['context'] ?? 'grid' );
                if ( 'preview' === $properties['context'] ) {
                    $properties['template_id']    = absint( $data['template_id'] ?? 0 );
                    $properties['is_recommended'] = ! empty( $data['is_recommended'] );
                } else {
                    $properties['template_count'] = min( 100, absint( $data['template_count'] ?? 0 ) );
                    // Capped so one stalled tab cannot skew the average.
                    $properties['load_ms'] = min( 120000, absint( $data['load_ms'] ?? 0 ) );
                }
                break;

            case 'selected':
                $properties['choice']         = sanitize_key( $data['choice'] ?? 'template' );
                $properties['template_id']    = 'template' === $properties['choice'] ? absint( $data['template_id'] ?? 0 ) : 0;
                $properties['position']       = min( 20, absint( $data['position'] ?? 0 ) );
                $properties['is_recommended'] = ! empty( $data['is_recommended'] );
                $properties['from_preview']   = ! empty( $data['from_preview'] );
                break;

            case 'load_failed':
                $properties['reason']      = sanitize_key( $data['reason'] ?? 'unreachable' );
                $properties['template_id'] = absint( $data['template_id'] ?? 0 );
                $properties['load_ms']     = min( 120000, absint( $data['load_ms'] ?? 0 ) );
                break;
        }

        try {
            $this->client->track( $names[ $event ], $properties );
        } catch ( \Exception $e ) {
            // Failure-safe.
        }
    }

    /**
     * Set how a pending funnel was made.
     *
     * @param int|string $funnel_id Funnel ID.
     * @param string     $source    Source.
     */
    private function set_pending_source( $funnel_id, string $source ): void {
        $funnel_id = absint( $funnel_id );
        if ( isset( $this->pending_funnels[ $funnel_id ] ) ) {
            $this->pending_funnels[ $funnel_id ] = $source;
        }
    }

    /**
     * Best guess at how a funnel was made, from the request itself. The
     * specific hooks above overwrite it when they fire.
     *
     * @return string
     */
    private function detect_request_source(): string {
        $route  = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
        // phpcs:ignore WordPress.Security.NonceVerification -- only read to label an analytics event.
        $action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';

        if ( false !== strpos( $route, '/duplicate' ) || false !== strpos( $action, 'clone-funnel' ) ) {
            return 'duplicate';
        }
        if ( false !== strpos( $route, '/mcp' ) ) {
            return 'ai';
        }
        if ( false !== strpos( $route, 'import' ) || false !== strpos( $action, 'import' ) || wp_doing_cron() ) {
            return 'import';
        }

        return 'other';
    }

    /**
     * Send `activation/funnel_created` for the first funnel this site makes.
     *
     * Runs at shutdown. Before 3.14 this only fired for "create from scratch",
     * so template imports — the setup wizard's own path — never counted.
     */
    public function flush_funnel_created(): void {
        if ( empty( $this->pending_funnels ) || ! $this->client ) {
            return;
        }

        $funnel_id = (int) array_key_first( $this->pending_funnels );
        $source    = $this->pending_funnels[ $funnel_id ];
        $this->pending_funnels = [];

        // The post may have been rolled back or deleted since.
        if ( WPFNL_FUNNELS_POST_TYPE !== get_post_type( $funnel_id ) ) {
            return;
        }

        if ( ! $this->claim_once_per_site( 'funnel_created' ) ) {
            return;
        }

        $properties = [
            'funnel_id'   => $funnel_id,
            'funnel_type' => sanitize_key( (string) get_post_meta( $funnel_id, '_wpfnl_funnel_type', true ) ) ?: 'unknown',
            'source'      => $source,
            // False on sites whose earlier funnels predate this event covering
            // every creation route; leave those out of activation rates.
            'is_first_funnel' => ! $this->has_older_funnel( $funnel_id ),
            '__timestamp' => $this->current_timestamp(),
        ];

        $installed = (int) get_option( 'wpfunnels_installed_time', 0 );
        if ( $installed > 0 ) {
            $properties['days_since_install'] = round( max( 0, time() - $installed ) / DAY_IN_SECONDS, 1 );
        }

        $properties = array_merge( $properties, $this->nudge_attribution() );

        try {
            $this->client->track( 'activation/funnel_created', $properties );
        } catch ( \Exception $e ) {
            // Failure-safe.
        }
    }

    /**
     * Whether the site already had a funnel, Store Checkouts aside, before
     * this one. Trashed funnels count: they were still created.
     *
     * @param int $funnel_id Funnel ID.
     * @return bool
     */
    private function has_older_funnel( int $funnel_id ): bool {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- runs once per site, when the one-time event is sent.
        return (bool) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = '_wpfnl_funnel_type'
                 WHERE p.post_type = %s
                   AND p.ID < %d
                   AND p.post_status <> 'auto-draft'
                   AND ( t.meta_value IS NULL OR t.meta_value <> 'store_checkout' )
                 LIMIT 1",
                WPFNL_FUNNELS_POST_TYPE,
                $funnel_id
            )
        );
    }

    /**
     * The nudge last clicked before now, if it is recent enough to credit.
     *
     * @return array `last_nudge` and `hours_since_nudge`, or empty.
     */
    private function nudge_attribution(): array {
        $last = get_option( self::LAST_NUDGE_OPTION );
        if ( ! is_array( $last ) || empty( $last['nudge'] ) || empty( $last['time'] ) ) {
            return [];
        }

        $elapsed = time() - (int) $last['time'];
        if ( $elapsed < 0 || $elapsed > self::NUDGE_ATTRIBUTION_WINDOW ) {
            return [];
        }

        return [
            'last_nudge'        => sanitize_key( $last['nudge'] ),
            'hours_since_nudge' => round( $elapsed / HOUR_IN_SECONDS, 1 ),
        ];
    }

    /**
     * Record a nudge being viewed, clicked or (for emails) sent.
     *
     * Sized to stay quiet: a view is sent once per nudge per site, a click at
     * most once per nudge per user per day, a send once per email. The
     * caller has already checked the nudge against its allow-list.
     *
     * @param string $nudge Nudge key, e.g. dashboard_hero or email_d3.
     * @param string $event viewed, clicked or sent.
     */
    public function track_nudge( string $nudge, string $event ): void {
        $nudge = sanitize_key( $nudge );
        if ( '' === $nudge ) {
            return;
        }

        if ( 'clicked' === $event ) {
            // Kept even without consent: it never leaves the site, and is only
            // read to label the funnel_created event if consent is given.
            update_option( self::LAST_NUDGE_OPTION, [ 'nudge' => $nudge, 'time' => time() ], false );
        }

        if ( ! $this->client || ! $this->has_consent() ) {
            return;
        }

        $properties = [ 'nudge' => $nudge, '__timestamp' => $this->current_timestamp() ];

        switch ( $event ) {
            case 'viewed':
                if ( ! $this->claim_once_per_site( 'nudge_viewed_' . $nudge ) ) {
                    return;
                }
                $name = 'activation/nudge_viewed';
                break;

            case 'clicked':
                $throttle = 'wpfnl_nudge_click_' . md5( $nudge . '|' . get_current_user_id() );
                if ( get_transient( $throttle ) ) {
                    return;
                }
                set_transient( $throttle, 1, DAY_IN_SECONDS );
                $name = 'activation/nudge_clicked';
                break;

            case 'sent':
                $name = 'activation/nudge_email_sent';
                break;

            default:
                return;
        }

        try {
            $this->client->track( $name, $properties );
        } catch ( \Exception $e ) {
            // Failure-safe.
        }
    }

    /**
     * Track funnel publish transition and fire the wpfunnels_funnel_published hook.
     *
     * Listens on transition_post_status for all post types — returns early for
     * anything that is not a wpfunnels post moving into publish status.
     *
     * @param string   $new_status Post status after transition.
     * @param string   $old_status Post status before transition.
     * @param \WP_Post $post       The post being transitioned.
     */
    public function handle_funnel_published( string $new_status, string $old_status, \WP_Post $post ): void {
        if ( 'publish' !== $new_status || 'publish' === $old_status ) {
            return;
        }
        if ( 'wpfunnels' !== $post->post_type ) {
            return;
        }
        if ( ! $this->claim_once_per_site( 'funnel_published' ) ) {
            return;
        }

        $created_ts   = strtotime( $post->post_date_gmt );
        $days_created = $created_ts ? round( ( time() - $created_ts ) / DAY_IN_SECONDS, 1 ) : 0;

        try {
            $this->client->track( 'activation/funnel_published', [
                'funnel_id'          => $post->ID,
                'funnel_type'        => get_post_meta( $post->ID, '_wpfnl_funnel_type', true ) ?: 'unknown',
                'days_since_created' => $days_created,
                '__timestamp'        => $this->current_timestamp(),
            ] );
        } catch ( \Exception $e ) {
            // Failure-safe.
        }
    }

    // -------------------------------------------------------------------------
    // Onboarding step handlers
    // -------------------------------------------------------------------------

    /**
     * Send a step_viewed or step_completed PostHog event.
     *
     * Fires when wpfunnels_onboarding_step_tracked is dispatched from the REST
     * track-step endpoint.
     *
     * @param array $data {
     *     @type string $event_type   'viewed' or 'completed'
     *     @type string $step_name    Step slug (e.g. welcome, choose_goal)
     *     @type int    $step_index   1-based step number
     *     @type string $goal         Selected goal or empty string
     *     @type int    $time_on_step Seconds spent on the step before proceeding
     * }
     */
    public function handle_onboarding_step( array $data ): void {
        if ( ! $this->client ) {
            return;
        }

        $event_type = sanitize_key( $data['event_type'] ?? 'viewed' );
        $event_map  = [
            'viewed'    => 'onboarding/step_viewed',
            'completed' => 'onboarding/step_completed',
        ];

        $event = $event_map[ $event_type ] ?? null;
        if ( ! $event ) {
            return;
        }

        try {
            $this->client->track( $event, [
                'step_name'    => sanitize_key( $data['step_name'] ?? '' ),
                'step_index'   => absint( $data['step_index'] ?? 0 ),
                'goal'         => sanitize_text_field( $data['goal'] ?? '' ),
                'time_on_step' => absint( $data['time_on_step'] ?? 0 ),
                '__timestamp'  => $this->current_timestamp(),
            ] );
        } catch ( \Exception $e ) {
            // Failure-safe.
        }

        // Stamp the wizard start time on first step view so setup_payload can
        // compute time_to_complete_seconds.
        if ( 1 === absint( $data['step_index'] ?? 0 ) && 'viewed' === $event_type ) {
            if ( ! get_option( 'wpfunnels_onboarding_start_time' ) ) {
                update_option( 'wpfunnels_onboarding_start_time', time(), false );
            }
        }
    }

    /**
     * Send the unified onboarding_progress PostHog event.
     *
     * Single-event model that captures the full onboarding outcome in one event.
     * Fires for all three terminal outcomes: completed, skipped, and exited.
     * Consent is enforced by the SDK's opt-in gate on client->track().
     *
     * Fires once per wizard session — guarded by a wp_options flag to prevent
     * duplicate events from redirects or re-renders.
     *
     * @param array $data {
     *     @type string $outcome          Terminal outcome: 'completed', 'skipped', or 'exited'
     *     @type string $last_step_name   Slug of the last step reached (e.g. 'choose_goal').
     *                                    Aliases: 'step_name' (from the abandoned path).
     *     @type int    $last_step_index  1-based index of the last step.
     *                                    Aliases: 'step_index' (from the abandoned path).
     *     @type int    $total_steps      Total steps in the wizard for this goal path
     *     @type string $goal             Selected goal slug, or '' if not yet chosen
     *     @type int    $funnel_id        ID of funnel created (0 if none created yet)
     * }
     */
    public function handle_onboarding_progress( array $data ): void {
        if ( ! $this->client ) {
            return;
        }

        $outcome = sanitize_key( $data['outcome'] ?? '' );
        if ( ! in_array( $outcome, [ 'completed', 'skipped', 'exited' ], true ) ) {
            return;
        }

        // Prevent duplicate fires within the same wizard session.
        if ( get_option( 'wpfunnels_onboarding_progress_tracked' ) ) {
            return;
        }

        // Support both field name conventions: abandoned path uses step_name/step_index,
        // completion path uses last_step_name/last_step_index.
        $last_step_name  = sanitize_key( $data['last_step_name'] ?? $data['step_name'] ?? '' );
        $last_step_index = absint( $data['last_step_index'] ?? $data['step_index'] ?? 0 );

        $start_time = (int) get_option( 'wpfunnels_onboarding_start_time', 0 );

        try {
            $this->client->track( 'onboarding_progress', [
                'outcome'              => $outcome,
                'last_step_name'       => $last_step_name,
                'last_step_index'      => $last_step_index,
                'total_steps'          => absint( $data['total_steps'] ?? 0 ),
                'goal'                 => sanitize_text_field( $data['goal'] ?? '' ),
                'time_to_exit_seconds' => $start_time ? ( time() - $start_time ) : 0,
                'funnel_id'            => absint( $data['funnel_id'] ?? 0 ),
                'plugin_version'       => WPFNL_VERSION,
                '__timestamp'          => $this->current_timestamp(),
            ] );

            // Mark as fired so re-renders / redirects cannot double-fire.
            update_option( 'wpfunnels_onboarding_progress_tracked', '1', false );
        } catch ( \Exception $e ) {
            // Failure-safe.
        }
    }

    /**
     * Queue an NPS prompt after the setup wizard completes.
     *
     * Overrides the default NPS copy with setup-specific messaging so the
     * question is contextually relevant to the just-finished onboarding.
     * Runs at priority 20 on wpfunnels_setup_wizard_complete (after telemetry
     * tracking at priority 10).
     *
     * @param int    $funnel_id Funnel ID.
     * @param string $action    Completion action.
     * @param string $goal      Selected goal.
     */
    public function maybe_trigger_onboarding_nps( int $funnel_id = 0, string $action = '', string $goal = '' ): void {
        if ( get_option( 'wpfunnels_wizard_nps_triggered' ) ) {
            return;
        }
        $funnel_tyep = get_post_meta( $funnel_id, '_wpfnl_funnel_type', true ) ?: 'woo';
        $nps_question = 'How easy was it to set up your first funnel with WPFunnels?';
        $feedback_msg = "We're sorry setup was difficult. What got in your way?";
        if ( 'store_checkout' === $funnel_tyep ) {
            $nps_question = 'How likely are you to recommend WPFunnels to your friends or colleagues based on your checkout setup experience?';
        }
            
        $review_prompt = $this->get_review_prompt_instance();
        if ( ! $review_prompt ) {
            return;
        }
        update_option( 'wpfunnels_wizard_nps_triggered', '1' );
        $review_prompt->trigger_prompt( 'onboarding_complete', [
            'modal_title'  => 'How was your setup experience?',
            'nps_question' => $nps_question,
            'feedback_msg' => $feedback_msg,
        ] );
    }

    /**
     * Queue an NPS prompt after the user creates their first funnel (wizard or non-wizard).
     *
     * Fires once — guarded by a wp_options flag. For wizard users the wizard-complete
     * NPS (maybe_trigger_onboarding_nps) will overwrite this trigger context on the
     * same page-load cycle, so wizard users see the more contextual wizard copy.
     * Non-wizard users see the first-funnel copy.
     *
     * @param int|string $funnel_id   Newly created funnel ID.
     * @param string     $funnel_type Funnel type identifier.
     */
    public function maybe_trigger_first_funnel_nps( $funnel_id, $funnel_type = '' ): void {
        if ( get_option( 'wpfunnels_first_funnel_nps_triggered' ) ) {
            return;
        }
        $review_prompt = $this->get_review_prompt_instance();
        if ( ! $review_prompt ) {
            return;
        }
        $funnel_tyep = get_post_meta( $funnel_id, '_wpfnl_funnel_type', true ) ?: 'woo';
        $nps_question = 'How easy was it to create your first funnel with WPFunnels?';
        $feedback_msg = "We're sorry to hear that. What got in your way?";
        if ( 'store_checkout' === $funnel_tyep ) {
            $nps_question = 'How likely are you to recommend WPFunnels to your friends or colleagues based on your checkout setup experience?';
        }

        update_option( 'wpfunnels_first_funnel_nps_triggered', '1' );
        $review_prompt->trigger_prompt( 'first_funnel_created', [
            'modal_title'  => 'You created your first funnel!',
            'nps_question' => $nps_question,
            'feedback_msg' => $feedback_msg,
        ] );
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Return the ReviewPrompt instance safely, guarding against stale PHP opcache
     * that may not yet have the get_review_prompt() method available.
     *
     * @return \LinnoSDK\Telemetry\ReviewPrompt|null
     */
    private function get_review_prompt_instance(): ?\LinnoSDK\Telemetry\ReviewPrompt {
        if ( ! $this->client ) {
            return null;
        }
        try {
            return $this->client->get_review_prompt();
        } catch ( \Throwable $e) {
            return null;
        }
    }

    // -------------------------------------------------------------------------
    // Deactivation feedback
    // -------------------------------------------------------------------------

    /**
     * Find and remove the SDK's admin_footer deactivation modal for WPFunnels.
     *
     * Runs at priority 0 so it fires before the SDK's default priority-10 callback.
     * We cannot use get_deactivation() on Client because another plugin may have
     * loaded its own Client.php first (PHP only keeps the first class definition).
     * Instead we identify WPFunnels' Deactivation instance by the plugin_action_links
     * hook it uniquely registers for WPFNL_FILE, then remove its admin_footer callback.
     */
    public function remove_sdk_deactivation_modal() {
        global $wp_filter;

        if ( ! isset( $wp_filter['admin_footer'] ) ) {
            return;
        }

        $links_hook = 'plugin_action_links_' . plugin_basename( WPFNL_FILE );

        foreach ( $wp_filter['admin_footer']->callbacks as $priority => $callbacks ) {
            foreach ( $callbacks as $cb ) {
                $fn = $cb['function'];
                if ( ! is_array( $fn ) || ! ( $fn[0] instanceof \LinnoSDK\Telemetry\Deactivation ) ) {
                    continue;
                }
                if ( has_filter( $links_hook, [ $fn[0], 'filter_plugin_action_links' ] ) ) {
                    remove_action( 'admin_footer', [ $fn[0], 'add_deactivation_feedback_modal' ], $priority );
                    return;
                }
            }
        }
    }

    /**
     * Render WPFunnels' own deactivation modal on the plugins.php page.
     *
     * This replaces the SDK's generic modal (unhooked via remove_sdk_deactivation_modal()) so
     * WPFunnels uses isolated wpfnl-dr-/wpfnl-de- CSS class names and one-click
     * UX without conflicting with mail-mint or wpvr modals on the same page.
     * The SDK's plugin_action_links filter and AJAX handler remain active.
     */
    public function render_deactivation_modal() {
        global $pagenow;
        if ( 'plugins.php' !== $pagenow ) {
            return;
        }

        $nonce   = wp_create_nonce( 'wpfunnels-deactivation-nonce' );
        $reasons = apply_filters( 'wpfunnels_telemetry_deactivation_reasons', [] );

        if ( empty( $reasons ) ) {
            return;
        }
        ?>
        <style type="text/css">
            .wpfnl-dr-modal {
                position: fixed;
                z-index: 99999;
                top: 0; right: 0; bottom: 0; left: 0;
                background: rgba(0,0,0,0.5);
                display: none;
                box-sizing: border-box;
                overflow: scroll;
            }
            .wpfnl-dr-modal * { box-sizing: border-box; }
            .wpfnl-dr-modal.modal-active { display: block; }
            .wpfnl-dr-modal-wrap {
                max-width: 780px;
                width: 100%;
                position: relative;
                margin: 8% auto;
                background: #fff;
                border-radius: 8px;
                box-shadow: 0 8px 32px rgba(0,0,0,0.18);
            }
            .wpfnl-dr-modal-header {
                border-bottom: 1px solid #E8E8E8;
                padding: 24px 24px 16px 24px;
            }
            .wpfnl-dr-modal-header h3 {
                line-height: 1.5;
                margin: 0 0 4px 0;
                color: #1a1a2e;
                font-size: 16px;
                font-weight: 600;
            }
            .wpfnl-dr-modal-subheading { margin: 0; color: #718096; font-size: 13px; }
            .wpfnl-dr-modal-body { padding: 20px 24px 8px 24px; }
            .wpfnl-dr-modal-footer {
                border-top: 1px solid #E8E8E8;
                padding: 16px 24px;
                display: flex;
                align-items: center;
                justify-content: flex-end;
            }
            ul.wpfnl-de-reasons {
                display: flex;
                flex-wrap: wrap;
                margin: 0 -6px 12px -6px;
                padding: 0;
                list-style: none;
            }
            ul.wpfnl-de-reasons li { padding: 0 6px; margin: 0 0 12px 0; width: 25%; }
            .wpfnl-de-reason-btn {
                width: 100%;
                border: 1.5px solid #E8E8E8;
                border-radius: 6px;
                background: #fff;
                cursor: pointer;
                text-align: center;
                padding: 14px 8px 12px 8px;
                transition: border-color 0.15s, background 0.15s, transform 0.1s;
                display: flex;
                flex-direction: column;
                align-items: center;
                gap: 8px;
                height: 100%;
            }
            .wpfnl-de-reason-btn:hover {
                border-color: #7B68EE;
                background: #f5f3ff;
                transform: translateY(-1px);
            }
            .wpfnl-de-reason-btn:active { transform: translateY(0); }
            .wpfnl-de-reason-btn:disabled { cursor: default; opacity: 0.6; }
            .wpfnl-de-reason-text { color: #4A5568; font-size: 12px; line-height: 1.4; }
            .wpfnl-de-reason-icon { display: flex; align-items: center; justify-content: center; }
            ul.wpfnl-de-reasons li.wpfnl-de-reason-selected .wpfnl-de-reason-btn {
                background: #7B68EE;
                border-color: #7B68EE;
            }
            ul.wpfnl-de-reasons li.wpfnl-de-reason-selected .wpfnl-de-reason-icon svg,
            ul.wpfnl-de-reasons li.wpfnl-de-reason-selected .wpfnl-de-reason-icon svg g { fill: #fff; }
            ul.wpfnl-de-reasons li.wpfnl-de-reason-selected .wpfnl-de-reason-text { color: #fff; }
            .wpfnl-dr-btn-cancel,
            .wpfnl-dr-btn-cancel:hover {
                border: 1px solid #EBEBEB;
                border-radius: 4px;
                font-size: 13px;
                line-height: 1.5;
                color: #718096;
                padding: 6px 14px;
                cursor: pointer;
                background-color: transparent;
                text-decoration: none;
            }
        </style>

        <div class="wpfnl-dr-modal" id="wpfunnels-dr-modal">
            <div class="wpfnl-dr-modal-wrap">
                <div class="wpfnl-dr-modal-header">
                    <h3><?php esc_html_e( "Quick question before you go — what's the main reason?", 'wpfnl' ); ?></h3>
                    <p class="wpfnl-dr-modal-subheading"><?php esc_html_e( 'One click is all it takes. Your feedback helps us improve.', 'wpfnl' ); ?></p>
                </div>
                <div class="wpfnl-dr-modal-body">
                    <ul class="wpfnl-de-reasons">
                        <?php foreach ( $reasons as $reason ) : ?>
                            <li data-reason-id="<?php echo esc_attr( $reason['id'] ); ?>">
                                <button type="button" class="wpfnl-de-reason-btn">
                                    <div class="wpfnl-de-reason-icon"><?php echo $reason['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
                                    <div class="wpfnl-de-reason-text"><?php echo esc_html( $reason['text'] ); ?></div>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="wpfnl-dr-modal-footer">
                    <button type="button" class="wpfnl-dr-btn-cancel"><?php esc_html_e( 'Cancel', 'wpfnl' ); ?></button>
                </div>
            </div>
        </div>

        <script type="text/javascript">
            (function($) {
                $(function() {
                    var modal          = $('#wpfunnels-dr-modal');
                    var deactivateLink = '';
                    var submitting     = false;

                    $('#the-list').on('click', 'a.wpfunnels-deactivation-link', function(e) {
                        e.preventDefault();
                        deactivateLink = $(this).attr('href');
                        submitting     = false;
                        modal.find('.wpfnl-de-reason-btn').prop('disabled', false);
                        modal.find('li').removeClass('wpfnl-de-reason-selected');
                        modal.addClass('modal-active');
                    });

                    modal.on('click', 'button.wpfnl-dr-btn-cancel', function(e) {
                        e.preventDefault();
                        modal.removeClass('modal-active');
                    });

                    modal.on('click', '.wpfnl-de-reason-btn', function() {
                        if (submitting || !deactivateLink) return;
                        submitting = true;

                        var reasonId = $(this).closest('li').data('reason-id');
                        $(this).closest('li').addClass('wpfnl-de-reason-selected');
                        modal.find('.wpfnl-de-reason-btn').prop('disabled', true);

                        $.ajax({
                            url:  ajaxurl,
                            type: 'POST',
                            data: {
                                nonce:       '<?php echo esc_js( $nonce ); ?>',
                                action:      'wpfunnels_submit_deactivation_reason',
                                reason_id:   reasonId,
                                reason_info: ''
                            },
                            complete: function() {
                                window.location.href = deactivateLink;
                            }
                        });
                    });
                });
            }(jQuery));
        </script>
        <?php
    }

    /**
     * Replace the generic SDK deactivation reasons with WPFunnels-specific ones.
     *
     * Hooked on wpfunnels_telemetry_deactivation_reasons. Called by render_deactivation_modal()
     * via apply_filters to populate WPFunnels' own modal.
     *
     * @param array $reasons Default reasons from the SDK.
     * @return array
     */
    public function filter_deactivation_reasons( array $reasons ): array {
        return [
            
            [
                'id'   => 'plugin-conflict',
                'text' => __( 'Plugin conflict', 'wpfnl' ),
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z" stroke="#3B86FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            ],
            [
                'id'   => 'payment-not-working',
                'text' => __( 'Payment not working', 'wpfnl' ),
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="#3B86FF" stroke-width="2"/><path d="M12 7v5l3 3" stroke="#3B86FF" stroke-width="2" stroke-linecap="round"/></svg>',
            ],
            [
                'id'   => 'funnel-builder-hard-to-use',
                'text' => __( 'Funnel builder too complex', 'wpfnl' ),
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none"><rect x="3" y="3" width="18" height="18" rx="3" stroke="#3B86FF" stroke-width="2"/><path d="M9 9h6M9 12h4" stroke="#3B86FF" stroke-width="2" stroke-linecap="round"/></svg>',
            ],
            [
                'id'   => 'checkout-not-working',
                'text' => __( 'Checkout not working', 'wpfnl' ),
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="#3B86FF" stroke-width="2"/><path d="M12 7v5l3 3" stroke="#3B86FF" stroke-width="2" stroke-linecap="round"/></svg>',
            ],
            [
                'id'   => 'upsell-downsell-not-working',
                'text' => __( 'Upsell / downsell issues', 'wpfnl' ),
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M3 17l4-4 4 4 4-8 4 4" stroke="#3B86FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            ],
            [
                'id'   => 'missing-feature',
                'text' => __( 'Missing a feature I need', 'wpfnl' ),
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="#3B86FF" stroke-width="2"/><path d="M12 8v4M12 16h.01" stroke="#3B86FF" stroke-width="2" stroke-linecap="round"/></svg>',
            ],
            [
                'id'   => 'template-not-good-enough',
                'text' => __( 'Templates are not good enough', 'wpfnl' ),
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M5 12h14M12 5l7 7-7 7" stroke="#3B86FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            ],
            [
                'id'   => 'lacking-payment-gateway',
                'text' => __( 'Lack of payment gateway options', 'wpfnl' ),
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="#3B86FF" stroke-width="2"/><path d="M12 8v4M12 16h.01" stroke="#3B86FF" stroke-width="2" stroke-linecap="round"/></svg>',
            ],
            [
                'id'   => 'found-better-plugin',
                'text' => __( 'Switching to another plugin', 'wpfnl' ),
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M5 12h14M12 5l7 7-7 7" stroke="#3B86FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            ],
            [
                'id'   => 'temporary',
                'text' => __( 'Temporarily deactivating', 'wpfnl' ),
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="#3B86FF" stroke-width="2"/><path d="M12 6v6l4 2" stroke="#3B86FF" stroke-width="2" stroke-linecap="round"/></svg>',
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // Aha milestone (per-funnel first live sale)
    // -------------------------------------------------------------------------

    /**
     * A funnel order became paid: send the Aha milestone (once per site) and
     * the weekly order signal.
     *
     * Hooked on woocommerce_order_status_changed. Cheap checks first, since the
     * hook fires for every status change of every order: consent, then a paid
     * status, and only then the order's funnel meta. Re-paid transitions
     * (processing → completed) are absorbed by the once / weekly gates.
     *
     * @param int|string    $order_id   Order ID.
     * @param string        $old_status Previous status (unused).
     * @param string        $new_status New status, without the `wc-` prefix.
     * @param \WC_Order|null $order     Order.
     */
    public function handle_funnel_order_paid( $order_id, $old_status, $new_status, $order = null ): void {
        try {
            if ( ! $this->client || 'yes' !== $this->client->get_optin_state() ) {
                return;
            }

            $paid_statuses = function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : [ 'processing', 'completed' ];
            if ( ! in_array( (string) $new_status, $paid_statuses, true ) ) {
                return;
            }

            if ( ! $order instanceof \WC_Order ) {
                $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
            }
            if ( ! $order instanceof \WC_Order || 'yes' !== $order->get_meta( '_wpfunnels_order' ) ) {
                return;
            }

            $this->handle_aha_milestone( $order->get_id(), $order->get_meta( '_wpfunnels_funnel_id' ), $order->get_meta( '_wpfunnels_checkout_id' ) );

            $this->send_weekly_feature_used(
                'funnel_order_placed',
                function () use ( $order ) {
                    return [ 'value_bucket' => self::value_bucket( $order->get_total() ) ];
                }
            );
        } catch ( \Throwable $e ) {
            // Telemetry must never break an order status change.
        }
    }

    /**
     * Fire the Aha milestone event once per site, on the first paid funnel order.
     *
     * @param int|string $order_id    Order ID.
     * @param int|string $funnel_id   Funnel ID.
     * @param int|string $checkout_id Checkout step ID.
     */
    public function handle_aha_milestone( $order_id, $funnel_id, $checkout_id ): void {
        $funnel_id = absint( $funnel_id );
        if ( ! $funnel_id ) {
            return;
        }
        try {
            if ( ! $this->claim_once_per_site( 'aha_reached' ) ) {
                return;
            }
            $this->client->track_kui( 'first_live_sale', $this->aha_payload( $order_id, $funnel_id ) );
            $this->mark_aha_completed( $funnel_id, $order_id );
        } catch ( \Throwable $e ) {
            // Failure-safe: telemetry errors must never block order processing.
        }
    }

    /**
     * @param int $funnel_id Funnel post ID.
     * @return bool
     */
    public function has_aha_completed( int $funnel_id ): bool {
        return (bool) get_post_meta( $funnel_id, '_wpfnl_first_live_sale_completed', true );
    }

    /**
     * @param int        $funnel_id Funnel post ID.
     * @param int|string $order_id  Order that triggered the milestone.
     */
    public function mark_aha_completed( int $funnel_id, $order_id ): void {
        update_post_meta( $funnel_id, '_wpfnl_first_live_sale_completed', '1' );
        update_post_meta( $funnel_id, '_wpfnl_first_live_sale_at', $this->current_timestamp() );
        update_post_meta( $funnel_id, '_wpfnl_first_live_sale_order', absint( $order_id ) );
    }

    /**
     * @param int|string $order_id  Order ID.
     * @param int        $funnel_id Funnel ID.
     * @return array<string,mixed>
     */
    public function aha_payload( $order_id, int $funnel_id ): array {
        return [
            'funnel_id'   => $funnel_id,
            '__timestamp' => $this->current_timestamp(),
        ];
    }

    /** @return string ISO-8601 UTC timestamp. */
    private function current_timestamp(): string {
        return gmdate( 'c' );
    }
}
