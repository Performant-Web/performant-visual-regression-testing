<?php
/**
 * Status: the words of F5's result table.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\CaptureStore;
use Performant\VisualRegression\Core\Events;
use Performant\VisualRegression\Lifecycle;
use Performant\VisualRegression\Pages;
use Performant\VisualRegression\Status;
use Performant\VisualRegression\Versions;
use WP_UnitTestCase;

/**
 * Covers label() and fix() for all twelve results.
 */
class StatusTest extends WP_UnitTestCase {

	public function test_every_result_has_a_label(): void {
		$this->assertCount( 12, Status::RESULTS );
		foreach ( Status::RESULTS as $result ) {
			$this->assertNotSame( '', Status::label( $result, 500 ), $result );
		}
	}

	public function test_labels(): void {
		$expected = array(
			'unreachable' => 'Did not load',
			'timeout'     => 'Too slow',
			'blocked'     => 'Framing blocked',
			'off_site'    => 'Other address',
			'redirected'  => 'Redirects',
			'not_marked'  => 'No check mode',
			'rejected'    => 'Not saved',
			'no_before'   => 'No Before',
			'changed'     => 'Changed',
			'text_only'   => 'Wording only',
			'same'        => 'Same',
		);
		foreach ( $expected as $result => $label ) {
			$this->assertSame( $label, Status::label( $result ), $result );
		}
		$this->assertSame( 'Error 500', Status::label( 'http_error', 500 ) );
	}

	public function test_fixes_fill_in_the_status(): void {
		$this->assertStringContainsString( 'error 503. Open it', Status::fix( 'http_error', 503 ) );
		$this->assertStringContainsString( '(error 413)', Status::fix( 'rejected', 413 ) );
		$this->assertSame( 'The page did not finish loading in 30 seconds.', Status::fix( 'timeout' ) );
		$this->assertSame( 'Take the Before for this page first.', Status::fix( 'no_before' ) );
		$this->assertSame( '', Status::fix( 'same' ) );
		$this->assertSame( '', Status::fix( 'text_only' ) );
	}

	public function test_no_guides_means_no_link(): void {
		$this->assertSame( array(), Status::GUIDES );
		$this->assertSame( '', Status::learn_more( 'timeout' ) );
	}

	public function test_page_result_is_the_earliest(): void {
		$this->assertSame( 'http_error', Status::page_result( array( 'same', 'http_error' ) ) );
		$this->assertSame( 'changed', Status::page_result( array( 'text_only', 'changed' ) ) );
		$this->assertSame( 'same', Status::page_result( array( 'same' ) ) );
	}

	private const BEFORE = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
	private const CHECK  = 'cccccccccccccccccccccccccccccccc';

	private function fresh(): void {
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perfvrt_pages', 'perfvrt_state', 'perfvrt_snapshots', 'perfvrt_settings' ) as $option ) {
			delete_option( $option );
		}
		Lifecycle::install_site();
		Pages::add( home_url( '/about/' ) );
		$this->snapshots();
	}

	/**
	 * The lab plugin folder, set by test_line_5. Removed in tear_down so a failed assertion cannot leak it.
	 *
	 * @var string|null
	 */
	private $lab_dir = null;

	/**
	 * The active-plugins filter test_line_5 adds; removed with the folder.
	 *
	 * @var callable|null
	 */
	private $lab_filter = null;

	public function tear_down() {
		$this->remove_lab_plugin();
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		parent::tear_down();
	}

	/**
	 * Write one row the way a finished run does: stage it, then commit its slot. Going through CaptureStore means
	 * a schema change breaks these tests too. The taken time is set by CaptureStore, so tests read it back.
	 *
	 * @param int                  $page  The page.
	 * @param string               $width The width.
	 * @param string               $kind  `before` or `check`.
	 * @param array<string, mixed> $extra Columns to override (result, state, ...).
	 */
	private function row( int $page, string $width, string $kind, array $extra = array() ): void {
		$is_check = 'check' === $kind;
		$run      = $is_check ? self::CHECK : self::BEFORE;
		$staged   = $is_check ? 'check_new' : 'before_new';
		$row      = array_merge(
			array(
				'page_id' => $page,
				'width'   => $width,
				'kind'    => $staged,
				'run_id'  => $run,
				'state'   => 'ok',
				'result'  => $is_check ? 'same' : null,
			),
			$extra
		);
		$this->assertTrue( CaptureStore::put_staged( $row ) );
		$this->assertTrue( CaptureStore::commit( $run, $staged, array( $page ), array( $width ) ) );
	}

	/**
	 * The taken time of page 1's desktop row, as stored (UTC, MySQL format).
	 *
	 * @param string $kind `before` or `check`.
	 */
	private function taken( string $kind ): string {
		$row = CaptureStore::get( 1, 'desktop', $kind );
		$this->assertIsArray( $row, $kind );
		return (string) $row['taken'];
	}

	private function snapshots(): void {
		foreach ( array(
			self::BEFORE => '2026-03-05 10:00:00',
			self::CHECK  => '2026-03-06 10:00:00',
		) as $run => $taken ) {
			$snap          = Versions::snapshot();
			$snap['taken'] = $taken;
			Versions::store( $run, $snap );
		}
	}

	private function assert_header( string $colour, string $text ): void {
		$this->assertSame(
			array(
				'colour' => $colour,
				'text'   => $text,
			),
			Status::header()
		);
	}

	private function date( string $taken ): string {
		return (string) wp_date( get_option( 'date_format' ), (int) strtotime( $taken . ' UTC' ) );
	}

	public function test_line_1_table_error(): void {
		$this->fresh();
		update_option( 'perfvrt_state', array( 'table_error' => 'Disk full' ) );
		$this->assert_header( 'red', "The plugin's table could not be created: Disk full" );
	}

	public function test_line_2_pages_did_not_load(): void {
		$this->fresh();
		$this->row( 1, 'desktop', 'before' );
		$this->row( 1, 'desktop', 'check', array( 'result' => 'http_error' ) );
		$this->assert_header( 'red', '1 of 1 pages did not load when checked on ' . $this->date( $this->taken( 'check' ) ) . '.' );
	}

	public function test_line_3_changed_and_the_higher_line_wins(): void {
		$this->fresh();
		Pages::add( home_url( '/b/' ) );
		$this->row( 1, 'desktop', 'before' );
		$this->row( 1, 'desktop', 'check', array( 'result' => 'changed' ) );
		$this->assert_header( 'amber', '1 of 1 pages changed since the Before. Review them below.' );
		$this->row( 2, 'desktop', 'check', array( 'result' => 'timeout' ) );
		$this->assertSame( 'red', Status::header()['colour'] );
	}

	public function test_line_4_could_not_be_checked(): void {
		$this->fresh();
		$this->row( 1, 'desktop', 'before' );
		$this->row( 1, 'desktop', 'check', array( 'result' => 'blocked' ) );
		$this->assert_header( 'amber', '1 of 1 pages could not be checked.' );
	}

	public function test_line_6_green(): void {
		$this->fresh();
		$this->row( 1, 'desktop', 'before' );
		$this->row( 1, 'desktop', 'check', array( 'result' => 'text_only' ) );
		$this->assert_header( 'green', 'All 1 pages look the same as the Before (checked ' . $this->date( $this->taken( 'check' ) ) . ').' );
	}

	public function test_line_7_before_and_no_check(): void {
		$this->fresh();
		$this->row( 1, 'desktop', 'before' );
		$this->assert_header( 'grey', 'Before taken ' . $this->date( $this->taken( 'before' ) ) . '. Run your updates, then press Check now.' );
	}

	public function test_line_8_no_before(): void {
		$this->fresh();
		$this->assert_header( 'grey', 'No Before yet. Take one while the site looks right, then check after your next update.' );
	}

	/**
	 * Removes the lab plugin's file, folder and active-plugins filter. Runs from tear_down(), so it happens
	 * whether or not an assertion failed.
	 */
	private function remove_lab_plugin(): void {
		if ( null !== $this->lab_filter ) {
			remove_filter( 'option_active_plugins', $this->lab_filter );
			$this->lab_filter = null;
		}
		if ( null === $this->lab_dir ) {
			return;
		}
		if ( is_file( $this->lab_dir . '/lab.php' ) ) {
			unlink( $this->lab_dir . '/lab.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		if ( is_dir( $this->lab_dir ) ) {
			rmdir( $this->lab_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		$this->lab_dir = null;
	}

	public function test_line_5_updates_since_the_last_capture(): void {
		$dir = WP_PLUGIN_DIR . '/perfvrt-test-lab';
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		}
		$this->lab_dir = $dir;

		$write            = static function ( string $version ) use ( $dir ): void {
			file_put_contents( $dir . '/lab.php', "<?php\n/*\nPlugin Name: Lab Plugin\nVersion: {$version}\n*/\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		};
		$this->lab_filter = static fn() => array( 'perfvrt-test-lab/lab.php' );
		add_filter( 'option_active_plugins', $this->lab_filter );
		$write( '1.0.0' );
		$this->fresh();
		$this->row( 1, 'desktop', 'before' );
		$this->row( 1, 'desktop', 'check' );
		$this->assertSame( 'green', Status::header()['colour'] );
		$write( '1.1.0' );
		$this->assert_header( 'amber', '1 update since your last capture. Check now to see if anything changed.' );
	}

	public function test_a_switched_off_width_does_not_count(): void {
		$this->fresh();
		update_option( 'perfvrt_settings', array( 'widths' => array( 'desktop' ) ) );
		$this->row( 1, 'desktop', 'before' );
		$this->row( 1, 'desktop', 'check' );
		$this->row( 1, 'phone', 'check', array( 'result' => 'http_error' ) );
		$this->assertSame( 'green', Status::header()['colour'] );
	}

	public function test_diagnostics_on_a_fresh_site(): void {
		$this->fresh();
		$text = Status::diagnostics_text();
		$this->assertStringStartsWith( 'Performant Visual Regression Testing ' . PERFVRT_VERSION, $text );
		$this->assertStringContainsString( 'Watched pages: ' . count( Pages::all() ), $text );
		$this->assertStringContainsString( 'Before taken: none', $text );
		$this->assertStringContainsString( 'Run active: no', $text );
		$this->assertStringContainsString( 'Last log lines: none', $text );
	}

	public function test_diagnostics_after_a_before_and_a_check(): void {
		$this->fresh();
		delete_option( Events::OPTION );
		$this->row( 1, 'desktop', 'before' );
		$this->row( 1, 'desktop', 'check', array( 'result' => 'changed' ) );
		Events::record(
			'before',
			array(
				'pages'      => 3,
				'loaded'     => 3,
				'not_loaded' => 0,
				'seconds'    => 42,
			)
		);
		Events::record(
			'check',
			array(
				'same'    => 2,
				'changed' => 1,
			)
		);
		$text = Status::diagnostics_text();
		$this->assertStringContainsString( 'Before taken: ' . substr( $this->taken( 'before' ), 0, 16 ), $text );
		$this->assertStringContainsString( 'Last check: ' . substr( $this->taken( 'check' ), 0, 16 ) . ': changed 1', $text );
		$this->assertMatchesRegularExpression( '/check: changed 1, same 2\n.* before: 3 pages, 3 loaded, 0 not loaded, 42 s/', $text );
	}

	public function test_diagnostics_hold_no_address(): void {
		$this->fresh();
		Pages::add( 'https://example.test/secret-page/' );
		$text = Status::diagnostics_text();
		$this->assertStringNotContainsString( 'secret-page', $text );
		$this->assertStringNotContainsString( home_url(), $text );
	}

	public function test_diagnostics_list_the_active_plugins(): void {
		$dir = WP_PLUGIN_DIR . '/perfvrt-test-lab';
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		}
		$this->lab_dir = $dir;
		file_put_contents( $dir . '/lab.php', "<?php\n/*\nPlugin Name: Lab Plugin\nVersion: 1.0.0\n*/\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->lab_filter = static fn() => array( 'perfvrt-test-lab/lab.php' );
		add_filter( 'option_active_plugins', $this->lab_filter );
		$this->fresh();
		$this->assertStringContainsString( 'Lab Plugin 1.0.0', Status::diagnostics_text() );
	}

	public function test_diagnostics_with_the_table_missing(): void {
		$this->fresh();
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		ob_start();
		$text = Status::diagnostics_text();
		$out  = ob_get_clean();
		$this->assertStringContainsString( 'Table: missing', $text );
		// A missing table must not print an error; the DB error goes to the log, not the output.
		$this->assertSame( '', $out );
	}

	public function test_site_health_section(): void {
		$this->fresh();
		$info    = apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's hook.
		$section = $info['performant-visual-regression-testing'];
		$this->assertSame( count( Status::diagnostics() ), count( $section['fields'] ) );
		$this->assertContains( 'Watched pages', array_column( $section['fields'], 'label' ) );
	}

	public function test_diagnostics_use_at_most_four_queries_of_ours(): void {
		$this->fresh();
		$n     = 0;
		$count = static function ( $sql ) use ( &$n ) {
			// Our table; the few option reads (settings, run, log) are separate lookups.
			if ( false !== strpos( (string) $sql, 'perfvrt_captures' ) ) {
				++$n;
			}
			return $sql;
		};
		add_filter( 'query', $count );
		Status::diagnostics_text();
		remove_filter( 'query', $count );
		$this->assertLessThanOrEqual( 4, $n );
	}
}
