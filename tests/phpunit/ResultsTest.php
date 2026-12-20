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
			array( array( 'kind' => 'added', 'name' => 'p', 'inside' => 2 ), 'New: p (with 2 parts inside it)' ),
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
}
