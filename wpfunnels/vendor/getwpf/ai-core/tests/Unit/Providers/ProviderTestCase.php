<?php
/**
 * Base test case: resets the fake HTTP layer and offers message helpers.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Providers;

use GetWPF\AICore\Tests\HttpFake;
use PHPUnit\Framework\TestCase;

/**
 * Shared fixtures.
 */
abstract class ProviderTestCase extends TestCase {

	/**
	 * Reset the fake transport.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		HttpFake::reset();
	}

	/**
	 * One normalised tool definition.
	 *
	 * @return array
	 */
	protected function tools(): array {
		return array(
			array(
				'name'         => 'mail-mint/list-orders',
				'description'  => 'List orders',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array( 'limit' => array( 'type' => 'integer' ) ),
				),
			),
		);
	}

	/**
	 * A one-message user history.
	 *
	 * @param string $text User text.
	 * @return array
	 */
	protected function userMessages( string $text = 'hello' ): array {
		return array(
			array(
				'role'    => 'user',
				'content' => array( 'text' => $text ),
			),
		);
	}
}
