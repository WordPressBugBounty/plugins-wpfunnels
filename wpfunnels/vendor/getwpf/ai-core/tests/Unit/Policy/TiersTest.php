<?php
/**
 * Tests for the AI tool tier lookup.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Policy;

use GetWPF\AICore\Policy\Policy;
use GetWPF\AICore\Policy\Tiers;
use PHPUnit\Framework\TestCase;

/**
 * Tiers tests.
 */
class TiersTest extends TestCase {

	const HOOK = 'getwpf_ai/tool_tiers';

	/**
	 * Clean hook and cache.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		unset( $GLOBALS['getwpf_test_hooks'][ self::HOOK ] );
		Tiers::flush();
	}

	/**
	 * Clean hook and cache.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['getwpf_test_hooks'][ self::HOOK ] );
		Tiers::flush();
		parent::tearDown();
	}

	/**
	 * Register a tier map on the filter.
	 *
	 * @param mixed $map Map the filter adds (or returns).
	 * @return void
	 */
	private function register( $map ): void {
		add_filter(
			self::HOOK,
			static function ( $tiers ) use ( $map ) {
				return is_array( $map ) ? array_merge( $tiers, $map ) : $map;
			}
		);
	}

	/**
	 * Fake WP_Ability.
	 *
	 * @param string $name Name.
	 * @param mixed  $tier Meta tier, or null for none.
	 * @return object
	 */
	private function ability( string $name, $tier = null ) {
		return new class( $name, $tier ) {
			/**
			 * Name.
			 *
			 * @var string
			 */
			private $name;

			/**
			 * Tier.
			 *
			 * @var mixed
			 */
			private $tier;

			/**
			 * Constructor.
			 *
			 * @param string $name Name.
			 * @param mixed  $tier Tier.
			 */
			public function __construct( $name, $tier ) {
				$this->name = $name;
				$this->tier = $tier;
			}

			/**
			 * Name.
			 *
			 * @return string
			 */
			public function get_name() {
				return $this->name;
			}

			/**
			 * Meta item.
			 *
			 * @param string $key     Key.
			 * @param mixed  $default Default.
			 * @return mixed
			 */
			public function get_meta_item( $key, $default = null ) {
				return 'getwpf_tier' === $key && null !== $this->tier ? $this->tier : $default;
			}
		};
	}

	/**
	 * Empty without filters.
	 *
	 * @return void
	 */
	public function testMapEmptyByDefault(): void {
		$this->assertSame( array(), Tiers::map() );
	}

	/**
	 * Invalid tiers and non-string keys are dropped.
	 *
	 * @return void
	 */
	public function testMapFiltersInvalidEntries(): void {
		$this->register(
			array(
				'a/read'  => 'read',
				'a/write' => 'write',
				'a/bad'   => 'superuser',
				'a/null'  => null,
				'a/int'   => 5,
				'a/case'  => 'READ',
				'a/dest'  => 'destructive',
				'a/eg'    => 'egress',
				'a/adm'   => 'admin',
				7         => 'read',
			)
		);
		$this->assertSame(
			array(
				'a/read'  => 'read',
				'a/write' => 'write',
				'a/dest'  => 'destructive',
				'a/eg'    => 'egress',
				'a/adm'   => 'admin',
			),
			Tiers::map()
		);
	}

	/**
	 * A non-array filter result is ignored.
	 *
	 * @return void
	 */
	public function testMapIgnoresNonArrayFilterResult(): void {
		$this->register( 'nope' );
		$this->assertSame( array(), Tiers::map() );
	}

	/**
	 * Several plugins merge; later filters win.
	 *
	 * @return void
	 */
	public function testMapMergesPlugins(): void {
		$this->register(
			array(
				'a/x' => 'read',
				'a/y' => 'write',
			)
		);
		$this->register(
			array(
				'b/z' => 'egress',
				'a/y' => 'destructive',
			)
		);
		$this->assertSame(
			array(
				'a/x' => 'read',
				'a/y' => 'destructive',
				'b/z' => 'egress',
			),
			Tiers::map()
		);
	}

	/**
	 * Cached until flushed.
	 *
	 * @return void
	 */
	public function testMapCachedUntilFlush(): void {
		$this->register( array( 'a/x' => 'read' ) );
		$this->assertSame( array( 'a/x' => 'read' ), Tiers::map() );

		$this->register( array( 'a/late' => 'write' ) );
		$this->assertSame( array( 'a/x' => 'read' ), Tiers::map() );

		Tiers::flush();
		$this->assertSame(
			array(
				'a/x'    => 'read',
				'a/late' => 'write',
			),
			Tiers::map()
		);
	}

	/**
	 * Lookup hit and miss.
	 *
	 * @return void
	 */
	public function testLookup(): void {
		$this->register( array( 'a/x' => 'egress' ) );
		$this->assertSame( 'egress', Tiers::lookup( 'a/x' ) );
		$this->assertNull( Tiers::lookup( 'a/unknown' ) );
	}

	/**
	 * Meta wins over the map.
	 *
	 * @return void
	 */
	public function testOfPrefersMeta(): void {
		$this->register( array( 'a/x' => 'read' ) );
		$this->assertSame( 'destructive', Tiers::of( $this->ability( 'a/x', 'destructive' ) ) );
	}

	/**
	 * No meta: map by object or by name.
	 *
	 * @return void
	 */
	public function testOfFallsBackToMap(): void {
		$this->register( array( 'a/x' => 'write' ) );
		$this->assertSame( 'write', Tiers::of( $this->ability( 'a/x' ) ) );
		$this->assertSame( 'write', Tiers::of( 'a/x' ) );
	}

	/**
	 * Invalid meta falls through to the map.
	 *
	 * @return void
	 */
	public function testOfInvalidMetaFallsThroughToMap(): void {
		$this->register( array( 'a/x' => 'egress' ) );
		$this->assertSame( 'egress', Tiers::of( $this->ability( 'a/x', 'bogus' ) ) );
		$this->assertSame( 'egress', Tiers::of( $this->ability( 'a/x', array( 'read' ) ) ) );
	}

	/**
	 * Nothing known: admin.
	 *
	 * @return void
	 */
	public function testOfDefaultsToAdmin(): void {
		$this->assertSame( Policy::TIER_ADMIN, Tiers::of( 'a/none' ) );
		$this->assertSame( Policy::TIER_ADMIN, Tiers::of( $this->ability( 'a/none' ) ) );
		$this->assertSame( Policy::TIER_ADMIN, Tiers::of( $this->ability( 'a/none', 'bogus' ) ) );
	}

	/**
	 * Missing, for names and objects.
	 *
	 * @return void
	 */
	public function testMissing(): void {
		$this->register( array( 'a/mapped' => 'read' ) );
		$this->assertSame( array( 'a/none' ), Tiers::missing( array( 'a/mapped', 'a/none' ) ) );

		$abilities = array(
			$this->ability( 'a/meta', 'write' ),
			$this->ability( 'a/mapped' ),
			$this->ability( 'a/bad-meta', 'bogus' ),
			$this->ability( 'a/none' ),
		);
		$this->assertSame( array( 'a/bad-meta', 'a/none' ), Tiers::missing( $abilities ) );
		$this->assertSame( array(), Tiers::missing( array() ) );
	}

	/**
	 * Missing accepts any iterable.
	 *
	 * @return void
	 */
	public function testMissingAcceptsGenerators(): void {
		$gen = ( static function () {
			yield 'a/one';
			yield 'a/two';
		} )();
		$this->assertSame( array( 'a/one', 'a/two' ), Tiers::missing( $gen ) );
	}
}
