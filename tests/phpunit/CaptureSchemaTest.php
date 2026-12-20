<?php
/**
 * CaptureSchema: a posted capture against F3's shape and limits.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\CaptureSchema;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers CaptureSchema::check().
 */
class CaptureSchemaTest extends WP_UnitTestCase {

	private function part( array $extra = array() ): array {
		$base = array(
			'k'  => 'div',
			'p'  => -1,
			'x'  => 0,
			'y'  => -5,
			'w'  => 10,
			'h'  => 10,
			'c'  => 'rgb(0,0,0)',
			'bg' => 'rgb(255,255,255)',
			'ff' => 'Arial',
			'fs' => 16,
			'fw' => '400',
			'op' => 1,
		);
		return array_merge( $base, $extra );
	}

	private function text_part(): array {
		return $this->part(
			array(
				'tx' => 'Hello',
				'tl' => 5,
			)
		);
	}

	private function img_part(): array {
		return $this->part(
			array(
				'k'   => 'div>img',
				'p'   => 0,
				'src' => '/a.png',
				'ok'  => true,
			)
		);
	}

	private function capture( array $over = array() ): array {
		$base = array(
			'v'         => 1,
			'url'       => 'https://example.com/',
			'title'     => 'Home',
			'docW'      => 1280,
			'docH'      => 900,
			'truncated' => false,
			'errors'    => array(),
			'failed'    => array(),
			'els'       => array( $this->text_part(), $this->img_part() ),
		);
		return array_merge( $base, $over );
	}

	private function assert_refused( $json, string $code, int $status ): void {
		$r = CaptureSchema::check( is_array( $json ) ? wp_json_encode( $json ) : $json );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( $code, $r->get_error_code() );
		$this->assertSame( $status, $r->get_error_data()['status'] );
	}

	private function bad( array $capture ): void {
		$this->assert_refused( $capture, 'perfvrt_bad_capture', 400 );
	}

	private function padded( int $bytes ): string {
		$json = wp_json_encode( $this->capture( array( 'title' => '' ) ) );
		return $json . str_repeat( ' ', $bytes - strlen( $json ) );
	}

	public function test_valid_capture_decodes() {
		$c = $this->capture();
		$this->assertSame( $c, CaptureSchema::check( wp_json_encode( $c ) ) );
	}

	public function test_size_limit() {
		$this->assert_refused( str_repeat( 'a', 600000 ), 'perfvrt_too_large', 413 );
		$this->assertIsArray( CaptureSchema::check( $this->padded( 524288 ) ) );
		$this->assert_refused( $this->padded( 524289 ), 'perfvrt_too_large', 413 );
	}

	public function test_invalid_json_and_values() {
		$this->assert_refused( '{nope', 'perfvrt_bad_capture', 400 );
		$this->bad( $this->capture( array( 'v' => 2 ) ) );
		$this->bad( $this->capture( array( 'extra' => 1 ) ) );
		$this->bad( $this->capture( array( 'errors' => array_fill( 0, 21, 'e' ) ) ) );
		$this->bad( $this->capture( array( 'failed' => array_fill( 0, 51, 'e' ) ) ) );
		$this->bad( $this->capture( array( 'errors' => array( str_repeat( 'a', 301 ) ) ) ) );
	}

	public function test_els_limits() {
		$this->bad( $this->capture( array( 'els' => (object) array( 'a' => $this->part() ) ) ) );
		$this->assertIsArray( CaptureSchema::check( wp_json_encode( $this->capture( array( 'els' => array_fill( 0, 1500, $this->part() ) ) ) ) ) );
		$r = CaptureSchema::check( wp_json_encode( $this->capture( array( 'els' => array_fill( 0, 1501, $this->part() ) ) ) ) );
		$this->assertSame( 'els[1500]: too many parts', $r->get_error_data()['reason'] );
	}

	public function test_bad_parts() {
		$long  = str_repeat( 'a', 311 );
		$cases = array(
			array( 'k' => $long ),
			array( 'tx' => str_repeat( 'a', 61 ) ) + array( 'tl' => 61 ),
			array( 'src' => str_repeat( 'a', 201 ) ) + array( 'ok' => true ),
			array( 'unknown' => 1 ),
			array( 'tx' => 'a' ),
			array( 'src' => 'a' ),
			array( 'p' => 0 ),
			array( 'op' => 1.5 ),
		);
		foreach ( $cases as $extra ) {
			$this->bad( $this->capture( array( 'els' => array( $this->part( $extra ) ) ) ) );
		}
	}

	public function test_null_optional_keys_are_refused() {
		// A present null is not an absent key: each must fail its own type check.
		$cases = array(
			array(
				'tx' => null,
				'tl' => null,
			),
			array(
				'src' => null,
				'ok'  => null,
			),
			array(
				'tx' => null,
				'tl' => 5,
			),
			array(
				'tx' => 'Hello',
				'tl' => null,
			),
			array(
				'src' => null,
				'ok'  => true,
			),
			array(
				'src' => '/a.png',
				'ok'  => null,
			),
		);
		foreach ( $cases as $extra ) {
			$this->bad( $this->capture( array( 'els' => array( $this->part( $extra ) ) ) ) );
		}
	}

	public function test_lengths_are_characters() {
		$part = $this->part(
			array(
				'k'  => str_repeat( 'é', 310 ),
				'tx' => str_repeat( '日', 60 ),
				'tl' => 60,
			)
		);
		$this->assertIsArray( CaptureSchema::check( wp_json_encode( $this->capture( array( 'els' => array( $part ) ) ) ) ) );
	}
}
