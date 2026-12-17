<?php
/**
 * WPFunnels' copilot, as the shared ai-core agent loop sees it.
 *
 * The loop, tool gateway and getwpf/v1/ai/conversations routes live in
 * getwpf/ai-core; this adapter supplies WPFunnels' tools, prompt,
 * conversation store, confirmation wording, previews and progress.
 *
 * @package WPFunnels\AI
 * @since 3.13.11
 */

namespace WPFunnels\AI;

defined( 'ABSPATH' ) || exit;

use GetWPF\AICore\Agent\ConversationStore as Store;
use GetWPF\AICore\Agent\Host;
use GetWPF\AICore\Agent\StaticStore;
use WPFunnels\AI\Settings\AISettings;
use WPFunnels\MCP\AbilitiesRegistrar;

/**
 * Copilot host for WPFunnels.
 */
class CopilotHost extends Host {

	/**
	 * Tools whose success binds the conversation to a funnel.
	 */
	private const FUNNEL_TOOLS = [
		'wpfunnels/create-funnel',
		'wpfunnels/create-step',
		'wpfunnels/reorder-steps',
		'wpfunnels/import-funnel-template',
	];

	/**
	 * Shared instance.
	 *
	 * @var CopilotHost|null
	 */
	private static $instance = null;

	/**
	 * Store adapter.
	 *
	 * @var Store|null
	 */
	private $store = null;

	/**
	 * Shared instance.
	 *
	 * @return CopilotHost
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register with ai-core (getwpf_ai/hosts).
	 *
	 * @param mixed $hosts Hosts.
	 * @return array
	 */
	public static function register( $hosts ) {
		$hosts   = is_array( $hosts ) ? $hosts : [];
		$hosts[] = self::instance();
		return $hosts;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function source(): string {
		return AISettings::PLUGIN;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'WPFunnels', 'wpfnl' );
	}

	/**
	 * AI Assistant screen with the thread open, for links from Mail Mint's
	 * history.
	 *
	 * @param int $conversation_id Id.
	 * @return string
	 */
	public function conversationUrl( int $conversation_id ): string {
		return admin_url( 'admin.php?page=wpfunnels#/ai-assistant?conversation_id=' . $conversation_id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string[]
	 */
	public function toolPrefixes(): array {
		return [ 'wpfunnels/' ];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return \GetWPF\AICore\Providers\ProviderInterface|\WP_Error
	 */
	public function provider() {
		return AIInit::activeProvider();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $conversation Conversation row.
	 * @return string
	 */
	public function systemPrompt( array $conversation ): string {
		return SystemPrompt::base();
	}

	/**
	 * Install context, runtime capabilities, the page the user is on.
	 *
	 * @param array $conversation Conversation row.
	 * @return string
	 */
	public function contextPrompt( array $conversation ): string {
		return SystemPrompt::context( (string) $conversation['context_type'], (int) $conversation['context_id'] );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return Store
	 */
	public function store(): Store {
		if ( null === $this->store ) {
			$this->store = new StaticStore( ConversationStore::class );
		}
		return $this->store;
	}

	/**
	 * Logged in with wpf_manage_funnels or manage_options.
	 *
	 * @param mixed $request REST request.
	 * @return true|\WP_Error
	 */
	public function canAccess( $request ) {
		unset( $request );
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'wpfunnels_rest_cannot_access', __( 'You must be logged in to access the AI assistant.', 'wpfnl' ), [ 'status' => rest_authorization_required_code() ] );
		}
		if ( ! current_user_can( 'wpf_manage_funnels' ) && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'wpfunnels_rest_cannot_access', __( 'Sorry, you do not have permission to access the AI assistant.', 'wpfnl' ), [ 'status' => rest_authorization_required_code() ] );
		}
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string[]
	 */
	public function alwaysConfirm(): array {
		return ToolGateway::alwaysConfirmTools();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name      Tool.
	 * @param array  $arguments Arguments.
	 * @return string
	 */
	public function describeCall( string $name, array $arguments ): string {
		return ToolGateway::describeCall( $name, $arguments );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name      Tool.
	 * @param array  $arguments Arguments.
	 * @return array
	 */
	public function describeCallDetails( string $name, array $arguments ): array {
		return ToolGateway::describeCallDetails( $name, $arguments );
	}

	/**
	 * Bind the conversation to the funnel a tool created or changed.
	 *
	 * @param array $call   Call.
	 * @param array $result Result.
	 * @return array
	 */
	public function afterCall( array $call, array $result ): array {
		if ( ! in_array( $call['name'], self::FUNNEL_TOOLS, true ) ) {
			return [];
		}
		$decoded = json_decode( (string) $result['content'], true );
		if ( empty( $decoded['funnel_id'] ) ) {
			return [];
		}
		return [
			'context_type' => 'funnel',
			'context_id'   => (int) $decoded['funnel_id'],
		];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name   Tool.
	 * @param array  $result Result.
	 * @return array|null
	 */
	public function preview( string $name, array $result ) {
		return ToolGateway::previewFor( $name, $result );
	}

	/**
	 * Progress bar label of the last notable tool that ran.
	 *
	 * @param array $state Loop state.
	 * @return array
	 */
	public function decorateState( array $state ): array {
		if ( ! isset( $state['executed'] ) ) {
			return $state;
		}
		$progress = null;
		foreach ( (array) $state['executed'] as $event ) {
			$tool_progress = ToolGateway::progressFor( isset( $event['tool'] ) ? (string) $event['tool'] : '' );
			if ( $tool_progress ) {
				$progress = $tool_progress;
			}
		}
		$state['progress'] = $progress;
		return $state;
	}

	/**
	 * The first model call of a turn must call a tool; otherwise the model can
	 * answer with pure narration ("I'll do X now...") and nothing gets built.
	 *
	 * @return bool
	 */
	public function forceToolUseOnFirstStep(): bool {
		return true;
	}

	/**
	 * Failed turns are not stored in the thread.
	 *
	 * @return bool
	 */
	public function persistErrors(): bool {
		return false;
	}

	/**
	 * A provider throttle is a few-second wait, not a dead-end error.
	 *
	 * @return bool
	 */
	public function rateLimitAsState(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function emptyReplyText(): string {
		return __( "I couldn't generate a response for this prompt. Please try asking again or rephrasing your prompt.", 'wpfnl' );
	}

	/**
	 * Tool list from the registrar when the Abilities API is missing.
	 *
	 * @return array
	 */
	public function fallbackTools() {
		$tools = [];
		foreach ( AbilitiesRegistrar::getPublicDefinitions() as $name => $def ) {
			$tools[] = [
				'name'         => $name,
				'label'        => isset( $def['label'] ) ? $def['label'] : $name,
				'description'  => isset( $def['description'] ) ? $def['description'] : '',
				'input_schema' => isset( $def['input_schema'] ) ? $def['input_schema'] : [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'destructive'  => ! empty( $def['destructive'] ),
				'annotations'  => isset( $def['annotations'] ) ? $def['annotations'] : [],
			];
		}
		return $tools;
	}

	/**
	 * Run a registrar definition when the Abilities API is missing.
	 *
	 * @param string $name      Tool.
	 * @param array  $arguments Arguments.
	 * @return mixed|null
	 */
	public function fallbackExecute( string $name, array $arguments ) {
		$public = AbilitiesRegistrar::getPublicDefinitions();
		if ( ! isset( $public[ $name ] ) ) {
			return null;
		}
		$all = AbilitiesRegistrar::getDefinitions();
		if ( ! isset( $all[ $name ]['execute_callback'] ) ) {
			return new \WP_Error( 'tool_callback_missing', sprintf( 'Execution callback missing for tool "%s".', $name ) );
		}
		return call_user_func( $all[ $name ]['execute_callback'], $arguments );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name      Tool.
	 * @param array  $arguments Arguments.
	 * @param mixed  $result    Result.
	 * @return void
	 */
	public function onToolExecuted( string $name, array $arguments, $result ) {
		do_action( 'wpfnl_ai_tool_executed', $name, $arguments, $result );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name Tool.
	 * @param string $code Error code.
	 * @return void
	 */
	public function onToolFailed( string $name, string $code ) {
		do_action( 'wpfnl_ai_tool_failed', $name, $code );
	}

	/**
	 * Message optional; title from the request or the first 40 characters.
	 *
	 * @param array $params Request params.
	 * @return array
	 */
	public function prepareCreate( array $params ) {
		$message = trim( (string) ( isset( $params['message'] ) ? $params['message'] : '' ) );
		$title   = trim( sanitize_text_field( (string) ( isset( $params['title'] ) ? $params['title'] : '' ) ) );
		if ( '' === $title ) {
			$title = '' !== $message ? mb_substr( $message, 0, 40 ) : __( 'New Conversation', 'wpfnl' );
		}
		$context_type = sanitize_text_field( (string) ( isset( $params['context_type'] ) ? $params['context_type'] : '' ) );
		return [
			'message'      => $message,
			'context_type' => '' !== $context_type ? $context_type : 'dashboard',
			'context_id'   => (int) ( isset( $params['context_id'] ) ? $params['context_id'] : 0 ),
			'title'        => $title,
			'provider'     => AISettings::getActiveProvider(),
		];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $conversation Conversation row.
	 * @param array $messages     Message rows.
	 * @param array $pending      Pending calls.
	 * @return array
	 */
	public function formatConversation( array $conversation, array $messages, array $pending ): array {
		return [
			'conversation' => $conversation,
			'messages'     => array_map(
				static function ( $msg ) {
					return [
						'id'         => (int) $msg['id'],
						'role'       => $msg['role'],
						'content'    => ! empty( $msg['content'] ) ? json_decode( $msg['content'], true ) : null,
						'meta'       => ! empty( $msg['meta'] ) ? json_decode( $msg['meta'], true ) : null,
						'created_at' => $msg['created_at'],
					];
				},
				$messages
			),
			'pending'      => $pending,
		];
	}
}
