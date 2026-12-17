<?php
/**
 * EDD commerce adapter and store dispatch, with EDD fakes.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Agent;

use GetWPF\AICore\Commerce\Edd;
use GetWPF\AICore\Commerce\Store;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

require_once __DIR__ . '/edd-stubs.php';

/**
 * EDD tests.
 */
class EddTest extends SettingsTestCase {

	/**
	 * An EDD-like order.
	 *
	 * @param int    $id     Id.
	 * @param string $email  Email.
	 * @param float  $total  Total.
	 * @param string $type   sale|refund.
	 * @param string $status Status.
	 * @param int    $parent Parent.
	 * @return object
	 */
	private function order( int $id, string $email, float $total, string $type = 'sale', string $status = 'complete', int $parent = 0 ) {
		return new class( $id, $email, $total, $type, $status, $parent ) {
			public $id, $email, $total, $type, $status, $parent, $order_number, $currency = 'USD', $date_created, $user_id = 0, $subtotal, $discount = 0, $tax = 0, $gateway = 'stripe', $ip = '1.2.3.4';
			/**
			 * Constructor.
			 *
			 * @param mixed ...$a Values.
			 */
			public function __construct( ...$a ) {
				list( $this->id, $this->email, $this->total, $this->type, $this->status, $this->parent ) = $a;
				$this->order_number = (string) $this->id;
				$this->subtotal     = $this->total;
				$this->date_created = '2026-11-0' . ( $this->id % 9 + 1 ) . ' 10:00:00';
			}
			/**
			 * Items.
			 *
			 * @return array
			 */
			public function get_items() {
				return array(
					(object) array(
						'product_id'   => 7,
						'product_name' => 'Ebook',
						'quantity'     => 1,
						'total'        => $this->total,
					),
				);
			}
		};
	}

	/**
	 * Three sales (two by jane), one refund.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['getwpf_test_caps']       = array( 'view_shop_reports' );
		$GLOBALS['getwpf_test_edd_args']   = array();
		$GLOBALS['getwpf_test_edd_orders'] = array(
			$this->order( 1, 'jane@x.test', 10 ),
			$this->order( 2, 'jane@x.test', 30 ),
			$this->order( 3, 'bob@x.test', 5 ),
			$this->order( 4, 'jane@x.test', -10, 'refund', 'complete', 2 ),
		);
	}

	/**
	 * Clean.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['getwpf_test_edd_orders'], $GLOBALS['getwpf_test_edd_args'] );
		parent::tearDown();
	}

	public function test_list_orders_by_person_with_fields(): void {
		$identity = array(
			'email'  => 'jane@x.test',
			'emails' => array( 'jane@x.test' ),
		);
		$result   = Edd::listOrders(
			array(
				'person' => $identity,
				'fields' => array( 'total' ),
			)
		);

		$this->assertSame( 'edd', $result['source'] );
		$this->assertSame( array( 1, 2 ), array_column( $result['orders'], 'id' ) );
		$this->assertSame( array( 'id', 'total' ), array_keys( $result['orders'][0] ) );
		$this->assertSame( 2, $result['total'] );
	}

	public function test_get_order_hides_ip_and_lists_refunds(): void {
		$order = Edd::getOrder( 2 );

		$this->assertSame( '[hidden]', $order['ip_address'] );
		$this->assertSame( 10.0, $order['refunds'][0]['amount'] );
		$this->assertSame( 'Ebook', $order['items'][0]['name'] );
		$this->assertInstanceOf( \WP_Error::class, Edd::getOrder( 99 ) );
	}

	public function test_customer_stats_and_refunds(): void {
		$identity = array(
			'email'  => 'jane@x.test',
			'emails' => array( 'jane@x.test' ),
		);
		$stats    = Edd::customerStats( $identity );
		$this->assertSame( 2, $stats['paid_order_count'] );
		$this->assertSame( 40.0, $stats['lifetime_value'] );
		$this->assertSame( 40.0, $stats['gross_spent'], 'EDD has no refunds here: gross equals lifetime value' );
		$this->assertSame( 'Ebook', $stats['top_products'][0]['name'] );

		$refunds = Edd::refunds( array( 'person' => $identity ) );
		$this->assertSame( array( 2 ), array_column( $refunds['refunds'], 'order_id' ) );
	}

	public function test_store_picks_edd_when_woocommerce_is_absent(): void {
		$this->assertTrue( Store::active() );
		$this->assertSame( array( 'edd' ), Store::sources() );
		$this->assertSame( Edd::class, Store::pick( array() ) );
		$this->assertInstanceOf( \WP_Error::class, Store::pick( array( 'source' => 'woocommerce' ) ) );
		$this->assertTrue( Store::canRead( array() ) );
		$this->assertInstanceOf( \WP_Error::class, Store::call( 'topProducts', array() ), 'EDD has no top-products report' );
	}
}
