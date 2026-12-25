<?php
/**
 * Runs: start, save, finish, cancel, expire (F4).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\CaptureStore;
use Performant\VisualRegression\Core\Events;
use Performant\VisualRegression\Lifecycle;
use Performant\VisualRegression\Pages;
use Performant\VisualRegression\Runs;
use Performant\VisualRegression\Stability;
use Performant\VisualRegression\Versions;
use WP_UnitTestCase;

/**
 * Covers SPEC §8 F4 steps 1, 3 and 5 and Must never 5 to 7.
 */
class RunsTest extends WP_UnitTestCase {

	/**
	 * The administrator starting runs.
	 *
	 * @var int
	 */
	private $user;

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop_table();
		delete_option( 'perfvrt_pages' );
		delete_option( 'perfvrt_run' );
		delete_option( 'perfvrt_log' );
		delete_option( 'perfvrt_snapshots' );
		delete_option( 'perfvrt_settings' );
		Lifecycle::install_site();
		Pages::add( home_url( '/about/' ) );
		$this->user = self::factory()->user->create( array( 'display_name' => 'Ada' ) );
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

	private function json(): string {
		return (string) wp_json_encode(
			array(
				'v'         => 1,
				'url'       => 'https://example.com/',
				'title'     => 'Home',
				'docW'      => 1280,
				'docH'      => 900,
				'truncated' => false,
				'errors'    => array(),
				'failed'    => array(),
				'els'       => array(),
			)
		);
	}

	private function save_item( string $run, array $item ) {
		return Runs::save( $run, $item['page'], $item['width'], 1, 'ok', null, $this->json() );
	}

	private function run_all(): array {
		$r = Runs::start( 'before', null, $this->user );
		foreach ( $r['items'] as $item ) {
			$this->assertTrue( $this->save_item( $r['run']['id'], $item ) );
			$this->assertTrue( Runs::save( $r['run']['id'], $item['page'], $item['width'], 2, 'ok', null, $this->json() ) );
		}
		return $r;
	}

	private function kinds(): array {
		return array_map(
			static function ( array $row ): string {
				return $row['page_id'] . $row['width'] . $row['kind'];
			},
			CaptureStore::rows()
		);
	}

	public function test_start_makes_items_and_snapshot(): void {
		$r = Runs::start( 'before', null, $this->user );
		$this->assertCount( 4, $r['items'] );
		$this->assertSame( array( 'desktop', 'phone', 'desktop', 'phone' ), array_column( $r['items'], 'width' ) );
		$this->assertSame( array( 1, 1, 2, 2 ), array_column( $r['items'], 'page' ) );
		$this->assertSame( array( 2, 2, 2, 2 ), array_column( $r['items'], 'passes' ) );
		$id = $r['run']['id'];
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}$/', $id );
		$this->assertStringContainsString( "perfvrt_capture={$id}", $r['items'][0]['url'] );
		$this->assertNotNull( Versions::get( $id ) );
	}

	public function test_second_start_is_busy(): void {
		Runs::start( 'before', null, $this->user );
		$r = Runs::start( 'before', null, 1 );
		$this->assertWPError( $r );
		$this->assertSame( 'perfvrt_busy', $r->get_error_code() );
		$this->assertSame( 'Ada', $r->get_error_data()['user'] );
		$this->assertSame( 409, $r->get_error_data()['status'] );
	}

	public function test_bad_type_and_pages(): void {
		$this->assertSame( 'perfvrt_bad_type', Runs::start( 'bogus', null, 1 )->get_error_code() );
		$this->assertSame( 'perfvrt_bad_pages', Runs::start( 'before', array( 99 ), 1 )->get_error_code() );
		delete_option( 'perfvrt_pages' );
		$this->assertSame( 'perfvrt_no_pages', Runs::start( 'before', null, 1 )->get_error_code() );
	}

	public function test_widths_are_clamped(): void {
		add_filter(
			'perfvrt_widths',
			static function () {
				return array(
					'desktop' => 5000,
					'phone'   => 100,
				);
			}
		);
		$r = Runs::start( 'before', null, 1 );
		$this->assertSame( array( 2000, 320, 2000, 320 ), array_column( $r['items'], 'px' ) );
	}

	public function test_finish_commits_all(): void {
		$r = $this->run_all();
		$s = Runs::finish( $r['run']['id'] );
		$this->assertSame( 2, $s['pages'] );
		$this->assertSame( 2, $s['loaded'] );
		$this->assertCount( 4, CaptureStore::rows( array( 'kind' => 'before' ) ) );
		$this->assertCount( 0, CaptureStore::rows( array( 'kind' => 'before_new' ) ) );
		$this->assertNull( Runs::active() );
	}

	public function test_finish_incomplete(): void {
		$r = Runs::start( 'before', null, 1 );
		foreach ( array_slice( $r['items'], 0, 3 ) as $item ) {
			$this->save_item( $r['run']['id'], $item );
			Runs::save( $r['run']['id'], $item['page'], $item['width'], 2, 'ok', null, $this->json() );
		}
		$e = Runs::finish( $r['run']['id'] );
		$this->assertSame( 'perfvrt_incomplete', $e->get_error_code() );
		$this->assertSame( array( '2:phone:1' ), $e->get_error_data()['missing'] );
	}

	private function fixture( string $name ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/captures/' . $name . '.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	public function test_finish_after_pass_one_names_pass_two(): void {
		$r = Runs::start( 'before', array( 1 ), 1 );
		foreach ( $r['items'] as $item ) {
			$this->save_item( $r['run']['id'], $item );
		}
		$e = Runs::finish( $r['run']['id'] );
		$this->assertSame( 'perfvrt_incomplete', $e->get_error_code() );
		$this->assertSame( array( '1:desktop:2', '1:phone:2' ), $e->get_error_data()['missing'] );
	}

	public function test_pass_two_not_ok_clears_the_row(): void {
		$r  = Runs::start( 'before', array( 1 ), 1 );
		$id = $r['run']['id'];
		$this->save_item( $id, $r['items'][0] );
		$this->assertTrue( Runs::save( $id, 1, 'desktop', 2, 'timeout', null, null ) );
		$row = CaptureStore::get( 1, 'desktop', 'before_new' );
		$this->assertSame( 'timeout', $row['state'] );
		$this->assertNull( $row['data'] );
		$this->assertNull( $row['skip'] );
		$this->assertSame( 0, (int) $row['parts'] );
	}

	public function test_pass_two_needs_a_good_pass_one(): void {
		$r  = Runs::start( 'before', array( 1 ), 1 );
		$id = $r['run']['id'];
		$this->assertSame( 'perfvrt_bad_capture', Runs::save( $id, 1, 'desktop', 2, 'ok', null, $this->json() )->get_error_code() );
		Runs::save( $id, 1, 'desktop', 1, 'http_error', 500, null );
		$this->assertSame( 'perfvrt_bad_capture', Runs::save( $id, 1, 'desktop', 2, 'ok', null, $this->json() )->get_error_code() );
	}

	public function test_full_two_pass_run_stores_the_skip_list(): void {
		global $wpdb;
		$r  = Runs::start( 'before', array( 1 ), 1 );
		$id = $r['run']['id'];
		$a  = $this->fixture( 'lab-shaky-1' );
		$b  = $this->fixture( 'lab-shaky-2' );
		foreach ( $r['items'] as $item ) {
			$this->assertTrue( Runs::save( $id, 1, $item['width'], 1, 'ok', null, $a ) );
			$queries = $wpdb->num_queries;
			$this->assertTrue( Runs::save( $id, 1, $item['width'], 2, 'ok', null, $b ) );
			$this->assertLessThanOrEqual( 8, $wpdb->num_queries - $queries );
		}
		$this->assertIsArray( Runs::finish( $id ) );
		$expect = Stability::skip( json_decode( $a, true ), json_decode( $b, true ), 2 );
		$row    = CaptureStore::get( 1, 'phone', 'before' );
		$this->assertSame( $expect['skip'], json_decode( $row['skip'], true ) );
		$this->assertSame( $expect['skipped'], (int) $row['skipped'] );
		$this->assertSame( $a, $row['data'] );
	}

	public function test_save_rules(): void {
		global $wpdb;
		$r    = Runs::start( 'before', null, 1 );
		$id   = $r['run']['id'];
		$item = $r['items'][0];
		$this->assertSame( 'perfvrt_no_run', Runs::save( str_repeat( 'a', 32 ), 1, 'desktop', 1, 'ok', null, $this->json() )->get_error_code() );
		$this->assertSame( 'perfvrt_bad_capture', Runs::save( $id, 1, 'desktop', 1, 'ok', null, null )->get_error_code() );
		$this->assertSame( 'perfvrt_bad_capture', Runs::save( $id, 1, 'desktop', 1, 'timeout', null, $this->json() )->get_error_code() );
		$this->assertSame( 'perfvrt_bad_capture', Runs::save( $id, 1, 'desktop', 2, 'timeout', null, null )->get_error_code() );
		$this->assertSame( 'perfvrt_bad_capture', Runs::save( $id, 9, 'desktop', 1, 'timeout', null, null )->get_error_code() );
		$this->assertSame( 'perfvrt_bad_capture', Runs::save( $id, 1, 'desktop', 1, 'ok', null, '{nope' )->get_error_code() );
		$this->assertCount( 0, CaptureStore::rows() );
		$before = $wpdb->num_queries;
		$this->assertTrue( $this->save_item( $id, $item ) );
		$this->assertLessThanOrEqual( 8, $wpdb->num_queries - $before );
	}

	public function test_cancelled_run_leaves_before(): void {
		$r = $this->run_all();
		Runs::finish( $r['run']['id'] );
		$snapshot = CaptureStore::get( 1, 'desktop', 'before' );
		$old      = CaptureStore::rows();

		$r2 = Runs::start( 'before', null, 1 );
		foreach ( array_slice( $r2['items'], 0, 3 ) as $item ) {
			$this->save_item( $r2['run']['id'], $item );
		}
		Runs::cancel();
		$this->assertSame( $old, CaptureStore::rows() );
		$this->assertSame( $snapshot['data'], CaptureStore::get( 1, 'desktop', 'before' )['data'] );
		$this->assertCount( 0, CaptureStore::rows( array( 'kind' => 'before_new' ) ) );
		$this->assertNull( Runs::active() );
		$this->assertNull( Versions::get( $r2['run']['id'] ) );
	}

	public function test_expired_run_is_no_run(): void {
		$r = Runs::start( 'before', null, 1 );
		$this->save_item( $r['run']['id'], $r['items'][0] );
		$run         = get_option( 'perfvrt_run' );
		$run['last'] = time() - 660;
		update_option( 'perfvrt_run', $run );
		$this->assertNull( Runs::active() );
		$this->assertSame( 'perfvrt_no_run', Runs::finish( $r['run']['id'] )->get_error_code() );
		$r2 = Runs::start( 'before', null, 1 );
		$this->assertIsArray( $r2 );
		$this->assertCount( 0, CaptureStore::rows( array( 'run_id' => $r['run']['id'] ) ) );
	}

	public function test_take_before_for_one_page_changes_only_it(): void {
		$r = $this->run_all();
		Runs::finish( $r['run']['id'] );
		$old = CaptureStore::get( 1, 'desktop', 'before' );
		$r2  = Runs::start( 'before', array( 2 ), 1 );
		$this->assertCount( 2, $r2['items'] );
		foreach ( $r2['items'] as $item ) {
			$this->save_item( $r2['run']['id'], $item );
			Runs::save( $r2['run']['id'], $item['page'], $item['width'], 2, 'ok', null, $this->json() );
		}
		Runs::finish( $r2['run']['id'] );
		$this->assertSame( $old['run_id'], CaptureStore::get( 1, 'desktop', 'before' )['run_id'] );
		$this->assertSame( $r2['run']['id'], CaptureStore::get( 2, 'desktop', 'before' )['run_id'] );
	}

	public function test_deactivate_cancels_and_keeps_before(): void {
		$r = $this->run_all();
		Runs::finish( $r['run']['id'] );
		$r2 = Runs::start( 'before', null, 1 );
		$this->save_item( $r2['run']['id'], $r2['items'][0] );
		Lifecycle::deactivate();
		$this->assertFalse( get_option( 'perfvrt_run' ) );
		$this->assertCount( 0, CaptureStore::rows( array( 'kind' => 'before_new' ) ) );
		$this->assertCount( 4, CaptureStore::rows( array( 'kind' => 'before' ) ) );
		$this->assertStringNotContainsString( 'perfvrt', wp_json_encode( _get_cron_array() ) );
	}

	/**
	 * Take a Before of both pages with one capture (and its second pass), and finish it.
	 *
	 * @param string $first  Fixture of pass 1.
	 * @param string $second Fixture of pass 2.
	 */
	private function take_before( string $first = 'lab-stable', string $second = 'lab-stable' ): void {
		$r = Runs::start( 'before', null, $this->user );
		foreach ( $r['items'] as $item ) {
			$this->assertTrue( Runs::save( $r['run']['id'], $item['page'], $item['width'], 1, 'ok', null, $this->fixture( $first ) ) );
			$this->assertTrue( Runs::save( $r['run']['id'], $item['page'], $item['width'], 2, 'ok', null, $this->fixture( $second ) ) );
		}
		$this->assertIsArray( Runs::finish( $r['run']['id'] ) );
	}

	/**
	 * Run a check where every capture is one fixture; return the run.
	 *
	 * @param string $fixture The fixture.
	 */
	private function check_with( string $fixture ): array {
		$r = Runs::start( 'check', null, $this->user );
		$this->assertIsArray( $r );
		foreach ( $r['items'] as $item ) {
			$this->assertTrue( Runs::save( $r['run']['id'], $item['page'], $item['width'], 1, 'ok', null, $this->fixture( $fixture ) ) );
		}
		return $r;
	}

	public function test_check_needs_a_before_and_every_page(): void {
		$e = Runs::start( 'check', null, 1 );
		$this->assertSame( 'perfvrt_no_before', $e->get_error_code() );
		$this->assertSame( 409, $e->get_error_data()['status'] );
		$this->assertSame( 'Take the Before first.', $e->get_error_message() );
		$this->take_before();
		$e = Runs::start( 'check', array( 1 ), 1 );
		$this->assertSame( 'perfvrt_bad_pages', $e->get_error_code() );
		$this->assertSame( 400, $e->get_error_data()['status'] );
	}

	public function test_check_items(): void {
		$this->take_before();
		$r = Runs::start( 'check', null, 1 );
		$this->assertSame( array( 1, 1, 2, 2 ), array_column( $r['items'], 'page' ) );
		$this->assertSame( array( 1, 1, 1, 1 ), array_column( $r['items'], 'passes' ) );
		$this->assertSame( 'perfvrt_bad_capture', Runs::save( $r['run']['id'], 1, 'desktop', 2, 'ok', null, $this->fixture( 'lab-stable' ) )->get_error_code() );
	}

	public function test_check_same_and_changed(): void {
		$this->take_before();
		$this->check_with( 'lab-stable' );
		$row = CaptureStore::get( 1, 'desktop', 'check_new' );
		$this->assertSame( 'same', $row['result'] );
		$this->assertSame( 0, (int) $row['diff_count'] );
		Runs::cancel();

		$this->check_with( 'lab-break-gone' );
		$row = CaptureStore::get( 1, 'desktop', 'check_new' );
		$this->assertSame( 'changed', $row['result'] );
		$diff = json_decode( $row['diff'], true );
		$this->assertCount( 1, $diff );
		$this->assertSame( 'removed', $diff[0]['kind'] );
		$this->assertSame( 'a.cta "Buy now"', $diff[0]['name'] );
		$this->assertSame( 1, (int) $row['diff_count'] );
	}

	public function test_check_leaves_out_skip_and_ignores(): void {
		$this->take_before();
		$this->check_with( 'lab-break-gone' );
		$key = json_decode( CaptureStore::get( 1, 'desktop', 'check_new' )['diff'], true )[0]['key'];
		Runs::cancel();

		global $wpdb;
		$wpdb->update( Lifecycle::table(), array( 'skip' => wp_json_encode( array( $key ) ) ), array( 'kind' => 'before' ) ); // phpcs:ignore WordPress.DB
		$this->check_with( 'lab-break-gone' );
		$this->assertSame( 'same', CaptureStore::get( 1, 'desktop', 'check_new' )['result'] );
		Runs::cancel();

		$wpdb->update( Lifecycle::table(), array( 'skip' => null ), array( 'kind' => 'before' ) ); // phpcs:ignore WordPress.DB
		$data                        = get_option( 'perfvrt_pages' );
		$data['pages'][0]['ignores'] = array( $key );
		update_option( 'perfvrt_pages', $data, false );
		$this->check_with( 'lab-break-gone' );
		$this->assertSame( 'same', CaptureStore::get( 1, 'desktop', 'check_new' )['result'] );
		$this->assertSame( 'changed', CaptureStore::get( 2, 'desktop', 'check_new' )['result'] );
	}

	public function test_check_no_before_and_http_error(): void {
		$this->take_before();
		Pages::add( home_url( '/new/' ) );
		$r = Runs::start( 'check', null, 1 );
		foreach ( $r['items'] as $item ) {
			if ( 1 === $item['page'] ) {
				Runs::save( $r['run']['id'], 1, $item['width'], 1, 'http_error', 500, null );
			} else {
				Runs::save( $r['run']['id'], $item['page'], $item['width'], 1, 'ok', null, $this->fixture( 'lab-stable' ) );
			}
		}
		$this->assertSame( 'http_error', CaptureStore::get( 1, 'desktop', 'check_new' )['result'] );
		$this->assertSame( 0, (int) CaptureStore::get( 1, 'desktop', 'check_new' )['diff_count'] );
		$this->assertSame( 'no_before', CaptureStore::get( 3, 'desktop', 'check_new' )['result'] );
		$this->assertSame( 'same', CaptureStore::get( 2, 'desktop', 'check_new' )['result'] );
	}

	public function test_check_finish_commits_check_rows_and_fires_hook(): void {
		$this->take_before();
		$before = CaptureStore::get( 1, 'desktop', 'before' );
		$r      = $this->check_with( 'lab-break-gone' );
		$seen   = null;
		add_action(
			'perfvrt_check_finished',
			static function ( $counts ) use ( &$seen ) {
				$seen = $counts;
			}
		);
		$counts = Runs::finish( $r['run']['id'] );
		$this->assertSame( 2, $counts['changed'] );
		$this->assertSame( 0, $counts['same'] );
		$this->assertSame( $counts, $seen );
		$this->assertCount( 4, CaptureStore::rows( array( 'kind' => 'check' ) ) );
		$this->assertCount( 0, CaptureStore::rows( array( 'kind' => 'check_new' ) ) );
		$this->assertSame( $before, CaptureStore::get( 1, 'desktop', 'before' ) );
		$this->assertFalse( get_option( 'perfvrt_run' ) );
		$this->assertArrayHasKey( 'last_check', get_option( 'perfvrt_state' ) );
	}

	public function test_finished_runs_write_one_log_entry_each(): void {
		$r = $this->run_all();
		Runs::finish( $r['run']['id'] );
		$log = Events::latest( 10 );
		$this->assertCount( 1, $log );
		$this->assertSame( 'before', $log[0]['kind'] );
		$this->assertSame( 2, $log[0]['data']['pages'] );
		$this->assertSame( 2, $log[0]['data']['loaded'] );
		$this->assertSame( 0, $log[0]['data']['not_loaded'] );

		$r      = $this->check_with( 'lab-break-gone' );
		$counts = Runs::finish( $r['run']['id'] );
		$log    = Events::latest( 10 );
		$this->assertCount( 2, $log );
		$this->assertSame( 'check', $log[0]['kind'] );
		$this->assertSame( array_filter( $counts ), $log[0]['data'] );
		$this->assertDoesNotMatchRegularExpression( '#https?://#', wp_json_encode( $log ) );
	}

	public function test_cancelled_run_writes_no_log_entry(): void {
		$this->run_all();
		Runs::cancel();
		$this->assertSame( array(), Events::latest( 10 ) );
	}

	public function test_check_finish_incomplete_and_query_budgets(): void {
		global $wpdb;
		$this->take_before();
		$r = Runs::start( 'check', null, 1 );
		$this->assertSame( 'perfvrt_incomplete', Runs::finish( $r['run']['id'] )->get_error_code() );
		foreach ( $r['items'] as $item ) {
			$queries = $wpdb->num_queries;
			Runs::save( $r['run']['id'], $item['page'], $item['width'], 1, 'ok', null, $this->fixture( 'lab-break-gone' ) );
			$this->assertLessThanOrEqual( 8, $wpdb->num_queries - $queries );
		}
		$queries = $wpdb->num_queries;
		Runs::finish( $r['run']['id'] );
		$this->assertLessThanOrEqual( 12 + 4 * 2, $wpdb->num_queries - $queries );
	}

	public function test_switching_a_width_off_keeps_its_rows(): void {
		$this->take_before();
		$rows = static function (): array {
			return array_values( array_filter( CaptureStore::rows( array( 'kind' => 'before' ) ), static fn( $r ) => 'desktop' === $r['width'] ) );
		};
		$kept = $rows();
		$this->assertCount( 2, $kept );
		update_option( 'perfvrt_settings', array( 'widths' => array( 'phone' ) ), false );
		$this->assertSame( array( 'phone' ), array_keys( Runs::widths() ) );
		$this->take_before();
		$this->assertSame( $kept, $rows() );
		update_option( 'perfvrt_settings', array( 'widths' => array( 'desktop', 'phone' ) ), false );
		$this->assertSame( array( 'desktop', 'phone' ), array_keys( Runs::widths() ) );
	}

	public function test_items_follow_each_pages_widths_and_finish_keeps_other_rows(): void {
		Pages::add( home_url( '/lab-shaky/' ) );
		$this->run_all();
		Runs::finish( Runs::active()['id'] );
		$kept = CaptureStore::get( 1, 'desktop', 'before' );

		Pages::set_widths( 1, array( 'phone' ) );
		$r = Runs::start( 'before', null, $this->user );
		$this->assertSame( array( 1, 2, 2, 3, 3 ), array_column( $r['items'], 'page' ) );
		$this->assertSame( array( 'phone', 'desktop', 'phone', 'desktop', 'phone' ), array_column( $r['items'], 'width' ) );
		foreach ( $r['items'] as $item ) {
			$this->save_item( $r['run']['id'], $item );
			Runs::save( $r['run']['id'], $item['page'], $item['width'], 2, 'ok', null, $this->json() );
		}
		$this->assertIsArray( Runs::finish( $r['run']['id'] ) );
		$this->assertSame( $kept, CaptureStore::get( 1, 'desktop', 'before' ) );
		$this->assertSame( $r['run']['id'], CaptureStore::get( 1, 'phone', 'before' )['run_id'] );
	}

	public function test_a_page_can_use_the_tablet_the_site_has_off(): void {
		Pages::set_widths( 1, array( 'tablet' ) );
		$r = Runs::start( 'before', null, $this->user );
		$this->assertSame( array( 'tablet', 'desktop', 'phone' ), array_column( $r['items'], 'width' ) );
		$this->assertSame( 768, $r['items'][0]['px'] );
	}


	/**
	 * With tablet on (three widths), each save stays within 8 queries and finish within 12 + 4 per page (§10 v0.2).
	 */
	public function test_three_widths_keep_the_query_budgets(): void {
		global $wpdb;
		update_option( 'perfvrt_settings', array( 'widths' => array( 'desktop', 'tablet', 'phone' ) ), false );
		$this->take_before();
		$r = Runs::start( 'check', null, 1 );
		$this->assertCount( 6, $r['items'] ); // Three widths, two passes each.
		foreach ( $r['items'] as $item ) {
			$queries = $wpdb->num_queries;
			Runs::save( $r['run']['id'], $item['page'], $item['width'], 1, 'ok', null, $this->fixture( 'lab-break-gone' ) );
			$this->assertLessThanOrEqual( 8, $wpdb->num_queries - $queries );
		}
		$queries = $wpdb->num_queries;
		Runs::finish( $r['run']['id'] );
		$this->assertLessThanOrEqual( 12 + 4 * 1, $wpdb->num_queries - $queries ); // One watched page.
	}
}
