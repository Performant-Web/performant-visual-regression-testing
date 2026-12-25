<?php
/**
 * Which widths exist, at what pixel size, and which are in use for the site and for one page (SPEC §9 v0.2).
 *
 * Reads only the options it is given; no database access beyond that, and no hooks of its own.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

defined( 'ABSPATH' ) || exit;

/**
 * The widths: known names, pixel sizes, the site's list and a page's list.
 */
final class Widths {

	/** Every known width, largest first (a run's items go in this order). */
	public const ALL = array( 'desktop', 'tablet', 'phone' );

	private const DEFAULT_PX = array(
		'desktop' => 1280,
		'tablet'  => 768,
		'phone'   => 390,
	);

	/** What a site checks when it has chosen nothing (as in v0.1). */
	private const DEFAULT_USE = array( 'desktop', 'phone' );

	/**
	 * The pixel size of every known width, with the `perfvrt_widths` filter applied.
	 *
	 * @return array<string, int>
	 */
	public static function sizes(): array {
		$px  = apply_filters( 'perfvrt_widths', self::DEFAULT_PX );
		$px  = is_array( $px ) ? $px : self::DEFAULT_PX;
		$out = array();
		foreach ( self::ALL as $width ) {
			$value = $px[ $width ] ?? self::DEFAULT_PX[ $width ];
			if ( 'tablet' === $width ) {
				$out[ $width ] = self::valid_tablet( $value ) ? (int) $value : self::DEFAULT_PX['tablet'];
				continue;
			}
			$out[ $width ] = max( 320, min( 2000, (int) $value ) );
		}
		return $out;
	}

	/**
	 * The widths in use for the site, in ALL order.
	 *
	 * @return string[]
	 */
	public static function site(): array {
		$settings = get_option( 'perfvrt_settings', array() );
		$list     = self::known( is_array( $settings ) ? ( $settings['widths'] ?? null ) : null );
		return array() === $list ? self::DEFAULT_USE : $list;
	}

	/**
	 * The widths in use for one page: its own list when it has one, else the site's.
	 *
	 * @param array<string, mixed> $page The page record.
	 * @return string[]
	 */
	public static function for_page( array $page ): array {
		$own = self::known( $page['widths'] ?? null );
		return array() === $own ? self::site() : $own;
	}

	/**
	 * A page's own list, in ALL order; empty when it has none.
	 *
	 * @param array<string, mixed> $page The page record.
	 * @return string[]
	 */
	public static function own( array $page ): array {
		return self::known( $page['widths'] ?? null );
	}

	/**
	 * The word for a width.
	 *
	 * @param string $width The width.
	 */
	public static function label( string $width ): string {
		switch ( $width ) {
			case 'phone':
				return __( 'Phone', 'performant-visual-regression-testing' );
			case 'tablet':
				return __( 'Tablet', 'performant-visual-regression-testing' );
			default:
				return __( 'Desktop', 'performant-visual-regression-testing' );
		}
	}

	/**
	 * Keep the known names of a list, in ALL order.
	 *
	 * @param mixed $stored A stored list.
	 * @return string[]
	 */
	private static function known( $stored ): array {
		return is_array( $stored ) ? array_values( array_intersect( self::ALL, $stored ) ) : array();
	}

	/**
	 * Whether a filtered tablet value is an integer from 320 to 2,000.
	 *
	 * @param mixed $value The value.
	 */
	private static function valid_tablet( $value ): bool {
		if ( is_string( $value ) && preg_match( '/^\d+$/', $value ) ) {
			$value = (int) $value;
		}
		return is_int( $value ) && $value >= 320 && $value <= 2000;
	}
}
