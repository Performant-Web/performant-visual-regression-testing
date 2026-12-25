<?php
/**
 * Suggestions: public addresses worth watching, from the site's own content (SPEC §8 F10).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Lifecycle;
use Performant\VisualRegression\Pages;
use Performant\VisualRegression\Suggestions;
use WP_UnitTestCase;

/**
 * Covers F10: what qualifies, the order, the cap and the budget.
 */
class SuggestionsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfvrt_captures" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		foreach ( array( 'perfvrt_pages', 'perfvrt_run', 'perfvrt_snapshots', 'perfvrt_settings', 'perfvrt_keep_data' ) as $option ) {
			delete_option( $option );
		}
		Lifecycle::install_site();
		$this->set_permalink_structure( '/%postname%/' );
		foreach ( wp_get_nav_menus() as $old ) {
			wp_delete_nav_menu( $old->term_id );
		}
		$existing = get_posts(
			array(
				'post_type'   => 'any',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $existing as $id ) {
			wp_delete_post( $id, true );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfvrt_captures" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		parent::tear_down();
	}

	private function urls(): array {
		return array_column( Suggestions::all(), 'url' );
	}

	private function in_menu( int $menu, int $id, int $position ): void {
		wp_update_nav_menu_item(
			$menu,
			0,
			array(
				'menu-item-type'      => 'post_type',
				'menu-item-object'    => 'page',
				'menu-item-object-id' => $id,
				'menu-item-status'    => 'publish',
				'menu-item-position'  => $position,
			)
		);
	}

	private function page( string $title, array $over = array() ): int {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_type'   => 'page',
					'post_title'  => $title,
					'post_name'   => sanitize_title( $title ),
					'post_status' => 'publish',
				),
				$over
			)
		);
	}

	public function test_only_readable_content_is_listed(): void {
		$ok = $this->page( 'Open' );
		$this->page( 'Draft', array( 'post_status' => 'draft' ) );
		$this->page( 'Secret', array( 'post_password' => 'x' ) );
		self::factory()->post->create( array( 'post_status' => 'private' ) );
		$this->assertSame( array( get_permalink( $ok ) ), $this->urls() );
	}

	public function test_watched_page_is_not_listed_even_with_another_slash(): void {
		$id = $this->page( 'About' );
		Pages::add( untrailingslashit( get_permalink( $id ) ) );
		$this->assertSame( array(), $this->urls() );
	}

	public function test_order_is_posts_page_menu_pages_posts(): void {
		$posts_page = $this->page( 'Blog' );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_for_posts', $posts_page );
		$m1 = $this->page( 'Menu one' );
		$m2 = $this->page( 'Menu two' );
		$p1 = $this->page( 'Old page' );
		$p2 = $this->page( 'New page' );
		$a  = self::factory()->post->create( array( 'post_date' => '2020-01-01 00:00:00' ) );
		$b  = self::factory()->post->create( array( 'post_date' => '2021-01-01 00:00:00' ) );
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_modified' => '2023-01-01 00:00:00' ), array( 'ID' => $p2 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $wpdb->posts, array( 'post_modified' => '2022-01-01 00:00:00' ), array( 'ID' => $p1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $p1 );
		clean_post_cache( $p2 );
		$menu = wp_create_nav_menu( 'Main ' . uniqid() );
		$this->in_menu( $menu, $m2, 2 );
		$this->in_menu( $menu, $m1, 1 );
		wp_update_nav_menu_item(
			$menu,
			0,
			array(
				'menu-item-type'     => 'custom',
				'menu-item-url'      => home_url( '/x/' ),
				'menu-item-title'    => 'Custom',
				'menu-item-status'   => 'publish',
				'menu-item-position' => 3,
			)
		);
		$expect = array_map( 'get_permalink', array( $posts_page, $m1, $m2, $p2, $p1, $b, $a ) );
		$this->assertSame( $expect, $this->urls() );
	}

	public function test_no_menu_items_skips_the_menu(): void {
		wp_create_nav_menu( 'Empty ' . uniqid() );
		$id = $this->page( 'Only' );
		$this->assertSame( array( get_permalink( $id ) ), $this->urls() );
	}

	public function test_forty_pages_gives_ten_newest_first(): void {
		$ids = array();
		for ( $i = 0; $i < 40; $i++ ) {
			$ids[] = $this->page( 'Page ' . $i );
		}
		global $wpdb;
		foreach ( $ids as $i => $id ) {
			$wpdb->update( $wpdb->posts, array( 'post_modified' => gmdate( 'Y-m-d H:i:s', 1600000000 + $i * 100 ) ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$expect = array_map( 'get_permalink', array_reverse( array_slice( $ids, -10 ) ) );
		$this->assertSame( $expect, $this->urls() );
	}

	public function test_filter_result_is_cut_and_cleaned(): void {
		add_filter(
			'perfvrt_suggestions',
			static function () {
				$out = array( array( 'url' => 'x' ), 'junk' );
				for ( $i = 0; $i < 15; $i++ ) {
					$out[] = array(
						'url'   => home_url( "/f$i/" ),
						'title' => "F$i",
					);
				}
				return $out;
			}
		);
		$this->assertCount( 10, Suggestions::all() );
		add_filter( 'perfvrt_suggestions', '__return_false', 20 );
		$this->assertSame( array(), Suggestions::all() );
	}

	public function test_off_site_permalink_is_left_out(): void {
		$id = $this->page( 'Elsewhere' );
		add_filter( 'page_link', static fn() => 'https://other.test/x/' );
		$this->assertNotContains( 'https://other.test/x/', $this->urls() );
		$this->assertSame( array(), $this->urls() );
		$this->assertNotSame( 0, $id );
	}

	public function test_title_is_plain_and_untitled_shows_the_path(): void {
		$this->page( 'Tom &amp; <b>Jerry</b>' );
		$this->page( '', array( 'post_name' => 'untitled-one' ) );
		$titles = array_column( Suggestions::all(), 'title' );
		$this->assertContains( 'Tom & Jerry', $titles );
		$this->assertTrue( (bool) array_filter( $titles, static fn( $t ) => false !== strpos( $t, 'untitled-one' ) ) );
	}

	public function test_budget_of_queries_and_posts(): void {
		global $wpdb;
		$menu = wp_create_nav_menu( 'Main ' . uniqid() );
		for ( $i = 0; $i < 30; $i++ ) {
			$id = $this->page( "P$i" );
			$this->in_menu( $menu, $id, $i + 1 );
			self::factory()->post->create();
		}
		wp_cache_flush();
		wp_load_alloptions();
		get_option( 'show_on_front' );
		$read = 0;
		add_filter(
			'posts_results',
			static function ( $posts ) use ( &$read ) {
				$read += count( $posts );
				return $posts;
			}
		);
		$seen = array();
		add_filter(
			'query',
			static function ( $q ) use ( &$seen ) {
				$seen[] = $q;
				return $q;
			}
		);
		$before = $wpdb->num_queries;
		Suggestions::all();
		$this->assertLessThanOrEqual( 7, $wpdb->num_queries - $before, implode( ' | ', array_map( static fn( $q ) => substr( preg_replace( '/\s+/', ' ', $q ), 0, 150 ), $seen ) ) );
		$this->assertLessThanOrEqual( 20, $read );
	}

	public function test_no_request_and_no_option_written(): void {
		$this->page( 'One' );
		$fired = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$fired ) {
				++$fired;
				return $pre;
			}
		);
		$writes = 0;
		add_action(
			'added_option',
			static function () use ( &$writes ) {
				++$writes;
			}
		);
		add_action(
			'updated_option',
			static function () use ( &$writes ) {
				++$writes;
			}
		);
		Suggestions::all();
		$this->assertSame( 0, $fired );
		$this->assertSame( 0, $writes );
	}
}
