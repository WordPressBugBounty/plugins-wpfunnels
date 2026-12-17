<?php
/**
 * Redactor tests.
 *
 * @package GetWPF\AICore\Tests
 */

namespace GetWPF\AICore\Tests\Unit\Security;

use GetWPF\AICore\Security\Redactor;
use PHPUnit\Framework\TestCase;

/**
 * Secret redaction.
 */
class RedactorTest extends TestCase {

	/**
	 * Key names and expected verdicts.
	 *
	 * @return array
	 */
	public function secretKeyProvider(): array {
		$true  = array( 'api_key', 'apiKey', 'X-Auth-Token', 'smtp_password', 'client_secret', 'access_token', 'Authorization', 'private_key', 'passwd', 'cookie' );
		$false = array( 'key', 'keyword', 'author', 'input_tokens', 'max_tokens', 'primary_key', 'meta_key', 'monkey', 'token_count' );
		$out   = array();
		foreach ( $true as $k ) {
			$out[ 'secret: ' . $k ] = array( $k, true );
		}
		foreach ( $false as $k ) {
			$out[ 'safe: ' . $k ] = array( $k, false );
		}
		return $out;
	}

	/**
	 * @dataProvider secretKeyProvider
	 */
	public function test_is_secret_key( string $key, bool $expected ): void {
		$this->assertSame( $expected, Redactor::isSecretKey( $key ) );
	}

	/**
	 * Text samples and whether they are masked.
	 *
	 * @return array
	 */
	public function textProvider(): array {
		return array(
			'openai'      => array( 'Incorrect key: sk-abcdefghijklmnopqrstuvwxyz', true ),
			'anthropic'   => array( 'k=sk-ant-api03-abcdefghijklmnopqrstuv', true ),
			'project'     => array( 'sk-proj-abcdefghijklmnopqrstuvwx', true ),
			'google'      => array( 'AIzaSyA1234567890abcdefghijklmnopqrstuv', true ),
			'github'      => array( 'ghp_abcdefghijklmnopqrstuvwxyz0123', true ),
			'github pat'  => array( 'github_pat_abcdefghijklmnopqrstuvwxyz', true ),
			'slack'       => array( 'xoxb-1234567890-abcdefghij', true ),
			'bearer'      => array( 'Authorization: Bearer abcdefgh12345678', true ),
			'basic'       => array( 'Basic dXNlcjpwYXNzd29yZA==', true ),
			'private key' => array( "-----BEGIN RSA PRIVATE KEY-----\nMIIabc\n-----END RSA PRIVATE KEY-----", true ),
			'prose'       => array( 'Send a welcome email to jane@example.com about the new sale.', false ),
			'url'         => array( 'https://example.com/path/sk-learn?x=1&token_count=3', false ),
			'short sk'    => array( 'use sk-1 here', false ),
			'basic word'  => array( 'a basic setup is easy', false ),
			'empty'       => array( '', false ),
		);
	}

	/**
	 * @dataProvider textProvider
	 */
	public function test_text( string $input, bool $masked ): void {
		$out = Redactor::text( $input );
		if ( $masked ) {
			$this->assertStringContainsString( Redactor::MASK, $out );
			$this->assertNotSame( $input, $out );
			$this->assertStringNotContainsString( 'abcdefghijklmnop', $out );
			$this->assertStringNotContainsString( 'dXNlcjpwYXNzd29yZA', $out );
			$this->assertStringNotContainsString( 'MIIabc', $out );
		} else {
			$this->assertSame( $input, $out );
		}
	}

	public function test_bearer_keeps_scheme(): void {
		$this->assertSame( 'Bearer ' . Redactor::MASK, Redactor::text( 'Bearer abcdefgh12345678' ) );
	}

	public function test_redact_nested_arrays_and_lists(): void {
		$out = Redactor::redact(
			array(
				'name'    => 'Acme',
				'api_key' => 'sk-xyz',
				'smtp'    => array(
					'host'     => 'h',
					'password' => 'p',
					'list'     => array(
						array(
							'secret' => 's',
							'id'     => 5,
						),
						'x',
					),
				),
				3         => 'numeric',
				'note'    => 'token sk-abcdefghijklmnopqrstuvwxyz inside',
				'count'   => 7,
				'key'     => 'my_field',
			)
		);
		$this->assertSame( 'Acme', $out['name'] );
		$this->assertSame( Redactor::MASK, $out['api_key'] );
		$this->assertSame( 'h', $out['smtp']['host'] );
		$this->assertSame( Redactor::MASK, $out['smtp']['password'] );
		$this->assertSame( Redactor::MASK, $out['smtp']['list'][0]['secret'] );
		$this->assertSame( 5, $out['smtp']['list'][0]['id'] );
		$this->assertSame( 'x', $out['smtp']['list'][1] );
		$this->assertSame( 'numeric', $out[3] );
		$this->assertStringNotContainsString( 'sk-abc', $out['note'] );
		$this->assertSame( 7, $out['count'] );
		$this->assertSame( 'my_field', $out['key'] );
	}

	public function test_empty_null_and_bool_secret_values_kept(): void {
		$out = Redactor::redact(
			array(
				'api_key'  => '',
				'token'    => null,
				'password' => false,
				'secret'   => true,
			)
		);
		$this->assertSame( '', $out['api_key'] );
		$this->assertNull( $out['token'] );
		$this->assertFalse( $out['password'] );
		$this->assertTrue( $out['secret'] );
	}

	public function test_numeric_secret_value_masked(): void {
		$out = Redactor::redact( array( 'pin_token' => 123456 ) );
		$this->assertSame( Redactor::MASK, $out['pin_token'] );
	}

	public function test_objects(): void {
		$obj         = new \stdClass();
		$obj->name   = 'n';
		$obj->secret = 'zzz';
		$out         = Redactor::redact( array( 'o' => $obj ) );
		$this->assertSame(
			array(
				'name'   => 'n',
				'secret' => Redactor::MASK,
			),
			$out['o']
		);
	}

	public function test_empty_stdclass_preserved_for_json(): void {
		$out = Redactor::redact(
			array(
				'meta' => new \stdClass(),
				'arr'  => array(),
			)
		);
		$this->assertInstanceOf( \stdClass::class, $out['meta'] );
		$this->assertSame( '{"meta":{},"arr":[]}', json_encode( $out ) );
	}

	public function test_non_stdclass_object_untouched(): void {
		$o = new \ArrayObject( array( 'password' => 'x' ) );
		$this->assertSame( $o, Redactor::redact( $o ) );
	}

	public function test_json_serializable(): void {
		$o = new class() implements \JsonSerializable {
			public function jsonSerialize() {
				return array(
					'password' => 'x',
					'ok'       => 'y',
				);
			}
		};
		$this->assertSame(
			array(
				'password' => Redactor::MASK,
				'ok'       => 'y',
			),
			Redactor::redact( $o )
		);

		$scalar = new class() implements \JsonSerializable {
			public function jsonSerialize() {
				return 42;
			}
		};
		$this->assertSame( 42, Redactor::redact( $scalar ) );
	}

	public function test_depth_guard_does_not_recurse_forever(): void {
		$data = array( 'leaf' => 'x' );
		for ( $i = 0; $i < 50; $i++ ) {
			$data = array( 'n' => $data );
		}
		$out = Redactor::redact( $data );
		$this->assertIsArray( $out );
		$this->assertSame( 50, substr_count( json_encode( $out ), '"n"' ) );
	}

	public function test_scalars_pass_through(): void {
		$this->assertSame( 5, Redactor::redact( 5 ) );
		$this->assertNull( Redactor::redact( null ) );
		$this->assertSame( 1.5, Redactor::redact( 1.5 ) );
	}

	public function test_error(): void {
		$err = new \WP_Error(
			'bad_thing',
			'Failed with sk-abcdefghijklmnopqrstuvwxyz',
			array(
				'status'  => 401,
				'api_key' => 'abc',
				'detail'  => 'Bearer abcdefgh12345678',
			)
		);
		$out = Redactor::error( $err );
		$this->assertSame( 'bad_thing', $out->get_error_code() );
		$this->assertStringNotContainsString( 'sk-abc', $out->get_error_message() );
		$data = $out->get_error_data();
		$this->assertSame( 401, $data['status'] );
		$this->assertSame( Redactor::MASK, $data['api_key'] );
		$this->assertStringNotContainsString( 'abcdefgh12345678', $data['detail'] );
	}
}
