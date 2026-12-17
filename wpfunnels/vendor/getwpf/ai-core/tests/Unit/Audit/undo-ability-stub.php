<?php
/**
 * Global wp_get_ability() fake for UndoTest.
 *
 * @package GetWPF\AICore\Tests
 */

if ( ! function_exists( 'wp_get_ability' ) ) {
	/**
	 * Fake ability lookup: $GLOBALS['getwpf_test_abilities'][ name ] = permission result or an
	 * ability object, or a list of ability objects.
	 *
	 * @param string $name Ability.
	 * @return object|null
	 */
	function wp_get_ability( $name ) {
		$abilities = isset( $GLOBALS['getwpf_test_abilities'] ) ? $GLOBALS['getwpf_test_abilities'] : array();
		if ( ! array_key_exists( $name, $abilities ) ) {
			// A list of ability objects (wp_get_abilities() shape).
			foreach ( $abilities as $ability ) {
				if ( is_object( $ability ) && method_exists( $ability, 'get_name' ) && $name === $ability->get_name() ) {
					return $ability;
				}
			}
			return null;
		}
		if ( is_object( $abilities[ $name ] ) && method_exists( $abilities[ $name ], 'get_name' ) ) {
			return $abilities[ $name ];
		}
		return new class( $abilities[ $name ] ) {
			/**
			 * Permission result.
			 *
			 * @var mixed
			 */
			private $perm;

			/**
			 * Constructor.
			 *
			 * @param mixed $perm Result.
			 */
			public function __construct( $perm ) {
				$this->perm = $perm;
			}

			/**
			 * Permission check.
			 *
			 * @param mixed $input Input.
			 * @return mixed
			 */
			public function check_permissions( $input = null ) {
				unset( $input );
				return $this->perm;
			}
		};
	}
}
