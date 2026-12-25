<?php
/**
 * Pages: watched pages and F1's address checks.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\CaptureStore;
use Performant\VisualRegression\Lifecycle;
use Performant\VisualRegression\Pages;
use WP_UnitTestCase;

/**
 * Covers SPEC §8 F1.
 */
class PagesTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop_table();
		delete_option( 'perfvrt_pages' );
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

	private function home( string $url ): void {
		update_option( 'home', $url );
		update_option( 'siteurl', $url );
	}

	public function test_activation_seeds_home_once(): void {
		$pages = Pages::all();
		$this->assertCount( 1, $pages );
		$this->assertSame( home_url( '/' ), $pages[0]['url'] );
		$this->assertSame( 1, $pages[0]['id'] );

		update_option(
			'perfvrt_pages',
			array(
				'next_id' => 2,
				'pages'   => array(),
			),
			false
		);
		Lifecycle::install_site();
		$this->assertSame( array(), Pages::all() );
	}

	public function test_option_is_not_autoloaded(): void {
		global $wpdb;
		$autoload = $wpdb->get_var( "SELECT autoload FROM {$wpdb->options} WHERE option_name = 'perfvrt_pages'" ); // phpcs:ignore WordPress.DB
		$this->assertNotContains( $autoload, array( 'yes', 'on', 'auto', 'auto-on' ) );
	}

	public function test_path_becomes_full_address(): void {
		$this->home( 'https://example.test' );
		$this->assertSame( 'https://example.test/about/', Pages::add( '/about/' )['url'] );
		$this->home( 'https://example.test/blog/' );
		$this->assertSame( 'https://example.test/blog/about/', Pages::add( '/about/' )['url'] );
	}

	public function test_dot_segment_outside_admin_is_accepted(): void {
		$this->home( 'https://example.test' );
		$this->assertSame( 'https://example.test/x/../about/', Pages::add( 'https://example.test/x/../about/' )['url'] );
	}

	public function test_parameter_and_fragment_are_dropped(): void {
		$this->home( 'https://example.test' );
		$page = Pages::add( 'https://example.test/about/?perfvrt_capture=x#top' );
		$this->assertSame( 'https://example.test/about/', $page['url'] );
	}

	/**
	 * Each rejected address returns its error and adds nothing.
	 *
	 * @dataProvider rejected
	 * @param string $input The address entered.
	 * @param string $code  The expected error code.
	 */
	public function test_rejected_addresses( string $input, string $code ): void {
		$this->home( 'https://example.test' );
		$result = Pages::add( $input );
		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertCount( 1, Pages::all() );
	}

	public function rejected(): array {
		return array(
			array( 'https://other.test/', 'perfvrt_off_site' ),
			array( 'https://example.test/wp-admin/', 'perfvrt_not_public' ),
			array( 'https://example.test/wp-login.php', 'perfvrt_not_public' ),
			array( 'https://example.test/wp-json/wp/v2/posts', 'perfvrt_not_public' ),
			array( 'https://example.test/?rest_route=/wp/v2/posts', 'perfvrt_not_public' ),
			array( 'https://example.test/x/../wp-admin/', 'perfvrt_not_public' ),
			array( 'https://example.test/./wp-login.php', 'perfvrt_not_public' ),
			array( 'https://example.test/%2e%2e/wp-json/wp/v2/posts', 'perfvrt_not_public' ),
			array( 'https://example.test/%77p-admin/', 'perfvrt_not_public' ),
			array( 'not a url', 'perfvrt_bad_url' ),
			array( 'ftp://example.test/', 'perfvrt_bad_url' ),
		);
	}

	public function test_duplicate(): void {
		$this->home( 'https://example.test' );
		Pages::add( '/about/' );
		$this->assertSame( 'perfvrt_duplicate', Pages::add( '/about/' )->get_error_code() );
		$this->assertCount( 2, Pages::all() );
	}

	public function test_cap_and_filter_clamp(): void {
		$this->home( 'https://example.test' );
		for ( $i = 2; $i <= 10; $i++ ) {
			$this->assertIsArray( Pages::add( "/p{$i}/" ) );
		}
		$this->assertSame( 'perfvrt_cap', Pages::add( '/p11/' )->get_error_code() );
		$this->assertCount( 10, Pages::all() );

		add_filter( 'perfvrt_max_pages', static fn() => 60 );
		$this->assertSame( 50, Pages::max_pages() );
	}

	public function test_remove_deletes_rows_and_never_reuses_ids(): void {
		$this->home( 'https://example.test' );
		$page = Pages::add( '/about/' );
		$this->assertSame( 2, $page['id'] );
		$run = str_repeat( 'a', 32 );
		CaptureStore::put_staged(
			array(
				'page_id' => 2,
				'width'   => 'desktop',
				'kind'    => 'before_new',
				'run_id'  => $run,
				'taken'   => gmdate( 'Y-m-d H:i:s' ),
				'state'   => 'ok',
			)
		);
		$this->assertTrue( Pages::remove( 2 ) );
		$this->assertSame( array(), CaptureStore::rows( array( 'page_id' => 2 ) ) );
		$this->assertSame( 3, Pages::add( '/contact/' )['id'] );
		$this->assertSame( 'perfvrt_no_page', Pages::remove( 99 )->get_error_code() );
	}

	public function test_ignore_cap_twice_and_unknown_page(): void {
		$id = Pages::all()[0]['id'];
		for ( $i = 1; $i <= 50; $i++ ) {
			$this->assertIsArray( Pages::ignore( $id, "k{$i}", "n{$i}" ) );
		}
		$over = Pages::ignore( $id, 'k51', 'n51' );
		$this->assertSame( 'perfvrt_ignore_cap', $over->get_error_code() );
		$this->assertSame( 409, $over->get_error_data()['status'] );
		$this->assertSame( '50 ignored parts is the limit for a page.', $over->get_error_message() );
		$this->assertCount( 50, Pages::get( $id )['ignores'] );
		$this->assertIsArray( Pages::ignore( $id, 'k1', 'n1' ) );
		$this->assertCount( 50, Pages::get( $id )['ignores'] );

		$this->assertSame( 'perfvrt_no_page', Pages::ignore( 99, 'k', 'n' )->get_error_code() );
		$this->assertSame( 'perfvrt_no_page', Pages::unignore( 99, 'k' )->get_error_code() );
		$this->assertSame( 'perfvrt_bad_key', Pages::ignore( $id, str_repeat( 'a', 311 ), 'n' )->get_error_code() );
		$this->assertSame( 'perfvrt_bad_key', Pages::ignore( $id, 'k', str_repeat( 'a', 101 ) )->get_error_code() );
		Pages::unignore( $id, 'k1' );
		Pages::unignore( $id, 'not-listed' );
		$this->assertCount( 49, Pages::get( $id )['ignores'] );
	}

	public function test_set_widths_stores_and_removes_the_entry(): void {
		$id = Pages::add( home_url( '/about/' ) )['id'];
		$this->assertSame( array( 'phone' ), Pages::set_widths( $id, array( 'phone' ) )['widths'] );
		$this->assertSame( array( 'phone' ), Pages::get( $id )['widths'] );
		$this->assertArrayNotHasKey( 'widths', Pages::set_widths( $id, array( 'phone', 'desktop' ) ) );
		Pages::set_widths( $id, array( 'tablet' ) );
		$this->assertArrayNotHasKey( 'widths', Pages::set_widths( $id, null ) );
		$this->assertSame( 'perfvrt_bad_width', Pages::set_widths( $id, array() )->get_error_code() );
		$this->assertSame( 'perfvrt_no_page', Pages::set_widths( 99, null )->get_error_code() );
		Pages::set_widths( $id, array( 'phone' ) );
		Pages::remove( $id );
		$this->assertNull( Pages::get( $id ) );
	}

	/**
	 * A page with its own widths still counts toward the 10-page cap, and its record gains only `widths` (SPEC §9 v0.2).
	 */
	public function test_a_page_with_its_own_widths_keeps_the_page_cap(): void {
		$this->home( 'https://example.test' );
		for ( $i = 2; $i <= 10; $i++ ) {
			$this->assertIsArray( Pages::add( "/p{$i}/" ) );
		}
		$own = Pages::all()[0]['id'];
		$this->assertSame( array( 'tablet' ), Pages::set_widths( $own, array( 'tablet' ) )['widths'] );

		$this->assertSame( 'perfvrt_cap', Pages::add( '/p11/' )->get_error_code() );
		$this->assertCount( 10, Pages::all() );

		$plain = Pages::all()[1];
		$this->assertEqualsCanonicalizing(
			array_merge( array_keys( $plain ), array( 'widths' ) ),
			array_keys( Pages::get( $own ) )
		);
	}
}
