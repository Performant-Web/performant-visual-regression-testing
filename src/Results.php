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
		$use     = self::page_widths();
		$befores = array();
		$checks  = array();
		foreach ( CaptureStore::rows() as $row ) {
			if ( ! in_array( $row['width'], $use[ (int) $row['page_id'] ] ?? array(), true ) ) {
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
			foreach ( $use[ $id ] ?? array() as $width ) {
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
	 * One page and width: the check's label, differences and both captures' boxes. Reads `data` and `diff`
	 * of this page and width only (two rows). Null when the page or width is unknown.
	 *
	 * @param int    $page_id The page.
	 * @param string $width   desktop or phone.
	 * @return array<string, mixed>|null
	 */
	public static function detail( int $page_id, string $width ): ?array {
		$found = null;
		foreach ( self::summary()['rows'] as $row ) {
			if ( $page_id === $row['page_id'] && $width === $row['width'] ) {
				$found = $row;
			}
		}
		if ( null === $found ) {
			return null;
		}
		$found['diff']   = array();
		$found['before'] = null;
		$found['now']    = null;
		if ( null === $found['result'] ) {
			return $found;
		}
		$check = CaptureStore::get( $page_id, $width, 'check' );
		if ( null !== $check ) {
			$diff            = json_decode( (string) $check['diff'], true );
			$found['diff']   = is_array( $diff ) ? array_values( $diff ) : array();
			$found['now']    = self::boxes( $check['data'] );
			$before          = 'no_before' === $found['result'] ? null : CaptureStore::get( $page_id, $width, 'before' );
			$found['before'] = null === $before ? null : self::boxes( $before['data'] );
		}
		return $found;
	}

	/**
	 * A stored capture reduced to numbers: the page size and each part's key and box.
	 *
	 * @param mixed $data The capture's JSON, or null.
	 * @return array<string, mixed>|null
	 */
	private static function boxes( $data ): ?array {
		$capture = is_string( $data ) ? json_decode( $data, true ) : null;
		if ( ! is_array( $capture ) || ! isset( $capture['els'] ) || ! is_array( $capture['els'] ) ) {
			return null;
		}
		$els = array();
		foreach ( $capture['els'] as $part ) {
			$els[] = array(
				'k' => (string) ( $part['k'] ?? '' ),
				'x' => (int) ( $part['x'] ?? 0 ),
				'y' => (int) ( $part['y'] ?? 0 ),
				'w' => (int) ( $part['w'] ?? 0 ),
				'h' => (int) ( $part['h'] ?? 0 ),
			);
		}
		return array(
			'docW'      => (int) ( $capture['docW'] ?? 0 ),
			'docH'      => (int) ( $capture['docH'] ?? 0 ),
			'truncated' => ! empty( $capture['truncated'] ),
			'els'       => $els,
		);
	}

	/**
	 * Compare a page's stored Before and check again, with the Before's skip list and the page's ignore list
	 * left out, and rewrite the check rows (F6). Both widths, in use or not. No capture, no frame load.
	 *
	 * @param int $page_id The page.
	 */
	public static function compare_again( int $page_id ): void {
		$rows = CaptureStore::compare_rows( $page_id );
		$page = Pages::get( $page_id );
		if ( null === $page ) {
			return;
		}
		$ignored = array_column( Pages::ignore_list( $page ), 'key' );
		foreach ( $rows['check'] ?? array() as $width => $check ) {
			$before = $rows['before'][ $width ] ?? null;
			if ( null === $before || 'ok' !== $before['state'] || 'ok' !== $check['state'] ) {
				continue;
			}
			$old  = json_decode( (string) $before['data'], true );
			$now  = json_decode( (string) $check['data'], true );
			$skip = json_decode( (string) $before['skip'], true );
			$out  = array_merge( is_array( $skip ) ? array_map( 'strval', $skip ) : array(), $ignored );
			$diff = Comparer::compare( is_array( $old ) ? $old : array(), is_array( $now ) ? $now : array(), array_values( array_unique( $out ) ), Comparer::tolerance() );
			CaptureStore::set_comparison( (int) $check['id'], Comparer::result( $before, (string) $check['state'], $diff['diff'] ), (string) wp_json_encode( $diff['diff'] ), $diff['count'] );
		}
	}

	/**
	 * Accept the check as the new Before (F6): for each page and width in use whose result is changed,
	 * text_only or same, the check's capture replaces the Before's. Nothing is captured again.
	 *
	 * @param array<int, mixed>|string $pages Page ids, or `all`.
	 * @return array<string, mixed>|\WP_Error accepted, not_accepted and message.
	 */
	public static function accept( $pages ) {
		$watched = array_map( 'intval', array_column( Pages::all(), 'id' ) );
		$ids     = 'all' === $pages ? $watched : ( is_array( $pages ) ? array_values( array_unique( array_map( 'intval', $pages ) ) ) : null );
		if ( null === $ids || array() !== array_diff( $ids, $watched ) ) {
			return new \WP_Error( 'perfvrt_bad_pages', __( 'Those pages are not on the list.', 'performant-visual-regression-testing' ), array( 'status' => 400 ) );
		}
		$use    = self::page_widths();
		$checks = array();
		foreach ( CaptureStore::rows( array( 'kind' => 'check' ) ) as $row ) {
			$checks[ (int) $row['page_id'] ][ $row['width'] ] = (string) $row['result'];
		}
		if ( array() === $checks ) {
			return new \WP_Error( 'perfvrt_no_check', __( 'There is no check to accept.', 'performant-visual-regression-testing' ), array( 'status' => 409 ) );
		}
		$pairs = array();
		$left  = array();
		foreach ( $ids as $id ) {
			foreach ( $use[ $id ] ?? array() as $width ) {
				$result = $checks[ $id ][ $width ] ?? null;
				if ( null === $result ) {
					continue;
				}
				if ( in_array( $result, array( 'changed', 'text_only', 'same' ), true ) ) {
					$pairs[ $id ][] = $width;
				} elseif ( ! isset( $left[ $id ] ) ) {
					$left[ $id ] = $result;
				}
			}
		}
		$saved = CaptureStore::accept( $pairs );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		Versions::prune( CaptureStore::run_ids() );
		$urls = array_column( Pages::all(), 'url', 'id' );
		$out  = array();
		foreach ( $left as $id => $result ) {
			$out[] = array(
				'id'     => $id,
				'url'    => (string) ( $urls[ $id ] ?? '' ),
				'result' => $result,
			);
		}
		return array(
			'accepted'     => array_keys( $pairs ),
			'not_accepted' => $out,
			'message'      => self::left_message( array_column( $out, 'result' ) ),
		);
	}

	/**
	 * The sentence naming the pages that were not accepted, in plain words.
	 *
	 * @param string[] $results The results left as they were.
	 */
	private static function left_message( array $results ): string {
		$none  = count( array_filter( $results, static fn( $r ) => 'no_before' === $r ) );
		$bad   = count( $results ) - $none;
		$parts = array();
		if ( $bad > 0 ) {
			/* translators: %d: how many pages. */
			$parts[] = sprintf( _n( '%d page was not accepted because it did not load.', '%d pages were not accepted because they did not load.', $bad, 'performant-visual-regression-testing' ), $bad );
		}
		if ( $none > 0 ) {
			/* translators: %d: how many pages. */
			$parts[] = sprintf( _n( '%d page was not accepted because it has no Before.', '%d pages were not accepted because they have no Before.', $none, 'performant-visual-regression-testing' ), $none );
		}
		return implode( ' ', $parts );
	}

	/**
	 * The name of a part as the page's stored differences show it, else the key's last step.
	 *
	 * @param int    $page_id The page.
	 * @param string $key     The part's key.
	 */
	public static function part_name( int $page_id, string $key ): string {
		foreach ( CaptureStore::WIDTHS as $width ) {
			$check = CaptureStore::get( $page_id, $width, 'check' );
			$diff  = null === $check ? null : json_decode( (string) $check['diff'], true );
			foreach ( is_array( $diff ) ? $diff : array() as $line ) {
				if ( ( $line['key'] ?? null ) === $key && '' !== (string) ( $line['name'] ?? '' ) ) {
					return substr( (string) $line['name'], 0, 100 );
				}
			}
		}
		$steps = explode( '>', $key );
		return substr( (string) end( $steps ), 0, 100 );
	}

	/**
	 * A page's results per width, as the summary lists them.
	 *
	 * @param int $page_id The page.
	 * @return list<array<string, mixed>>
	 */
	public static function for_page( int $page_id ): array {
		return array_values( array_filter( self::summary()['rows'], static fn( $row ) => $page_id === $row['page_id'] ) );
	}

	/**
	 * One stored difference as F5's "Shown as" text, escaped.
	 *
	 * @param array<string, mixed> $diff A stored difference.
	 */
	public static function line( array $diff ): string {
		$e    = static fn( $value ): string => esc_html( (string) ( $value ?? '' ) );
		$name = $e( $diff['name'] ?? '' );
		$from = $e( $diff['from'] ?? '' );
		$to   = $e( $diff['to'] ?? '' );
		$in   = (int) ( $diff['inside'] ?? 0 );
		switch ( $diff['kind'] ?? '' ) {
			case 'script_error':
				/* translators: %s: the error message. */
				return sprintf( __( 'New script error: %s', 'performant-visual-regression-testing' ), $to );
			case 'file_failed':
				/* translators: %s: the address of the file. */
				return sprintf( __( 'A file no longer loads: %s', 'performant-visual-regression-testing' ), $to );
			case 'image_broken':
				/* translators: %s: the address of the image. */
				return sprintf( __( 'An image no longer loads: %s', 'performant-visual-regression-testing' ), $to );
			case 'removed':
				/* translators: %d: how many parts were inside it. */
				$inner = $in > 0 ? sprintf( _n( ' (with %d part inside it)', ' (with %d parts inside it)', $in, 'performant-visual-regression-testing' ), $in ) : '';
				/* translators: %s: the name of the part. */
				return sprintf( __( 'Gone: %s', 'performant-visual-regression-testing' ), $name ) . $inner;
			case 'added':
				/* translators: %d: how many parts are inside it. */
				$inner = $in > 0 ? sprintf( _n( ' (with %d part inside it)', ' (with %d parts inside it)', $in, 'performant-visual-regression-testing' ), $in ) : '';
				/* translators: %s: the name of the part. */
				return sprintf( __( 'New: %s', 'performant-visual-regression-testing' ), $name ) . $inner;
			case 'resized':
				/* translators: 1: the name of the part, 2: the old size, 3: the new size. */
				return sprintf( __( '%1$s changed size: %2$s → %3$s', 'performant-visual-regression-testing' ), $name, $from, $to );
			case 'restyled':
				/* translators: 1: the name of the part, 2: the property, 3: the old value, 4: the new value. */
				return sprintf( __( '%1$s: %2$s changed, %3$s → %4$s', 'performant-visual-regression-testing' ), $name, esc_html( self::prop_word( (string) ( $diff['prop'] ?? '' ) ) ), $from, $to );
			case 'moved':
				/* translators: 1: how many parts moved, 2: the largest move in pixels. */
				return sprintf( _n( '%1$d other part moved, by up to %2$s pixels', '%1$d other parts moved, by up to %2$s pixels', $in, 'performant-visual-regression-testing' ), $in, $to );
			case 'page_size':
				return self::page_size_line( $diff );
			case 'text':
				/* translators: %s: the name of the part. */
				return sprintf( __( '%s: wording changed', 'performant-visual-regression-testing' ), $name );
		}
		return '';
	}

	/**
	 * The text of a restyled property.
	 *
	 * @param string $prop c, bg, ff, fs, fw or op.
	 */
	private static function prop_word( string $prop ): string {
		$words = array(
			'c'  => __( 'text colour', 'performant-visual-regression-testing' ),
			'bg' => __( 'background', 'performant-visual-regression-testing' ),
			'ff' => __( 'font', 'performant-visual-regression-testing' ),
			'fs' => __( 'text size', 'performant-visual-regression-testing' ),
			'fw' => __( 'text weight', 'performant-visual-regression-testing' ),
			'op' => __( 'opacity', 'performant-visual-regression-testing' ),
		);
		return $words[ $prop ] ?? $prop;
	}

	/**
	 * The page-size line: taller, shorter, wider or narrower.
	 *
	 * @param array<string, mixed> $diff The difference (prop height|width, from, to).
	 */
	private static function page_size_line( array $diff ): string {
		$from = (int) ( $diff['from'] ?? 0 );
		$to   = (int) ( $diff['to'] ?? 0 );
		$n    = abs( $to - $from );
		if ( 'width' === ( $diff['prop'] ?? '' ) ) {
			/* translators: 1: pixels, 2: old width, 3: new width. */
			$text = $to > $from ? __( 'The page is %1$d pixels wider: %2$d → %3$d', 'performant-visual-regression-testing' ) : __( 'The page is %1$d pixels narrower: %2$d → %3$d', 'performant-visual-regression-testing' );
		} else {
			/* translators: 1: pixels, 2: old height, 3: new height. */
			$text = $to > $from ? __( 'The page is %1$d pixels taller: %2$d → %3$d', 'performant-visual-regression-testing' ) : __( 'The page is %1$d pixels shorter: %2$d → %3$d', 'performant-visual-regression-testing' );
		}
		return sprintf( $text, $n, $from, $to );
	}

	/**
	 * Whether any width in use has an `ok` Before.
	 */
	public static function has_before(): bool {
		$use = self::page_widths();
		foreach ( CaptureStore::rows( array( 'kind' => 'before' ) ) as $row ) {
			if ( 'ok' === $row['state'] && in_array( $row['width'], $use[ (int) $row['page_id'] ] ?? array(), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The widths in use for each watched page (its own list, else the site's).
	 *
	 * @return array<int, string[]> Page id → widths, in Widths::ALL order.
	 */
	public static function page_widths(): array {
		$map = array();
		foreach ( Pages::all() as $page ) {
			$map[ (int) $page['id'] ] = Widths::for_page( $page );
		}
		return $map;
	}

	/**
	 * The site's widths in use, in Widths::ALL order.
	 *
	 * @return string[]
	 */
	public static function widths(): array {
		return Widths::site();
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
