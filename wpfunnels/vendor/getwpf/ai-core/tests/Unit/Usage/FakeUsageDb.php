<?php
/**
 * Fake $wpdb for the usage meter tests.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Usage;

/**
 * Captures queries; get_var returns queued values.
 */
final class FakeUsageDb {

	/**
	 * Prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';

	/**
	 * Queries run.
	 *
	 * @var string[]
	 */
	public $queries = array();

	/**
	 * Prepared queries.
	 *
	 * @var string[]
	 */
	public $prepared = array();

	/**
	 * Values for get_var, by call order; last repeats.
	 *
	 * @var array
	 */
	public $vars = array();

	/**
	 * Rows for get_results.
	 *
	 * @var array
	 */
	public $rows = array();

	/**
	 * Query result.
	 *
	 * @var mixed
	 */
	public $query_result = 1;

	/**
	 * Prepare.
	 *
	 * @param string $query Query.
	 * @param mixed  ...$args Args.
	 * @return string
	 */
	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) {
			$query = preg_replace( '/%[sd]/', is_int( $arg ) ? (string) $arg : "'" . addslashes( $arg ) . "'", $query, 1 );
		}
		$this->prepared[] = $query;
		return $query;
	}

	/**
	 * Run.
	 *
	 * @param string $query Query.
	 * @return mixed
	 */
	public function query( $query ) {
		$this->queries[] = $query;
		return $this->query_result;
	}

	/**
	 * Scalar.
	 *
	 * @param string $query Query.
	 * @return mixed
	 */
	public function get_var( $query ) {
		$this->queries[] = $query;
		return count( $this->vars ) > 1 ? array_shift( $this->vars ) : ( $this->vars[0] ?? null );
	}

	/**
	 * Rows.
	 *
	 * @param string $query Query.
	 * @param string $output Output.
	 * @return array
	 */
	public function get_results( $query, $output = null ) {
		$this->queries[] = $query;
		return $this->rows;
	}
}
