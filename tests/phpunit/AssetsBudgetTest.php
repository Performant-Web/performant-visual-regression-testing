<?php
/**
 * The size budget of our scripts and style, as the browser receives them (gzipped).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Covers SPEC §10 (Scripts and styles): on our screen only, `runner.js`, `frame.js`,
 * `collector.js` and `map.js` together 15 KB or less, our style 3 KB or less, gzipped.
 */
class AssetsBudgetTest extends TestCase {

	const SCRIPT_LIMIT = 15360; // 15 KB.
	const STYLE_LIMIT  = 3072;  // 3 KB.

	/**
	 * The four scripts of §10, in the order they are concatenated for the measure.
	 */
	const SCRIPTS = array( 'collector.js', 'frame.js', 'runner.js', 'map.js' );

	public function test_our_scripts_are_within_the_budget(): void {
		$contents = '';
		foreach ( self::SCRIPTS as $file ) {
			$contents .= self::read( $file );
		}

		$size = strlen( gzencode( $contents, 9 ) );

		$this->assertLessThanOrEqual(
			self::SCRIPT_LIMIT,
			$size,
			sprintf( 'Scripts gzipped: %d bytes, budget %d bytes (SPEC §10).', $size, self::SCRIPT_LIMIT )
		);
	}

	public function test_our_style_is_within_the_budget(): void {
		$size = strlen( gzencode( self::read( 'screen.css' ), 9 ) );

		$this->assertLessThanOrEqual(
			self::STYLE_LIMIT,
			$size,
			sprintf( 'Style gzipped: %d bytes, budget %d bytes (SPEC §10).', $size, self::STYLE_LIMIT )
		);
	}

	/**
	 * Reads an asset. A missing file fails the test, so a rename cannot shrink the measure silently.
	 *
	 * @param string $file The file name under assets/.
	 */
	private static function read( string $file ): string {
		$path = dirname( __DIR__, 2 ) . '/assets/' . $file;
		self::assertFileExists( $path );

		return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
	}
}
