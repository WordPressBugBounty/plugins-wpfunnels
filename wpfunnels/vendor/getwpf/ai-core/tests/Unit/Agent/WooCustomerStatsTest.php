<?php
/**
 * Woo::customerStats() — the numbers both the AI tools and Mail Mint's
 * contact page show for a person's WooCommerce purchases.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Agent;

use GetWPF\AICore\Commerce\Woo;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

require_once __DIR__ . '/woo-stubs.php';

/**
 * Customer stats tests.
 */
class WooCustomerStatsTest extends SettingsTestCase {

	/**
	 * A WC_Order-like fake.
	 *
	 * @param int    $id       Id.
	 * @param string $email    Billing email.
	 * @param float  $total    Total.
	 * @param string $date     Y-m-d.
	 * @param string $status   Status.
	 * @param int    $user_id  Customer user id.
	 * @param float  $refunded Refunded amount.
	 * @return object
	 */
	private function order( int $id, string $email, float $total, string $date, string $status = 'completed', int $user_id = 0, float $refunded = 0.0 ) {
		return new class( $id, $email, $total, $date, $status, $user_id, $refunded ) {
			private $id, $email, $total, $date, $status, $user_id, $refunded;
			/**
			 * Constructor.
			 *
			 * @param mixed ...$a Values.
			 */
			public function __construct( ...$a ) {
				list( $this->id, $this->email, $this->total, $this->date, $this->status, $this->user_id, $this->refunded ) = $a;
			}
			/** @return int */
			public function get_id() {
				return $this->id;
			}
			/** @return float */
			public function get_total() {
				return $this->total;
			}
			/** @return float */
			public function get_total_refunded() {
				return $this->refunded;
			}
			/** @return string */
			public function get_currency() {
				return 'USD';
			}
			/** @return string */
			public function get_status() {
				return $this->status;
			}
			/** @return string */
			public function get_billing_email() {
				return $this->email;
			}
			/** @return int */
			public function get_customer_id() {
				return $this->user_id;
			}
			/** @return object */
			public function get_date_created() {
				$iso = $this->date . 'T10:00:00+00:00';
				return new class( $iso ) {
					private $iso;
					/**
					 * Constructor.
					 *
					 * @param string $iso Date.
					 */
					public function __construct( $iso ) {
						$this->iso = $iso;
					}
					/**
					 * Formatted date (only 'c' is used).
					 *
					 * @param string $format Format.
					 * @return string
					 */
					public function date( $format ) {
						return $this->iso;
					}
				};
			}
			/** @return array */
			public function get_items() {
				$total = $this->total;
				return array(
					new class( $total ) {
						private $total;
						/**
						 * Constructor.
						 *
						 * @param float $total Line total.
						 */
						public function __construct( $total ) {
							$this->total = $total;
						}
						/** @return int */
						public function get_product_id() {
							return 7;
						}
						/** @return string */
						public function get_name() {
							return 'Course';
						}
						/** @return int */
						public function get_quantity() {
							return 1;
						}
						/** @return float */
						public function get_total() {
							return $this->total;
						}
					},
				);
			}
		};
	}

	/**
	 * Identity as People::resolve() returns it.
	 *
	 * @param string   $email   Email.
	 * @param int|null $user_id User id.
	 * @return array
	 */
	private function person( string $email, $user_id = null ): array {
		return array(
			'email'      => $email,
			'emails'     => array( strtolower( $email ) ),
			'user_id'    => $user_id,
			'contact_id' => null,
			'name'       => '',
		);
	}

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['getwpf_test_wc_orders'] = array();
		$GLOBALS['getwpf_test_wc_args']   = array();
	}

	public function test_paid_orders_give_count_net_value_gross_and_dates(): void {
		$GLOBALS['getwpf_test_wc_orders'] = array(
			$this->order( 1, 'jane@x.test', 100.0, '2026-10-01' ),
			$this->order( 2, 'jane@x.test', 60.0, '2026-11-15', 'processing', 0, 20.0 ),
			$this->order( 3, 'jane@x.test', 999.0, '2026-11-20', 'pending' ), // Not paid: ignored.
			$this->order( 4, 'other@x.test', 50.0, '2026-11-01' ),           // Someone else.
		);

		$stats = Woo::customerStats( $this->person( 'jane@x.test' ) );

		$this->assertSame( 2, $stats['paid_order_count'] );
		$this->assertSame( 140.0, $stats['lifetime_value'], 'net of the 20 refund' );
		$this->assertSame( 160.0, $stats['gross_spent'], 'before refunds' );
		$this->assertSame( 80.0, $stats['average_order'], 'gross / count' );
		$this->assertSame( 20.0, $stats['refund_total'] );
		$this->assertSame( '2026-10-01T10:00:00+00:00', $stats['first_order_date'] );
		$this->assertSame( '2026-11-15T10:00:00+00:00', $stats['last_order_date'] );
		$this->assertSame( 'USD', $stats['currency'] );
		$this->assertSame( array( 'processing', 'completed' ), $stats['counted_statuses'] );
	}

	public function test_orders_from_the_customer_account_count_under_another_billing_email(): void {
		$GLOBALS['getwpf_test_wc_orders'] = array(
			$this->order( 1, 'jane@x.test', 30.0, '2026-10-01' ),
			$this->order( 2, 'jane.work@x.test', 70.0, '2026-11-01', 'completed', 42 ),
		);

		$stats = Woo::customerStats( $this->person( 'jane@x.test', 42 ) );

		$this->assertSame( 2, $stats['paid_order_count'] );
		$this->assertSame( 100.0, $stats['lifetime_value'] );

		$args = end( $GLOBALS['getwpf_test_wc_args'] );
		$this->assertSame( array( 'jane@x.test', 42 ), $args['customer'], 'matches email and account' );
	}

	public function test_no_orders_gives_zeros_not_an_error(): void {
		$GLOBALS['getwpf_test_wc_orders'] = array( $this->order( 1, 'other@x.test', 10.0, '2026-10-01' ) );

		$stats = Woo::customerStats( $this->person( 'nobody@x.test' ) );

		$this->assertIsArray( $stats );
		$this->assertSame( 0, $stats['paid_order_count'] );
		$this->assertSame( 0.0, $stats['lifetime_value'] );
		$this->assertSame( 0.0, $stats['gross_spent'] );
		$this->assertSame( 0, $stats['average_order'] );
		$this->assertNull( $stats['first_order_date'] );
		$this->assertNull( $stats['last_order_date'] );
		$this->assertSame( array(), $stats['top_products'] );
	}

	public function test_top_products_sum_quantity_and_revenue(): void {
		$GLOBALS['getwpf_test_wc_orders'] = array(
			$this->order( 1, 'jane@x.test', 25.5, '2026-10-01' ),
			$this->order( 2, 'jane@x.test', 10.0, '2026-10-02' ),
		);

		$stats = Woo::customerStats( $this->person( 'jane@x.test' ) );

		$this->assertSame(
			array(
				array(
					'product_id' => 7,
					'name'       => 'Course',
					'quantity'   => 2,
					'revenue'    => 35.5,
				),
			),
			$stats['top_products']
		);
	}
}
