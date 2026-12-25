<?php
/**
 * Widths: known widths, sizes, the site's list and a page's list.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Widths;
use WP_UnitTestCase;

/**
 * Tests for the Widths class.
 *
 * @covers \Performant\VisualRegression\Widths
 */
class WidthsTest extends WP_UnitTestCase {

	public function tear_down(): void {
		delete_option( 'perfvrt_settings' );
		remove_all_filters( 'perfvrt_widths' );
		parent::tear_down();
	}

	public function test_defaults(): void {
		$this->assertSame( array( 'desktop', 'phone' ), Widths::site() );
		$this->assertSame(
			array(
				'desktop' => 1280,
				'tablet'  => 768,
				'phone'   => 390,
			),
			Widths::sizes()
		);
	}

	public function test_site_reads_the_option_in_all_order(): void {
		update_option( 'perfvrt_settings', array( 'widths' => array( 'phone' ) ) );
		$this->assertSame( array( 'phone' ), Widths::site() );
		update_option( 'perfvrt_settings', array( 'widths' => array( 'phone', 'tablet', 'desktop' ) ) );
		$this->assertSame( array( 'desktop', 'tablet', 'phone' ), Widths::site() );
	}

	public function test_unknown_names_dropped_and_all_unknown_falls_back(): void {
		update_option( 'perfvrt_settings', array( 'widths' => array( 'watch', 'phone' ) ) );
		$this->assertSame( array( 'phone' ), Widths::site() );
		update_option( 'perfvrt_settings', array( 'widths' => array( 'watch' ) ) );
		$this->assertSame( array( 'desktop', 'phone' ), Widths::site() );
		update_option( 'perfvrt_settings', 'nonsense' );
		$this->assertSame( array( 'desktop', 'phone' ), Widths::site() );
	}

	public function test_tablet_filter_value_is_replaced_when_out_of_range(): void {
		foreach ( array(
			100  => 768,
			2500 => 768,
			900  => 900,
			'x'  => 768,
		) as $in => $out ) {
			add_filter( 'perfvrt_widths', static fn( $px ) => array_merge( $px, array( 'tablet' => $in ) ) );
			$this->assertSame( $out, Widths::sizes()['tablet'] );
			remove_all_filters( 'perfvrt_widths' );
		}
	}

	public function test_desktop_is_clamped(): void {
		add_filter( 'perfvrt_widths', static fn( $px ) => array_merge( $px, array( 'desktop' => 100 ) ) );
		$this->assertSame( 320, Widths::sizes()['desktop'] );
	}

	public function test_for_page(): void {
		$this->assertSame( array( 'desktop', 'phone' ), Widths::for_page( array() ) );
		$this->assertSame( array( 'tablet' ), Widths::for_page( array( 'widths' => array( 'tablet' ) ) ) );
		$this->assertSame( array( 'desktop', 'phone' ), Widths::for_page( array( 'widths' => array() ) ) );
	}

	public function test_label(): void {
		$this->assertSame( 'Desktop', Widths::label( 'desktop' ) );
		$this->assertSame( 'Tablet', Widths::label( 'tablet' ) );
		$this->assertSame( 'Phone', Widths::label( 'phone' ) );
	}
}
