<?php
/**
 * Checks a posted capture against SPEC F3's shape and limits.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

use WP_Error;

/**
 * A posted capture is untrusted input (SPEC §13): check it whole, refuse what is outside the limits, never cut it.
 * Pure: no database, no WordPress state.
 */
final class CaptureSchema {

	public const MAX_BYTES  = 524288;
	public const MAX_PARTS  = 1500;
	public const MAX_ERRORS = 20;
	public const MAX_FAILED = 50;

	private const TOP_KEYS      = array( 'v', 'url', 'title', 'docW', 'docH', 'truncated', 'errors', 'failed', 'els' );
	private const PART_REQUIRED = array( 'k', 'p', 'x', 'y', 'w', 'h', 'c', 'bg', 'ff', 'fs', 'fw', 'op' );
	private const PART_OPTIONAL = array( 'tx', 'tl', 'src', 'ok' );

	/**
	 * Check a capture string.
	 *
	 * @param string $json The capture as the runner posted it.
	 * @return array<string, mixed>|WP_Error The decoded capture, or an error.
	 */
	public static function check( string $json ) {
		if ( strlen( $json ) > self::MAX_BYTES ) {
			return new WP_Error( 'perfvrt_too_large', 'The capture is too large.', array( 'status' => 413 ) );
		}
		$capture = json_decode( $json, true, 8 );
		if ( ! is_array( $capture ) ) {
			return self::bad( 'not a JSON object' );
		}
		$reason = self::top_level( $capture );
		return null === $reason ? $capture : self::bad( $reason );
	}

	/**
	 * Build the 400 error.
	 *
	 * @param string $reason Short English reason.
	 */
	private static function bad( string $reason ): WP_Error {
		return new WP_Error(
			'perfvrt_bad_capture',
			'The capture is not valid.',
			array(
				'status' => 400,
				'reason' => $reason,
			)
		);
	}

	/**
	 * Check the top-level keys and values.
	 *
	 * @param array<string, mixed> $c Decoded capture.
	 * @return string|null Reason, or null when valid.
	 */
	private static function top_level( array $c ): ?string {
		$keys = array_keys( $c );
		if ( count( array_diff( $keys, self::TOP_KEYS ) ) || count( array_diff( self::TOP_KEYS, $keys ) ) ) {
			return 'keys must be exactly ' . implode( ', ', self::TOP_KEYS );
		}
		$checks = array(
			'v'         => 1 === $c['v'],
			'url'       => self::str( $c['url'], 2000 ),
			'title'     => self::str( $c['title'], 200 ),
			'docW'      => is_int( $c['docW'] ) && $c['docW'] >= 0,
			'docH'      => is_int( $c['docH'] ) && $c['docH'] >= 0,
			'truncated' => is_bool( $c['truncated'] ),
		);
		foreach ( $checks as $name => $ok ) {
			if ( ! $ok ) {
				return $name . ': invalid';
			}
		}
		$reason = self::messages( 'errors', $c['errors'], self::MAX_ERRORS ) ?? self::messages( 'failed', $c['failed'], self::MAX_FAILED );
		return $reason ?? self::parts( $c['els'] );
	}

	/**
	 * Check a list of short strings.
	 *
	 * @param string $name  Key name.
	 * @param mixed  $items  Value.
	 * @param int    $limit Most entries.
	 * @return string|null Reason, or null.
	 */
	private static function messages( string $name, $items, int $limit ): ?string {
		if ( ! self::is_list( $items ) ) {
			return $name . ': must be a list';
		}
		if ( count( $items ) > $limit ) {
			return $name . ': too many entries';
		}
		foreach ( $items as $i => $text ) {
			if ( ! self::str( $text, 300 ) ) {
				return $name . '[' . $i . ']: must be a string of at most 300 characters';
			}
		}
		return null;
	}

	/**
	 * Check the parts.
	 *
	 * @param mixed $els Value.
	 * @return string|null Reason, or null.
	 */
	private static function parts( $els ): ?string {
		if ( ! self::is_list( $els ) ) {
			return 'els: must be a list';
		}
		foreach ( $els as $i => $part ) {
			if ( $i >= self::MAX_PARTS ) {
				return 'els[' . $i . ']: too many parts';
			}
			$reason = self::part( $part, $i );
			if ( null !== $reason ) {
				return 'els[' . $i . ']: ' . $reason;
			}
		}
		return null;
	}

	/**
	 * Check one part.
	 *
	 * @param mixed $p     Value.
	 * @param int   $index Its position.
	 * @return string|null Reason, or null.
	 */
	private static function part( $p, int $index ): ?string {
		if ( ! is_array( $p ) ) {
			return 'must be an object';
		}
		$keys = array_keys( $p );
		if ( count( array_diff( self::PART_REQUIRED, $keys ) ) ) {
			return 'missing a required key';
		}
		if ( count( array_diff( $keys, self::PART_REQUIRED, self::PART_OPTIONAL ) ) ) {
			return 'unknown key';
		}
		// isset() treats a present null as absent, so presence is tested with array_key_exists().
		if ( array_key_exists( 'tx', $p ) !== array_key_exists( 'tl', $p ) || array_key_exists( 'src', $p ) !== array_key_exists( 'ok', $p ) ) {
			return 'tx needs tl, and src needs ok';
		}
		$checks = array(
			'k'   => self::str( $p['k'], 310 ) && '' !== $p['k'],
			'p'   => is_int( $p['p'] ) && $p['p'] >= -1 && $p['p'] < $index,
			'x'   => is_int( $p['x'] ),
			'y'   => is_int( $p['y'] ),
			'w'   => is_int( $p['w'] ),
			'h'   => is_int( $p['h'] ),
			'c'   => self::str( $p['c'], 50 ),
			'bg'  => self::str( $p['bg'], 50 ),
			'ff'  => self::str( $p['ff'], 100 ),
			'fs'  => self::num( $p['fs'], 0 ),
			'fw'  => self::str( $p['fw'], 10 ),
			'op'  => self::num( $p['op'], 0, 1 ),
			'tx'  => ! array_key_exists( 'tx', $p ) || self::str( $p['tx'], 60 ),
			'tl'  => ! array_key_exists( 'tl', $p ) || ( is_int( $p['tl'] ) && $p['tl'] >= 0 ),
			'src' => ! array_key_exists( 'src', $p ) || self::str( $p['src'], 200 ),
			'ok'  => ! array_key_exists( 'ok', $p ) || is_bool( $p['ok'] ),
		);
		foreach ( $checks as $name => $ok ) {
			if ( ! $ok ) {
				return $name . ': invalid';
			}
		}
		return null;
	}

	/**
	 * Is it a string of at most $max characters?
	 *
	 * @param mixed $v   Value.
	 * @param int   $max Most characters.
	 */
	private static function str( $v, int $max ): bool {
		return is_string( $v ) && mb_strlen( $v, 'UTF-8' ) <= $max;
	}

	/**
	 * Is it a number in range?
	 *
	 * @param mixed    $v   Value.
	 * @param int      $min Least.
	 * @param int|null $max Most, if any.
	 */
	private static function num( $v, int $min, ?int $max = null ): bool {
		return ( is_int( $v ) || is_float( $v ) ) && $v >= $min && ( null === $max || $v <= $max );
	}

	/**
	 * Is it a JSON array (a list, not an object)?
	 *
	 * @param mixed $v Value.
	 */
	private static function is_list( $v ): bool {
		return is_array( $v ) && ( array() === $v || array_keys( $v ) === range( 0, count( $v ) - 1 ) );
	}
}
