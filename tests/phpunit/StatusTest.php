<?php
/**
 * Status: the words of F5's result table, and the header lines.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\CaptureStore;
use Performant\VisualRegression\Pages;
use Performant\VisualRegression\Status;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers label(), fix() for all twelve results, the header lines and the staged-row guard.
 */
class StatusTest extends WP_UnitTestCase {

	use StatusFixtures;

	private const BEFORE = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
	private const CHECK  = 'cccccccccccccccccccccccccccccccc';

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

	/**
	 * An unknown width is refused with a WP_Error, not written. row() asserts put_staged() returns true, so this
	 * test is what keeps that assertion meaningful.
	 */
	public function test_put_staged_refuses_an_unknown_width(): void {
		$result = CaptureStore::put_staged(
			array(
				'page_id' => 1,
				'width'   => 'watch',
				'kind'    => 'before_new',
				'run_id'  => self::BEFORE,
				'state'   => 'ok',
			)
		);
		$this->assertInstanceOf( WP_Error::class, $result );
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
		$this->assert_header( 'green', 'The page looks the same as the Before (checked ' . $this->date( $this->taken( 'check' ) ) . ').' );
		$this->row( 2, 'desktop', 'before' );
		$this->row( 2, 'desktop', 'check', array( 'result' => 'same' ) );
		$this->assert_header( 'green', 'All 2 pages look the same as the Before (checked ' . $this->date( $this->taken( 'check' ) ) . ').' );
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
}
