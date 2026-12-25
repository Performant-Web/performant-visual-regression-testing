<?php
/**
 * Results: the read side of the last check (SPEC F6).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Lifecycle;
use Performant\VisualRegression\Pages;
use Performant\VisualRegression\Results;
use Performant\VisualRegression\Runs;
use Performant\VisualRegression\Versions;
use WP_UnitTestCase;

/**
 * Covers F6's list, counts and the updates line.
 */
class ResultsTest extends WP_UnitTestCase {

	private const BEFORE = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
	private const CHECK  = 'cccccccccccccccccccccccccccccccc';

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop_table();
		foreach ( array( 'perfvrt_pages', 'perfvrt_run', 'perfvrt_snapshots', 'perfvrt_settings' ) as $option ) {
			delete_option( $option );
		}
		Lifecycle::install_site();
		Pages::add( home_url( '/about/' ) );
	}

	public function tear_down() {
		$this->drop_table();
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		parent::tear_down();
	}

	private function drop_table(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
	}

	private function row( int $page, string $width, string $kind, array $extra = array() ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Lifecycle::table(),
			array_merge(
				array(
					'page_id' => $page,
					'width'   => $width,
					'kind'    => $kind,
					'run_id'  => 'check' === $kind ? self::CHECK : self::BEFORE,
					'taken'   => 'check' === $kind ? '2026-03-06 10:00:00' : '2026-03-05 10:00:00',
					'state'   => 'ok',
					'result'  => 'check' === $kind ? 'same' : null,
				),
				$extra
			)
		);
	}

	private function snapshots( string $from, string $to ): void {
		foreach ( array(
			self::BEFORE => $from,
			self::CHECK  => $to,
		) as $run => $version ) {
			$snap            = Versions::snapshot();
			$snap['plugins'] = array(
				array(
					'file'    => 'lab/lab.php',
					'name'    => 'Lab Plugin',
					'version' => $version,
				),
			);
			Versions::store( $run, $snap );
		}
	}

	public function test_rows_order_and_not_checked_yet(): void {
		$this->row( 2, 'desktop', 'before' );
		$this->row( 1, 'phone', 'before' );
		$this->row( 1, 'desktop', 'before' );
		$this->row(
			1,
			'desktop',
			'check',
			array(
				'result'     => 'changed',
				'diff_count' => 3,
			)
		);
		$out = Results::summary();
		$this->assertSame( array( '1-desktop', '1-phone', '2-desktop', '2-phone' ), array_map( fn( $r ) => $r['page_id'] . '-' . $r['width'], $out['rows'] ) );
		$this->assertSame( 'changed', $out['rows'][0]['result'] );
		$this->assertNull( $out['rows'][1]['result'] );
		$this->assertSame( 1, $out['counts']['changed'] );
		$this->assertSame( 1, array_sum( $out['counts'] ) );
	}

	public function test_switched_off_width_is_left_out(): void {
		update_option( 'perfvrt_settings', array( 'widths' => array( 'desktop' ) ) );
		$this->row( 1, 'desktop', 'check' );
		$this->row( 1, 'phone', 'check', array( 'result' => 'changed' ) );
		$out = Results::summary();
		$this->assertCount( 2, $out['rows'] );
		$this->assertSame( 1, $out['counts']['same'] );
		$this->assertSame( 0, $out['counts']['changed'] );
	}

	public function test_widths_read_through_runs(): void {
		update_option( 'perfvrt_settings', array( 'widths' => array( 'phone' ) ) );
		$this->assertSame( array( 'phone' ), Results::widths() );
		update_option( 'perfvrt_settings', array( 'widths' => 'tablet' ) );
		$this->assertSame( array( 'desktop', 'phone' ), Results::widths() );
		$this->assertSame( array_keys( Runs::widths() ), Results::widths() );
	}

	public function test_updates_text(): void {
		$this->row( 1, 'desktop', 'before' );
		$this->row( 1, 'desktop', 'check' );
		$this->snapshots( '1.0.0', '1.1.0' );
		$text = Results::summary()['updates']['text'];
		$this->assertStringStartsWith( 'Since the Before (taken ', $text );
		$this->assertStringContainsString( 'Lab Plugin 1.0.0 → 1.1.0', $text );
	}

	public function test_oldest_before_wording(): void {
		$this->row( 1, 'desktop', 'before' );
		$this->row( 2, 'desktop', 'before', array( 'taken' => '2026-03-04 10:00:00' ) );
		$this->row( 1, 'desktop', 'check' );
		$this->row( 2, 'desktop', 'check' );
		$this->snapshots( '1.0.0', '1.1.0' );
		$this->assertStringStartsWith( 'Since the oldest Before (taken ', Results::summary()['updates']['text'] );
	}

	public function test_nothing_updated(): void {
		$this->row( 1, 'desktop', 'before' );
		$this->row( 1, 'desktop', 'check' );
		$this->snapshots( '1.0.0', '1.0.0' );
		$this->assertSame( 'Nothing was updated between the Before and this check.', Results::summary()['updates']['text'] );
	}

	public function test_edited_after_the_before(): void {
		$post                         = self::factory()->post->create();
		$pages                        = get_option( 'perfvrt_pages' );
		$pages['pages'][1]['post_id'] = $post;
		update_option( 'perfvrt_pages', $pages );
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => '2026-03-05 12:00:00' ), array( 'ID' => $post ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $post );
		$this->row( 2, 'desktop', 'before' );
		$this->row( 2, 'desktop', 'check' );
		$rows = array_values( array_filter( Results::summary()['rows'], fn( $r ) => 2 === $r['page_id'] ) );
		$this->assertTrue( $rows[0]['edited'] );
	}

	// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact fixtures.
	public function test_line_text_for_each_kind(): void {
		$cases = array(
			array( array( 'kind' => 'script_error', 'to' => 'boom' ), 'New script error: boom' ),
			array( array( 'kind' => 'file_failed', 'to' => 'a.js' ), 'A file no longer loads: a.js' ),
			array( array( 'kind' => 'image_broken', 'to' => 'a.png' ), 'An image no longer loads: a.png' ),
			array( array( 'kind' => 'removed', 'name' => 'div', 'inside' => 0 ), 'Gone: div' ),
			array( array( 'kind' => 'removed', 'name' => 'div', 'inside' => 3 ), 'Gone: div (with 3 parts inside it)' ),
			array( array( 'kind' => 'removed', 'name' => 'div', 'inside' => 1 ), 'Gone: div (with 1 part inside it)' ),
			array( array( 'kind' => 'added', 'name' => 'p', 'inside' => 2 ), 'New: p (with 2 parts inside it)' ),
			array( array( 'kind' => 'added', 'name' => 'p', 'inside' => 1 ), 'New: p (with 1 part inside it)' ),
			array( array( 'kind' => 'moved', 'inside' => 1, 'to' => 3 ), '1 other part moved, by up to 3 pixels' ),
			array( array( 'kind' => 'resized', 'name' => 'div', 'from' => '10 × 20', 'to' => '10 × 30' ), 'div changed size: 10 × 20 → 10 × 30' ),
			array( array( 'kind' => 'restyled', 'name' => 'p', 'prop' => 'c', 'from' => 'red', 'to' => 'blue' ), 'p: text colour changed, red → blue' ),
			array( array( 'kind' => 'restyled', 'name' => 'p', 'prop' => 'bg', 'from' => 'a', 'to' => 'b' ), 'p: background changed, a → b' ),
			array( array( 'kind' => 'restyled', 'name' => 'p', 'prop' => 'ff', 'from' => 'a', 'to' => 'b' ), 'p: font changed, a → b' ),
			array( array( 'kind' => 'restyled', 'name' => 'p', 'prop' => 'fs', 'from' => '1', 'to' => '2' ), 'p: text size changed, 1 → 2' ),
			array( array( 'kind' => 'restyled', 'name' => 'p', 'prop' => 'fw', 'from' => '400', 'to' => '700' ), 'p: text weight changed, 400 → 700' ),
			array( array( 'kind' => 'restyled', 'name' => 'p', 'prop' => 'op', 'from' => '1', 'to' => '0.5' ), 'p: opacity changed, 1 → 0.5' ),
			array( array( 'kind' => 'moved', 'inside' => 4, 'to' => 12 ), '4 other parts moved, by up to 12 pixels' ),
			array( array( 'kind' => 'page_size', 'prop' => 'height', 'from' => 900, 'to' => 1000 ), 'The page is 100 pixels taller: 900 → 1000' ),
			array( array( 'kind' => 'page_size', 'prop' => 'height', 'from' => 1000, 'to' => 900 ), 'The page is 100 pixels shorter: 1000 → 900' ),
			array( array( 'kind' => 'page_size', 'prop' => 'width', 'from' => 1280, 'to' => 1300 ), 'The page is 20 pixels wider: 1280 → 1300' ),
			array( array( 'kind' => 'page_size', 'prop' => 'width', 'from' => 1300, 'to' => 1280 ), 'The page is 20 pixels narrower: 1300 → 1280' ),
			array( array( 'kind' => 'text', 'name' => 'h1' ), 'h1: wording changed' ),
		);
		foreach ( $cases as list( $diff, $text ) ) {
			$this->assertSame( $text, Results::line( $diff ) );
		}
		$this->assertSame( 'Gone: &lt;b&gt;', Results::line( array( 'kind' => 'removed', 'name' => '<b>' ) ) );
	}

	public function test_detail_reads_boxes_only(): void {
		$data = wp_json_encode( array( 'docW' => 10, 'docH' => 20, 'truncated' => true, 'errors' => array( 'x' ), 'els' => array( array( 'k' => 'a', 'x' => 1, 'y' => 2, 'w' => 3, 'h' => 4, 'tx' => 'secret' ) ) ) );
		$this->row( 1, 'desktop', 'before', array( 'data' => $data ) );
		$this->row( 1, 'desktop', 'check', array( 'result' => 'changed', 'data' => $data, 'diff' => '[]' ) );
		$detail = Results::detail( 1, 'desktop' );
		$this->assertSame( array( 'k' => 'a', 'x' => 1, 'y' => 2, 'w' => 3, 'h' => 4 ), $detail['now']['els'][0] );
		$this->assertSame( array( 'docW', 'docH', 'truncated', 'els' ), array_keys( $detail['before'] ) );
		$this->assertNull( Results::detail( 99, 'desktop' ) );
	}
	// phpcs:enable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

	private function fixture( string $name ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/captures/' . $name . '.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact fixtures.
	private function stored_break( array $widths = array( 'desktop', 'phone' ) ): string {
		$gone = json_decode( $this->fixture( 'lab-break-gone' ), true );
		$data = json_decode( $this->fixture( 'lab-stable' ), true );
		$diff = \Performant\VisualRegression\Comparer::compare( $data, $gone, array(), 2 );
		foreach ( $widths as $width ) {
			$this->row( 1, $width, 'before', array( 'data' => $this->fixture( 'lab-stable' ), 'skip' => '[]' ) );
			$this->row( 1, $width, 'check', array( 'result' => 'changed', 'data' => $this->fixture( 'lab-break-gone' ), 'diff' => wp_json_encode( $diff['diff'] ), 'diff_count' => $diff['count'] ) );
		}
		return $diff['diff'][0]['key'];
	}
	// phpcs:enable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

	public function test_compare_again_on_ignore_and_stop_ignoring(): void {
		update_option( 'perfvrt_settings', array( 'widths' => array( 'desktop' ) ) );
		$key = $this->stored_break();
		$this->assertSame( 'a.cta "Buy now"', Results::part_name( 1, $key ) );

		Pages::ignore( 1, $key, 'a.cta "Buy now"' );
		Results::compare_again( 1 );
		foreach ( array( 'desktop', 'phone' ) as $width ) {
			$check = \Performant\VisualRegression\CaptureStore::get( 1, $width, 'check' );
			$this->assertSame( 'same', $check['result'], $width );
			$this->assertSame( 0, (int) $check['diff_count'] );
			$this->assertSame( '[]', $check['diff'] );
		}

		Pages::unignore( 1, $key );
		Results::compare_again( 1 );
		foreach ( array( 'desktop', 'phone' ) as $width ) {
			$check = \Performant\VisualRegression\CaptureStore::get( 1, $width, 'check' );
			$this->assertSame( 'changed', $check['result'], $width );
			$this->assertSame( 1, (int) $check['diff_count'] );
		}
	}

	public function test_compare_again_makes_no_capture_and_stays_in_budget(): void {
		global $wpdb;
		$key = $this->stored_break();
		Pages::ignore( 1, $key, 'a.cta' );
		$rows    = count( \Performant\VisualRegression\CaptureStore::rows() );
		$queries = $wpdb->num_queries;
		Results::compare_again( 1 );
		$this->assertLessThanOrEqual( 12 + 4 * count( Pages::all() ), $wpdb->num_queries - $queries );
		$this->assertSame( $rows, count( \Performant\VisualRegression\CaptureStore::rows() ) );
	}

	private function pair( int $page, string $width, string $result, array $before = array() ): void {
		$base = array(
			'data' => '{"els":[]}',
			'skip' => '["a"]',
		);
		$this->row( $page, $width, 'before', array_merge( $base, $before ) );
		$this->row(
			$page,
			$width,
			'check',
			array(
				'result'     => $result,
				'data'       => '{"els":[],"docH":9}',
				'diff'       => '[{"kind":"added"}]',
				'diff_count' => 1,
				'parts'      => 7,
			)
		);
	}

	public function test_accept_replaces_before_byte_for_byte(): void {
		$this->pair( 1, 'desktop', 'changed' );
		$this->pair( 1, 'phone', 'text_only' );
		$out = Results::accept( array( 1 ) );
		$this->assertSame( array( 1 ), $out['accepted'] );
		$this->assertSame( '', $out['message'] );
		foreach ( array( 'desktop', 'phone' ) as $width ) {
			$before = \Performant\VisualRegression\CaptureStore::get( 1, $width, 'before' );
			$check  = \Performant\VisualRegression\CaptureStore::get( 1, $width, 'check' );
			$this->assertSame( $check['data'], $before['data'] );
			$this->assertSame( '["a"]', $before['skip'] );
			$this->assertSame( $check['taken'], $before['taken'] );
			$this->assertSame( self::CHECK, $before['run_id'] );
			$this->assertSame( 'ok', $before['state'] );
			$this->assertSame( 'same', $check['result'] );
			$this->assertSame( '[]', $check['diff'] );
			$this->assertSame( 0, (int) $check['diff_count'] );
		}
	}

	public function test_accept_all_leaves_a_page_that_did_not_load(): void {
		Pages::add( home_url( '/two/' ) );
		$this->pair( 1, 'desktop', 'http_error' );
		$this->pair( 2, 'desktop', 'changed' );
		$out = Results::accept( 'all' );
		$this->assertSame( array( 2 ), $out['accepted'] );
		$this->assertSame( '1 page was not accepted because it did not load.', $out['message'] );
		$this->assertSame( '{"els":[]}', \Performant\VisualRegression\CaptureStore::get( 1, 'desktop', 'before' )['data'] );
		$this->assertSame( 'http_error', \Performant\VisualRegression\CaptureStore::get( 1, 'desktop', 'check' )['result'] );
		$this->assertSame( '{"els":[],"docH":9}', \Performant\VisualRegression\CaptureStore::get( 2, 'desktop', 'before' )['data'] );
	}

	public function test_accept_without_check_or_with_unknown_page(): void {
		$this->row( 1, 'desktop', 'before' );
		$this->assertSame( 'perfvrt_no_check', Results::accept( 'all' )->get_error_code() );
		$this->row( 1, 'desktop', 'check', array( 'result' => 'changed' ) );
		$this->assertSame( 'perfvrt_bad_pages', Results::accept( array( 99 ) )->get_error_code() );
	}

	public function test_accept_leaves_a_switched_off_width_and_stays_in_budget(): void {
		global $wpdb;
		update_option( 'perfvrt_settings', array( 'widths' => array( 'desktop' ) ) );
		$this->pair( 1, 'desktop', 'changed' );
		$this->pair( 1, 'phone', 'changed' );
		$queries = $wpdb->num_queries;
		Results::accept( 'all' );
		$this->assertLessThanOrEqual( 12 + 4 * count( Pages::all() ), $wpdb->num_queries - $queries );
		$this->assertSame( '{"els":[]}', \Performant\VisualRegression\CaptureStore::get( 1, 'phone', 'before' )['data'] );
		$this->assertSame( 'changed', \Performant\VisualRegression\CaptureStore::get( 1, 'phone', 'check' )['result'] );
	}

	public function test_a_pages_own_widths_hide_its_other_rows(): void {
		\Performant\VisualRegression\Pages::set_widths( 1, array( 'phone' ) );
		$this->row( 1, 'desktop', 'check', array( 'result' => 'changed' ) );
		$this->row( 1, 'phone', 'check' );
		$out = Results::summary();
		$this->assertSame( 1, $out['counts']['same'] );
		$this->assertSame( 0, $out['counts']['changed'] );
		$this->assertStringNotContainsString( 'changed', \Performant\VisualRegression\Status::header()['text'] );
		Results::accept( 'all' );
		$this->assertSame( 'changed', \Performant\VisualRegression\CaptureStore::get( 1, 'desktop', 'check' )['result'] );
		\Performant\VisualRegression\Pages::set_widths( 1, null );
		$this->assertSame( 1, Results::summary()['counts']['changed'] );
	}

	public function test_accept_with_three_widths_stays_in_budget(): void {
		global $wpdb;
		update_option( 'perfvrt_settings', array( 'widths' => array( 'desktop', 'tablet', 'phone' ) ), false );
		Pages::add( home_url( '/two/' ) );
		foreach ( array( 1, 2 ) as $page ) {
			foreach ( array( 'desktop', 'tablet', 'phone' ) as $width ) {
				$this->pair( $page, $width, 'changed' );
			}
		}
		$queries = $wpdb->num_queries;
		$out     = Results::accept( 'all' );
		$this->assertLessThanOrEqual( 12 + 4 * count( Pages::all() ), $wpdb->num_queries - $queries );
		$this->assertSame( array( 1, 2 ), $out['accepted'] );
		foreach ( array( 1, 2 ) as $page ) {
			foreach ( array( 'desktop', 'tablet', 'phone' ) as $width ) {
				$before = \Performant\VisualRegression\CaptureStore::get( $page, $width, 'before' );
				$check  = \Performant\VisualRegression\CaptureStore::get( $page, $width, 'check' );
				$this->assertSame( $check['data'], $before['data'], $page . ' ' . $width );
			}
		}
	}

	public function test_ignore_and_compare_again_with_three_widths_stays_in_budget(): void {
		global $wpdb;
		update_option( 'perfvrt_settings', array( 'widths' => array( 'desktop', 'tablet', 'phone' ) ), false );
		$key = $this->stored_break( array( 'desktop', 'tablet', 'phone' ) );
		Pages::ignore( 1, $key, 'a.cta' );
		$rows    = count( \Performant\VisualRegression\CaptureStore::rows() );
		$queries = $wpdb->num_queries;
		Results::compare_again( 1 );
		$this->assertLessThanOrEqual( 12 + 4 * count( Pages::all() ), $wpdb->num_queries - $queries );
		$this->assertSame( $rows, count( \Performant\VisualRegression\CaptureStore::rows() ) );
		foreach ( array( 'desktop', 'tablet', 'phone' ) as $width ) {
			$this->assertSame( 'same', \Performant\VisualRegression\CaptureStore::get( 1, $width, 'check' )['result'], $width );
		}
	}
}
