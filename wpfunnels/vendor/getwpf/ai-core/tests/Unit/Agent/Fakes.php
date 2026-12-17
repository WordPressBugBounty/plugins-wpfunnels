<?php
/**
 * Fakes for the agent loop tests: store, host, provider, ability.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Agent;

use GetWPF\AICore\Agent\ConversationStore;
use GetWPF\AICore\Agent\Host;
use GetWPF\AICore\Providers\ProviderInterface;

/**
 * In-memory conversation store.
 */
final class MemoryStore implements ConversationStore {

	/**
	 * Conversations by id.
	 *
	 * @var array
	 */
	public $conversations = array();

	/**
	 * Messages by conversation id.
	 *
	 * @var array
	 */
	public $messages = array();

	/**
	 * Last id.
	 *
	 * @var int
	 */
	private $next = 0;

	/** {@inheritDoc} */
	public function createConversation( int $user_id, string $provider, string $context_type, int $context_id, string $title ): int {
		$id                         = ++$this->next;
		$this->conversations[ $id ] = array(
			'id'           => $id,
			'user_id'      => $user_id,
			'provider'     => $provider,
			'context_type' => $context_type,
			'context_id'   => $context_id,
			'title'        => $title,
			'status'       => 'idle',
			'pending'      => null,
		);
		$this->messages[ $id ]      = array();
		return $id;
	}

	/** {@inheritDoc} */
	public function getConversation( int $conversation_id ) {
		return isset( $this->conversations[ $conversation_id ] ) ? $this->conversations[ $conversation_id ] : null;
	}

	/** {@inheritDoc} */
	public function listConversations( int $user_id, string $context_type, int $context_id, int $limit, int $offset ): array {
		return array_values(
			array_filter(
				$this->conversations,
				static function ( $row ) use ( $user_id ) {
					return $user_id === $row['user_id'];
				}
			)
		);
	}

	/** {@inheritDoc} */
	public function updateConversation( int $conversation_id, array $fields ) {
		$this->conversations[ $conversation_id ] = array_merge( $this->conversations[ $conversation_id ], $fields );
	}

	/** {@inheritDoc} */
	public function deleteConversation( int $conversation_id ) {
		unset( $this->conversations[ $conversation_id ], $this->messages[ $conversation_id ] );
	}

	/** {@inheritDoc} */
	public function appendMessage( int $conversation_id, string $role, array $content, array $meta = array() ): int {
		$this->messages[ $conversation_id ][] = array(
			'id'              => count( $this->messages[ $conversation_id ] ) + 1,
			'conversation_id' => $conversation_id,
			'role'            => $role,
			'content'         => wp_json_encode( $content ),
			'meta'            => wp_json_encode( $meta ),
		);
		return count( $this->messages[ $conversation_id ] );
	}

	/** {@inheritDoc} */
	public function getMessages( int $conversation_id ): array {
		return isset( $this->messages[ $conversation_id ] ) ? $this->messages[ $conversation_id ] : array();
	}

	/** {@inheritDoc} */
	public function assistantStepsThisTurn( array $messages ): int {
		$count = 0;
		foreach ( array_reverse( $messages ) as $message ) {
			if ( 'user' === $message['role'] ) {
				break;
			}
			if ( 'assistant' === $message['role'] ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Decoded content of the messages.
	 *
	 * @param int $conversation_id Id.
	 * @return array
	 */
	public function decoded( int $conversation_id ): array {
		return array_map(
			static function ( $row ) {
				return array( 'role' => $row['role'] ) + json_decode( $row['content'], true );
			},
			$this->getMessages( $conversation_id )
		);
	}
}

/**
 * Scripted provider.
 */
final class ScriptedProvider implements ProviderInterface {

	/**
	 * Responses to return, in order.
	 *
	 * @var array
	 */
	public $responses = array();

	/**
	 * Calls received: {system, messages, tools, force, stream}.
	 *
	 * @var array
	 */
	public $calls = array();

	/** {@inheritDoc} */
	public function chat( string $system, array $messages, array $tools, bool $force_tool_use = false ) {
		$this->calls[] = compact( 'system', 'messages', 'tools' ) + array(
			'force'  => $force_tool_use,
			'stream' => false,
		);
		return array_shift( $this->responses );
	}

	/** {@inheritDoc} */
	public function chatStream( string $system, array $messages, array $tools, callable $on_delta, bool $force_tool_use = false ) {
		$this->calls[] = compact( 'system', 'messages', 'tools' ) + array(
			'force'  => $force_tool_use,
			'stream' => true,
		);
		$response      = array_shift( $this->responses );
		if ( is_array( $response ) && '' !== (string) $response['text'] ) {
			$on_delta( $response['text'] );
		}
		return $response;
	}

	/** {@inheritDoc} */
	public function validateKey() {
		return true;
	}

	/** {@inheritDoc} */
	public function slug(): string {
		return 'fake';
	}

	/**
	 * A model reply.
	 *
	 * @param string $text  Text.
	 * @param array  $calls Tool calls: [ name => args ].
	 * @return array
	 */
	public static function reply( string $text, array $calls = array() ): array {
		$tool_calls = array();
		$i          = 0;
		foreach ( $calls as $name => $args ) {
			$tool_calls[] = array(
				'id'        => 'c' . ( ++$i ),
				'name'      => $name,
				'arguments' => $args,
			);
		}
		return array(
			'text'       => $text,
			'tool_calls' => $tool_calls,
			'raw'        => null,
			'usage'      => array(
				'input_tokens'  => 1,
				'output_tokens' => 1,
			),
		);
	}
}

/**
 * Configurable host.
 */
final class FakeHost extends Host {

	/**
	 * Store.
	 *
	 * @var MemoryStore
	 */
	public $store;

	/**
	 * Provider (or WP_Error).
	 *
	 * @var mixed
	 */
	public $provider;

	/**
	 * Options: always, persist, rate_state, force, bind.
	 *
	 * @var array
	 */
	public $options = array();

	/**
	 * Legacy hook calls.
	 *
	 * @var array
	 */
	public $events = array();

	/**
	 * Constructor.
	 *
	 * @param array $options Options.
	 */
	public function __construct( array $options = array() ) {
		$this->store    = new MemoryStore();
		$this->provider = new ScriptedProvider();
		$this->options  = $options;
	}

	/** {@inheritDoc} */
	public function source(): string {
		return isset( $this->options['source'] ) ? (string) $this->options['source'] : 'fake';
	}

	/** {@inheritDoc} */
	public function canAccess( $request ) {
		unset( $request );
		return empty( $this->options['deny'] ) ? true : new \WP_Error( 'denied', 'denied' );
	}

	/** {@inheritDoc} */
	public function label(): string {
		return 'Label ' . $this->source();
	}

	/** {@inheritDoc} */
	public function conversationUrl( int $conversation_id ): string {
		return 'https://example.test/' . $this->source() . '/' . $conversation_id;
	}

	/** {@inheritDoc} */
	public function toolPrefixes(): array {
		return array( $this->source() . '/' );
	}

	/** {@inheritDoc} */
	public function provider() {
		return $this->provider;
	}

	/** {@inheritDoc} */
	public function systemPrompt( array $conversation ): string {
		return 'system:' . $conversation['context_type'];
	}

	/** {@inheritDoc} */
	public function store(): ConversationStore {
		return $this->store;
	}

	/** {@inheritDoc} */
	public function alwaysConfirm(): array {
		return isset( $this->options['always'] ) ? $this->options['always'] : array();
	}

	/** {@inheritDoc} */
	public function persistErrors(): bool {
		return isset( $this->options['persist'] ) ? $this->options['persist'] : true;
	}

	/** {@inheritDoc} */
	public function rateLimitAsState(): bool {
		return ! empty( $this->options['rate_state'] );
	}

	/** {@inheritDoc} */
	public function forceToolUseOnFirstStep(): bool {
		return ! empty( $this->options['force'] );
	}

	/** {@inheritDoc} */
	public function beforeCall( array $call, array $conversation ): array {
		if ( 'thing' === $conversation['context_type'] && empty( $call['arguments']['thing_id'] ) ) {
			$call['arguments']['thing_id'] = (int) $conversation['context_id'];
		}
		return $call;
	}

	/** {@inheritDoc} */
	public function afterCall( array $call, array $result ): array {
		if ( 'fake/create-thing' !== $call['name'] ) {
			return array();
		}
		$decoded = json_decode( $result['content'], true );
		return array(
			'context_type' => 'thing',
			'context_id'   => (int) $decoded['thing_id'],
			'title'        => 'must not be saved',
		);
	}

	/** {@inheritDoc} */
	public function preview( string $name, array $result ) {
		return 'fake/create-thing' === $name ? array( 'kind' => 'thing' ) : null;
	}

	/** {@inheritDoc} */
	public function onToolExecuted( string $name, array $arguments, $result ) {
		$this->events[] = array( 'executed', $name, $arguments );
	}

	/** {@inheritDoc} */
	public function onToolFailed( string $name, string $code ) {
		$this->events[] = array( 'failed', $name, $code );
	}
}

/**
 * Fake WP_Ability.
 */
final class FakeAbility {

	/**
	 * Name.
	 *
	 * @var string
	 */
	private $name;

	/**
	 * Tier.
	 *
	 * @var string
	 */
	private $tier;

	/**
	 * Execute callback.
	 *
	 * @var callable
	 */
	private $run;

	/**
	 * Permission result.
	 *
	 * @var mixed
	 */
	public $permission = true;

	/**
	 * Annotations.
	 *
	 * @var array
	 */
	public $annotations = array();

	/**
	 * Inputs received.
	 *
	 * @var array
	 */
	public $inputs = array();

	/**
	 * Constructor.
	 *
	 * @param string        $name Name.
	 * @param string        $tier Tier.
	 * @param callable|null $run  Execute callback.
	 */
	public function __construct( string $name, string $tier, $run = null ) {
		$this->name = $name;
		$this->tier = $tier;
		$this->run  = $run;
	}

	/** Name. */
	public function get_name() {
		return $this->name;
	}

	/** Label. */
	public function get_label() {
		return ucfirst( $this->name );
	}

	/** Description. */
	public function get_description() {
		return 'Does ' . $this->name;
	}

	/** Input schema. */
	public function get_input_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'ids' => array( 'type' => 'array' ),
				'opt' => array(
					'type'       => 'object',
					'properties' => array(),
				),
			),
		);
	}

	/**
	 * Meta item.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public function get_meta_item( $key, $default = null ) {
		if ( 'getwpf_tier' === $key ) {
			return $this->tier;
		}
		if ( 'annotations' === $key ) {
			return $this->annotations;
		}
		return $default;
	}

	/**
	 * Permission.
	 *
	 * @param mixed $input Input.
	 * @return mixed
	 */
	public function check_permissions( $input = null ) {
		return $this->permission;
	}

	/**
	 * Execute.
	 *
	 * @param array $input Input.
	 * @return mixed
	 */
	public function execute( $input = array() ) {
		$this->inputs[] = $input;
		return $this->run ? call_user_func( $this->run, $input ) : array( 'ok' => true );
	}
}

/**
 * Fake $wpdb capturing activity log inserts.
 */
final class AgentFakeWpdb extends \GetWPF_Test_WPDB {

	/**
	 * Inserted rows.
	 *
	 * @var array
	 */
	public $inserts = array();

	/**
	 * Insert.
	 *
	 * @param string $table Table.
	 * @param array  $data  Data.
	 * @return int
	 */
	public function insert( $table, $data ) {
		$this->inserts[] = $data;
		return 1;
	}
}
