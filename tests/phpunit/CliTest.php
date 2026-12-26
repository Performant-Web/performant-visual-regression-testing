<?php
/**
 * Cli: the testable core of the WP-CLI commands (SPEC F7).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Cli;
use Performant\VisualRegression\Lifecycle;
use Performant\VisualRegression\Pages;
use Performant\VisualRegression\Runs;
use WP_UnitTestCase;

/**
 * Covers exit codes and lines.
 */
class CliTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop_table();
		foreach ( array( 'perfvrt_pages', 'perfvrt_run', 'perfvrt_settings', 'perfvrt_db_version', 'perfvrt_state' ) as $option ) {
			delete_option( $option );
		}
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

	public function test_add_off_site_address_exits_2(): void {
		$result = ( new Cli() )->pages_add( 'https://other.test/' );
		$this->assertSame( 2, $result['code'] );
		$this->assertSame( array( 'That address is not on this site.' ), $result['lines'] );
	}

	public function test_add_success(): void {
		$result = ( new Cli() )->pages_add( home_url( '/about/' ) );
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( 'Watching ' . home_url( '/about/' ) . ' (id 2).', $result['lines'][0] );
	}

	public function test_the_limit_exits_2(): void {
		$cli = new Cli();
		for ( $i = 2; $i <= 10; $i++ ) {
			$this->assertSame( 0, $cli->pages_add( home_url( "/p$i/" ) )['code'] );
		}
		$result = $cli->pages_add( home_url( '/p11/' ) );
		$this->assertSame( 2, $result['code'] );
		$this->assertSame( array( '10 pages is the limit. Remove one first.' ), $result['lines'] );
	}

	public function test_remove(): void {
		$cli = new Cli();
		$this->assertSame( 2, $cli->pages_remove( '999' )['code'] );
		$this->assertSame( array( 'No watched page has id 999.' ), $cli->pages_remove( '999' )['lines'] );
		$cli->pages_add( home_url( '/about/' ) );
		$this->assertSame( array( 'Removed page 2.' ), $cli->pages_remove( '2' )['lines'] );
	}

	public function test_add_and_remove_during_a_run_exit_1(): void {
		$user = self::factory()->user->create( array( 'display_name' => 'Sam' ) );
		Runs::start( 'before', null, $user );
		$cli = new Cli();
		foreach ( array( $cli->pages_add( home_url( '/x/' ) ), $cli->pages_remove( '1' ) ) as $result ) {
			$this->assertSame( 1, $result['code'] );
			$this->assertStringContainsString( 'A run started by Sam at', $result['lines'][0] );
			$this->assertStringContainsString( 'is in progress.', $result['lines'][0] );
		}
		$this->assertNotNull( Pages::get( 1 ) );
	}

	public function test_list_columns_in_id_order(): void {
		$cli = new Cli();
		$cli->pages_add( home_url( '/about/' ) );
		$result = $cli->pages_list();
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( array( 'id', 'url', 'post_id', 'ignored', 'before_taken', 'widths' ), array_keys( $result['rows'][0] ) );
		$this->assertSame( array( 1, 2 ), array_column( $result['rows'], 'id' ) );
	}

	public function test_list_widths_column_is_site_or_the_pages_own_list(): void {
		$cli = new Cli();
		$cli->pages_add( home_url( '/about/' ) );
		$this->assertSame( 0, $cli->pages_widths( '2', 'tablet,desktop' )['code'] );
		$rows = $cli->pages_list()['rows'];
		$this->assertSame( 'site', $rows[0]['widths'] );
		$this->assertSame( 'desktop,tablet', $rows[1]['widths'] );
	}

	public function test_widths_sets_a_list(): void {
		$cli = new Cli();
		$cli->pages_add( home_url( '/about/' ) );
		$result = $cli->pages_widths( '2', 'tablet' );
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( array( 'Success: page 2 uses tablet.' ), $result['lines'] );
		$this->assertSame( array( 'tablet' ), Pages::get( 2 )['widths'] );
	}

	public function test_widths_site_removes_the_entry(): void {
		$cli = new Cli();
		$cli->pages_add( home_url( '/about/' ) );
		$cli->pages_widths( '2', 'tablet' );
		$result = $cli->pages_widths( '2', 'site' );
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( array( 'Success: page 2 uses site.' ), $result['lines'] );
		$this->assertArrayNotHasKey( 'widths', Pages::get( 2 ) );
	}

	public function test_widths_unknown_id_exits_2(): void {
		$result = ( new Cli() )->pages_widths( '999', 'phone' );
		$this->assertSame( 2, $result['code'] );
		$this->assertSame( array( 'That page is not watched.' ), $result['lines'] );
	}

	public function test_widths_unknown_name_exits_2_and_stores_nothing(): void {
		$cli = new Cli();
		$cli->pages_add( home_url( '/about/' ) );
		foreach ( array( 'watch', 'desktop,watch' ) as $list ) {
			$result = $cli->pages_widths( '2', $list );
			$this->assertSame( 2, $result['code'] );
			$this->assertSame( array( 'Unknown width: watch.' ), $result['lines'] );
		}
		$this->assertArrayNotHasKey( 'widths', Pages::get( 2 ) );
	}

	public function test_widths_empty_list_exits_2(): void {
		$cli = new Cli();
		$cli->pages_add( home_url( '/about/' ) );
		$result = $cli->pages_widths( '2', ' , ' );
		$this->assertSame( 2, $result['code'] );
		$this->assertArrayNotHasKey( 'widths', Pages::get( 2 ) );
	}

	public function test_widths_during_a_run_exits_1(): void {
		$cli = new Cli();
		$cli->pages_add( home_url( '/about/' ) );
		$user = self::factory()->user->create( array( 'display_name' => 'Sam' ) );
		Runs::start( 'before', null, $user );
		$result = $cli->pages_widths( '2', 'phone' );
		$this->assertSame( 1, $result['code'] );
		$this->assertStringContainsString( 'A run started by Sam at', $result['lines'][0] );
		$this->assertArrayNotHasKey( 'widths', Pages::get( 2 ) );
	}

	public function test_list_with_no_pages(): void {
		$data = array(
			'next_id' => 5,
			'pages'   => array(),
		);
		update_option( Pages::OPTION, $data, false );
		$this->assertSame( array( 'No pages are watched.' ), ( new Cli() )->pages_list()['lines'] );
	}

	public function test_list_with_no_pages_in_machine_formats_is_an_empty_list(): void {
		update_option(
			Pages::OPTION,
			array(
				'next_id' => 5,
				'pages'   => array(),
			),
			false
		);
		$cli = new Cli();
		foreach ( array( 'json', 'csv' ) as $format ) {
			$result = $cli->pages_list( $format );
			$this->assertSame( 0, $result['code'] );
			$this->assertSame( array(), $result['lines'] );
			$this->assertSame( array(), $result['rows'] );
		}
	}

	public function test_results_before_any_check(): void {
		$result = ( new Cli() )->results_run();
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( array( 'No check yet.' ), $result['lines'] );
	}

	public function test_results_before_any_check_in_machine_formats_is_an_empty_list(): void {
		$cli = new Cli();
		foreach ( array( 'json', 'csv' ) as $format ) {
			$result = $cli->results_run( $format );
			$this->assertSame( 0, $result['code'] );
			$this->assertSame( array(), $result['lines'] );
			$this->assertSame( array(), $result['rows'] );
		}
	}

	public function test_results_rows(): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Lifecycle::table(),
			array(
				'page_id'    => 1,
				'width'      => 'desktop',
				'kind'       => 'check',
				'run_id'     => str_repeat( 'c', 32 ),
				'taken'      => '2026-01-01 10:00:00',
				'state'      => 'ok',
				'result'     => 'same',
				'diff_count' => 0,
			)
		);
		$result = ( new Cli() )->results_run();
		$this->assertSame( array( 'page_id', 'url', 'width', 'result', 'differences', 'checked' ), array_keys( $result['rows'][0] ) );
		$this->assertSame( 'same', $result['rows'][0]['result'] );
	}

	public function test_status_on_a_fresh_install(): void {
		$result = ( new Cli() )->status_run();
		$this->assertSame( 0, $result['code'] );
		$this->assertSame(
			array(
				'grey: No Before yet. Take one while the site looks right, then check after your next update.',
				'Checks run from the dashboard, in a browser.',
			),
			$result['lines']
		);
	}

	public function test_unknown_format_exits_2(): void {
		$cli = new Cli();
		$this->assertSame( 2, $cli->pages_list( 'xml' )['code'] );
		$this->assertSame( array( 'Unknown format: xml.' ), $cli->results_run( 'xml' )['lines'] );
	}
}
