<?php
/**
 * WooReports: merging per (email, account) rows into people, ranking them,
 * and filling sales periods. The SQL is checked against a live store.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Agent;

use GetWPF\AICore\Commerce\WooReports;
use PHPUnit\Framework\TestCase;

/**
 * WooReports tests.
 */
class WooReportsTest extends TestCase {

	/**
	 * A grouped order row.
	 *
	 * @param string $email    Billing email.
	 * @param int    $user_id  Customer account.
	 * @param int    $orders   Orders.
	 * @param float  $gross    Gross.
	 * @param float  $refunded Refunded.
	 * @param string $first    First order (GMT).
	 * @param string $last     Last order (GMT).
	 * @return array
	 */
	private function row( string $email, int $user_id, int $orders, float $gross, float $refunded = 0.0, string $first = '2026-01-01 10:00:00', string $last = '2026-01-01 10:00:00' ): array {
		return compact( 'email', 'user_id', 'orders', 'gross', 'refunded', 'first', 'last' );
	}

	public function test_account_orders_under_any_email_and_guest_orders_with_its_email_are_one_person(): void {
		$people = WooReports::mergeCustomers(
			array(
				$this->row( 'jane@x.test', 42, 2, 100.0, 10.0, '2026-02-01 00:00:00', '2026-03-01 00:00:00' ),
				$this->row( 'jane.work@x.test', 42, 1, 50.0, 0.0, '2026-01-15 00:00:00', '2026-01-15 00:00:00' ),
				$this->row( 'JANE@x.test', 0, 1, 25.0, 0.0, '2026-04-01 00:00:00', '2026-04-01 00:00:00' ), // Guest with the account email.
				$this->row( 'guest@x.test', 0, 3, 30.0 ),
			),
			array( 'jane@x.test' => 42 )
		);

		$this->assertCount( 2, $people );
		$jane = $people[0];
		$this->assertSame( 42, $jane['user_id'] );
		$this->assertSame( 4, $jane['orders'] );
		$this->assertSame( 175.0, $jane['gross'] );
		$this->assertSame( 10.0, $jane['refunded'] );
		$this->assertSame( '2026-01-15 00:00:00', $jane['first'] );
		$this->assertSame( '2026-04-01 00:00:00', $jane['last'] );
		$this->assertSame( array( 'jane@x.test', 'jane.work@x.test' ), $jane['emails'] );

		$this->assertNull( $people[1]['user_id'] );
		$this->assertSame( 'guest@x.test', $people[1]['email'] );
	}

	public function test_orders_without_account_or_email_are_skipped(): void {
		$this->assertSame( array(), WooReports::mergeCustomers( array( $this->row( '', 0, 1, 9.0 ) ), array() ) );
	}

	public function test_ranking_by_spend_uses_net_value(): void {
		$people = WooReports::mergeCustomers(
			array(
				$this->row( 'a@x.test', 0, 1, 100.0, 80.0 ), // Net 20.
				$this->row( 'b@x.test', 0, 1, 50.0 ),        // Net 50.
			),
			array()
		);

		$ranked = WooReports::sortCustomers( $people, 'spent' );

		$this->assertSame( array( 'b@x.test', 'a@x.test' ), array_column( $ranked, 'email' ) );
	}

	public function test_ranking_by_orders_last_order_and_average(): void {
		$people = WooReports::mergeCustomers(
			array(
				$this->row( 'many@x.test', 0, 5, 50.0, 0.0, '2026-01-01 00:00:00', '2026-01-10 00:00:00' ),
				$this->row( 'recent@x.test', 0, 1, 20.0, 0.0, '2026-06-01 00:00:00', '2026-06-01 00:00:00' ),
				$this->row( 'big@x.test', 0, 2, 400.0, 0.0, '2026-02-01 00:00:00', '2026-03-01 00:00:00' ),
			),
			array()
		);

		$this->assertSame( 'many@x.test', WooReports::sortCustomers( $people, 'orders' )[0]['email'] );
		$this->assertSame( 'recent@x.test', WooReports::sortCustomers( $people, 'last_order' )[0]['email'] );
		$this->assertSame( 'big@x.test', WooReports::sortCustomers( $people, 'average_order' )[0]['email'] );
	}

	public function test_sales_periods_add_up_and_sort(): void {
		$periods = WooReports::bucket(
			array(
				array(
					'period' => '2026-12-02',
					'orders' => 2,
					'gross'  => 150.0,
				),
				array(
					'period'  => '2026-12-01',
					'refunds' => 20.0,
				),
				array(
					'period' => '2026-12-01',
					'orders' => 1,
					'gross'  => 60.0,
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'period'        => '2026-12-01',
					'orders'        => 1,
					'gross'         => 60.0,
					'refunds'       => 20.0,
					'net'           => 40.0,
					'average_order' => 60.0,
				),
				array(
					'period'        => '2026-12-02',
					'orders'        => 2,
					'gross'         => 150.0,
					'refunds'       => 0.0,
					'net'           => 150.0,
					'average_order' => 75.0,
				),
			),
			$periods
		);
	}

	public function test_a_period_with_only_refunds_has_no_average(): void {
		$periods = WooReports::bucket(
			array(
				array(
					'period'  => '2026-12',
					'refunds' => 15.5,
				),
			)
		);

		$this->assertSame( 0, $periods[0]['orders'] );
		$this->assertSame( -15.5, $periods[0]['net'] );
		$this->assertSame( 0, $periods[0]['average_order'] );
	}
}
