<?php
/**
 * Nudges that bring users who have not built a funnel yet back to it.
 *
 * @package WPFunnels\Activation
 * @since   3.14.0
 */

namespace WPFunnels\Activation;

use WPFunnels\Tracking\Telemetry;
use WPFunnels\Wpfnl_functions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Three nudges, all of which stop the moment a funnel exists:
 *
 * - A setup-tips email on day 1, 3 and 7 after the setup wizard, sent from the
 *   site itself and only to the admin who ticked the consent box there.
 * - A dismissible admin notice on the WordPress dashboard and Plugins screen.
 * - The dashboard's empty state and checklist (rendered by the React admin),
 *   which report views and clicks through the REST route registered here.
 *
 * It also keeps Activation_State's cache honest by clearing it whenever
 * something the milestones depend on changes.
 *
 * @since 3.14.0
 */
class Activation_Nudges {

	/**
	 * Option holding the email enrolment: user_id, enrolled_at, status.
	 *
	 * @var string
	 */
	const EMAIL_OPTION = 'wpfnl_activation_emails';

	/**
	 * Action Scheduler hook that sends one email of the sequence.
	 *
	 * @var string
	 */
	const EMAIL_HOOK = 'wpfunnels_activation_nudge_email';

	/**
	 * Action Scheduler group.
	 *
	 * @var string
	 */
	const AS_GROUP = 'wpfunnels';

	/**
	 * Days after enrolment each email goes out.
	 *
	 * @var int[]
	 */
	const EMAIL_DAYS = array( 1, 3, 7 );

	/**
	 * admin-post action for the unsubscribe link.
	 *
	 * @var string
	 */
	const UNSUBSCRIBE_ACTION = 'wpfnl_activation_unsubscribe';

	/**
	 * User meta set when a user dismisses the admin notice.
	 *
	 * @var string
	 */
	const NOTICE_DISMISSED_META = 'wpfnl_activation_notice_dismissed';

	/**
	 * AJAX action that dismisses the admin notice.
	 *
	 * @var string
	 */
	const NOTICE_DISMISS_ACTION = 'wpfnl_dismiss_activation_notice';

	/**
	 * Query argument that marks a link as coming from a nudge.
	 *
	 * @var string
	 */
	const NUDGE_ARG = 'wpfnl_nudge';

	/**
	 * Every nudge the plugin shows. Anything else sent to the tracking route or
	 * in the query argument is ignored.
	 *
	 * @var string[]
	 */
	const NUDGES = array( 'dashboard_hero', 'dashboard_checklist', 'admin_notice', 'email_d1', 'email_d3', 'email_d7' );

	/**
	 * Post meta whose change can move a milestone.
	 *
	 * @var string[]
	 */
	const WATCHED_META = array( '_wpfnl_checkout_products', '_steps_order', '_wpfnl_funnel_type', 'is_global_funnel', '_funnel_id', '_step_type' );

	/**
	 * Whether a flush has already been queued for this request.
	 *
	 * @var bool
	 */
	private static $flush_queued = false;

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		$self = new self();

		// Cache invalidation.
		add_action( 'save_post_' . WPFNL_FUNNELS_POST_TYPE, array( $self, 'queue_flush' ) );
		add_action( 'save_post_' . WPFNL_STEPS_POST_TYPE, array( $self, 'queue_flush' ) );
		add_action( 'deleted_post', array( $self, 'maybe_flush_for_post' ) );
		add_action( 'trashed_post', array( $self, 'maybe_flush_for_post' ) );
		add_action( 'added_post_meta', array( $self, 'maybe_flush_for_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( $self, 'maybe_flush_for_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $self, 'maybe_flush_for_meta' ), 10, 3 );
		add_action( 'woocommerce_order_status_changed', array( $self, 'maybe_flush_for_order' ), 20 );

		// Emails.
		add_action( 'wpfunnels/telemetry_consent_saved', array( $self, 'handle_consent_saved' ), 10, 2 );
		add_action( self::EMAIL_HOOK, array( $self, 'send_email' ) );
		add_action( 'admin_post_' . self::UNSUBSCRIBE_ACTION, array( $self, 'handle_unsubscribe' ) );
		add_action( 'admin_post_nopriv_' . self::UNSUBSCRIBE_ACTION, array( $self, 'handle_unsubscribe' ) );

		// Admin notice.
		add_action( 'admin_notices', array( $self, 'render_admin_notice' ) );
		add_action( 'wp_ajax_' . self::NOTICE_DISMISS_ACTION, array( $self, 'dismiss_admin_notice' ) );

		// Click tracking.
		add_action( 'admin_init', array( $self, 'track_link_click' ) );
		add_action( 'rest_api_init', array( $self, 'register_routes' ) );
	}

	// -------------------------------------------------------------------------
	// Cache invalidation
	// -------------------------------------------------------------------------

	/**
	 * Clear the state cache once, at the end of the request, however many
	 * changes the request makes. Importing a funnel writes dozens of rows;
	 * recomputing after each would be wasted work.
	 *
	 * @return void
	 */
	public function queue_flush() {
		if ( self::$flush_queued ) {
			return;
		}

		self::$flush_queued = true;
		Activation_State::flush();
		add_action( 'shutdown', array( $this, 'after_changes' ) );
	}

	/**
	 * Flush when a funnel or step is deleted or trashed.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return void
	 */
	public function maybe_flush_for_post( $post_id ) {
		$type = get_post_type( $post_id );

		if ( WPFNL_FUNNELS_POST_TYPE === $type || WPFNL_STEPS_POST_TYPE === $type ) {
			$this->queue_flush();
		}
	}

	/**
	 * Flush when a meta key a milestone reads changes.
	 *
	 * @param int|int[] $meta_id   Meta ID(s).
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 *
	 * @return void
	 */
	public function maybe_flush_for_meta( $meta_id, $object_id, $meta_key ) {
		if ( in_array( $meta_key, self::WATCHED_META, true ) ) {
			$this->queue_flush();
		}
	}

	/**
	 * Flush when an order changes status, until the first funnel order has
	 * been seen. After that the milestones are done and nothing needs doing.
	 *
	 * @return void
	 */
	public function maybe_flush_for_order() {
		if ( ! get_option( Activation_State::COMPLETED_OPTION ) ) {
			$this->queue_flush();
		}
	}

	/**
	 * After a request that changed funnels: stop the emails once a funnel
	 * exists. Runs at shutdown so the funnel's type meta, which is written
	 * after the post itself, is in place.
	 *
	 * @return void
	 */
	public function after_changes() {
		// Again, in case the state was read, and cached, between two changes.
		Activation_State::flush();

		$enrolment = get_option( self::EMAIL_OPTION );

		if ( is_array( $enrolment ) && 'active' === ( $enrolment['status'] ?? '' ) && Activation_State::has_funnel() ) {
			$this->stop_emails( 'funnel_created' );
		}
	}

	// -------------------------------------------------------------------------
	// Email sequence
	// -------------------------------------------------------------------------

	/**
	 * Enrol or withdraw when the setup wizard saves the consent choice.
	 *
	 * @param bool $consented Whether the box was ticked.
	 * @param int  $user_id   The admin who ran the wizard.
	 *
	 * @return void
	 */
	public function handle_consent_saved( $consented, $user_id ) {
		if ( ! $consented ) {
			$this->stop_emails( 'consent_withdrawn' );
			return;
		}

		$user_id = absint( $user_id );
		if ( ! $user_id || ! user_can( $user_id, 'wpf_manage_funnels' ) || Activation_State::has_funnel() ) {
			return;
		}

		// Each site gets the sequence once: running the wizard again must not
		// restart it, and an unsubscribe must stick.
		if ( false !== get_option( self::EMAIL_OPTION, false ) ) {
			return;
		}

		$now = time();
		update_option(
			self::EMAIL_OPTION,
			array(
				'user_id'     => $user_id,
				'enrolled_at' => $now,
				'status'      => 'active',
			),
			false
		);

		foreach ( self::EMAIL_DAYS as $day ) {
			$this->schedule( $now + $day * DAY_IN_SECONDS, $day );
		}
	}

	/**
	 * Send one email of the sequence, if it still should go.
	 *
	 * Everything is checked again here rather than trusted from enrolment: a
	 * week is long enough for the user to build a funnel, withdraw consent,
	 * unsubscribe or lose their admin role.
	 *
	 * @param int $day Day of the sequence: 1, 3 or 7.
	 *
	 * @return void
	 */
	public function send_email( $day ) {
		$day = absint( $day );
		if ( ! in_array( $day, self::EMAIL_DAYS, true ) ) {
			return;
		}

		$enrolment = get_option( self::EMAIL_OPTION );
		if ( ! is_array( $enrolment ) || 'active' !== ( $enrolment['status'] ?? '' ) ) {
			return;
		}

		$telemetry = Telemetry::instance();
		if ( ! $telemetry || ! $telemetry->has_consent() ) {
			$this->stop_emails( 'consent_withdrawn' );
			return;
		}

		if ( Activation_State::has_funnel() ) {
			$this->stop_emails( 'funnel_created' );
			return;
		}

		$user = get_userdata( absint( $enrolment['user_id'] ?? 0 ) );
		if ( ! $user || ! is_email( $user->user_email ) || ! user_can( $user, 'wpf_manage_funnels' ) ) {
			$this->stop_emails( 'recipient_gone' );
			return;
		}

		// A retried or doubled action must not send the same email twice.
		if ( ! Telemetry::claim_once( 'wpfnl_activation_email_sent_d' . $day ) ) {
			return;
		}

		$email   = $this->build_email( $day, $user );
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'List-Unsubscribe: <' . esc_url_raw( $this->unsubscribe_url( $user->ID ) ) . '>',
			'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
		);

		$sent = wp_mail( $user->user_email, $email['subject'], $email['body'], $headers );

		if ( $sent ) {
			$telemetry->track_nudge( 'email_d' . $day, 'sent' );
		}

		if ( 7 === $day ) {
			$enrolment['status'] = 'finished';
			update_option( self::EMAIL_OPTION, $enrolment, false );
		}
	}

	/**
	 * Subject and HTML body of one email.
	 *
	 * @param int      $day  Day of the sequence.
	 * @param \WP_User $user Recipient.
	 *
	 * @return array { subject, body }
	 */
	public function build_email( $day, $user ) {
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$name  = $user->first_name ? $user->first_name : $user->display_name;
		$nudge = 'email_d' . $day;

		$copy = array(
			1 => array(
				'subject' => __( 'Your first funnel is 2 minutes away', 'wpfnl' ),
				'lines'   => array(
					/* translators: %s: site name */
					sprintf( __( 'You set up WPFunnels on %s yesterday, but you haven\'t built a funnel yet.', 'wpfnl' ), $site ),
					__( 'The quickest way is to start from a template: pick one, add your product, and publish. Most people finish in about 2 minutes.', 'wpfnl' ),
				),
				'cta'     => __( 'Create your first funnel', 'wpfnl' ),
			),
			3 => array(
				/* translators: %s: site name */
				'subject' => sprintf( __( 'A ready-made sales funnel for %s', 'wpfnl' ), $site ),
				'lines'   => array(
					__( 'Every WPFunnels template comes with its pages already designed: landing page, checkout and thank-you page.', 'wpfnl' ),
					__( 'Choose one, swap in your product, and you can take orders through it today.', 'wpfnl' ),
				),
				'cta'     => __( 'Browse funnel templates', 'wpfnl' ),
			),
			7 => array(
				'subject' => __( 'Last tip: launch your first funnel', 'wpfnl' ),
				'lines'   => array(
					__( 'This is the last setup tip we\'ll send.', 'wpfnl' ),
					__( 'A funnel lets you add order bumps and one-click upsells to each sale, so every customer can spend a little more. Start from a template; it takes about 2 minutes.', 'wpfnl' ),
				),
				'cta'     => __( 'Create your first funnel', 'wpfnl' ),
			),
		);

		$copy    = $copy[ $day ];
		$cta_url = add_query_arg( self::NUDGE_ARG, $nudge, admin_url( 'admin.php?page=' . WPFNL_MAIN_PAGE_SLUG ) ) . '#/funnel-templates';

		$paragraphs = '';
		foreach ( $copy['lines'] as $line ) {
			$paragraphs .= '<p style="margin:0 0 16px;font-size:15px;line-height:1.6;color:#363b4e;">' . esc_html( $line ) . '</p>';
		}

		/* translators: %s: recipient's first name */
		$greeting = sprintf( __( 'Hi %s,', 'wpfnl' ), $name );
		/* translators: %s: site name */
		$why = sprintf( __( 'You\'re getting this because you chose to receive setup tips when you set up WPFunnels on %s.', 'wpfnl' ), $site );

		$body = '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#f4f5f9;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f5f9;padding:32px 16px;"><tr><td align="center">'
			. '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#ffffff;border-radius:8px;padding:32px;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;">'
			. '<tr><td>'
			. '<p style="margin:0 0 16px;font-size:15px;line-height:1.6;color:#363b4e;">' . esc_html( $greeting ) . '</p>'
			. $paragraphs
			. '<p style="margin:24px 0;"><a href="' . esc_url( $cta_url ) . '" style="display:inline-block;background:#6e42d3;color:#ffffff;text-decoration:none;font-size:15px;font-weight:600;padding:12px 24px;border-radius:6px;">' . esc_html( $copy['cta'] ) . '</a></p>'
			. '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#363b4e;">'
			. esc_html__( 'Need a hand?', 'wpfnl' ) . ' <a href="' . esc_url( 'https://getwpfunnels.com/docs/getting-started-with-wpfunnels/' ) . '" style="color:#6e42d3;">' . esc_html__( 'Read the getting started guide', 'wpfnl' ) . '</a>'
			. '</p>'
			. '</td></tr></table>'
			. '<p style="max-width:560px;margin:16px auto 0;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;font-size:12px;line-height:1.5;color:#7a8b9a;">'
			. esc_html( $why ) . ' <a href="' . esc_url( $this->unsubscribe_url( $user->ID ) ) . '" style="color:#7a8b9a;">' . esc_html__( 'Unsubscribe', 'wpfnl' ) . '</a>'
			. '</p>'
			. '</td></tr></table></body></html>';

		return array(
			'subject' => $copy['subject'],
			'body'    => $body,
		);
	}

	/**
	 * Stop the sequence and cancel what is still scheduled.
	 *
	 * @param string $reason Why: funnel_created, consent_withdrawn, unsubscribed, recipient_gone.
	 *
	 * @return void
	 */
	public function stop_emails( $reason ) {
		$enrolment = get_option( self::EMAIL_OPTION );

		if ( is_array( $enrolment ) && 'active' === ( $enrolment['status'] ?? '' ) ) {
			$enrolment['status']     = 'unsubscribed' === $reason ? 'unsubscribed' : 'stopped';
			$enrolment['stopped_by'] = sanitize_key( $reason );
			update_option( self::EMAIL_OPTION, $enrolment, false );
		}

		// Hook only, no group: Action Scheduler then cancels every pending
		// email in one query, whatever its day argument.
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::EMAIL_HOOK );
		}
		foreach ( self::EMAIL_DAYS as $day ) {
			wp_clear_scheduled_hook( self::EMAIL_HOOK, array( $day ) );
		}
	}

	/**
	 * Schedule one email.
	 *
	 * @param int $timestamp When to send.
	 * @param int $day       Day of the sequence.
	 *
	 * @return void
	 */
	private function schedule( $timestamp, $day ) {
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( $timestamp, self::EMAIL_HOOK, array( $day ), self::AS_GROUP );
			return;
		}

		wp_schedule_single_event( $timestamp, self::EMAIL_HOOK, array( $day ) );
	}

	/**
	 * Signed unsubscribe link for a user.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return string
	 */
	public function unsubscribe_url( $user_id ) {
		return add_query_arg(
			array(
				'action' => self::UNSUBSCRIBE_ACTION,
				'u'      => absint( $user_id ),
				't'      => self::unsubscribe_token( $user_id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * HMAC that proves an unsubscribe link was issued by this site for this
	 * user. Keyed with the site's auth salt, so it cannot be forged without it.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return string
	 */
	public static function unsubscribe_token( $user_id ) {
		return hash_hmac( 'sha256', 'wpfnl-activation-unsubscribe|' . absint( $user_id ), wp_salt( 'auth' ) );
	}

	/**
	 * The unsubscribe link.
	 *
	 * A GET only shows a confirmation button: mail security scanners open
	 * every link in an email, and must not unsubscribe anyone by doing so. The
	 * POST from that button — or from a mail client's one-click unsubscribe
	 * (RFC 8058) — does the unsubscribing. Neither needs a login, so the
	 * signed token stands in for a nonce.
	 *
	 * @return void
	 */
	public function handle_unsubscribe() {
		// phpcs:disable WordPress.Security.NonceVerification -- authorised by the HMAC token instead; see above.
		$user_id = isset( $_REQUEST['u'] ) ? absint( $_REQUEST['u'] ) : 0;
		$token   = isset( $_REQUEST['t'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['t'] ) ) : '';
		// phpcs:enable

		$enrolment = get_option( self::EMAIL_OPTION );
		$valid     = $user_id
			&& is_array( $enrolment )
			&& absint( $enrolment['user_id'] ?? 0 ) === $user_id
			&& hash_equals( self::unsubscribe_token( $user_id ), $token );

		if ( ! $valid ) {
			wp_die( esc_html__( 'This unsubscribe link is not valid.', 'wpfnl' ), esc_html__( 'Unsubscribe', 'wpfnl' ), array( 'response' => 403 ) );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( 'POST' === $method ) {
			$this->stop_emails( 'unsubscribed' );

			if ( isset( $_POST['List-Unsubscribe'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- one-click unsubscribe, token checked above.
				status_header( 200 );
				exit;
			}

			wp_die(
				esc_html__( 'You\'re unsubscribed. WPFunnels won\'t send you any more setup tips.', 'wpfnl' ),
				esc_html__( 'Unsubscribed', 'wpfnl' ),
				array( 'response' => 200 )
			);
		}

		$form = '<p>' . esc_html__( 'Stop getting WPFunnels setup tips by email?', 'wpfnl' ) . '</p>'
			. '<form method="post" action="' . esc_url( $this->unsubscribe_url( $user_id ) ) . '">'
			. '<button type="submit" class="button button-primary">' . esc_html__( 'Unsubscribe', 'wpfnl' ) . '</button>'
			. '</form>';

		wp_die( $form, esc_html__( 'Unsubscribe', 'wpfnl' ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
	}

	// -------------------------------------------------------------------------
	// Admin notice
	// -------------------------------------------------------------------------

	/**
	 * Whether the admin notice should show on the current screen.
	 *
	 * @return bool
	 */
	public function should_show_notice() {
		if ( ! current_user_can( 'wpf_manage_funnels' ) ) {
			return false;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return false;
		}

		if ( get_user_meta( get_current_user_id(), self::NOTICE_DISMISSED_META, true ) ) {
			return false;
		}

		return ! Activation_State::has_funnel();
	}

	/**
	 * Print the notice.
	 *
	 * @return void
	 */
	public function render_admin_notice() {
		if ( ! $this->should_show_notice() ) {
			return;
		}

		$url = add_query_arg( self::NUDGE_ARG, 'admin_notice', admin_url( 'admin.php?page=' . WPFNL_MAIN_PAGE_SLUG ) ) . '#/funnel-templates';

		$telemetry = Telemetry::instance();
		if ( $telemetry ) {
			$telemetry->track_nudge( 'admin_notice', 'viewed' );
		}
		?>
		<div class="notice notice-info is-dismissible wpfnl-activation-notice">
			<p>
				<strong><?php esc_html_e( 'You\'re 2 minutes away from your first sales funnel.', 'wpfnl' ); ?></strong>
				<?php esc_html_e( 'Pick a WPFunnels template, add your product, and publish.', 'wpfnl' ); ?>
			</p>
			<p>
				<a href="<?php echo esc_url( $url ); ?>" class="button button-primary"><?php esc_html_e( 'Create your first funnel', 'wpfnl' ); ?></a>
			</p>
		</div>
		<?php
		$script = sprintf(
			'document.addEventListener("click",function(e){if(!e.target.closest(".wpfnl-activation-notice .notice-dismiss")){return;}var d=new FormData();d.append("action",%s);d.append("nonce",%s);fetch(%s,{method:"POST",credentials:"same-origin",body:d});});',
			wp_json_encode( self::NOTICE_DISMISS_ACTION ),
			wp_json_encode( wp_create_nonce( self::NOTICE_DISMISS_ACTION ) ),
			wp_json_encode( admin_url( 'admin-ajax.php' ) )
		);
		wp_print_inline_script_tag( $script );
	}

	/**
	 * AJAX: remember that the current user dismissed the notice.
	 *
	 * @return void
	 */
	public function dismiss_admin_notice() {
		check_ajax_referer( self::NOTICE_DISMISS_ACTION, 'nonce' );

		if ( ! current_user_can( 'wpf_manage_funnels' ) ) {
			wp_send_json_error( null, 403 );
		}

		update_user_meta( get_current_user_id(), self::NOTICE_DISMISSED_META, time() );
		wp_send_json_success();
	}

	// -------------------------------------------------------------------------
	// Click tracking
	// -------------------------------------------------------------------------

	/**
	 * Record a click on a nudge link (emails, admin notice), which arrives as
	 * `?wpfnl_nudge=` on the WPFunnels admin page.
	 *
	 * @return void
	 */
	public function track_link_click() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only attribution marker, checked against an allow-list.
		$nudge = isset( $_GET[ self::NUDGE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::NUDGE_ARG ] ) ) : '';

		if ( ! $nudge || ! in_array( $nudge, self::NUDGES, true ) || ! current_user_can( 'wpf_manage_funnels' ) ) {
			return;
		}

		$telemetry = Telemetry::instance();
		if ( $telemetry ) {
			$telemetry->track_nudge( $nudge, 'clicked' );
		}
	}

	/**
	 * Register the REST route the dashboard reports nudge views and clicks to.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			'wpfunnels/v1',
			'/activation/nudge',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_track_nudge' ),
				'permission_callback' => static function () {
					return Wpfnl_functions::wpfnl_rest_check_manager_permissions( 'settings' );
				},
				'args'                => array(
					'nudge' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => self::NUDGES,
					),
					'event' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'viewed', 'clicked' ),
					),
				),
			)
		);
	}

	/**
	 * REST: record a nudge view or click.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response
	 */
	public function rest_track_nudge( \WP_REST_Request $request ) {
		$telemetry = Telemetry::instance();
		if ( $telemetry ) {
			$telemetry->track_nudge( (string) $request['nudge'], (string) $request['event'] );
		}

		return rest_ensure_response( array( 'success' => true ) );
	}
}
