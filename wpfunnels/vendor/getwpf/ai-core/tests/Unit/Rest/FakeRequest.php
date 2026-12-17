<?php
/**
 * Minimal WP_REST_Request stand-in.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Rest;

/**
 * Fake request.
 */
final class FakeRequest {

	/**
	 * URL/route params.
	 *
	 * @var array
	 */
	private $params;

	/**
	 * JSON body.
	 *
	 * @var array|null
	 */
	private $json;

	/**
	 * Route, e.g. /getwpf/v1/ai/profiles/shared/test.
	 *
	 * @var string
	 */
	private $route;

	/**
	 * Constructor.
	 *
	 * @param array      $params URL params (plugin, id).
	 * @param array|null $json   JSON body.
	 * @param string     $route  Route.
	 */
	public function __construct( array $params = array(), $json = null, string $route = '' ) {
		$this->params = $params;
		$this->json   = $json;
		$this->route  = $route;
	}

	/**
	 * Matched route.
	 *
	 * @return string
	 */
	public function get_route() {
		return $this->route;
	}

	/**
	 * Param.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public function get_param( $key ) {
		if ( is_array( $this->json ) && array_key_exists( $key, $this->json ) ) {
			return $this->json[ $key ];
		}
		return $this->params[ $key ] ?? null;
	}

	/**
	 * All params.
	 *
	 * @return array
	 */
	public function get_params() {
		return array_merge( $this->params, is_array( $this->json ) ? $this->json : array() );
	}

	/**
	 * JSON params.
	 *
	 * @return array|null
	 */
	public function get_json_params() {
		return $this->json;
	}
}
