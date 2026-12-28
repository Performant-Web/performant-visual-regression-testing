<?php
/**
 * The large-data fixture and the SPEC §10 query budgets on it (QUALITY §4, §6).
 *
 * Counts are asserted; time is recorded on STDERR and never asserted.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Admin\ResultsTab;
use Performant\VisualRegression\Admin\Screen;
use Performant\VisualRegression\Lifecycle;
use Performant\VisualRegression\Pages;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * 10,000 published posts and 500 published pages, seeded by tests/fixtures/large/seed.php.
 */
class LargeFixtureTest extends WP_UnitTestCase {

	/**
	 * Milliseconds, by what was measured.
	 *
	 * @var array<string, int>
	 */
	private static $ms = array();

	private static function seed(): array {
		return require dirname( __DIR__ ) . '/fixtures/large/seed.php';
	}

	public static function wpTearDownAfterClass() {
		global $wpdb;
		$like = $wpdb->esc_like( 'vrt-large-' ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->posts} WHERE post_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		fwrite( STDERR, sprintf( "\nlarge-fixture: suggestions %d ms, screen %d ms\n", self::$ms['suggestions'] ?? 0, self::$ms['screen'] ?? 0 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfvrt_captures" ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perfvrt_pages', 'perfvrt_run', 'perfvrt_snapshots', 'perfvrt_settings', 'perfvrt_keep_data' ) as $option ) {
			delete_option( $option );
		}
		Lifecycle::install_site();
		$this->set_permalink_structure( '/%postname%/' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfvrt_captures" ); // phpcs:ignore WordPress.DB
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		parent::tear_down();
	}

	/**
	 * Seed (outside the per-test transaction's reach for the table creation, inside it for the rows) and count.
	 */
	private function seeded(): void {
		$counts = self::seed();
		$this->assertSame( 10000, $counts['posts'] );
		$this->assertSame( 500, $counts['pages'] );
		wp_cache_flush();
	}

	/**
	 * Count, in $ours, the queries whose backtrace passes through this plugin's src/; and list them in $seen.
	 *
	 * @param int      $ours Count of our queries.
	 * @param string[] $seen Our queries.
	 */
	private function watch( &$ours, &$seen ): void {
		$src = dirname( __DIR__, 2 ) . '/src/';
		add_filter(
			'query',
			static function ( $q ) use ( &$ours, &$seen, $src ) {
				if ( false !== strpos( $q, 'autoload IN (' ) ) {
					return $q; // Core loading the autoloaded options once per request, not ours.
				}
				foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions
					if ( isset( $frame['file'] ) && 0 === strpos( $frame['file'], $src ) ) {
						++$ours;
						$seen[] = $q;
						break;
					}
				}
				return $q;
			}
		);
	}

	private function took( string $what, float $start ): void {
		self::$ms[ $what ] = (int) round( ( microtime( true ) - $start ) * 1000 );
	}

	private function permalink( string $type, int $n ): string {
		return home_url( "/vrt-large-$type-$n/" );
	}

	public function test_seed_is_exact_and_repeatable(): void {
		global $wpdb;
		$this->seeded();
		$this->seeded();
		$like = $wpdb->esc_like( 'vrt-large-' ) . '%';
		$this->assertSame( 10500, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_name LIKE %s", $like ) ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( '2026-01-01 00:01:00', $wpdb->get_var( "SELECT post_date FROM {$wpdb->posts} WHERE post_name = 'vrt-large-post-1'" ) ); // phpcs:ignore WordPress.DB
	}

	public function test_suggestions_budget_and_order(): void {
		global $wpdb;
		$this->seeded();
		$menu = wp_create_nav_menu( 'Large menu' );
		foreach ( array( 3, 7 ) as $position => $n ) {
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s", "vrt-large-page-$n" ) ); // phpcs:ignore WordPress.DB
			wp_update_nav_menu_item(
				$menu,
				0,
				array(
					'menu-item-type'      => 'post_type',
					'menu-item-object'    => 'page',
					'menu-item-object-id' => $id,
					'menu-item-status'    => 'publish',
					'menu-item-position'  => $position + 1,
				)
			);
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
		$queries = 0;
		$seen    = array();
		$this->watch( $queries, $seen );
		$start = microtime( true );
		$data  = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/performant-vrt/v1/suggestions' ) )->get_data();
		$this->took( 'suggestions', $start );

		$this->assertLessThanOrEqual( 6, $queries, implode( ' | ', array_map( static fn( $q ) => substr( preg_replace( '/\s+/', ' ', $q ), 0, 150 ), $seen ) ) );
		$this->assertLessThanOrEqual( 20, $read );
		// F10: posts page (none), menu pages in menu order, pages by post_modified newest first, then posts.
		$expect = array( $this->permalink( 'page', 3 ), $this->permalink( 'page', 7 ) );
		for ( $n = 500; $n > 492; $n-- ) {
			$expect[] = $this->permalink( 'page', $n );
		}
		$this->assertSame( $expect, array_column( $data['suggestions'], 'url' ) );
		fwrite( STDERR, sprintf( "\nlarge-fixture: suggestions queries %d, posts read %d\n", $queries, $read ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	public function test_screen_budget_and_no_suggestion_queries(): void {
		$this->seeded();
		Lifecycle::ensure_site();
		Pages::ensure_home();
		for ( $n = 1; $n <= 9; $n++ ) {
			$added = Pages::add( $this->permalink( 'page', $n ) );
			$this->assertNotWPError( $added );
		}
		$this->assertCount( 10, Pages::all() );
		wp_cache_flush();
		wp_load_alloptions(); // A request starts with the autoloaded options read once; that read is core's.
		$queries = 0;
		$seen    = array();
		$this->watch( $queries, $seen );
		ResultsTab::reset();
		$start = microtime( true );
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		$this->took( 'screen', $start );
		$this->assertNotSame( '', $html );
		$this->assertLessThanOrEqual( is_multisite() ? 16 : 14, $queries, implode( ' || ', array_map( static fn( $q ) => substr( preg_replace( '/\s+/', ' ', $q ), 0, 110 ), $seen ) ) );
		$this->assertSame( array(), preg_grep( '/nav_menu/', $seen ), 'Rendering must not read menus.' );
		$this->assertSame( array(), preg_grep( '/post_type\s*(=|IN)/i', $seen ), 'Rendering must not read posts.' );
		fwrite( STDERR, sprintf( "\nlarge-fixture: screen queries %d\n", $queries ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	public function test_front_end_request_makes_no_queries_of_ours(): void {
		$this->seeded();
		$ours = 0;
		$seen = array();
		$this->watch( $ours, $seen );
		$this->go_to( $this->permalink( 'post', 5000 ) );
		ob_start();
		do_action( 'wp_head' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		do_action( 'wp_footer' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		ob_end_clean();
		$this->assertTrue( is_single() );
		$this->assertSame( 0, $ours );
	}
}
