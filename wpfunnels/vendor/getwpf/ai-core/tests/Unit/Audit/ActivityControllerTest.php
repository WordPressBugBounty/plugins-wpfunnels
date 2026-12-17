<?php
/**
 * Tests for the activity log REST controller CSV export.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Audit;

use GetWPF\AICore\Rest\ActivityController;
use PHPUnit\Framework\TestCase;

/**
 * CSV tests.
 */
class ActivityControllerTest extends TestCase {

	/**
	 * Header row is the column list.
	 */
	public function test_header_only_for_no_rows(): void {
		$this->assertSame( implode( ',', ActivityController::CSV_COLUMNS ) . "\r\n", ActivityController::csv( array() ) );
	}

	/**
	 * Quotes are doubled and cells quoted.
	 */
	public function test_quotes_escaped(): void {
		$csv = ActivityController::csv( array( array( 'tool' => 'say "hi", ok' ) ) );
		$this->assertStringContainsString( '"say ""hi"", ok"', $csv );
	}

	/**
	 * Formula prefixes are neutralised.
	 */
	public function test_formula_injection_guard(): void {
		foreach ( array( '=cmd|calc', '+1', '-1', '@SUM(A1)', "\tx", "\rx" ) as $value ) {
			$csv = ActivityController::csv( array( array( 'args' => $value ) ) );
			$this->assertStringContainsString( '"\'' . str_replace( '"', '""', $value ) . '"', $csv, $value );
		}
		$csv = ActivityController::csv( array( array( 'args' => 'safe=1' ) ) );
		$this->assertStringContainsString( '"safe=1"', $csv );
	}

	/**
	 * Missing columns are empty cells and one line per row.
	 */
	public function test_missing_columns_and_row_count(): void {
		$csv   = ActivityController::csv( array( array( 'tool' => 'a/b' ), array( 'tool' => 'c/d' ) ) );
		$lines = explode( "\r\n", trim( $csv ) );
		$this->assertCount( 3, $lines );
		$this->assertSame( count( ActivityController::CSV_COLUMNS ), count( str_getcsv( $lines[1] ) ) );
	}
}
