<?php
/**
 * Every read and write of the captures table (SPEC §9, F4).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

use WP_Error;

/**
 * A run writes staged rows; only a finished run turns them into the Before or the check, so an unfinished
 * run changes nothing (Must never 7). Every write is by slot (page, width, kind), so the table cannot hold
 * more than 8 rows per page (Must never 5).
 */
final class CaptureStore {

	public const MAX_BYTES = 524288;
	public const STAGED    = array( 'before_new', 'check_new' );
	public const WIDTHS    = Widths::ALL;
	public const STATES    = array( 'ok', 'off_site', 'unreachable', 'timeout', 'redirected', 'http_error', 'blocked', 'not_marked', 'rejected' );

	private const LIST_COLUMNS = 'id, page_id, width, kind, run_id, taken, state, http_status, result, diff_count, parts, skipped';

	/**
	 * Write one staged row into its slot, replacing what the slot held. One query.
	 *
	 * @param array<string, mixed> $row The row: page_id, width, kind, run_id, state and optional the rest.
	 * @return true|WP_Error
	 */
	public static function put_staged( array $row ) {
		global $wpdb;

		$bad = self::validate( $row );
		if ( null !== $bad ) {
			return $bad;
		}

		$values = array(
			'page_id'     => (int) $row['page_id'],
			'width'       => (string) $row['width'],
			'kind'        => (string) $row['kind'],
			'run_id'      => (string) $row['run_id'],
			'taken'       => current_time( 'mysql', true ),
			'state'       => (string) $row['state'],
			'http_status' => isset( $row['http_status'] ) ? (int) $row['http_status'] : null,
			'parts'       => (int) ( $row['parts'] ?? 0 ),
			'skipped'     => (int) ( $row['skipped'] ?? 0 ),
			'data'        => $row['data'] ?? null,
			'skip'        => $row['skip'] ?? null,
			'result'      => $row['result'] ?? null,
			'diff'        => $row['diff'] ?? null,
			'diff_count'  => (int) ( $row['diff_count'] ?? 0 ),
		);

		$columns = array();
		$sql     = array();
		$updates = array();
		foreach ( $values as $column => $value ) {
			$literal   = self::literal( $value );
			$columns[] = "`{$column}`";
			$sql[]     = $literal;
			if ( ! in_array( $column, array( 'page_id', 'width', 'kind' ), true ) ) {
				$updates[] = "`{$column}` = {$literal}";
			}
		}

		$query = 'INSERT INTO `' . Lifecycle::table() . '` (' . implode( ', ', $columns ) . ') VALUES (' . implode( ', ', $sql ) . ') ON DUPLICATE KEY UPDATE ' . implode( ', ', $updates );
		if ( false === $wpdb->query( $query ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our own table; every value is escaped by literal().
			return self::db_error();
		}
		return true;
	}

	/**
	 * Turn a finished run's staged rows into the Before (or the check), replacing the old rows of those slots.
	 * All or nothing: a failure rolls back, so the old Before stays.
	 *
	 * @param string               $run_id      The run.
	 * @param string               $staged_kind `before_new` or `check_new`.
	 * @param int[]                $page_ids    Pages to commit.
	 * @param string[]             $widths      Widths to commit.
	 * @param array<int, string[]> $pairs       Page id → widths: when given, only these (page, width) pairs are replaced (F9).
	 * @return true|WP_Error
	 */
	public static function commit( string $run_id, string $staged_kind, array $page_ids, array $widths, array $pairs = array() ) {
		global $wpdb;

		if ( ! in_array( $staged_kind, self::STAGED, true ) || 1 !== preg_match( '/^[0-9a-f]{32}$/', $run_id ) ) {
			return new WP_Error( 'perfvrt_bad_row', 'Bad run or kind.', array( 'status' => 400 ) );
		}
		$pages = array_values( array_unique( array_map( 'intval', $page_ids ) ) );
		$wids  = array_values( array_intersect( array_unique( $widths ), self::WIDTHS ) );
		if ( array() === $pages || array() === $wids ) {
			return true;
		}

		$final   = 'before_new' === $staged_kind ? 'before' : 'check';
		$doomed  = 'before_new' === $staged_kind ? array( 'before', 'check' ) : array( 'check' );
		$table   = '`' . Lifecycle::table() . '`';
		$in_page = implode( ',', $pages );
		$in_wid  = implode( ',', array_map( array( self::class, 'literal' ), $wids ) );
		$slots   = self::slots( $pairs, "page_id IN ({$in_page}) AND width IN ({$in_wid})" );
		$in_kind = implode( ',', array_map( array( self::class, 'literal' ), $doomed ) );
		$run     = self::literal( $run_id );
		$staged  = self::literal( $staged_kind );
		$new     = self::literal( $final );

		$steps = array(
			'START TRANSACTION',
			"DELETE FROM {$table} WHERE {$slots} AND kind IN ({$in_kind})",
			"UPDATE {$table} SET kind = {$new} WHERE run_id = {$run} AND kind = {$staged} AND {$slots}",
			'COMMIT',
		);
		foreach ( $steps as $query ) {
			if ( false === $wpdb->query( $query ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our own table; ids are cast, strings escaped.
				$error = self::db_error();
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return $error;
			}
		}
		return true;
	}

	/**
	 * The SQL condition naming the slots a commit replaces: the given pairs, else the fallback.
	 *
	 * @param array<int, string[]> $pairs    Page id → widths.
	 * @param string               $fallback The condition when there are no pairs.
	 */
	private static function slots( array $pairs, string $fallback ): string {
		$parts = array();
		foreach ( $pairs as $page => $widths ) {
			$wids = array_values( array_intersect( self::WIDTHS, $widths ) );
			if ( array() !== $wids ) {
				$parts[] = '(page_id = ' . (int) $page . ' AND width IN (' . implode( ',', array_map( array( self::class, 'literal' ), $wids ) ) . '))';
			}
		}
		return array() === $parts ? $fallback : '(' . implode( ' OR ', $parts ) . ')';
	}

	/**
	 * Delete every staged row whose run is not the given one.
	 *
	 * @param string|null $except_run_id A run to keep, or null to delete all staged rows.
	 * @return int Rows deleted.
	 */
	public static function discard_staged( ?string $except_run_id = null ): int {
		global $wpdb;

		$table = Lifecycle::table();
		$kinds = implode( ',', array_map( array( self::class, 'literal' ), self::STAGED ) );
		$where = "kind IN ({$kinds})";
		if ( null !== $except_run_id ) {
			$where .= ' AND run_id <> ' . self::literal( $except_run_id );
		}
		$deleted = $wpdb->query( "DELETE FROM `{$table}` WHERE {$where}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table; values escaped.
		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * Delete all of a page's rows.
	 *
	 * @param int $page_id The page.
	 */
	public static function delete_page( int $page_id ): void {
		global $wpdb;
		$wpdb->delete( Lifecycle::table(), array( 'page_id' => $page_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Nothing to cache.
	}

	/**
	 * List rows, without `data`, `skip` and `diff`.
	 *
	 * @param array<string, mixed> $where Optional equality filters: page_id, width, kind, run_id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function rows( array $where = array() ): array {
		global $wpdb;

		$table = Lifecycle::table();
		$sql   = 'SELECT ' . self::LIST_COLUMNS . " FROM `{$table}`" . self::where( $where ) . ' ORDER BY page_id, width, kind';
		$rows  = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our own table; values escaped.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One full row, or null.
	 *
	 * @param int    $page_id The page.
	 * @param string $width   desktop or phone.
	 * @param string $kind    The kind.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $page_id, string $width, string $kind ): ?array {
		global $wpdb;

		$table = Lifecycle::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE page_id = %d AND width = %s AND kind = %s", $page_id, $width, $kind ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table name.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * A page's `before` and `check` rows with their data, in one query.
	 *
	 * @param int $page_id The page.
	 * @return array<string, array<string, array<string, mixed>>> Kind → width → full row.
	 */
	public static function compare_rows( int $page_id ): array {
		global $wpdb;

		$table = Lifecycle::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE page_id = %d AND kind IN ('before','check')", $page_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table name.
		$out   = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ $row['kind'] ][ $row['width'] ] = $row;
		}
		return $out;
	}

	/**
	 * Rewrite a stored check's comparison (result, differences, their total) after the left-out parts changed.
	 *
	 * @param int    $row_id     The check row's id.
	 * @param string $result     The new result.
	 * @param string $diff       The differences as JSON.
	 * @param int    $diff_count Their true total.
	 */
	public static function set_comparison( int $row_id, string $result, string $diff, int $diff_count ): void {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Nothing to cache.
			Lifecycle::table(),
			array(
				'result'     => $result,
				'diff'       => $diff,
				'diff_count' => $diff_count,
			),
			array( 'id' => $row_id ),
			array( '%s', '%s', '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Make each given page and width's check the new Before: the Before row takes the check's data, date, run
	 * and part count byte for byte (its state, skip list and skipped count stay), and the check row becomes
	 * `same` with no differences. One transaction; a failure rolls back and the old Before stays.
	 *
	 * @param array<int, string[]> $pairs Page id → widths to accept.
	 * @return true|WP_Error
	 */
	public static function accept( array $pairs ) {
		global $wpdb;

		$table = '`' . Lifecycle::table() . '`';
		$any   = array();
		foreach ( $pairs as $page => $widths ) {
			$in    = implode( ',', array_map( array( self::class, 'literal' ), array_values( array_intersect( self::WIDTHS, $widths ) ) ) );
			$any[] = '(b.page_id = ' . (int) $page . " AND b.width IN ({$in}))";
		}
		if ( array() === $any ) {
			return true;
		}
		$steps = array(
			'START TRANSACTION',
			"UPDATE {$table} b JOIN {$table} c ON c.page_id = b.page_id AND c.width = b.width AND c.kind = 'check' SET b.data = c.data, b.taken = c.taken, b.run_id = c.run_id, b.parts = c.parts, c.result = 'same', c.diff = '[]', c.diff_count = 0 WHERE b.kind = 'before' AND (" . implode( ' OR ', $any ) . ')',
			'COMMIT',
		);
		foreach ( $steps as $query ) {
			if ( false === $wpdb->query( $query ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our own table; ids are cast, strings escaped.
				$error = self::db_error();
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return $error;
			}
		}
		return true;
	}

	/**
	 * The distinct run ids of all rows.
	 *
	 * @return string[]
	 */
	public static function run_ids(): array {
		global $wpdb;

		$table = Lifecycle::table();
		$ids   = $wpdb->get_col( "SELECT DISTINCT run_id FROM `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table name.
		return is_array( $ids ) ? array_map( 'strval', $ids ) : array();
	}

	/**
	 * Check a row against the allowed kinds, widths, states, run id and size.
	 *
	 * @param array<string, mixed> $row The row.
	 */
	private static function validate( array $row ): ?WP_Error {
		$ok = isset( $row['page_id'], $row['width'], $row['kind'], $row['run_id'], $row['state'] )
			&& in_array( $row['kind'], self::STAGED, true )
			&& in_array( $row['width'], self::WIDTHS, true )
			&& in_array( $row['state'], self::STATES, true )
			&& is_string( $row['run_id'] ) && 1 === preg_match( '/^[0-9a-f]{32}$/', $row['run_id'] );
		if ( ! $ok ) {
			return new WP_Error( 'perfvrt_bad_row', 'The capture row is not valid.', array( 'status' => 400 ) );
		}
		if ( isset( $row['data'] ) && strlen( (string) $row['data'] ) > self::MAX_BYTES ) {
			return new WP_Error( 'perfvrt_too_large', 'The capture is too large.', array( 'status' => 413 ) );
		}
		return null;
	}

	/**
	 * A WHERE clause from equality filters on known columns.
	 *
	 * @param array<string, mixed> $where Filters.
	 */
	private static function where( array $where ): string {
		$parts = array();
		foreach ( array( 'page_id', 'width', 'kind', 'run_id' ) as $column ) {
			if ( isset( $where[ $column ] ) ) {
				$parts[] = "`{$column}` = " . self::literal( 'page_id' === $column ? (int) $where[ $column ] : (string) $where[ $column ] );
			}
		}
		return array() === $parts ? '' : ' WHERE ' . implode( ' AND ', $parts );
	}

	/**
	 * An SQL literal for a value: NULL, an integer, or an escaped quoted string.
	 *
	 * @param mixed $value The value.
	 */
	public static function literal( $value ): string {
		global $wpdb;
		if ( null === $value ) {
			return 'NULL';
		}
		if ( is_int( $value ) ) {
			return (string) $value;
		}
		return "'" . $wpdb->_real_escape( (string) $value ) . "'";
	}

	/**
	 * The last database error as a WP_Error.
	 */
	private static function db_error(): WP_Error {
		global $wpdb;
		return new WP_Error( 'perfvrt_db_error', (string) $wpdb->last_error, array( 'status' => 500 ) );
	}
}
