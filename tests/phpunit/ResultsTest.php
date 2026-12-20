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
}
