<?php
/**
 * Comparer: two captures to differences and a result (SPEC F5).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Comparer;
use WP_UnitTestCase;

/**
 * Covers Comparer on the lab's stored captures and on built ones.
 */
class ComparerTest extends WP_UnitTestCase {

	private function capture( string $name ): array {
		$json = file_get_contents( dirname( __DIR__ ) . '/fixtures/captures/' . $name . '.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return json_decode( $json, true );
	}

	/**
	 * Compare `lab-break-none` with a lab-break capture.
	 *
	 * @param string $mode     The lab switch value.
	 * @param array  $left_out Keys left out.
	 */
	private function broken( string $mode, array $left_out = array() ): array {
		return Comparer::compare( $this->capture( 'lab-break-none' ), $this->capture( 'lab-break-' . $mode ), $left_out, 2 );
	}

	private function kinds( array $result ): array {
		return array_column( $result['diff'], 'kind' );
	}

	private function of_kind( array $result, string $kind ): array {
		return array_values( array_filter( $result['diff'], static fn( $line ) => $line['kind'] === $kind ) );
	}

	private function part( string $key, int $above = -1, array $extra = array() ): array {
		return array_merge(
			array(
				'k'  => $key,
				'p'  => $above,
				'x'  => 0,
				'y'  => 0,
				'w'  => 100,
				'h'  => 100,
				'c'  => 'rgb(0, 0, 0)',
				'bg' => 'rgb(255, 255, 255)',
				'ff' => 'inter',
				'fs' => 16,
				'fw' => '400',
				'op' => 1,
			),
			$extra
		);
	}

	private function texted( string $key, string $text ): array {
		return $this->part(
			$key,
			-1,
			array(
				'tx' => $text,
				'tl' => strlen( $text ),
			)
		);
	}

	private function page( array $els, int $height = 1000 ): array {
		return array(
			'v'         => 1,
			'url'       => 'http://example.test/',
			'title'     => 'T',
			'docW'      => 1280,
			'docH'      => $height,
			'truncated' => false,
			'errors'    => array(),
			'failed'    => array(),
			'els'       => $els,
		);
	}

	private function result_of( array $result ): string {
		return Comparer::result( array( 'state' => 'ok' ), 'ok', $result['diff'] );
	}

	public function test_same_page_is_same(): void {
		$result = $this->broken( 'none' );
		$this->assertSame( 0, $result['count'] );
		$this->assertSame( 'same', $this->result_of( $result ) );
	}

	public function test_gone(): void {
		$result = $this->broken( 'gone' );
		$this->assertSame( 'changed', $this->result_of( $result ) );
		$removed = $this->of_kind( $result, 'removed' );
		$this->assertCount( 1, $removed );
		$this->assertSame( 'a.cta "Buy now"', $removed[0]['name'] );
		$this->assertSame( 0, $removed[0]['inside'] );
	}

	public function test_shift(): void {
		$result = $this->broken( 'shift' );
		$added  = $this->of_kind( $result, 'added' );
		$this->assertCount( 1, $added );
		$this->assertStringStartsWith( 'div.notice-bar', $added[0]['name'] );
		$moved = $this->of_kind( $result, 'moved' );
		$this->assertCount( 1, $moved );
		$this->assertSame( 40, $moved[0]['to'] );
		$size = $this->of_kind( $result, 'page_size' );
		$this->assertCount( 1, $size );
		$this->assertSame( 'height', $size[0]['prop'] );
		$this->assertSame( 1240, $size[0]['from'] );
		$this->assertSame( 1280, $size[0]['to'] );
	}

	public function test_css(): void {
		$result = $this->broken( 'css' );
		$this->assertSame( 'changed', $this->result_of( $result ) );
		$this->assertNotEmpty( array_merge( $this->of_kind( $result, 'resized' ), $this->of_kind( $result, 'restyled' ) ) );
	}

	public function test_error(): void {
		$result = $this->broken( 'error' );
		$errors = $this->of_kind( $result, 'script_error' );
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'lab boom', $errors[0]['to'] );
	}

	public function test_image(): void {
		$result = $this->broken( 'image' );
		$broken = $this->of_kind( $result, 'image_broken' );
		$this->assertCount( 1, $broken );
		$this->assertStringContainsString( 'missing.png', $broken[0]['to'] );
		$this->assertStringContainsString( 'w-logo-blue.png', $broken[0]['from'] );
		$this->assertSame( array(), $this->of_kind( $result, 'resized' ) );
	}

	public function test_text(): void {
		$result = $this->broken( 'text' );
		$this->assertSame( array( 'text' ), array_unique( $this->kinds( $result ) ) );
		$this->assertSame( 'text_only', $this->result_of( $result ) );
	}

	public function test_nudge_is_within_tolerance_and_nudge3_is_not(): void {
		$this->assertSame( 'same', $this->result_of( $this->broken( 'nudge' ) ) );
		$result = $this->broken( 'nudge3' );
		$this->assertSame( 'changed', $this->result_of( $result ) );
		$this->assertCount( 1, $this->of_kind( $result, 'moved' ) );
	}

	public function test_shaky_keys_and_left_out(): void {
		$one  = $this->capture( 'lab-shaky-1' );
		$two  = $this->capture( 'lab-shaky-2' );
		$keys = Comparer::changed_keys( $one, $two, 2 );
		$this->assertSame( array( '@page', 'main#content[1]>div#clock[1]', 'main#content[1]>div.promo[1]' ), $keys );
		$result = Comparer::compare( $one, $two, $keys, 2 );
		$this->assertSame( 'same', $this->result_of( $result ) );
		$this->assertSame( array(), Comparer::changed_keys( $this->capture( 'lab-stable' ), $this->capture( 'lab-stable' ), 2 ) );
	}

	public function test_empty_body_is_same(): void {
		$result = Comparer::compare( $this->page( array() ), $this->page( array() ), array(), 2 );
		$this->assertSame( 'same', $this->result_of( $result ) );
	}

	public function test_negative_x_compares_as_it_is(): void {
		$old = $this->page( array( $this->part( 'div[1]', -1, array( 'x' => -300 ) ) ) );
		$new = $this->page( array( $this->part( 'div[1]', -1, array( 'x' => -310 ) ) ) );
		$res = Comparer::compare( $old, $new, array(), 2 );
		$this->assertSame( 10, $res['diff'][0]['to'] );
		$new = $this->page( array( $this->part( 'div[1]', -1, array( 'x' => -301 ) ) ) );
		$this->assertSame( 0, Comparer::compare( $old, $new, array(), 2 )['count'] );
	}

	public function test_sibling_shift_lists_changed_neighbours(): void {
		$old = $this->page(
			array(
				$this->texted( 'div[1]', 'A' ),
				$this->texted( 'div[2]', 'B' ),
			)
		);
		$new = $this->page(
			array(
				$this->texted( 'div[1]', 'NEW' ),
				$this->texted( 'div[2]', 'A' ),
				$this->texted( 'div[3]', 'B' ),
			)
		);
		$res = Comparer::compare( $old, $new, array(), 2 );
		$this->assertSame( array( 'added', 'text', 'text' ), $this->kinds( $res ) );
	}

	public function test_outermost_removed_counts_inside_and_left_out_hides(): void {
		$old = $this->page(
			array(
				$this->part( 'div[1]' ),
				$this->part( 'div[1]>p[1]', 0 ),
				$this->part( 'div[1]>p[1]>b[1]', 1 ),
			)
		);
		$new = $this->page( array() );
		$res = Comparer::compare( $old, $new, array(), 2 );
		$this->assertSame( 1, $res['count'] );
		$this->assertSame( 2, $res['diff'][0]['inside'] );
		$this->assertSame( 0, Comparer::compare( $old, $new, array( 'div[1]' ), 2 )['count'] );
	}

	public function test_more_than_200_lines_are_cut_but_counted(): void {
		$old = array();
		for ( $i = 1; $i <= 250; $i++ ) {
			$old[] = $this->part( 'div[' . $i . ']' );
		}
		$res = Comparer::compare( $this->page( $old ), $this->page( array() ), array(), 2 );
		$this->assertSame( 250, $res['count'] );
		$this->assertCount( 200, $res['diff'] );
		$this->assertSame( 'div[1]', $res['diff'][0]['key'] );
	}

	public function test_resized_child_hides_resized_parent(): void {
		$old = $this->page( array( $this->part( 'div[1]' ), $this->part( 'div[1]>p[1]', 0 ) ) );
		$new = $this->page(
			array(
				$this->part( 'div[1]', -1, array( 'h' => 150 ) ),
				$this->part( 'div[1]>p[1]', 0, array( 'h' => 150 ) ),
			)
		);
		$res = Comparer::compare( $old, $new, array(), 2 );
		$this->assertSame( array( 'div[1]>p[1]' ), array_column( $res['diff'], 'key' ) );
	}

	public function test_parent_grown_by_a_left_out_child_is_not_listed(): void {
		$old = $this->page( array( $this->part( 'div[1]' ), $this->part( 'div[1]>p[1]', 0 ) ) );
		$new = $this->page(
			array(
				$this->part( 'div[1]', -1, array( 'h' => 150 ) ),
				$this->part( 'div[1]>p[1]', 0, array( 'h' => 150 ) ),
			)
		);
		$this->assertSame( 0, Comparer::compare( $old, $new, array( 'div[1]>p[1]' ), 2 )['count'] );
	}

	public function test_page_size_not_made_when_left_out(): void {
		$old = $this->page( array(), 1000 );
		$new = $this->page( array(), 1100 );
		$this->assertSame( 1, Comparer::compare( $old, $new, array(), 2 )['count'] );
		$this->assertSame( 0, Comparer::compare( $old, $new, array( '@page' ), 2 )['count'] );
	}

	public function test_results(): void {
		$ok   = array( 'state' => 'ok' );
		$line = array( 'kind' => 'removed' );
		$text = array( 'kind' => 'text' );
		foreach ( array( 'unreachable', 'http_error', 'timeout', 'blocked', 'off_site', 'redirected', 'not_marked', 'rejected' ) as $state ) {
			$this->assertSame( $state, Comparer::result( null, $state, array() ) );
			$this->assertSame( $state, Comparer::result( $ok, $state, array( $line ) ) );
		}
		$this->assertSame( 'no_before', Comparer::result( null, 'ok', array() ) );
		$this->assertSame( 'no_before', Comparer::result( array( 'state' => 'timeout' ), 'ok', array() ) );
		$this->assertSame( 'changed', Comparer::result( $ok, 'ok', array( $text, $line ) ) );
		$this->assertSame( 'text_only', Comparer::result( $ok, 'ok', array( $text ) ) );
		$this->assertSame( 'same', Comparer::result( $ok, 'ok', array() ) );
	}

	public function test_tolerance_is_clamped(): void {
		$this->assertSame( 2, Comparer::tolerance() );
		add_filter( 'perfvrt_tolerance', static fn() => 99 );
		$this->assertSame( 20, Comparer::tolerance() );
		remove_all_filters( 'perfvrt_tolerance' );
		add_filter( 'perfvrt_tolerance', static fn() => -4 );
		$this->assertSame( 0, Comparer::tolerance() );
		remove_all_filters( 'perfvrt_tolerance' );
	}

	public function test_big_capture_with_itself_is_same(): void {
		$big   = $this->capture( 'lab-big' );
		$start = microtime( true );
		$res   = Comparer::compare( $big, $big, array(), 2 );
		$took  = microtime( true ) - $start;
		fwrite( STDERR, sprintf( "\nComparer: %d parts against %d took %.3f s\n", count( $big['els'] ), count( $big['els'] ), $took ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$this->assertSame( 'same', $this->result_of( $res ) );
		$this->assertLessThan( 2.0, $took );
	}
}
