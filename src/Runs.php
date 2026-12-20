<?php
/**
 * The one active run: start, save, finish, cancel, expire (SPEC F4).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

use Performant\VisualRegression\Core\Events;
use WP_Error;

/**
 * Keeps the active run in one option. A run changes nothing that is shown until finish() commits it
 * (Must never 7); nothing here schedules anything (Must never 6). Permissions are checked by the callers.
 */
final class Runs {

	public const OPTION  = 'perfvrt_run';
	public const EXPIRES = 600;

	private const DEFAULT_PX = array(
		'desktop' => 1280,
		'phone'   => 390,
	);

	/**
	 * The active run, or null when none runs or the last one expired.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function active(): ?array {
		$run = self::load();
		return null !== $run && ( time() - (int) $run['last'] ) <= self::EXPIRES ? $run : null;
	}

	/**
	 * Start a run.
	 *
	 * @param string     $type     `before` or `check`.
	 * @param int[]|null $page_ids Pages to capture, or null for every watched page.
	 * @param int        $user_id  The administrator starting it.
	 * @return array{run: array<string, mixed>, items: array<int, array<string, mixed>>}|WP_Error
	 */
	public static function start( string $type, ?array $page_ids, int $user_id ) {
		if ( ! in_array( $type, array( 'before', 'check' ), true ) ) {
			return new WP_Error( 'perfvrt_bad_type', 'The run type is not supported.', array( 'status' => 400 ) );
		}
		if ( 'check' === $type && null !== $page_ids ) {
			return new WP_Error( 'perfvrt_bad_pages', 'A check covers every watched page.', array( 'status' => 400 ) );
		}
		$busy = self::active();
		if ( null !== $busy ) {
			$user = get_userdata( (int) $busy['user'] );
			return new WP_Error(
				'perfvrt_busy',
				'A run is in progress.',
				array(
					'status'  => 409,
					'user'    => $user ? $user->display_name : '',
					'started' => (int) $busy['started'],
				)
			);
		}
		$pages = self::pick_pages( $page_ids );
		if ( is_wp_error( $pages ) ) {
			return $pages;
		}

		if ( 'check' === $type && ! self::has_before() ) {
			return new WP_Error( 'perfvrt_no_before', 'Take the Before first.', array( 'status' => 409 ) );
		}

		self::discard_expired();
		CaptureStore::discard_staged();

		$id    = bin2hex( random_bytes( 16 ) );
		$items = self::items( $pages, $id, 'check' === $type ? 1 : 2 );
		$now   = time();
		$run   = array(
			'id'      => $id,
			'type'    => $type,
			'user'    => $user_id,
			'started' => $now,
			'last'    => $now,
			'items'   => $items,
			'saved'   => array(),
		);
		self::store( $run );
		Versions::store( $id, Versions::snapshot() );

		return array(
			'run'   => $run,
			'items' => $items,
		);
	}

	/**
	 * Accept one capture (or its failure) for an item of the active run.
	 *
	 * @param string      $run_id  The run id.
	 * @param int         $page    Page id.
	 * @param string      $width   desktop or phone.
	 * @param int         $pass    The pass.
	 * @param string      $state   One of F3's states.
	 * @param int|null    $status  HTTP status, kept for http_error and rejected only.
	 * @param string|null $capture The capture JSON, required for `ok` and refused otherwise.
	 * @return true|WP_Error
	 */
	public static function save( string $run_id, int $page, string $width, int $pass, string $state, ?int $status, ?string $capture ) {
		$run = self::match( $run_id );
		if ( is_wp_error( $run ) ) {
			return $run;
		}
		$item = self::find_item( $run, $page, $width );
		if ( null === $item || $pass < 1 || $pass > (int) $item['passes'] ) {
			return self::bad_capture( 'That page, width or pass is not part of the run.' );
		}
		if ( ! in_array( $state, CaptureStore::STATES, true ) || ( 'ok' === $state ) !== ( null !== $capture ) ) {
			return self::bad_capture( 'The state and the capture do not agree.' );
		}
		if ( 2 === $pass ) {
			return self::save_pass_two( $run, $page, $width, $state, $status, $capture );
		}
		$check   = 'check' === $run['type'];
		$decoded = null;
		$row     = array(
			'page_id'     => $page,
			'width'       => $width,
			'kind'        => $check ? 'check_new' : 'before_new',
			'run_id'      => $run_id,
			'state'       => $state,
			'http_status' => in_array( $state, array( 'http_error', 'rejected' ), true ) ? $status : null,
		);
		if ( null !== $capture ) {
			$checked = CaptureSchema::check( $capture );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
			$decoded      = $checked;
			$row['data']  = $capture;
			$row['parts'] = count( $checked['els'] );
		}
		if ( $check ) {
			$row = array_merge( $row, self::compared( $page, $width, $state, $decoded ) );
		}
		$stored = CaptureStore::put_staged( $row );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		unset( $run['saved'][ "{$page}:{$width}:2" ] );
		return self::mark_saved( $run, $page, $width, $pass );
	}

	/**
	 * Pass 2: find the parts that change by themselves, or mark the item as not sound (F4 step 4).
	 *
	 * @param array<string, mixed> $run     The run.
	 * @param int                  $page    Page id.
	 * @param string               $width   Width.
	 * @param string               $state   Pass 2's state.
	 * @param int|null             $status  HTTP status.
	 * @param string|null          $capture Pass 2's capture, for `ok`.
	 * @return true|WP_Error
	 */
	private static function save_pass_two( array $run, int $page, string $width, string $state, ?int $status, ?string $capture ) {
		$row = CaptureStore::get( $page, $width, 'before_new' );
		if ( null === $row || $row['run_id'] !== $run['id'] || 'ok' !== $row['state'] || empty( $run['saved'][ "{$page}:{$width}:1" ] ) ) {
			return self::bad_capture( 'Pass 2 needs a pass 1 that loaded.' );
		}
		$new = array(
			'page_id'     => $page,
			'width'       => $width,
			'kind'        => 'before_new',
			'run_id'      => $run['id'],
			'state'       => $state,
			'http_status' => in_array( $state, array( 'http_error', 'rejected' ), true ) ? $status : null,
		);
		if ( 'ok' === $state ) {
			$checked = CaptureSchema::check( (string) $capture );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
			$first = json_decode( (string) $row['data'], true );
			$found = Stability::skip( is_array( $first ) ? $first : array(), $checked, Comparer::tolerance() );
			$new   = array_merge(
				$new,
				array(
					'data'    => $row['data'],
					'parts'   => (int) $row['parts'],
					'skip'    => wp_json_encode( $found['skip'] ),
					'skipped' => $found['skipped'],
				)
			);
		}
		$stored = CaptureStore::put_staged( $new );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		return self::mark_saved( $run, $page, $width, 2 );
	}

	/**
	 * Remember that a pass was saved, and keep the run alive.
	 *
	 * @param array<string, mixed> $run   The run.
	 * @param int                  $page  Page id.
	 * @param string               $width Width.
	 * @param int                  $pass  The pass.
	 * @return true
	 */
	private static function mark_saved( array $run, int $page, string $width, int $pass ): bool {
		$run['saved'][ "{$page}:{$width}:{$pass}" ] = true;
		$run['last']                                = time();
		self::store( $run );
		return true;
	}

	/**
	 * Finish the run: the staged rows become the Before.
	 *
	 * @param string $run_id The run id.
	 * @return array<string, int>|WP_Error A Before's summary (pages, loaded, not_loaded, seconds), or a check's pages per result.
	 */
	public static function finish( string $run_id ) {
		$run = self::match( $run_id );
		if ( is_wp_error( $run ) ) {
			return $run;
		}
		$missing = self::missing( $run );
		if ( array() !== $missing ) {
			return new WP_Error(
				'perfvrt_incomplete',
				sprintf( 'Some pages were not captured yet: %d.', count( $missing ) ),
				array(
					'status'  => 409,
					'missing' => $missing,
				)
			);
		}

		$page_ids = array_values( array_unique( array_column( $run['items'], 'page' ) ) );
		$widths   = array_values( array_unique( array_column( $run['items'], 'width' ) ) );
		if ( 'check' === $run['type'] ) {
			return self::finish_check( $run, $page_ids, $widths );
		}
		$summary = self::summary( $run, $page_ids );
		$done    = CaptureStore::commit( $run_id, 'before_new', $page_ids, $widths );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		Versions::prune( CaptureStore::run_ids() );
		delete_option( self::OPTION );
		$state                = get_option( 'perfvrt_state', array() );
		$state                = is_array( $state ) ? $state : array();
		$state['last_before'] = time();
		update_option( 'perfvrt_state', $state, false );
		Events::record( 'before', $summary );
		return $summary;
	}

	/**
	 * Finish a check run: the staged rows replace the `check` rows of the run's widths (F5).
	 *
	 * @param array<string, mixed> $run      The run.
	 * @param int[]                $page_ids Its pages.
	 * @param string[]             $widths   Its widths.
	 * @return array<string, int>|WP_Error Watched pages per result.
	 */
	private static function finish_check( array $run, array $page_ids, array $widths ) {
		$by_page = array();
		foreach ( CaptureStore::rows(
			array(
				'run_id' => $run['id'],
				'kind'   => 'check_new',
			)
		) as $row ) {
			$by_page[ (int) $row['page_id'] ][] = (string) $row['result'];
		}
		$done = CaptureStore::commit( $run['id'], 'check_new', $page_ids, $widths );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		Versions::prune( CaptureStore::run_ids() );
		delete_option( self::OPTION );
		$state               = get_option( 'perfvrt_state', array() );
		$state               = is_array( $state ) ? $state : array();
		$state['last_check'] = time();
		update_option( 'perfvrt_state', $state, false );

		$counts = array_fill_keys( Status::RESULTS, 0 );
		foreach ( $by_page as $results ) {
			++$counts[ Status::page_result( $results ) ];
		}
		Events::record( 'check', array_filter( $counts ) );
		do_action( 'perfvrt_check_finished', $counts );
		return $counts;
	}

	/**
	 * The stored comparison of a new capture with its Before (F5): result, differences and their true total.
	 *
	 * @param int                       $page    Page id.
	 * @param string                    $width   Width.
	 * @param string                    $state   The new capture's state.
	 * @param array<string, mixed>|null $decoded The new capture, when `ok`.
	 * @return array<string, mixed>
	 */
	private static function compared( int $page, string $width, string $state, ?array $decoded ): array {
		$before = CaptureStore::get( $page, $width, 'before' );
		$diff   = array(
			'diff'  => array(),
			'count' => 0,
		);
		if ( null !== $decoded && null !== $before && 'ok' === $before['state'] ) {
			$old  = json_decode( (string) $before['data'], true );
			$out  = array_merge( self::keys( json_decode( (string) $before['skip'], true ) ), self::keys( ( Pages::get( $page )['ignores'] ?? array() ) ) );
			$diff = Comparer::compare( is_array( $old ) ? $old : array(), $decoded, array_values( array_unique( $out ) ), Comparer::tolerance() );
		}
		return array(
			'result'     => Comparer::result( $before, $state, $diff['diff'] ),
			'diff'       => wp_json_encode( $diff['diff'] ),
			'diff_count' => $diff['count'],
		);
	}

	/**
	 * The part keys of a list that is `[ key, … ]`, `[ key => … ]` or `[ { key, name }, … ]`.
	 *
	 * @param mixed $items The list.
	 * @return string[]
	 */
	private static function keys( $items ): array {
		$keys = array();
		foreach ( is_array( $items ) ? $items : array() as $key => $value ) {
			$keys[] = (string) ( is_array( $value ) ? ( $value['key'] ?? '' ) : ( is_int( $key ) ? $value : $key ) );
		}
		return $keys;
	}

	/**
	 * Whether a `before` row with state `ok` exists at a width in use.
	 */
	private static function has_before(): bool {
		foreach ( CaptureStore::rows( array( 'kind' => 'before' ) ) as $row ) {
			if ( 'ok' === $row['state'] && isset( self::widths()[ $row['width'] ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What a run still lacks, as "<page>:<width>:<pass>"; pass 2 is only due where pass 1 was `ok`.
	 *
	 * @param array<string, mixed> $run The run.
	 * @return array<int, string>
	 */
	private static function missing( array $run ): array {
		$states = array();
		foreach ( CaptureStore::rows(
			array(
				'run_id' => $run['id'],
				'kind'   => 'check' === $run['type'] ? 'check_new' : 'before_new',
			)
		) as $row ) {
			$states[ "{$row['page_id']}:{$row['width']}" ] = $row['state'];
		}
		$missing = array();
		foreach ( $run['items'] as $item ) {
			$key = "{$item['page']}:{$item['width']}";
			if ( empty( $run['saved'][ "{$key}:1" ] ) ) {
				$missing[] = "{$key}:1";
			} elseif ( (int) $item['passes'] > 1 && 'ok' === ( $states[ $key ] ?? '' ) && empty( $run['saved'][ "{$key}:2" ] ) ) {
				$missing[] = "{$key}:2";
			}
		}
		return $missing;
	}

	/**
	 * Cancel: drop the active or expired run's staged rows and the run itself. Does nothing when none exists.
	 */
	public static function cancel(): void {
		CaptureStore::discard_staged();
		delete_option( self::OPTION );
		Versions::prune( CaptureStore::run_ids() );
	}

	/**
	 * Remove an expired run's staged rows, snapshot and option.
	 */
	public static function discard_expired(): void {
		if ( null !== self::load() && null === self::active() ) {
			self::cancel();
		}
	}

	/**
	 * The run in the option, read fresh so two administrators see the same one.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function load(): ?array {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$run = get_option( self::OPTION, false );
		return is_array( $run ) && isset( $run['id'], $run['last'] ) ? $run : null;
	}

	/**
	 * Store the run, not autoloaded.
	 *
	 * @param array<string, mixed> $run The run.
	 */
	private static function store( array $run ): void {
		add_option( self::OPTION, $run, '', false );
		update_option( self::OPTION, $run, false );
	}

	/**
	 * The active run when the id matches it.
	 *
	 * @param string $run_id The id given.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function match( string $run_id ) {
		$run = self::active();
		if ( null === $run || ! hash_equals( (string) $run['id'], $run_id ) ) {
			return new WP_Error( 'perfvrt_no_run', 'That run was cancelled or timed out. Nothing was changed.', array( 'status' => 404 ) );
		}
		return $run;
	}

	/**
	 * Watched pages for a run, in id order.
	 *
	 * @param int[]|null $page_ids Wanted pages, or null for all.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private static function pick_pages( ?array $page_ids ) {
		$all = Pages::all();
		if ( array() === $all ) {
			return new WP_Error( 'perfvrt_no_pages', 'No pages are watched yet.', array( 'status' => 400 ) );
		}
		if ( null !== $page_ids ) {
			$wanted = array_map( 'intval', $page_ids );
			$known  = array_map( 'intval', array_column( $all, 'id' ) );
			if ( array() === $wanted || array() !== array_diff( $wanted, $known ) ) {
				return new WP_Error( 'perfvrt_bad_pages', 'A page is not watched.', array( 'status' => 400 ) );
			}
			$all = array_filter(
				$all,
				static function ( array $page ) use ( $wanted ): bool {
					return in_array( (int) $page['id'], $wanted, true );
				}
			);
		}
		usort(
			$all,
			static function ( array $a, array $b ): int {
				return (int) $a['id'] <=> (int) $b['id'];
			}
		);
		return $all;
	}

	/**
	 * The items: each page at each width in use.
	 *
	 * @param array<int, array<string, mixed>> $pages  The pages.
	 * @param string                           $run_id The run id.
	 * @param int                              $passes 2 for a Before, 1 for a check.
	 * @return array<int, array<string, mixed>>
	 */
	private static function items( array $pages, string $run_id, int $passes ): array {
		$widths = self::widths();
		$items  = array();
		foreach ( $pages as $page ) {
			foreach ( $widths as $width => $px ) {
				$items[] = array(
					'page'   => (int) $page['id'],
					'width'  => $width,
					'px'     => $px,
					'url'    => add_query_arg( 'perfvrt_capture', $run_id, (string) $page['url'] ),
					'passes' => $passes,
				);
			}
		}
		return $items;
	}

	/**
	 * The widths in use, with their pixel sizes (320 to 2,000).
	 *
	 * @return array<string, int>
	 */
	public static function widths(): array {
		$settings = get_option( 'perfvrt_settings', array() );
		$use      = is_array( $settings ) && isset( $settings['widths'] ) && is_array( $settings['widths'] ) ? $settings['widths'] : CaptureStore::WIDTHS;
		$out      = array_intersect_key( self::sizes(), array_flip( $use ) );
		return array() === $out ? self::sizes() : $out;
	}

	/**
	 * Both widths' pixel sizes, in use or not (320 to 2,000).
	 *
	 * @return array<string, int>
	 */
	public static function sizes(): array {
		$px  = apply_filters( 'perfvrt_widths', self::DEFAULT_PX );
		$px  = is_array( $px ) ? $px : self::DEFAULT_PX;
		$out = array();
		foreach ( CaptureStore::WIDTHS as $width ) {
			$out[ $width ] = max( 320, min( 2000, (int) ( $px[ $width ] ?? self::DEFAULT_PX[ $width ] ) ) );
		}
		return $out;
	}

	/**
	 * One item of the run, or null.
	 *
	 * @param array<string, mixed> $run   The run.
	 * @param int                  $page  Page id.
	 * @param string               $width Width.
	 * @return array<string, mixed>|null
	 */
	private static function find_item( array $run, int $page, string $width ): ?array {
		foreach ( $run['items'] as $item ) {
			if ( $item['page'] === $page && $item['width'] === $width ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * The summary of a finished run: a page is loaded when every width of it is `ok`.
	 *
	 * @param array<string, mixed> $run      The run.
	 * @param int[]                $page_ids Its pages.
	 * @return array{pages: int, loaded: int, not_loaded: int, seconds: int}
	 */
	private static function summary( array $run, array $page_ids ): array {
		$bad = array();
		foreach ( CaptureStore::rows(
			array(
				'run_id' => $run['id'],
				'kind'   => 'before_new',
			)
		) as $row ) {
			if ( 'ok' !== $row['state'] ) {
				$bad[ (int) $row['page_id'] ] = true;
			}
		}
		return array(
			'pages'      => count( $page_ids ),
			'loaded'     => count( $page_ids ) - count( $bad ),
			'not_loaded' => count( $bad ),
			'seconds'    => max( 0, time() - (int) $run['started'] ),
		);
	}

	/**
	 * A 400 for a save that does not fit the run.
	 *
	 * @param string $message Why.
	 */
	private static function bad_capture( string $message ): WP_Error {
		return new WP_Error( 'perfvrt_bad_capture', $message, array( 'status' => 400 ) );
	}
}
