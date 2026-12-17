<?php
/**
 * Toolset loading in the agent loop.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Agent;

use GetWPF\AICore\Agent\AgentLoop;
use GetWPF\AICore\Policy\Policy;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;
use GetWPF\AICore\Toolsets\Registry;

require_once __DIR__ . '/Fakes.php';
require_once dirname( __DIR__ ) . '/Audit/undo-ability-stub.php';

/**
 * Only active toolsets are sent; loading adds tools; playbooks follow.
 */
class ToolsetLoadingTest extends SettingsTestCase {

	/**
	 * Host.
	 *
	 * @var FakeHost
	 */
	private $host;

	/**
	 * Abilities.
	 *
	 * @var FakeAbility[]
	 */
	private $abilities = array();

	/**
	 * Toolsets: fake.base (preloaded in dashboard), fake.extra (not), other.x (another owner).
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['getwpf_test_user_id'] = 7;
		$GLOBALS['getwpf_test_caps']    = array( 'manage_options' );
		Settings::save( array( 'policy' => array( 'preset' => 'standard' ) ) );
		foreach ( array( 'fake/z-base', 'fake/a-base', 'fake/extra', 'other/x', 'fake/loose' ) as $name ) {
			$this->abilities[ $name ] = new FakeAbility( $name, Policy::TIER_READ );
		}
		$GLOBALS['getwpf_test_abilities'] = array_values( $this->abilities );
		Registry::reset();
		add_action(
			'getwpf_ai/register_toolsets',
			static function ( $registry ) {
				$registry->add(
					'fake.base',
					array(
						'owner'     => 'fake',
						'abilities' => array( 'fake/z-base', 'fake/a-base' ),
						'contexts'  => array( 'dashboard' ),
						'playbook'  => 'BASE PLAYBOOK',
					)
				);
				$registry->add(
					'fake.extra',
					array(
						'owner'     => 'fake',
						'abilities' => array( 'fake/extra' ),
						'playbook'  => static function () {
							return 'EXTRA PLAYBOOK';
						},
					)
				);
				$registry->add(
					'other.x',
					array(
						'owner'     => 'other',
						'abilities' => array( 'other/x' ),
					)
				);
			}
		);
		$this->host = new FakeHost();
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Registry::reset();
		unset( $GLOBALS['getwpf_test_abilities'], $GLOBALS['getwpf_test_user_id'] );
		parent::tearDown();
	}

	/**
	 * Conversation with one user message.
	 *
	 * @return int
	 */
	private function conversation(): int {
		$id = $this->host->store->createConversation( 7, 'fake', 'dashboard', 0, 'T' );
		$this->host->store->appendMessage( $id, 'user', array( 'text' => 'hi' ) );
		return $id;
	}

	public function test_sends_preloaded_and_unlisted_host_tools_sorted_with_playbook(): void {
		$id                              = $this->conversation();
		$this->host->provider->responses = array( ScriptedProvider::reply( 'ok' ) );

		AgentLoop::step( $this->host, $id );

		$call = $this->host->provider->calls[0];
		$this->assertSame( array( 'fake/a-base', 'fake/loose', 'fake/z-base' ), array_column( $call['tools'], 'name' ) );
		$this->assertStringContainsString( 'BASE PLAYBOOK', $call['system'] );
		$this->assertStringNotContainsString( 'EXTRA PLAYBOOK', $call['system'] );
	}

	public function test_calling_a_tool_of_another_toolset_runs_it_and_loads_the_toolset(): void {
		$id                              = $this->conversation();
		$this->host->provider->responses = array(
			ScriptedProvider::reply( '', array( 'fake/extra' => array() ) ),
			ScriptedProvider::reply( 'done' ),
		);

		$state = AgentLoop::step( $this->host, $id );
		AgentLoop::step( $this->host, $id );

		$this->assertFalse( $state['executed'][0]['is_error'] );
		$second = $this->host->provider->calls[1];
		$this->assertContains( 'fake/extra', array_column( $second['tools'], 'name' ), 'its toolset is now loaded' );
		$this->assertStringContainsString( 'EXTRA PLAYBOOK', $second['system'] );
	}

	public function test_another_owners_toolset_can_be_used_too(): void {
		$id                              = $this->conversation();
		$this->host->provider->responses = array( ScriptedProvider::reply( '', array( 'other/x' => array() ) ) );

		$state = AgentLoop::step( $this->host, $id );

		$this->assertFalse( $state['executed'][0]['is_error'] );
		$this->assertCount( 1, $this->abilities['other/x']->inputs );
	}
}
