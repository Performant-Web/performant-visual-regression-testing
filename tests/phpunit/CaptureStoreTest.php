<?php
/**
 * CaptureStore: staged rows, commit by slot, deletes and list reads.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\CaptureStore;
use Performant\VisualRegression\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers SPEC §9 and F4.
 */
class CaptureStoreTest extends WP_UnitTestCase {

	private const RUN_A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
	private const RUN_B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop_table();
		Lifecycle::install_site();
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

	private function count_rows(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
	}

	private function row( int $page, string $width, string $kind, string $run = self::RUN_A, array $extra = array() ): array {
		return array_merge(
			array(
				'page_id' => $page,
				'width'   => $width,
				'kind'    => $kind,
				'run_id'  => $run,
				'state'   => 'ok',
				'data'    => '{}',
			),
			$extra
		);
	}

	private function put( int $page, string $width, string $kind, string $run = self::RUN_A, array $extra = array() ) {
		return CaptureStore::put_staged( $this->row( $page, $width, $kind, $run, $extra ) );
	}

	private function seed_committed( int $page, string $width, string $run ): void {
		global $wpdb;
		foreach ( array( 'before', 'check' ) as $kind ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB
				Lifecycle::table(),
				array(
					'page_id' => $page,
					'width'   => $width,
					'kind'    => $kind,
					'run_id'  => $run,
					'taken'   => '2026-01-01 00:00:00',
					'state'   => 'ok',
					'data'    => 'old-' . $kind,
				)
			);
		}
	}

	public function test_same_slot_twice_leaves_one_row_with_second_values() {
		$this->assertTrue( $this->put( 1, 'desktop', 'before_new', self::RUN_A, array( 'data' => 'one' ) ) );
		$second = array(
			'data'  => 'two',
			'parts' => 3,
		);
		$this->assertTrue( $this->put( 1, 'desktop', 'before_new', self::RUN_B, $second ) );
		$this->assertSame( 1, $this->count_rows() );
		$row = CaptureStore::get( 1, 'desktop', 'before_new' );
		$this->assertSame( 'two', $row['data'] );
		$this->assertSame( self::RUN_B, $row['run_id'] );
		$this->assertSame( '3', (string) $row['parts'] );
	}

	public function test_slots_cap_the_table_at_eight_rows_per_page() {
		global $wpdb;
		for ( $pass = 0; $pass < 2; $pass++ ) {
			for ( $page = 1; $page <= 10; $page++ ) {
				foreach ( array( 'desktop', 'phone' ) as $width ) {
					foreach ( array( 'before', 'check', 'before_new', 'check_new' ) as $kind ) {
						// Committed kinds go in directly: put_staged accepts only staged kinds.
						if ( in_array( $kind, array( 'before', 'check' ), true ) ) {
							$wpdb->query( $wpdb->prepare( 'INSERT INTO `' . Lifecycle::table() . '` (page_id,width,kind,run_id,taken,state) VALUES (%d,%s,%s,%s,NOW(),%s) ON DUPLICATE KEY UPDATE state = VALUES(state)', $page, $width, $kind, self::RUN_A, 'ok' ) ); // phpcs:ignore WordPress.DB
						} else {
							$this->put( $page, $width, $kind );
						}
					}
				}
			}
		}
		$this->assertSame( 80, $this->count_rows() );
	}

	public function test_size_limit() {
		$big = $this->put( 1, 'desktop', 'before_new', self::RUN_A, array( 'data' => str_repeat( 'x', 524289 ) ) );
		$this->assertWPError( $big );
		$this->assertSame( 'perfvrt_too_large', $big->get_error_code() );
		$this->assertSame( 0, $this->count_rows() );

		$data = str_repeat( 'é', 262144 );
		$this->assertSame( 524288, strlen( $data ) );
		$this->assertTrue( $this->put( 1, 'desktop', 'before_new', self::RUN_A, array( 'data' => $data ) ) );
		$this->assertSame( $data, CaptureStore::get( 1, 'desktop', 'before_new' )['data'] );
	}

	public function test_rejects_bad_rows() {
		$this->assertWPError( $this->put( 1, 'desktop', 'before' ) );
		$this->assertWPError( $this->put( 1, 'watch', 'before_new' ) );
		$this->assertWPError( $this->put( 1, 'desktop', 'before_new', 'short' ) );
		$this->assertWPError( $this->put( 1, 'desktop', 'before_new', self::RUN_A, array( 'state' => 'weird' ) ) );
		$this->assertSame( 0, $this->count_rows() );
	}

	public function test_tablet_row_is_accepted() {
		$this->assertNotWPError( $this->put( 1, 'tablet', 'before_new' ) );
		$this->assertSame( 1, $this->count_rows() );
	}

	public function test_commit_replaces_only_its_slot() {
		$this->seed_committed( 1, 'desktop', self::RUN_B );
		$this->seed_committed( 1, 'phone', self::RUN_B );
		$this->seed_committed( 2, 'desktop', self::RUN_B );
		$this->put( 1, 'desktop', 'before_new', self::RUN_A, array( 'data' => 'fresh' ) );
		$this->put( 1, 'phone', 'before_new', self::RUN_A, array( 'data' => 'fresh-phone' ) );

		$untouched = array(
			CaptureStore::get( 1, 'phone', 'before' ),
			CaptureStore::get( 1, 'phone', 'check' ),
			CaptureStore::get( 2, 'desktop', 'before' ),
			CaptureStore::get( 2, 'desktop', 'check' ),
		);

		$this->assertTrue( CaptureStore::commit( self::RUN_A, 'before_new', array( 1 ), array( 'desktop' ) ) );

		$this->assertSame( 'fresh', CaptureStore::get( 1, 'desktop', 'before' )['data'] );
		$this->assertNull( CaptureStore::get( 1, 'desktop', 'check' ) );
		$this->assertNull( CaptureStore::get( 1, 'desktop', 'before_new' ) );
		$this->assertSame( 'fresh-phone', CaptureStore::get( 1, 'phone', 'before_new' )['data'] );
		$this->assertSame(
			$untouched,
			array(
				CaptureStore::get( 1, 'phone', 'before' ),
				CaptureStore::get( 1, 'phone', 'check' ),
				CaptureStore::get( 2, 'desktop', 'before' ),
				CaptureStore::get( 2, 'desktop', 'check' ),
			)
		);
	}

	public function test_commit_check_new_keeps_the_before() {
		$this->seed_committed( 1, 'desktop', self::RUN_B );
		$this->put( 1, 'desktop', 'check_new', self::RUN_A, array( 'data' => 'chk' ) );
		$this->assertTrue( CaptureStore::commit( self::RUN_A, 'check_new', array( 1 ), array( 'desktop' ) ) );
		$this->assertSame( 'old-before', CaptureStore::get( 1, 'desktop', 'before' )['data'] );
		$this->assertSame( 'chk', CaptureStore::get( 1, 'desktop', 'check' )['data'] );
	}

	public function test_failed_rename_rolls_back() {
		$this->seed_committed( 1, 'desktop', self::RUN_B );
		$this->put( 1, 'desktop', 'before_new', self::RUN_A, array( 'data' => 'fresh' ) );

		$break = static function ( $query ) {
			return 0 === strpos( $query, 'UPDATE' ) ? 'UPDATE nonexistent_table SET x = 1' : $query;
		};
		global $wpdb;
		$wpdb->suppress_errors( true );
		add_filter( 'query', $break );
		$result = CaptureStore::commit( self::RUN_A, 'before_new', array( 1 ), array( 'desktop' ) );
		remove_filter( 'query', $break );
		$wpdb->suppress_errors( false );

		$this->assertWPError( $result );
		$this->assertSame( 'perfvrt_db_error', $result->get_error_code() );
		$this->assertSame( 'old-before', CaptureStore::get( 1, 'desktop', 'before' )['data'] );
		$this->assertSame( 'old-check', CaptureStore::get( 1, 'desktop', 'check' )['data'] );
		$this->assertSame( 'fresh', CaptureStore::get( 1, 'desktop', 'before_new' )['data'] );
	}

	public function test_discard_delete_page_and_lists() {
		$this->put( 1, 'desktop', 'before_new', self::RUN_A );
		$this->put( 1, 'phone', 'before_new', self::RUN_B );
		$this->put( 2, 'desktop', 'check_new', self::RUN_B );
		$this->seed_committed( 3, 'desktop', self::RUN_B );

		$this->assertSame( 2, CaptureStore::discard_staged( self::RUN_A ) );
		$this->assertNotNull( CaptureStore::get( 1, 'desktop', 'before_new' ) );
		$this->assertNull( CaptureStore::get( 1, 'phone', 'before_new' ) );
		$this->assertNotNull( CaptureStore::get( 3, 'desktop', 'before' ) );

		$rows = CaptureStore::rows( array( 'page_id' => 3 ) );
		$this->assertCount( 2, $rows );
		foreach ( $rows as $row ) {
			$this->assertArrayNotHasKey( 'data', $row );
			$this->assertArrayNotHasKey( 'skip', $row );
			$this->assertArrayNotHasKey( 'diff', $row );
		}
		$this->assertEqualsCanonicalizing( array( self::RUN_A, self::RUN_B ), CaptureStore::run_ids() );

		CaptureStore::delete_page( 1 );
		$this->assertSame( array(), CaptureStore::rows( array( 'page_id' => 1 ) ) );
	}

	public function test_put_staged_is_one_query() {
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->put( 1, 'desktop', 'before_new' );
		$this->assertSame( 1, $wpdb->num_queries - $before );
	}

	private function rows_for_page( int $page ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . Lifecycle::table() . '` WHERE page_id = %d', $page ) ); // phpcs:ignore WordPress.DB
	}

	private function rows_with_data(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . Lifecycle::table() . '` WHERE data IS NOT NULL' ); // phpcs:ignore WordPress.DB
	}

	/**
	 * With tablet on, a page has 3 widths × 4 kinds = 12 slots; writing the same slots again adds nothing (Must never 5).
	 */
	public function test_three_widths_hold_twelve_rows_per_page() {
		update_option( 'perfvrt_settings', array( 'widths' => array( 'desktop', 'tablet', 'phone' ) ), false );
		foreach ( array( 'desktop', 'tablet', 'phone' ) as $width ) {
			$this->seed_committed( 1, $width, self::RUN_B );
		}
		foreach ( array( 'desktop', 'tablet', 'phone' ) as $width ) {
			foreach ( array( 'before_new', 'check_new' ) as $kind ) {
				$this->assertTrue( $this->put( 1, $width, $kind ) );
				$this->assertTrue( $this->put( 1, $width, $kind, self::RUN_B ) );
			}
		}
		$this->assertSame( 12, $this->rows_for_page( 1 ) );
		$this->assertWPError( $this->put( 1, 'watch', 'before_new' ) );
		$this->assertSame( 12, $this->rows_for_page( 1 ) );
	}

	/**
	 * Ten pages, three widths: 60 committed rows with data plus one active run's 30 staged rows is the most (90).
	 */
	public function test_ten_pages_three_widths_keep_at_most_ninety_rows_with_data() {
		foreach ( range( 1, 10 ) as $page ) {
			foreach ( array( 'desktop', 'tablet', 'phone' ) as $width ) {
				$this->seed_committed( $page, $width, self::RUN_B );
			}
		}
		$this->assertSame( 60, $this->rows_with_data() );

		foreach ( range( 1, 10 ) as $page ) {
			foreach ( array( 'desktop', 'tablet', 'phone' ) as $width ) {
				$this->assertTrue( $this->put( $page, $width, 'before_new' ) );
			}
		}
		$this->assertSame( 90, $this->rows_with_data() );

		// The run writing its staged rows again, the same slots, must not grow the table.
		foreach ( range( 1, 10 ) as $page ) {
			foreach ( array( 'desktop', 'tablet', 'phone' ) as $width ) {
				$this->assertTrue( $this->put( $page, $width, 'before_new' ) );
			}
		}
		$this->assertSame( 90, $this->rows_with_data() );
		$this->assertSame( 90, $this->count_rows() );
	}
}
