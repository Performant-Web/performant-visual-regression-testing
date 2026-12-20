<?php
/**
 * The parts that change by themselves: pass 2 of a Before run (SPEC F4 step 4).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

/**
 * Two loads of the same page, one after the other, show which parts change with nothing changed on the site.
 * The page's own ignore list is not applied here.
 */
final class Stability {

	/**
	 * The keys that differ between two passes, and how many parts that is.
	 *
	 * @param array<string, mixed> $pass1     Decoded capture of pass 1.
	 * @param array<string, mixed> $pass2     Decoded capture of pass 2.
	 * @param int                  $tolerance Pixels.
	 * @return array{skip: array<int, string>, skipped: int}
	 */
	public static function skip( array $pass1, array $pass2, int $tolerance ): array {
		$skip = Comparer::changed_keys( $pass1, $pass2, $tolerance );
		return array(
			'skip'    => $skip,
			'skipped' => count( array_diff( $skip, array( Comparer::PAGE_KEY ) ) ),
		);
	}
}
