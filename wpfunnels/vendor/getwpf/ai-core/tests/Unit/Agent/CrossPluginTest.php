<?php
/**
 * Tests for the cross-plugin playbook and the per-plugin tool scope.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Agent;

use GetWPF\AICore\Agent\CorePrompt;
use GetWPF\AICore\Agent\Hosts;
use GetWPF\AICore\Agent\ToolGateway;
use GetWPF\AICore\Policy\Policy;
use GetWPF\AICore\Settings\Settings;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;
use GetWPF\AICore\Toolsets\Registry;

require_once __DIR__ . '/Fakes.php';

/**
 * Cross-plugin tests.
 */
class CrossPluginTest extends SettingsTestCase {

	/**
	 * Hosts alpha + beta, toolsets alpha.t (alpha/x) and beta.t (beta/y).
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['getwpf_test_user_id'] = 7;
		$GLOBALS['getwpf_test_caps']    = array( 'manage_options' );
		Settings::save( array( 'policy' => array( 'preset' => 'standard' ) ) );
		$GLOBALS['getwpf_test_abilities'] = array(
			new FakeAbility( 'alpha/x', Policy::TIER_READ ),
			new FakeAbility( 'beta/y', Policy::TIER_READ ),
			new FakeAbility( 'getwpf/list-orders', Policy::TIER_READ ),
		);
		Registry::reset();
		add_action(
			'getwpf_ai/register_toolsets',
			static function ( $registry ) {
				$registry->add(
					'alpha.t',
					array(
						'owner'     => 'alpha',
						'abilities' => array( 'alpha/x' ),
					)
				);
				$registry->add(
					'beta.t',
					array(
						'owner'     => 'beta',
						'abilities' => array( 'beta/y' ),
					)
				);
			}
		);
		$this->useHosts( array( 'alpha', 'beta' ) );
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Hosts::reset();
		Registry::reset();
		unset( $GLOBALS['getwpf_test_user_id'], $GLOBALS['getwpf_test_abilities'] );
		parent::tearDown();
	}

	/**
	 * Register hosts by source.
	 *
	 * @param string[] $sources Sources.
	 * @return void
	 */
	private function useHosts( array $sources ): void {
		unset( $GLOBALS['getwpf_test_hooks']['getwpf_ai/hosts'] );
		add_filter(
			'getwpf_ai/hosts',
			static function ( $hosts ) use ( $sources ) {
				foreach ( $sources as $source ) {
					$hosts[] = new FakeHost( array( 'source' => $source ) );
				}
				return $hosts;
			}
		);
		Hosts::reset();
	}

	public function test_playbook_names_both_plugins_when_two_are_active(): void {
		$prompt = CorePrompt::build( Hosts::get( 'alpha' ), array( 'context_type' => 'dashboard', 'context_id' => 0 ), array() );
		$this->assertStringContainsString( 'Cross-plugin work (this site runs Label alpha and Label beta', $prompt );
	}

	public function test_no_playbook_with_one_plugin(): void {
		$this->useHosts( array( 'alpha' ) );
		$this->assertStringNotContainsString( 'Cross-plugin work', CorePrompt::build( Hosts::get( 'alpha' ), array( 'context_type' => 'dashboard', 'context_id' => 0 ), array() ) );
	}

	public function test_no_playbook_and_no_other_tools_when_scope_is_own(): void {
		Settings::updatePluginConfig( 'alpha', array( 'tool_scope' => 'own' ) );
		$alpha = Hosts::get( 'alpha' );
		$this->assertStringNotContainsString( 'Cross-plugin work', CorePrompt::build( $alpha, array( 'context_type' => 'dashboard', 'context_id' => 0 ), array() ) );
		$this->assertTrue( ToolGateway::owns( $alpha, 'alpha/x' ) );
		$this->assertTrue( ToolGateway::owns( $alpha, 'getwpf/list-orders' ) );
		$this->assertFalse( ToolGateway::owns( $alpha, 'beta/y' ) );
		$this->assertTrue( ToolGateway::owns( Hosts::get( 'beta' ), 'alpha/x' ), 'beta keeps scope all' );
	}

	public function test_scope_all_serves_every_toolset(): void {
		$alpha = Hosts::get( 'alpha' );
		$this->assertTrue( ToolGateway::owns( $alpha, 'beta/y' ) );
		$this->assertFalse( ToolGateway::owns( $alpha, 'gamma/unregistered' ) );
	}

	public function test_own_scope_hides_other_tools_from_definitions(): void {
		Settings::updatePluginConfig( 'alpha', array( 'tool_scope' => 'own' ) );
		$names = array_column( ToolGateway::definitions( Hosts::get( 'alpha' ), array( 'context_type' => 'dashboard', 'toolsets' => array( 'alpha.t', 'beta.t' ) ) ), 'name' );
		$this->assertNotContains( 'beta/y', $names );
	}

	public function test_own_scope_refuses_execution_of_other_tools(): void {
		Settings::updatePluginConfig( 'alpha', array( 'tool_scope' => 'own' ) );
		$result = ToolGateway::execute( Hosts::get( 'alpha' ), 'beta/y', array() );
		$this->assertTrue( $result['is_error'] );
	}
}
