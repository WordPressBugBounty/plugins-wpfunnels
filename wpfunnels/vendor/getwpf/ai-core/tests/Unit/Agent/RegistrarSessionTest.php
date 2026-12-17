<?php
/**
 * Tests for getwpf/* tiers and the conversation session.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Agent;

use GetWPF\AICore\Abilities\Registrar;
use GetWPF\AICore\Agent\Session;
use GetWPF\AICore\Policy\Policy;
use GetWPF\AICore\Tests\Unit\Settings\SettingsTestCase;

require_once __DIR__ . '/Fakes.php';

/**
 * Registrar and session tests.
 */
class RegistrarSessionTest extends SettingsTestCase {

	public function test_every_getwpf_tool_has_a_tier_and_only_note_and_enroll_write(): void {
		$tiers = Registrar::tiers( array() );

		foreach ( Registrar::META_TOOLS as $name ) {
			$this->assertSame( Policy::TIER_READ, $tiers[ $name ], $name );
		}
		$this->assertSame( Policy::TIER_WRITE, $tiers['getwpf/add-order-note'] );
		$this->assertSame( Policy::TIER_READ, $tiers['getwpf/list-orders'] );
		$writes = array_keys(
			array_filter(
				$tiers,
				static function ( $tier ) {
					return Policy::TIER_READ !== $tier;
				}
			)
		);
		sort( $writes );
		$this->assertSame( array( 'getwpf/add-order-note', 'getwpf/enroll-in-course' ), $writes );
	}

	public function test_session_scopes_toolsets_to_the_conversation(): void {
		$host = new FakeHost();
		$id   = $host->store->createConversation( 7, 'x', 'dashboard', 0, 'T' );

		$this->assertSame( array(), Session::loadToolsets( array( 'a.b' ) ), 'nothing outside a step' );

		$loaded = Session::within(
			$host,
			$id,
			static function () {
				Session::loadToolsets( array( 'z.y', 'a.b' ) );
				return Session::loadToolsets( array( 'a.b' ) );
			}
		);

		$this->assertSame( array( 'a.b', 'z.y' ), $loaded, 'sorted, unique' );
		$this->assertSame( 0, Session::conversationId(), 'restored after the step' );
		$again = Session::within(
			$host,
			$id,
			static function () {
				return Session::loadedToolsets();
			}
		);
		$this->assertSame( array( 'a.b', 'z.y' ), $again, 'kept for the conversation (store without column: transient)' );
	}
}
