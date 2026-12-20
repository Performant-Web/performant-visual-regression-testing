<?php
/**
 * Stability: the parts that change by themselves (F4 step 4).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Stability;
use WP_UnitTestCase;

/**
 * Covers Stability on the lab's stored captures.
 */
class StabilityTest extends WP_UnitTestCase {

	private function capture( string $name ): array {
		$json = file_get_contents( dirname( __DIR__ ) . '/fixtures/captures/' . $name . '.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return json_decode( $json, true );
	}

	public function test_shaky_lists_clock_promo_and_page(): void {
		$r = Stability::skip( $this->capture( 'lab-shaky-1' ), $this->capture( 'lab-shaky-2' ), 2 );
		$this->assertSame( array( '@page', 'main#content[1]>div#clock[1]', 'main#content[1]>div.promo[1]' ), $r['skip'] );
		$this->assertSame( 2, $r['skipped'] );
	}

	public function test_stable_lists_nothing(): void {
		$r = Stability::skip( $this->capture( 'lab-stable' ), $this->capture( 'lab-stable' ), 2 );
		$this->assertSame( array(), $r['skip'] );
		$this->assertSame( 0, $r['skipped'] );
	}
}
