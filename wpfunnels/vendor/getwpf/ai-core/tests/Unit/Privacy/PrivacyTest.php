<?php
/**
 * Tests for the privacy level and retention.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Privacy;

use GetWPF\AICore\Privacy\Privacy;
use GetWPF\AICore\Rest\SettingsController;
use GetWPF\AICore\Tests\Unit\Rest\FakeRequest;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

/**
 * Privacy tests.
 */
class PrivacyTest extends SettingsTestCase {

	/**
	 * Key, level, person, expected hidden.
	 *
	 * @return array
	 */
	public function hiddenProvider(): array {
		return array(
			'mask billing_phone'            => array( 'billing_phone', 'mask', true, true ),
			'mask shipping_address_1'       => array( 'shipping_address_1', 'mask', true, true ),
			'mask customer_ip_address'      => array( 'customer_ip_address', 'mask', true, true ),
			'mask ip_address'               => array( 'ip_address', 'mask', true, true ),
			'mask date_of_birth'            => array( 'date_of_birth', 'mask', true, true ),
			'mask postcode'                 => array( 'postcode', 'mask', true, true ),
			'mask camel phoneNumber'        => array( 'phoneNumber', 'mask', true, true ),
			'mask camel billingAddress1'    => array( 'billingAddress1', 'mask', true, true ),
			'mask email_address kept'       => array( 'email_address', 'mask', true, false ),
			'aggr email_address hidden'     => array( 'email_address', 'aggregates', false, true ),
			'mask email kept'               => array( 'email', 'mask', true, false ),
			'mask first_name kept'          => array( 'first_name', 'mask', true, false ),
			'aggr first_name person'        => array( 'first_name', 'aggregates', true, true ),
			'aggr name outside person'      => array( 'name', 'aggregates', false, false ),
			'aggr name in person'           => array( 'name', 'aggregates', true, true ),
			'aggr list_name safe'           => array( 'list_name', 'aggregates', true, false ),
			'aggr from_email safe'          => array( 'from_email', 'aggregates', true, false ),
			'mask business_address safe'    => array( 'business_address', 'mask', true, false ),
			'mask tooltip'                  => array( 'tooltip', 'mask', true, false ),
			'mask description'              => array( 'description', 'mask', true, false ),
			'mask zip_enabled (false pos.)' => array( 'zip_enabled', 'mask', true, true ),
			'mask ship (ip substring)'      => array( 'shipping_method', 'mask', true, false ),
			'mask tip_amount'               => array( 'tip_amount', 'mask', true, false ),
			'full phone untouched'          => array( 'phone', 'full', true, false ),
		);
	}

	/**
	 * @dataProvider hiddenProvider
	 */
	public function test_is_hidden( string $key, string $level, bool $person, bool $expected ): void {
		$this->assertSame( $expected, Privacy::isHidden( $key, $level, $person ), $key );
	}

	/**
	 * Mask hides contact details, keeps identity.
	 */
	public function test_apply_mask_nested_list(): void {
		$data = array(
			'contacts' => array(
				array(
					'id'            => 1,
					'email'         => 'a@b.co',
					'first_name'    => 'Ann',
					'phone_number'  => '555',
					'billing_phone' => '',
					'ip'            => null,
					'address'       => array(
						'line' => '1 Main',
						'geo'  => array( 'lat' => 1.5 ),
						'ok'   => true,
					),
					'list_name'     => 'VIP',
				),
			),
			'total'    => 1,
		);
		$out  = Privacy::apply( $data, 'mask' );
		$c    = $out['contacts'][0];
		$this->assertSame( 'a@b.co', $c['email'] );
		$this->assertSame( 'Ann', $c['first_name'] );
		$this->assertSame( '[hidden]', $c['phone_number'] );
		$this->assertSame( '', $c['billing_phone'], 'empty kept' );
		$this->assertNull( $c['ip'], 'null kept' );
		$this->assertSame(
			array(
				'line' => '[hidden]',
				'geo'  => array( 'lat' => '[hidden]' ),
				'ok'   => true,
			),
			$c['address']
		);
		$this->assertSame( 'VIP', $c['list_name'] );
		$this->assertSame( 1, $out['total'] );
	}

	/**
	 * Aggregates hides identity only in person-like arrays.
	 */
	public function test_apply_aggregates_person_vs_tag(): void {
		$out = Privacy::apply(
			array(
				'tags'    => array(
					array(
						'id'   => 3,
						'name' => 'Customers',
					),
				),
				'contact' => array(
					'id'         => 9,
					'first_name' => 'Ann',
					'last_name'  => 'Lee',
					'name'       => 'Ann Lee',
					'email'      => 'a@b.co',
					'phone'      => '1',
				),
				'misc'    => array(
					'owner_email' => 'x@y.z',
					'count'       => 4,
				),
			),
			'aggregates'
		);
		$this->assertSame( 'Customers', $out['tags'][0]['name'] );
		$this->assertSame( 9, $out['contact']['id'] );
		foreach ( array( 'first_name', 'last_name', 'name', 'email', 'phone' ) as $k ) {
			$this->assertSame( '[hidden]', $out['contact'][ $k ], $k );
		}
		$this->assertSame( '[hidden]', $out['misc']['owner_email'] );
		$this->assertSame( 4, $out['misc']['count'] );
	}

	/**
	 * stdClass is converted to array and masked.
	 */
	public function test_apply_std_class(): void {
		$obj        = new \stdClass();
		$obj->phone = '123';
		$obj->id    = 5;
		$out        = Privacy::apply( array( 'row' => $obj ), 'mask' );
		$this->assertSame(
			array(
				'phone' => '[hidden]',
				'id'    => 5,
			),
			$out['row']
		);
		$empty = new \stdClass();
		$this->assertSame( $empty, Privacy::apply( $empty, 'mask' ) );
	}

	/**
	 * Full level and scalars are untouched.
	 */
	public function test_apply_full_and_scalars(): void {
		$data = array(
			'phone' => '1',
			'email' => 'a@b.co',
		);
		$this->assertSame( $data, Privacy::apply( $data, 'full' ) );
		$this->assertSame( 'phone', Privacy::apply( 'phone', 'mask' ) );
		$this->assertSame( 5, Privacy::apply( 5, 'aggregates' ) );
	}

	/**
	 * Null level uses the stored level (default mask).
	 */
	public function test_apply_default_level_is_mask(): void {
		$this->assertSame( array( 'phone' => '[hidden]' ), Privacy::apply( array( 'phone' => '1' ) ) );
		Privacy::setLevel( 'full' );
		$this->assertSame( array( 'phone' => '1' ), Privacy::apply( array( 'phone' => '1' ) ) );
	}

	/**
	 * Numeric keys never hide.
	 */
	public function test_apply_numeric_keys(): void {
		$this->assertSame(
			array(
				0 => 'x',
				1 => 'y',
			),
			Privacy::apply( array( 'x', 'y' ), 'mask' )
		);
	}

	/**
	 * stripHidden drops placeholders recursively.
	 */
	public function test_strip_hidden(): void {
		$in  = array(
			'email' => 'a@b.co',
			'phone' => '[hidden]',
			'meta'  => array(
				'address' => '[hidden]',
				'k'       => 'v',
				'deep'    => array( 'x' => '[hidden]' ),
			),
			'list'  => array( '[hidden]', 'ok' ),
		);
		$out = Privacy::stripHidden( $in );
		$this->assertSame(
			array(
				'email' => 'a@b.co',
				'meta'  => array(
					'k'    => 'v',
					'deep' => array(),
				),
				'list'  => array( 1 => 'ok' ),
			),
			$out
		);
		$this->assertSame( 'str', Privacy::stripHidden( 'str' ) );
	}

	/**
	 * Level default and validation.
	 */
	public function test_level(): void {
		$this->assertSame( 'mask', Privacy::level() );
		$this->assertTrue( Privacy::setLevel( 'aggregates' ) );
		$this->assertSame( 'aggregates', Privacy::level() );
		$this->assertFalse( Privacy::setLevel( 'bogus' ) );
		$this->assertSame( 'aggregates', Privacy::level() );
		$all                     = \GetWPF\AICore\Settings\Settings::all();
		$all['privacy']['level'] = 'junk';
		\GetWPF\AICore\Settings\Settings::save( $all );
		$this->assertSame( 'mask', Privacy::level(), 'invalid stored value falls back' );
	}

	/**
	 * Retention default and validation.
	 */
	public function test_retention(): void {
		$this->assertSame( 90, Privacy::retentionDays() );
		foreach ( array( 30, 90, 365, 0 ) as $days ) {
			$this->assertTrue( Privacy::setRetentionDays( $days ) );
			$this->assertSame( $days, Privacy::retentionDays() );
		}
		Privacy::setRetentionDays( 30 );
		foreach ( array( 1, -5, 7, 100 ) as $bad ) {
			$this->assertFalse( Privacy::setRetentionDays( $bad ), (string) $bad );
		}
		$this->assertSame( 30, Privacy::retentionDays() );
	}

	/**
	 * Notice acknowledgement.
	 */
	public function test_notice(): void {
		$this->assertFalse( Privacy::noticeAcknowledged() );
		Privacy::acknowledgeNotice();
		$this->assertTrue( Privacy::noticeAcknowledged() );
	}

	/**
	 * Purge fires the action with the retention, or nothing when forever.
	 */
	public function test_purge_fires_action(): void {
		$GLOBALS['getwpf_test_actions'] = array();
		Privacy::purge();
		$fired = array_values(
			array_filter(
				$GLOBALS['getwpf_test_actions'],
				static function ( $a ) {
					return 'getwpf_ai/purge_conversations' === $a[0];
				}
			)
		);
		$this->assertCount( 1, $fired );
		$this->assertSame( 90, $fired[0][1][1] );
		$this->assertEqualsWithDelta( time() - 90 * 86400, strtotime( $fired[0][1][0] . ' UTC' ), 5 );

		Privacy::setRetentionDays( 0 );
		$GLOBALS['getwpf_test_actions'] = array();
		Privacy::purge();
		$this->assertSame( array(), $GLOBALS['getwpf_test_actions'] );
	}

	/**
	 * Register hooks the cron callback.
	 */
	public function test_register_hooks_cron(): void {
		Privacy::register();
		$this->assertArrayHasKey( Privacy::CRON_HOOK, $GLOBALS['getwpf_test_hooks'] );
		$this->assertArrayHasKey( 'init', $GLOBALS['getwpf_test_hooks'] );
	}

	/**
	 * REST settings privacy fields.
	 */
	public function test_rest_privacy_fields(): void {
		$this->registerPlugins( array( 'mail-mint' => 'Mail Mint' ) );
		$state = SettingsController::getSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ) ) );
		$this->assertSame(
			array(
				'level'          => 'mask',
				'retention_days' => 90,
				'notice_ack'     => false,
			),
			$state['privacy']
		);

		$state = SettingsController::saveSettings(
			new FakeRequest(
				array( 'plugin' => 'mail-mint' ),
				array(
					'privacy_level'      => 'aggregates',
					'retention_days'     => 0,
					'privacy_notice_ack' => true,
				)
			)
		);
		$this->assertSame( 'aggregates', $state['privacy']['level'] );
		$this->assertSame( 0, $state['privacy']['retention_days'] );
		$this->assertTrue( $state['privacy']['notice_ack'] );

		$bad = SettingsController::saveSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ), array( 'privacy_level' => 'nope' ) ) );
		$this->assertInstanceOf( \WP_Error::class, $bad );
		$this->assertSame( 400, $bad->get_error_data()['status'] );
		$bad = SettingsController::saveSettings( new FakeRequest( array( 'plugin' => 'mail-mint' ), array( 'retention_days' => 7 ) ) );
		$this->assertInstanceOf( \WP_Error::class, $bad );
		$this->assertSame( 400, $bad->get_error_data()['status'] );
	}
}
