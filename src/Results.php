<?php
/**
 * Reading the last check (SPEC F6): the list, the counts and what was updated.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

/**
 * Read side of the Results tab and GET /results. Reads list columns only, never `data`, `skip` or `diff`.
 */
final class Results {

	/**
	 * The last check as rows, counts and the updates made since the Before.
	 *
	 * @return array{rows: list<array<string, mixed>>, counts: array<string, int>, updates: array<string, mixed>}
	 */
	public static function summary(): array {
		$use     = self::widths();
		$befores = array();
		$checks  = array();
		foreach ( CaptureStore::rows() as $row ) {
			if ( ! in_array( $row['width'], $use, true ) ) {
				continue;
			}
			$page = (int) $row['page_id'];
			if ( 'before' === $row['kind'] ) {
				$befores[ $page ][ $row['width'] ] = $row;
			} elseif ( 'check' === $row['kind'] ) {
				$checks[ $page ][ $row['width'] ] = $row;
			}
		}
		$pages  = Pages::all();
		$modify = self::modified( $pages );
		$rows   = array();
		$counts = array_fill_keys( Status::RESULTS, 0 );
		foreach ( $pages as $page ) {
			$id     = (int) $page['id'];
			$oldest = self::oldest( $befores[ $id ] ?? array() );
			$edited = null !== $oldest && isset( $modify[ $id ] ) && $modify[ $id ] > $oldest;
			$found  = array();
			foreach ( $use as $width ) {
				$check  = $checks[ $id ][ $width ] ?? null;
				$rows[] = array(
					'page_id'     => $id,
					'url'         => (string) $page['url'],
					'width'       => $width,
					'result'      => null === $check ? null : (string) $check['result'],
					'http_status' => null === $check || null === $check['http_status'] ? null : (int) $check['http_status'],
					'diff_count'  => null === $check ? null : (int) $check['diff_count'],
					'checked'     => null === $check ? null : (string) $check['taken'],
					'edited'      => $edited,
				);
				if ( null !== $check ) {
					$found[] = (string) $check['result'];
				}
			}
			if ( array() !== $found ) {
				++$counts[ Status::page_result( $found ) ];
			}
		}
		return array(
			'rows'    => $rows,
			'counts'  => $counts,
			'updates' => self::updates( $befores, $checks ),
		);
	}

	/**
	 * Whether any width in use has an `ok` Before.
	 */
	public static function has_before(): bool {
		foreach ( CaptureStore::rows( array( 'kind' => 'before' ) ) as $row ) {
			if ( 'ok' === $row['state'] && in_array( $row['width'], self::widths(), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The widths in use, desktop then phone.
	 *
	 * @return string[]
	 */
	private static function widths(): array {
		$settings = get_option( 'perfvrt_settings', array() );
		$use      = is_array( $settings ) && isset( $settings['widths'] ) && is_array( $settings['widths'] ) ? $settings['widths'] : CaptureStore::WIDTHS;
		$out      = array_values( array_intersect( CaptureStore::WIDTHS, $use ) );
		return array() === $out ? CaptureStore::WIDTHS : $out;
	}

	/**
	 * The oldest `taken` of a page's Before rows, as a timestamp.
	 *
	 * @param array<string, array<string, mixed>> $rows The page's Before rows by width.
	 */
	private static function oldest( array $rows ): ?int {
		if ( array() === $rows ) {
			return null;
		}
		return min( array_map( static fn( $row ) => (int) strtotime( $row['taken'] . ' UTC' ), $rows ) );
	}

	/**
	 * The modified time of each page's post, in one query.
	 *
	 * @param array<int, array<string, mixed>> $pages The watched pages.
	 * @return array<int, int> Page id → timestamp.
	 */
	private static function modified( array $pages ): array {
		$by_post = array();
		foreach ( $pages as $page ) {
			if ( (int) ( $page['post_id'] ?? 0 ) > 0 ) {
				$by_post[ (int) $page['post_id'] ][] = (int) $page['id'];
			}
		}
		if ( array() === $by_post ) {
			return array();
		}
		_prime_post_caches( array_keys( $by_post ), false, false );
		$out = array();
		foreach ( $by_post as $post_id => $page_ids ) {
			$post = get_post( $post_id );
			if ( $post instanceof \WP_Post && '0000-00-00 00:00:00' !== $post->post_modified_gmt ) {
				foreach ( $page_ids as $id ) {
					$out[ $id ] = (int) strtotime( $post->post_modified_gmt . ' UTC' );
				}
			}
		}
		return $out;
	}

	/**
	 * What was updated between the oldest Before (among pages with a check) and the check.
	 *
	 * @param array<int, array<string, array<string, mixed>>> $befores Before rows by page and width.
	 * @param array<int, array<string, array<string, mixed>>> $checks  Check rows by page and width.
	 * @return array{text: string, lines: string[], since: ?string, same_dates: bool}
	 */
	private static function updates( array $befores, array $checks ): array {
		$none   = array(
			'text'       => '',
			'lines'      => array(),
			'since'      => null,
			'same_dates' => true,
		);
		$oldest = null;
		$dates  = array();
		$check  = array();
		foreach ( $checks as $page => $by_width ) {
			$check = array() === $check ? array_values( $by_width )[0] : $check;
			foreach ( $befores[ $page ] ?? array() as $row ) {
				$dates[ $row['taken'] ] = true;
				if ( null === $oldest || array( $row['taken'], (int) $row['id'] ) < array( $oldest['taken'], (int) $oldest['id'] ) ) {
					$oldest = $row;
				}
			}
		}
		if ( null === $oldest ) {
			return $none;
		}
		$same  = 1 === count( $dates );
		$since = (string) wp_date( get_option( 'date_format' ), (int) strtotime( $oldest['taken'] . ' UTC' ) );
		$from  = Versions::get( (string) $oldest['run_id'] );
		$to    = Versions::get( (string) $check['run_id'] );
		$lines = array();
		if ( null !== $from && null !== $to ) {
			$lines = array_map( array( Versions::class, 'describe' ), Versions::changes( $from, $to ) );
		}
		if ( null === $from || null === $to ) {
			$text = '';
		} elseif ( array() === $lines ) {
			$text = __( 'Nothing was updated between the Before and this check.', 'performant-visual-regression-testing' );
		} elseif ( $same ) {
			/* translators: 1: the date the Before was taken, 2: the updates. */
			$text = sprintf( __( 'Since the Before (taken %1$s): %2$s', 'performant-visual-regression-testing' ), $since, implode( '; ', $lines ) );
		} else {
			/* translators: 1: the date the oldest Before was taken, 2: the updates. */
			$text = sprintf( __( 'Since the oldest Before (taken %1$s): %2$s', 'performant-visual-regression-testing' ), $since, implode( '; ', $lines ) );
		}
		return array(
			'text'       => $text,
			'lines'      => $lines,
			'since'      => $since,
			'same_dates' => $same,
		);
	}
}
