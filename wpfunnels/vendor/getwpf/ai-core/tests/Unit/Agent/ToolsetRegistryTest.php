<?php
/**
 * Tests for the toolset registry.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Agent;

use GetWPF\AICore\Policy\Policy;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;
use GetWPF\AICore\Toolsets\Registry;

require_once __DIR__ . '/Fakes.php';

/**
 * Registry tests.
 */
class ToolsetRegistryTest extends SettingsTestCase {

	/**
	 * Three abilities of plugin "fake", one of "other".
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Registry::reset();
		$GLOBALS['getwpf_test_abilities'] = array(
			new FakeAbility( 'fake/a', Policy::TIER_READ ),
			new FakeAbility( 'fake/b', Policy::TIER_WRITE ),
			new FakeAbility( 'fake/c', Policy::TIER_READ ),
			new FakeAbility( 'other/x', Policy::TIER_READ ),
		);
		add_action(
			'getwpf_ai/register_toolsets',
			static function ( $registry ) {
				$registry->add(
					'fake.one',
					array(
						'label'     => 'One',
						'owner'     => 'fake',
						'summary'   => 'First.',
						'abilities' => array( 'fake/b', 'fake/a', 'fake/missing' ),
						'contexts'  => array( 'thing' ),
					)
				);
				$registry->add(
					'fake.two',
					array(
						'owner'     => 'fake',
						'abilities' => array( 'fake/a' ),
						'always'    => true,
					)
				);
				$registry->add(
					'fake.off',
					array(
						'owner'     => 'fake',
						'abilities' => array( 'fake/c' ),
						'requires'  => '__return_false',
					)
				);
			}
		);
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Registry::reset();
		unset( $GLOBALS['getwpf_test_abilities'] );
		parent::tearDown();
	}

	public function test_lists_existing_abilities_first_toolset_wins_and_unlisted_go_to_other(): void {
		$all = Registry::instance()->all();

		$this->assertSame( array( 'fake.one' ), array_keys( $all ), 'empty and unmet toolsets dropped' );
		$this->assertSame( array( 'fake/a', 'fake/b' ), $all['fake.one']['abilities'] );
		$this->assertNull( Registry::instance()->toolsetOf( 'fake/c' ), 'requires=false hides its tools' );
		$this->assertTrue( Registry::instance()->isHidden( 'fake/c' ) );
		$this->assertFalse( Registry::instance()->isHidden( 'fake/a' ) );
		$this->assertSame( 'fake.one', Registry::instance()->toolsetOf( 'fake/a' ) );
		$this->assertNull( Registry::instance()->toolsetOf( 'other/x' ), 'owners without toolsets are untouched' );
	}

	public function test_preload_by_context(): void {
		$this->assertSame( array( 'fake.one' ), Registry::instance()->preloadFor( 'fake', 'thing' ) );
		$this->assertSame( array(), Registry::instance()->preloadFor( 'fake', 'dashboard' ) );
		$this->assertSame( array(), Registry::instance()->preloadFor( 'other', 'thing' ) );
	}

	public function test_unlisted_ability_goes_to_other_and_playbook_can_be_callable(): void {
		$GLOBALS['getwpf_test_abilities'][] = new FakeAbility( 'fake/d', Policy::TIER_READ );
		$GLOBALS['getwpf_test_abilities'][] = new FakeAbility( 'fake/e', Policy::TIER_READ );
		Registry::instance()->add(
			'fake.three',
			array(
				'owner'     => 'fake',
				'abilities' => array( 'fake/e' ),
				'playbook'  => static function () {
					return 'built late';
				},
			)
		);

		$this->assertSame( array( 'fake/d' ), Registry::instance()->get( 'fake.other' )['abilities'] );
		$this->assertSame( 'built late', Registry::instance()->playbook( 'fake.three' ) );
		$this->assertSame( '', Registry::instance()->playbook( 'nope' ) );
	}

	public function test_extend_adds_abilities(): void {
		Registry::instance()->extend( 'fake.one', array( 'fake/c' ) );

		$this->assertSame( array( 'fake/a', 'fake/b', 'fake/c' ), Registry::instance()->get( 'fake.one' )['abilities'] );
	}
}
