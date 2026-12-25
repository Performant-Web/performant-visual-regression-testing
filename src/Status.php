<?php
/**
 * The words for each stored result (SPEC F5's result table).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

use Performant\VisualRegression\Core\Events;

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
	 * The status header (SPEC F7): the first line of the table that applies. Counts come from the rows, never stored.
	 *
	 * @param array<int, array<string, mixed>>|null $rows The capture rows, when the caller has them already.
	 * @return array{colour: string, text: string}
	 */
	public static function header( ?array $rows = null ): array {
		$state = get_option( 'perfvrt_state', array() );
		if ( is_array( $state ) && ! empty( $state['table_error'] ) ) {
			/* translators: %s: the database error. */
			return self::line( 'red', sprintf( __( "The plugin's table could not be created: %s", 'performant-visual-regression-testing' ), (string) $state['table_error'] ) );
		}
		$use     = Results::page_widths();
		$befores = array();
		$checks  = array();
		foreach ( $rows ?? CaptureStore::rows() as $row ) {
			if ( ! in_array( $row['width'], $use[ (int) $row['page_id'] ] ?? array(), true ) ) {
				continue;
			}
			if ( 'before' === $row['kind'] ) {
				$befores[] = $row;
			} elseif ( 'check' === $row['kind'] ) {
				$checks[ (int) $row['page_id'] ][] = $row;
			}
		}
		$results = array();
		foreach ( $checks as $page => $rows ) {
			$results[ $page ] = self::page_result( array_map( static fn( $row ) => (string) $row['result'], $rows ) );
		}
		return self::header_from( $results, self::latest_taken( $checks ), $befores, $checks );
	}

	/**
	 * The support block's lines (SPEC F7, CORE C8): ordered label → value. No page address, no capture text, no user.
	 *
	 * @param array<int, array<string, mixed>>|null $rows The capture rows, when the caller has them already.
	 * @return array<string, string>
	 */
	public static function diagnostics( ?array $rows = null ): array {
		global $wpdb;
		if ( null === $rows ) {
			$quiet = $wpdb->suppress_errors( true ); // A missing table is reported on the Table line.
			$rows  = CaptureStore::rows();
			$wpdb->suppress_errors( $quiet );
		}
		$use    = Results::page_widths();
		$before = array_column( array_filter( $rows, static fn( $r ) => 'before' === $r['kind'] && 'ok' === $r['state'] ), 'taken' );
		$checks = array_filter( $rows, static fn( $r ) => 'check' === $r['kind'] && in_array( $r['width'], $use[ (int) $r['page_id'] ] ?? array(), true ) );
		$last   = '';
		foreach ( $checks as $check ) {
			$last = max( $last, (string) $check['taken'] );
		}
		$header = self::header( $rows );
		$none   = 'none';
		$out    = array();
		$add    = static function ( string $label, string $value ) use ( &$out ): void {
			$out[ $label ] = $value;
		};

		$add( __( 'WordPress', 'performant-visual-regression-testing' ), (string) get_bloginfo( 'version' ) );
		$add( __( 'PHP', 'performant-visual-regression-testing' ), PHP_VERSION );
		$add( __( 'Database server', 'performant-visual-regression-testing' ), (string) $wpdb->db_server_info() );
		$add( __( 'Web server', 'performant-visual-regression-testing' ), isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown' );
		$add( __( 'Plugin version', 'performant-visual-regression-testing' ), defined( 'PERFVRT_VERSION' ) ? (string) PERFVRT_VERSION : 'unknown' );
		$add( __( 'Multisite', 'performant-visual-regression-testing' ), is_multisite() ? 'yes' : 'no' );
		$snapshot = Versions::snapshot();
		$add( __( 'Theme', 'performant-visual-regression-testing' ), $snapshot['theme']['name'] . ' ' . $snapshot['theme']['version'] . ( null === $snapshot['parent'] ? '' : ' (parent: ' . $snapshot['parent']['name'] . ' ' . $snapshot['parent']['version'] . ')' ) );
		$add( __( 'Active plugins', 'performant-visual-regression-testing' ), implode( ', ', array_map( static fn( $p ) => $p['name'] . ' ' . $p['version'], $snapshot['plugins'] ) ) );
		$add( __( 'Watched pages', 'performant-visual-regression-testing' ), (string) count( Pages::all() ) );
		$add( __( 'Before taken', 'performant-visual-regression-testing' ), array() === $before ? $none : self::utc( (string) min( $before ) ) );
		$add( __( 'Last check', 'performant-visual-regression-testing' ), '' === $last ? $none : self::utc( $last ) . ': ' . self::per_result( $checks ) );
		$add( __( 'Widths', 'performant-visual-regression-testing' ), implode( ', ', array_map( static fn( $w, $px ) => $w . ' ' . $px . ' px', array_keys( Runs::widths() ), Runs::widths() ) ) );
		$add( __( 'Tolerance', 'performant-visual-regression-testing' ), Comparer::tolerance() . ' px' );
		$add( __( 'Caps', 'performant-visual-regression-testing' ), sprintf( '%d pages, %d parts, %d bytes, %d differences, %d ignored parts per page', Pages::max_pages(), CaptureSchema::MAX_PARTS, CaptureSchema::MAX_BYTES, Comparer::MAX_LINES, Pages::MAX_IGNORES ) );
		$add( __( 'Home and dashboard on the same host', 'performant-visual-regression-testing' ), self::same_host() ? 'yes' : 'no' );
		$add( __( 'Table', 'performant-visual-regression-testing' ), self::table_line() );
		$add( __( 'Run active', 'performant-visual-regression-testing' ), self::run_line() );
		$add( __( 'Status', 'performant-visual-regression-testing' ), $header['colour'] . ': ' . $header['text'] );
		$add( __( 'Last log lines', 'performant-visual-regression-testing' ), self::log_lines() );
		return $out;
	}

	/**
	 * The diagnostics as pasteable text.
	 *
	 * @param array<int, array<string, mixed>>|null $rows The capture rows, when the caller has them already.
	 */
	public static function diagnostics_text( ?array $rows = null ): string {
		$version = defined( 'PERFVRT_VERSION' ) ? (string) PERFVRT_VERSION : '';
		$lines   = array( trim( 'Performant Visual Regression Testing ' . $version ) );
		foreach ( self::diagnostics( $rows ) as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Add our section to Site Health → Info (filter `debug_information`).
	 *
	 * @param array<string, mixed> $info The sections.
	 * @return array<string, mixed>
	 */
	public static function site_health( array $info ): array {
		$fields = array();
		foreach ( self::diagnostics() as $label => $value ) {
			$fields[ sanitize_title( $label ) ] = array(
				'label'   => $label,
				'value'   => $value,
				'private' => false,
			);
		}
		$info['performant-visual-regression-testing'] = array(
			'label'  => 'Performant Visual Regression Testing',
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * A stored UTC time as `Y-m-d H:i`.
	 *
	 * @param string $taken A stored `taken` value.
	 */
	private static function utc( string $taken ): string {
		return gmdate( 'Y-m-d H:i', (int) strtotime( $taken . ' UTC' ) );
	}

	/**
	 * "same 2, changed 1": pages per result among check rows.
	 *
	 * @param array<int, array<string, mixed>> $checks The check rows of the widths in use.
	 */
	private static function per_result( array $checks ): string {
		$by_page = array();
		foreach ( $checks as $row ) {
			$by_page[ (int) $row['page_id'] ][] = (string) $row['result'];
		}
		$counts = array();
		foreach ( $by_page as $results ) {
			$result            = self::page_result( $results );
			$counts[ $result ] = ( $counts[ $result ] ?? 0 ) + 1;
		}
		return self::count_words( $counts );
	}

	/**
	 * Counts in F5's order, non-zero only.
	 *
	 * @param array<string, int> $counts Result → count.
	 */
	private static function count_words( array $counts ): string {
		$words = array();
		foreach ( self::RESULTS as $result ) {
			if ( ! empty( $counts[ $result ] ) ) {
				$words[] = $result . ' ' . (int) $counts[ $result ];
			}
		}
		return implode( ', ', $words );
	}

	/**
	 * Whether the home and dashboard addresses share scheme, host and port.
	 */
	private static function same_host(): bool {
		$key = static function ( string $url ): string {
			$p = wp_parse_url( $url );
			return strtolower( ( $p['scheme'] ?? '' ) . '://' . ( $p['host'] ?? '' ) . ':' . ( $p['port'] ?? ( 'https' === ( $p['scheme'] ?? '' ) ? 443 : 80 ) ) );
		};
		return $key( home_url() ) === $key( admin_url() );
	}

	/**
	 * The table's row count and stored bytes, or "missing" (one query).
	 */
	private static function table_line(): string {
		global $wpdb;
		$table = Lifecycle::table();
		$show  = $wpdb->suppress_errors( true );
		$stats = $wpdb->get_row( "SELECT COUNT(*) AS n, COALESCE(SUM(LENGTH(data)),0)+COALESCE(SUM(LENGTH(skip)),0)+COALESCE(SUM(LENGTH(diff)),0) AS bytes FROM `{$table}`", ARRAY_N ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table; one read.
		$wpdb->suppress_errors( $show );
		if ( ! is_array( $stats ) ) {
			$state = get_option( 'perfvrt_state', array() );
			$error = is_array( $state ) && ! empty( $state['table_error'] ) ? ' (' . $state['table_error'] . ')' : '';
			return 'missing, 0 rows' . $error;
		}
		return sprintf( '%d rows, %d bytes', (int) $stats[0], (int) $stats[1] );
	}

	/**
	 * Whether a run is active, with its type and start (no user).
	 */
	private static function run_line(): string {
		$run = Runs::active();
		return null === $run ? 'no' : sprintf( 'yes (%s, started %s UTC)', (string) $run['type'], gmdate( 'Y-m-d H:i', (int) $run['started'] ) );
	}

	/**
	 * The newest 20 log entries, one per line.
	 */
	private static function log_lines(): string {
		$lines = array();
		foreach ( Events::latest( 20 ) as $entry ) {
			$data = $entry['data'];
			if ( 'before' === $entry['kind'] ) {
				$what = sprintf( '%d pages, %d loaded, %d not loaded, %d s', (int) ( $data['pages'] ?? 0 ), (int) ( $data['loaded'] ?? 0 ), (int) ( $data['not_loaded'] ?? 0 ), (int) ( $data['seconds'] ?? 0 ) );
			} else {
				$what = self::count_words( array_map( 'intval', $data ) );
			}
			$lines[] = gmdate( 'Y-m-d H:i', $entry['t'] ) . ' ' . $entry['kind'] . ': ' . $what;
		}
		return array() === $lines ? 'none' : "\n" . implode( "\n", $lines );
	}

	/**
	 * Lines 2 to 8 of the table.
	 *
	 * @param array<int, string>                     $results Page id → page result.
	 * @param string                                 $checked The newest check's `taken`.
	 * @param list<array<string, mixed>>             $befores The `before` rows of the widths in use.
	 * @param array<int, list<array<string, mixed>>> $checks  The `check` rows by page.
	 * @return array{colour: string, text: string}
	 */
	private static function header_from( array $results, string $checked, array $befores, array $checks ): array {
		$m     = count( $results );
		$count = static fn( array $of ): int => count( array_filter( $results, static fn( $r ) => in_array( $r, $of, true ) ) );
		$date  = static fn( string $taken ): string => (string) wp_date( get_option( 'date_format' ), (int) strtotime( $taken . ' UTC' ) );
		$n     = $count( array( 'unreachable', 'http_error', 'timeout' ) );
		if ( $n > 0 ) {
			/* translators: 1: pages that did not load, 2: pages checked, 3: the date of the check. */
			return self::line( 'red', sprintf( __( '%1$d of %2$d pages did not load when checked on %3$s.', 'performant-visual-regression-testing' ), $n, $m, $date( $checked ) ) );
		}
		$n = $count( array( 'changed' ) );
		if ( $n > 0 ) {
			/* translators: 1: pages that changed, 2: pages checked. */
			return self::line( 'amber', sprintf( __( '%1$d of %2$d pages changed since the Before. Review them below.', 'performant-visual-regression-testing' ), $n, $m ) );
		}
		$n = $count( array( 'blocked', 'off_site', 'redirected', 'not_marked', 'rejected', 'no_before' ) );
		if ( $n > 0 ) {
			/* translators: 1: pages that could not be checked, 2: pages checked. */
			return self::line( 'amber', sprintf( __( '%1$d of %2$d pages could not be checked.', 'performant-visual-regression-testing' ), $n, $m ) );
		}
		$oks = array_values( array_filter( $befores, static fn( $row ) => 'ok' === $row['state'] ) );
		if ( array() !== $oks ) {
			$updates = self::updates_since_capture( array_merge( $oks, ...array_values( $checks ) ) );
			if ( $updates > 0 ) {
				/* translators: %d: the number of updates. */
				return self::line( 'amber', sprintf( _n( '%d update since your last capture. Check now to see if anything changed.', '%d updates since your last capture. Check now to see if anything changed.', $updates, 'performant-visual-regression-testing' ), $updates ) );
			}
		}
		if ( $m > 0 ) {
			if ( 1 === $m ) {
				/* translators: %s: the date of the check. */
				return self::line( 'green', sprintf( __( 'The page looks the same as the Before (checked %s).', 'performant-visual-regression-testing' ), $date( $checked ) ) );
			}
			/* translators: 1: pages checked, 2: the date of the check. */
			return self::line( 'green', sprintf( __( 'All %1$d pages look the same as the Before (checked %2$s).', 'performant-visual-regression-testing' ), $m, $date( $checked ) ) );
		}
		if ( array() !== $oks ) {
			$oldest = min( array_map( static fn( $row ) => (string) $row['taken'], $oks ) );
			/* translators: %s: the date the Before was taken. */
			return self::line( 'grey', sprintf( __( 'Before taken %s. Run your updates, then press Check now.', 'performant-visual-regression-testing' ), $date( $oldest ) ) );
		}
		return self::line( 'grey', __( 'No Before yet. Take one while the site looks right, then check after your next update.', 'performant-visual-regression-testing' ) );
	}

	/**
	 * The number of changes between the newest stored snapshot the rows refer to and now.
	 *
	 * @param list<array<string, mixed>> $rows `before` and `check` rows.
	 */
	private static function updates_since_capture( array $rows ): int {
		$newest = null;
		foreach ( $rows as $row ) {
			$snapshot = Versions::get( (string) $row['run_id'] );
			if ( null !== $snapshot && ( null === $newest || (string) $snapshot['taken'] > (string) $newest['taken'] ) ) {
				$newest = $snapshot;
			}
		}
		return null === $newest ? 0 : count( Versions::changes( $newest, Versions::snapshot() ) );
	}

	/**
	 * The newest `taken` among the check rows, or an empty string.
	 *
	 * @param array<int, list<array<string, mixed>>> $checks The check rows by page.
	 */
	private static function latest_taken( array $checks ): string {
		$newest = '';
		foreach ( $checks as $rows ) {
			foreach ( $rows as $row ) {
				$newest = max( $newest, (string) $row['taken'] );
			}
		}
		return $newest;
	}

	/**
	 * One header line.
	 *
	 * @param string $colour red, amber, green or grey.
	 * @param string $text   The header's words.
	 * @return array{colour: string, text: string}
	 */
	private static function line( string $colour, string $text ): array {
		return array(
			'colour' => $colour,
			'text'   => $text,
		);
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
