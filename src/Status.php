<?php
/**
 * The words for each stored result (SPEC F5's result table).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

/**
 * Label and fix for a result. The Pages tab, the Results tab and the status header all use these.
 */
final class Status {

	/**
	 * Result to the address of its guide ("Learn more"). Empty until the guides exist; a result with no address shows no link.
	 *
	 * @var array<string, string>
	 */
	public const GUIDES = array();

	/**
	 * The results, in the order of F5's table.
	 */
	public const RESULTS = array( 'unreachable', 'http_error', 'timeout', 'blocked', 'off_site', 'redirected', 'not_marked', 'rejected', 'no_before', 'changed', 'text_only', 'same' );

	/**
	 * A page's result: the earliest of its widths' results in F5's table.
	 *
	 * @param string[] $width_results The results of the page's widths.
	 */
	public static function page_result( array $width_results ): string {
		foreach ( self::RESULTS as $result ) {
			if ( in_array( $result, $width_results, true ) ) {
				return $result;
			}
		}
		return 'same';
	}

	/**
	 * The short label of a result.
	 *
	 * @param string   $result A stored result or capture state.
	 * @param int|null $status The HTTP status, for http_error and rejected.
	 */
	public static function label( string $result, ?int $status = null ): string {
		switch ( $result ) {
			case 'unreachable':
				return __( 'Did not load', 'performant-visual-regression-testing' );
			case 'http_error':
				/* translators: %d: the HTTP status the page answered with. */
				return sprintf( __( 'Error %d', 'performant-visual-regression-testing' ), (int) $status );
			case 'timeout':
				return __( 'Too slow', 'performant-visual-regression-testing' );
			case 'blocked':
				return __( 'Framing blocked', 'performant-visual-regression-testing' );
			case 'off_site':
				return __( 'Other address', 'performant-visual-regression-testing' );
			case 'redirected':
				return __( 'Redirects', 'performant-visual-regression-testing' );
			case 'not_marked':
				return __( 'No check mode', 'performant-visual-regression-testing' );
			case 'rejected':
				return __( 'Not saved', 'performant-visual-regression-testing' );
			case 'no_before':
				return __( 'No Before', 'performant-visual-regression-testing' );
			case 'changed':
				return __( 'Changed', 'performant-visual-regression-testing' );
			case 'text_only':
				return __( 'Wording only', 'performant-visual-regression-testing' );
			case 'same':
				return __( 'Same', 'performant-visual-regression-testing' );
		}
		return '';
	}

	/**
	 * What the owner can do about a result. Empty when there is nothing to do.
	 *
	 * @param string   $result A stored result or capture state.
	 * @param int|null $status The HTTP status, for http_error and rejected.
	 */
	public static function fix( string $result, ?int $status = null ): string {
		switch ( $result ) {
			case 'unreachable':
				return __( 'Your browser could not reach this page. Open it in a new tab to see why.', 'performant-visual-regression-testing' );
			case 'http_error':
				/* translators: %d: the HTTP status the page answered with. */
				return sprintf( __( 'The page answered with error %d. Open it to see the message. If it started after an update, look first at what was updated (listed above).', 'performant-visual-regression-testing' ), (int) $status );
			case 'timeout':
				return __( 'The page did not finish loading in 30 seconds.', 'performant-visual-regression-testing' );
			case 'blocked':
				return __( "This site tells browsers not to show its pages in a frame, so they can't be checked here. A security plugin or the server sets that header; the values SAMEORIGIN and frame-ancestors 'self' allow the check.", 'performant-visual-regression-testing' );
			case 'off_site':
				return __( "This page is served from a different address than your dashboard, so your browser won't let the check read it.", 'performant-visual-regression-testing' );
			case 'redirected':
				return __( 'This address sends visitors on to another address, and the check does not follow it. Remove it and watch the address it ends at.', 'performant-visual-regression-testing' );
			case 'not_marked':
				return __( "The page came back without the check's marker. A page cache that ignores the extra part of the address, or a theme that doesn't call wp_head, causes this.", 'performant-visual-regression-testing' );
			case 'rejected':
				/* translators: %d: the error status, 400 or 413. */
				return sprintf( __( "This page's capture was refused when it was saved (error %d), so it was not compared. The other pages are not affected. Use Copy diagnostics when you report this.", 'performant-visual-regression-testing' ), (int) $status );
			case 'no_before':
				return __( 'Take the Before for this page first.', 'performant-visual-regression-testing' );
			case 'changed':
				return __( 'Review the differences. If they are what you expect, accept them as the new Before.', 'performant-visual-regression-testing' );
		}
		return '';
	}

	/**
	 * The "Learn more" link for a result, or an empty string when it has no guide.
	 *
	 * @param string $result A stored result.
	 */
	public static function learn_more( string $result ): string {
		$address = self::guides()[ $result ] ?? '';
		if ( '' === $address ) {
			return '';
		}
		return '<a href="' . esc_url( $address ) . '" target="_blank" rel="noopener">' . esc_html__( 'Learn more', 'performant-visual-regression-testing' ) . '</a>';
	}

	/**
	 * The guide map (a method so a later version, or a filter, can fill it).
	 *
	 * @return array<string, string>
	 */
	private static function guides(): array {
		return self::GUIDES;
	}
}
