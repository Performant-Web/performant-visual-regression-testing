<?php
/**
 * Compares two captures (SPEC F5, "Comparing").
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

/**
 * Two decoded captures in, ordered differences and a result out. Pure: no database, no requests.
 */
final class Comparer {

	public const MAX_LINES = 200;
	public const PAGE_KEY  = '@page';

	private const STYLE_PROPS = array( 'c', 'bg', 'ff', 'fs', 'fw', 'op' );
	private const BAD_STATES  = array( 'unreachable', 'http_error', 'timeout', 'blocked', 'off_site', 'redirected', 'not_marked', 'rejected' );

	/**
	 * The tolerance in pixels: filter `perfvrt_tolerance`, 0 to 20.
	 */
	public static function tolerance(): int {
		return max( 0, min( 20, (int) apply_filters( 'perfvrt_tolerance', 2 ) ) );
	}

	/**
	 * Compare the Before with a new capture.
	 *
	 * @param array<string, mixed> $before    Decoded Before capture.
	 * @param array<string, mixed> $now       Decoded new capture.
	 * @param array<int, string>   $left_out  Keys left out (the Before's skip list and the page's ignore list).
	 * @param int                  $tolerance Pixels.

	 * @return array{diff: array<int, array<string, mixed>>, count: int}
	 */
	public static function compare( array $before, array $now, array $left_out, int $tolerance ): array {
		$ctx   = self::context( $before, $now, $left_out );
		$lines = array_merge(
			self::list_changes( 'script_error', (array) $before['errors'], (array) $now['errors'] ),
			self::list_changes( 'file_failed', (array) $before['failed'], (array) $now['failed'] ),
			self::images( $ctx ),
			self::unmatched( $ctx, 'removed' ),
			self::unmatched( $ctx, 'added' ),
			self::resized( $ctx, $tolerance ),
			self::restyled( $ctx ),
			self::moved( $ctx, $tolerance ),
			self::page_size( $before, $now, $left_out, $tolerance ),
			self::text( $ctx )
		);
		return array(
			'diff'  => array_slice( $lines, 0, self::MAX_LINES ),
			'count' => count( $lines ),
		);
	}

	/**
	 * The result of one page at one width: the first line of F5's table that applies.
	 *
	 * @param array<string, mixed>|null        $before_row The Before's row (needs `state`), or null.
	 * @param string                           $state      The new capture's state.
	 * @param array<int, array<string, mixed>> $diff_lines The stored differences.
	 */
	public static function result( ?array $before_row, string $state, array $diff_lines ): string {
		if ( in_array( $state, self::BAD_STATES, true ) ) {
			return $state;
		}
		if ( null === $before_row || 'ok' !== ( $before_row['state'] ?? '' ) ) {
			return 'no_before';
		}
		if ( array() === $diff_lines ) {
			return 'same';
		}
		foreach ( $diff_lines as $line ) {
			if ( 'text' !== $line['kind'] ) {
				return 'changed';
			}
		}
		return 'text_only';
	}

	/**
	 * Keys of the parts that differ between two captures in any way F5 would list, for Stability.
	 *
	 * @param array<string, mixed> $a         One capture.
	 * @param array<string, mixed> $b         The other.
	 * @param int                  $tolerance Pixels.

	 * @return array<int, string>
	 */
	public static function changed_keys( array $a, array $b, int $tolerance ): array {
		$ctx  = self::context( $a, $b, array() );
		$keys = array();
		foreach ( array_merge( array_keys( $ctx['b'] ), array_keys( $ctx['n'] ) ) as $key ) {
			if ( ! isset( $ctx['b'][ $key ], $ctx['n'][ $key ] ) ) {
				$keys[ $key ] = true;
			}
		}
		$lines = array_merge( self::images( $ctx ), self::resized( $ctx, $tolerance ), self::restyled( $ctx ), self::text( $ctx ) );
		foreach ( $lines as $line ) {
			$keys[ $line['key'] ] = true;
		}
		foreach ( self::pairs( $ctx ) as list( $old, $fresh ) ) {
			if ( self::moved_pair( $old, $fresh, $tolerance ) ) {
				$keys[ $old['k'] ] = true;
			}
		}
		if ( abs( (int) $a['docH'] - (int) $b['docH'] ) > $tolerance || abs( (int) $a['docW'] - (int) $b['docW'] ) > $tolerance ) {
			$keys[ self::PAGE_KEY ] = true;
		}
		$list = array_map( 'strval', array_keys( $keys ) );
		sort( $list, SORT_STRING );
		return $list;
	}

	/**
	 * Is a matched pair of the same size, and moved by more than the tolerance?
	 *
	 * @param array<string, mixed> $old       Before part.
	 * @param array<string, mixed> $fresh     New part.
	 * @param int                  $tolerance Pixels.
	 */
	private static function moved_pair( array $old, array $fresh, int $tolerance ): bool {
		return ! self::size_differs( $old, $fresh, $tolerance ) && self::moved_by( $old, $fresh ) > $tolerance;
	}

	/**
	 * Index both captures by key and work out which parts are left out.
	 *
	 * @param array<string, mixed> $before   Before.
	 * @param array<string, mixed> $now      New.
	 * @param array<int, string>   $left_out Keys left out.

	 * @return array<string, mixed>
	 */
	private static function context( array $before, array $now, array $left_out ): array {
		$set = array_flip( $left_out );
		$b   = self::index( (array) $before['els'] );
		$n   = self::index( (array) $now['els'] );
		return array(
			'b'     => $b,
			'n'     => $n,
			'bl'    => (array) $before['els'],
			'nl'    => (array) $now['els'],
			'out_b' => self::left_out_flags( (array) $before['els'], $set ),
			'out_n' => self::left_out_flags( (array) $now['els'], $set ),
			'idx_b' => self::positions( (array) $before['els'] ),
			'idx_n' => self::positions( (array) $now['els'] ),
		);
	}

	/**
	 * Parts by key (the first of a repeated key wins).
	 *
	 * @param array<int, array<string, mixed>> $els Parts.

	 * @return array<string, array<string, mixed>>
	 */
	private static function index( array $els ): array {
		$map = array();
		foreach ( $els as $part ) {
			$map[ $part['k'] ] ??= $part;
		}
		return $map;
	}

	/**
	 * Index of the first part with each key.
	 *
	 * @param array<int, array<string, mixed>> $els Parts.

	 * @return array<string, int>
	 */
	private static function positions( array $els ): array {
		$map = array();
		foreach ( $els as $i => $part ) {
			$map[ $part['k'] ] ??= $i;
		}
		return $map;
	}

	/**
	 * For each part by index: is it, or any part above it, in the left-out set? Parents come before children.
	 *
	 * @param array<int, array<string, mixed>> $els Parts.
	 * @param array<string, mixed>             $set Left-out keys as array keys.

	 * @return array<int, bool>
	 */
	private static function left_out_flags( array $els, array $set ): array {
		$flags = array();
		foreach ( $els as $i => $part ) {
			$above       = $part['p'] >= 0 && $flags[ $part['p'] ];
			$flags[ $i ] = $above || isset( $set[ $part['k'] ] );
		}
		return array_values( $flags );
	}

	/**
	 * Is a matched part left out in either capture?
	 *
	 * @param array<string, mixed> $ctx Context.
	 * @param string               $key Part key.
	 */
	private static function is_out( array $ctx, string $key ): bool {
		return $ctx['out_b'][ $ctx['idx_b'][ $key ] ] || $ctx['out_n'][ $ctx['idx_n'][ $key ] ];
	}

	/**
	 * Matched parts that are not left out, in the Before's order, as pairs.
	 *
	 * @param array<string, mixed> $ctx Context.

	 * @return array<int, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	private static function pairs( array $ctx ): array {
		$pairs = array();
		foreach ( $ctx['bl'] as $i => $old ) {
			$key = $old['k'];
			if ( $ctx['idx_b'][ $key ] === $i && isset( $ctx['n'][ $key ] ) && ! self::is_out( $ctx, $key ) ) {
				$pairs[] = array( $old, $ctx['n'][ $key ] );
			}
		}
		return $pairs;
	}

	/**
	 * One line.
	 *
	 * @param string               $kind   Kind.
	 * @param array<string, mixed> $fields Fields to set.

	 * @return array<string, mixed>
	 */
	private static function line( string $kind, array $fields ): array {
		return array_merge(
			array(
				'kind'   => $kind,
				'key'    => null,
				'name'   => null,
				'prop'   => null,
				'from'   => null,
				'to'     => null,
				'inside' => null,
			),
			$fields
		);
	}

	/**
	 * A part's name: last step of its key without [n], and the first 40 characters of its text.
	 *
	 * @param array<string, mixed> $part Part.
	 */
	private static function name( array $part ): string {
		$steps = explode( '>', (string) $part['k'] );
		$name  = (string) preg_replace( '/\[\d+\](~\d+)?$/', '', (string) end( $steps ) );
		if ( isset( $part['tx'] ) && '' !== $part['tx'] ) {
			$name .= ' "' . mb_substr( $part['tx'], 0, 40, 'UTF-8' ) . '"';
		}
		return $name;
	}

	/**
	 * Messages in the new list that are not in the old one.
	 *
	 * @param string             $kind  Kind.
	 * @param array<int, string> $old   Before's list.
	 * @param array<int, string> $fresh New list.

	 * @return array<int, array<string, mixed>>
	 */
	private static function list_changes( string $kind, array $old, array $fresh ): array {
		$lines = array();
		foreach ( array_values( array_unique( array_diff( $fresh, $old ) ) ) as $message ) {
			$lines[] = self::line( $kind, array( 'to' => $message ) );
		}
		return $lines;
	}

	/**
	 * Did a matched image stop loading?
	 *
	 * @param array<string, mixed> $old   Before part.
	 * @param array<string, mixed> $fresh New part.
	 */
	private static function broke( array $old, array $fresh ): bool {
		return true === ( $old['ok'] ?? null ) && false === ( $fresh['ok'] ?? null );
	}

	/**
	 * Kind 3.
	 *
	 * @param array<string, mixed> $ctx Context.

	 * @return array<int, array<string, mixed>>
	 */
	private static function images( array $ctx ): array {
		$lines = array();
		foreach ( self::pairs( $ctx ) as list( $old, $fresh ) ) {
			if ( self::broke( $old, $fresh ) ) {
				$lines[] = self::line(
					'image_broken',
					array(
						'key'  => $old['k'],
						'name' => self::name( $old ),
						'from' => $old['src'] ?? null,
						'to'   => $fresh['src'] ?? null,
					)
				);
			}
		}
		return $lines;
	}

	/**
	 * Kinds 4 and 5: the outermost unmatched parts, with the count of unmatched parts inside each.
	 *
	 * @param array<string, mixed> $ctx  Context.
	 * @param string               $kind `removed` or `added`.

	 * @return array<int, array<string, mixed>>
	 */
	private static function unmatched( array $ctx, string $kind ): array {
		$els   = 'removed' === $kind ? $ctx['bl'] : $ctx['nl'];
		$other = 'removed' === $kind ? $ctx['n'] : $ctx['b'];
		$out   = 'removed' === $kind ? $ctx['out_b'] : $ctx['out_n'];
		$top   = array();
		$count = array();
		$root  = array();
		foreach ( $els as $i => $part ) {
			if ( isset( $other[ $part['k'] ] ) || $out[ $i ] ) {
				continue;
			}
			$parent = $part['p'];
			if ( $parent >= 0 && isset( $root[ $parent ] ) ) {
				$root[ $i ] = $root[ $parent ];
				++$count[ $root[ $i ] ];
				continue;
			}
			$root[ $i ]  = $i;
			$count[ $i ] = 0;
			$top[]       = $i;
		}
		$lines = array();
		foreach ( $top as $i ) {
			$lines[] = self::line(
				$kind,
				array(
					'key'    => $els[ $i ]['k'],
					'name'   => self::name( $els[ $i ] ),
					'inside' => $count[ $i ],
				)
			);
		}
		return $lines;
	}

	/**
	 * Does a matched pair differ in width or height by more than the tolerance?
	 *
	 * @param array<string, mixed> $old       Before part.
	 * @param array<string, mixed> $fresh     New part.
	 * @param int                  $tolerance Pixels.
	 */
	private static function size_differs( array $old, array $fresh, int $tolerance ): bool {
		return abs( $old['w'] - $fresh['w'] ) > $tolerance || abs( $old['h'] - $fresh['h'] ) > $tolerance;
	}

	/**
	 * The larger of the x and y differences.
	 *
	 * @param array<string, mixed> $old   Before part.
	 * @param array<string, mixed> $fresh New part.
	 */
	private static function moved_by( array $old, array $fresh ): int {
		return (int) round( max( abs( $old['x'] - $fresh['x'] ), abs( $old['y'] - $fresh['y'] ) ) );
	}

	/**
	 * Keys of parts (by index in B) that have a child which changed size, was removed or was added. Left-out children count.
	 *
	 * @param array<string, mixed> $ctx       Context.
	 * @param int                  $tolerance Pixels.

	 * @return array<string, true>
	 */
	private static function parents_of_changes( array $ctx, int $tolerance ): array {
		$keys = array();
		foreach ( $ctx['bl'] as $i => $old ) {
			if ( $old['p'] < 0 || $ctx['idx_b'][ $old['k'] ] !== $i ) {
				continue;
			}
			$fresh = $ctx['n'][ $old['k'] ] ?? null;
			if ( null === $fresh || self::size_differs( $old, $fresh, $tolerance ) ) {
				$keys[ $ctx['bl'][ $old['p'] ]['k'] ] = true;
			}
		}
		foreach ( $ctx['nl'] as $i => $fresh ) {
			if ( $fresh['p'] >= 0 && $ctx['idx_n'][ $fresh['k'] ] === $i && ! isset( $ctx['b'][ $fresh['k'] ] ) ) {
				$keys[ $ctx['nl'][ $fresh['p'] ]['k'] ] = true;
			}
		}
		return $keys;
	}

	/**
	 * Kind 6.
	 *
	 * @param array<string, mixed> $ctx       Context.
	 * @param int                  $tolerance Pixels.

	 * @return array<int, array<string, mixed>>
	 */
	private static function resized( array $ctx, int $tolerance ): array {
		$busy  = self::parents_of_changes( $ctx, $tolerance );
		$lines = array();
		foreach ( self::pairs( $ctx ) as list( $old, $fresh ) ) {
			if ( ! self::size_differs( $old, $fresh, $tolerance ) || self::broke( $old, $fresh ) || isset( $busy[ $old['k'] ] ) ) {
				continue;
			}
			$lines[] = self::line(
				'resized',
				array(
					'key'  => $old['k'],
					'name' => self::name( $old ),
					'from' => $old['w'] . ' × ' . $old['h'],
					'to'   => $fresh['w'] . ' × ' . $fresh['h'],
				)
			);
		}
		return $lines;
	}

	/**
	 * Kind 7.
	 *
	 * @param array<string, mixed> $ctx Context.

	 * @return array<int, array<string, mixed>>
	 */
	private static function restyled( array $ctx ): array {
		$lines = array();
		foreach ( self::pairs( $ctx ) as list( $old, $fresh ) ) {
			foreach ( self::STYLE_PROPS as $prop ) {
				if ( (string) $old[ $prop ] === (string) $fresh[ $prop ] ) {
					continue;
				}
				$lines[] = self::line(
					'restyled',
					array(
						'key'  => $old['k'],
						'name' => self::name( $old ),
						'prop' => $prop,
						'from' => (string) $old[ $prop ],
						'to'   => (string) $fresh[ $prop ],
					)
				);
			}
		}
		return $lines;
	}

	/**
	 * Kind 8: one line for every matched part of the same size that moved.
	 *
	 * @param array<string, mixed> $ctx       Context.
	 * @param int                  $tolerance Pixels.

	 * @return array<int, array<string, mixed>>
	 */
	private static function moved( array $ctx, int $tolerance ): array {
		$count   = 0;
		$largest = 0;
		foreach ( self::pairs( $ctx ) as list( $old, $fresh ) ) {
			if ( self::moved_pair( $old, $fresh, $tolerance ) ) {
				++$count;
				$largest = max( $largest, self::moved_by( $old, $fresh ) );
			}
		}
		if ( 0 === $count ) {
			return array();
		}
		return array(
			self::line(
				'moved',
				array(
					'inside' => $count,
					'to'     => $largest,
				)
			),
		);
	}

	/**
	 * Kind 9.
	 *
	 * @param array<string, mixed> $before    Before.
	 * @param array<string, mixed> $now       New.
	 * @param array<int, string>   $left_out  Keys left out.
	 * @param int                  $tolerance Pixels.

	 * @return array<int, array<string, mixed>>
	 */
	private static function page_size( array $before, array $now, array $left_out, int $tolerance ): array {
		if ( in_array( self::PAGE_KEY, $left_out, true ) ) {
			return array();
		}
		$lines  = array();
		$fields = array(
			'height' => 'docH',
			'width'  => 'docW',
		);
		foreach ( $fields as $prop => $field ) {
			if ( abs( $before[ $field ] - $now[ $field ] ) > $tolerance ) {
				$lines[] = self::line(
					'page_size',
					array(
						'prop' => $prop,
						'from' => (int) $before[ $field ],
						'to'   => (int) $now[ $field ],
					)
				);
			}
		}
		return $lines;
	}

	/**
	 * Kind 10.
	 *
	 * @param array<string, mixed> $ctx Context.

	 * @return array<int, array<string, mixed>>
	 */
	private static function text( array $ctx ): array {
		$lines = array();
		foreach ( self::pairs( $ctx ) as list( $old, $fresh ) ) {
			if ( ( $old['tx'] ?? null ) === ( $fresh['tx'] ?? null ) && ( $old['tl'] ?? null ) === ( $fresh['tl'] ?? null ) ) {
				continue;
			}
			$lines[] = self::line(
				'text',
				array(
					'key'  => $old['k'],
					'name' => self::name( $old ),
					'from' => $old['tx'] ?? '',
					'to'   => $fresh['tx'] ?? '',
				)
			);
		}
		return $lines;
	}
}
