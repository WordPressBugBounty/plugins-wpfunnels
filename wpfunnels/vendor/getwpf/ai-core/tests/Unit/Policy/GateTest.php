<?php
/**
 * Tests for the policy gate.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Policy;

use GetWPF\AICore\Policy\Gate;
use GetWPF\AICore\Policy\Policy;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

/**
 * Gate tests.
 */
class GateTest extends SettingsTestCase {

	/**
	 * Admin caps granted by default.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['getwpf_test_user_caps'] = array();
		$GLOBALS['getwpf_test_caps']      = array( 'manage_options' );
		$this->filterQueue( true );
		// Approval queue storage (M5): mcp ask calls are stored, not run.
		$GLOBALS['wpdb'] = new class() {
			public $prefix   = 'wp_';
			public $inserted = array();
			public function prepare( $query, ...$args ) {
				return $query;
			}
			public function get_row( $query, $output = null ) {
				return null;
			}
			public function insert( $table, $data ) {
				$this->inserted[] = $data;
				return 1;
			}
		};
		update_option( \GetWPF\AICore\Mcp\Approvals::DB_VERSION_OPTION, \GetWPF\AICore\Mcp\Approvals::DB_VERSION );
	}

	/**
	 * Drop the fake database.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	/**
	 * Set approval queue availability.
	 *
	 * @param bool $value Value.
	 * @return void
	 */
	private function filterQueue( bool $value ): void {
		add_filter(
			'getwpf_ai/approval_queue_available',
			static function () use ( $value ) {
				return $value;
			}
		);
	}

	/**
	 * Store a preset.
	 *
	 * @param string $preset Preset.
	 * @return void
	 */
	private function preset( string $preset ): void {
		Settings::save( array( 'policy' => array( 'preset' => $preset ) ) );
	}

	/**
	 * Default client is mcp.
	 */
	public function test_default_client_is_mcp(): void {
		$this->assertSame( 'mcp', Gate::client() );
	}

	/**
	 * Nesting restores the previous client.
	 */
	public function test_with_client_nests_and_restores(): void {
		$seen   = array();
		$result = Gate::withClient(
			'copilot',
			static function () use ( &$seen ) {
				$seen[] = Gate::client();
				Gate::withClient(
					'mcp',
					static function () use ( &$seen ) {
						$seen[] = Gate::client();
					}
				);
				$seen[] = Gate::client();
				return 'ret';
			}
		);
		$this->assertSame( array( 'copilot', 'mcp', 'copilot' ), $seen );
		$this->assertSame( 'ret', $result );
		$this->assertSame( 'mcp', Gate::client() );
	}

	/**
	 * Unknown client name is treated as mcp.
	 */
	public function test_unknown_client_maps_to_mcp(): void {
		Gate::withClient(
			'bogus',
			function () {
				$this->assertSame( 'mcp', Gate::client() );
			}
		);
	}

	/**
	 * Exceptions restore the client and propagate.
	 */
	public function test_with_client_restores_after_exception(): void {
		try {
			Gate::withClient(
				'copilot',
				static function () {
					throw new \RuntimeException( 'boom' );
				}
			);
			$this->fail( 'Exception swallowed.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'boom', $e->getMessage() );
		}
		$this->assertSame( 'mcp', Gate::client() );

		// Nested: inner throws, outer client restored.
		Gate::withClient(
			'copilot',
			function () {
				try {
					Gate::withClient(
						'mcp',
						static function () {
							throw new \LogicException( 'x' );
						}
					);
				} catch ( \LogicException $e ) {
					$this->assertSame( 'copilot', Gate::client() );
				}
			}
		);
		$this->assertSame( 'mcp', Gate::client() );
	}

	/**
	 * Original false passes through even when the tool is on.
	 */
	public function test_original_false_passes_through(): void {
		$cb = Gate::permission(
			'a/b',
			static function () {
				return false;
			},
			'read'
		);
		$this->assertFalse( $cb( array() ) );
		$this->assertFalse( Gate::permission( 'a/b', false, 'read' )( null ) );
	}

	/**
	 * Original WP_Error passes through unchanged, not replaced by policy_off.
	 */
	public function test_original_wp_error_passes_through(): void {
		$this->preset( 'read_only' );
		$err = new \WP_Error( 'nope', 'denied' );
		$cb  = Gate::permission(
			'a/b',
			static function () use ( $err ) {
				return $err;
			},
			'write'
		);
		$this->assertSame( $err, $cb( array() ) );
	}

	/**
	 * Original receives the input.
	 */
	public function test_original_receives_input(): void {
		$got = null;
		$cb  = Gate::permission(
			'a/b',
			static function ( $input ) use ( &$got ) {
				$got = $input;
				return true;
			},
			'read'
		);
		$this->assertTrue( $cb( array( 'k' => 1 ) ) );
		$this->assertSame( array( 'k' => 1 ), $got );
	}

	/**
	 * Non-callable originals are used as the value; null means allowed.
	 */
	public function test_non_callable_original(): void {
		$this->assertTrue( Gate::permission( 'a/b', null, 'read' )() );
		$this->assertTrue( Gate::permission( 'a/b', true, 'read' )() );
		$this->assertFalse( Gate::permission( 'a/b', false, 'read' )() );

		$this->preset( 'read_only' );
		$res = Gate::permission( 'a/b', true, 'write' )();
		$this->assertInstanceOf( \WP_Error::class, $res );
		$this->assertSame( 'policy_off', $res->get_error_code() );
	}

	/**
	 * Off mode returns a 403 policy_off error naming the tool.
	 */
	public function test_off_returns_policy_off_403(): void {
		$this->preset( 'read_only' );
		$res = Gate::permission( 'mail-mint/manage-tag', null, 'write' )( array() );
		$this->assertInstanceOf( \WP_Error::class, $res );
		$this->assertSame( 'policy_off', $res->get_error_code() );
		$this->assertSame( array( 'status' => 403 ), $res->get_error_data() );
		$this->assertStringContainsString( 'mail-mint/manage-tag', $res->get_error_message() );
		$this->assertStringContainsString( 'external AI agents', $res->get_error_message() );

		$copilot = Gate::withClient(
			'copilot',
			static function () {
				return Gate::permission( 'mail-mint/manage-tag', null, 'write' )( array() );
			}
		);
		$this->assertSame( 'policy_off', $copilot->get_error_code() );
		$this->assertStringNotContainsString( 'external AI agents', $copilot->get_error_message() );
	}

	/**
	 * Allow callback receives mode, tier, client, name and can permit.
	 */
	public function test_allow_callback_args_and_permit(): void {
		$this->preset( 'read_only' );
		$args  = null;
		$allow = static function () use ( &$args ) {
			$args = func_get_args();
			return true;
		};
		$this->assertTrue( Gate::permission( 'x/y', null, 'write', $allow )( array() ) );
		$this->assertSame( array( 'off', 'write', 'mcp', 'x/y' ), $args );

		Gate::withClient(
			'copilot',
			function () use ( $allow, &$args ) {
				$this->assertTrue( Gate::permission( 'x/y', null, 'write', $allow )( array() ) );
				$this->assertSame( array( 'off', 'write', 'copilot', 'x/y' ), $args );
			}
		);
	}

	/**
	 * Allow callback must return strict true; false, truthy and non-callables refuse.
	 */
	public function test_allow_callback_strict(): void {
		$this->preset( 'read_only' );
		foreach ( array( 'not_a_function' ) as $allow ) {
			$res = Gate::permission( 'x/y', null, 'write', $allow )( array() );
			$this->assertInstanceOf( \WP_Error::class, $res, (string) $allow );
		}
		$res = Gate::permission(
			'x/y',
			null,
			'write',
			static function () {
				return 1;
			}
		)( array() );
		$this->assertInstanceOf( \WP_Error::class, $res );
	}

	/**
	 * Allow callback is not consulted when the mode is not off.
	 */
	public function test_allow_not_called_when_on(): void {
		$called = false;
		$allow  = static function () use ( &$called ) {
			$called = true;
			return false;
		};
		$this->assertTrue( Gate::permission( 'x/y', null, 'read', $allow )( array() ) );
		$this->assertFalse( $called );
	}

	/**
	 * Copilot and mcp columns differ.
	 */
	public function test_client_columns_differ(): void {
		$this->preset( 'standard' );
		$perm = function ( string $tier, string $client ) {
			return Gate::withClient(
				$client,
				static function () use ( $tier ) {
					return Gate::permission( 'x/y', null, $tier )( array() );
				}
			);
		};

		// Write: mcp auto, copilot ask; both permitted.
		$this->assertTrue( $perm( 'write', 'mcp' ) );
		$this->assertTrue( $perm( 'write', 'copilot' ) );

		// Destructive: copilot ask permitted; mcp ask without a queue is off.
		$this->assertTrue( $perm( 'destructive', 'copilot' ) );
		// mcp ask with the queue: stored as a pending approval, not run (M5 T5.3).
		$result = $perm( 'destructive', 'mcp' );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'approval_required', $result->get_error_code() );
		$this->assertSame( 'x/y', $GLOBALS['wpdb']->inserted[0]['tool'] );
		$this->assertSame( 'pending', $GLOBALS['wpdb']->inserted[0]['status'] );
	}

	/**
	 * Destructive under mcp is off without an approval queue; copilot still ask.
	 */
	public function test_destructive_mcp_off_without_queue(): void {
		$GLOBALS['getwpf_test_hooks'] = array();
		$this->filterQueue( false );
		$this->preset( 'standard' );

		$mcp = Gate::permission( 'x/y', null, 'destructive' )( array() );
		$this->assertInstanceOf( \WP_Error::class, $mcp );
		$this->assertSame( 'policy_off', $mcp->get_error_code() );

		$egress = Gate::permission( 'x/y', null, 'egress' )( array() );
		$this->assertSame( 'policy_off', $egress->get_error_code() );

		$this->assertTrue(
			Gate::withClient(
				'copilot',
				static function () {
					return Gate::permission( 'x/y', null, 'destructive' )( array() );
				}
			)
		);
		$this->assertTrue( Gate::permission( 'x/y', null, 'write' )( array() ), 'write auto under mcp' );

		// The plugin opt-in can still permit it.
		$this->assertTrue(
			Gate::permission(
				'x/y',
				null,
				'destructive',
				static function ( $mode, $tier, $client ) {
					return 'off' === $mode && 'destructive' === $tier && 'mcp' === $client;
				}
			)( array() )
		);
	}

	/**
	 * Admin tier off without manage_options, ask with it.
	 */
	public function test_admin_with_and_without_manage_options(): void {
		$this->preset( 'full_auto' );
		$run = static function ( string $client ) {
			return Gate::withClient(
				$client,
				static function () {
					return Gate::permission( 'x/admin', null, 'admin' )( array() );
				}
			);
		};
		$this->assertTrue( $run( 'copilot' ) );
		$this->assertSame( 'approval_required', $run( 'mcp' )->get_error_code() );

		$GLOBALS['getwpf_test_caps'] = array();
		$this->assertSame( 'policy_off', $run( 'copilot' )->get_error_code() );
		$this->assertSame( 'policy_off', $run( 'mcp' )->get_error_code() );

		// Standard: admin off for everyone.
		$GLOBALS['getwpf_test_caps'] = array( 'manage_options' );
		$this->preset( 'standard' );
		$this->assertSame( 'policy_off', $run( 'copilot' )->get_error_code() );
	}

	/**
	 * Gate::mode follows the active client and reads the tier from the ability.
	 */
	public function test_mode_uses_current_client(): void {
		$this->preset( 'standard' );
		$ability = new class() {
			/**
			 * Name.
			 *
			 * @return string
			 */
			public function get_name() {
				return 'x/y';
			}

			/**
			 * Meta.
			 *
			 * @param string $key     Key.
			 * @param mixed  $default Default.
			 * @return mixed
			 */
			public function get_meta_item( $key, $default = null ) {
				return 'write';
			}
		};
		$this->assertSame( 'auto', Gate::mode( $ability ) );
		$this->assertSame(
			'ask',
			Gate::withClient(
				'copilot',
				static function () use ( $ability ) {
					return Gate::mode( $ability );
				}
			)
		);
	}
}
