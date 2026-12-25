<?php
/**
 * Admin\Screen: the shell and the Pages tab.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Admin\ResultsTab;
use Performant\VisualRegression\Admin\Screen;
use Performant\VisualRegression\Lifecycle;
use Performant\VisualRegression\Pages;
use Performant\VisualRegression\Runs;
use Performant\VisualRegression\Status;
use WP_UnitTestCase;

/**
 * Covers SPEC F1, F4 and F7 as rendered.
 */
class ScreenTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop_table();
		foreach ( array( 'perfvrt_pages', 'perfvrt_run', 'perfvrt_snapshots', 'perfvrt_settings', 'perfvrt_db_version' ) as $option ) {
			delete_option( $option );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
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

	private function html(): string {
		ResultsTab::reset(); // Each call is a new request; the summary is read once per request.
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	private function row( int $page, string $width, string $state, array $extra = array() ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Lifecycle::table(),
			array_merge(
				array(
					'page_id' => $page,
					'width'   => $width,
					'kind'    => 'before',
					'run_id'  => str_repeat( 'a', 32 ),
					'taken'   => '2026-03-05 10:00:00',
					'state'   => $state,
				),
				$extra
			)
		);
	}

	private function parts( int $parts, int $skipped ): array {
		return array(
			'parts'   => $parts,
			'skipped' => $skipped,
		);
	}

	public function test_shell_and_fresh_install(): void {
		$html = $this->html();
		$this->assertStringContainsString( 'This is a layout check. It compares where each part of a page sits, its size, colours and fonts, and what failed to load. It does not compare the content of images, video, maps or drawings.', $html );
		$this->assertStringContainsString( 'Checks and the buttons on this screen need JavaScript. You can still read the last results.', $html );
		$this->assertStringContainsString( 'data-perfvrt-run="before"', $html );
		$this->assertSame( 1, substr_count( $html, 'data-perfvrt-remove=' ) );
		$this->assertStringContainsString( 'notice-info', $html );
		$this->assertStringContainsString( 'No Before yet. Take one while the site looks right, then check after your next update.', $html );
		$this->assertLessThan( strpos( $html, 'data-perfvrt-run="before"' ), strpos( $html, 'perfvrt-status' ) );
		$this->assertStringContainsString( esc_url( home_url( '/' ) ), $html );
		$this->assertStringContainsString( 'No Before yet', $html );
		$this->assertStringContainsString( 'Page address', $html );
	}

	public function test_empty_state(): void {
		Lifecycle::ensure_site();
		Pages::remove( 1 );
		$this->assertStringContainsString( 'No pages are watched. Add your home page or any other address on this site.', $this->html() );
	}

	public function test_before_taken_shows_the_older_date(): void {
		Lifecycle::ensure_site();
		Pages::ensure_home();
		$this->row( 1, 'desktop', 'ok', array( 'taken' => '2026-03-05 10:00:00' ) );
		$this->row( 1, 'phone', 'ok', array( 'taken' => '2026-03-07 10:00:00' ) );
		$html = $this->html();
		$this->assertStringContainsString( 'Before taken ' . wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( '2026-03-05 10:00:00 UTC' ) ), $html );
	}

	public function test_bad_state_shows_width_label_and_fix(): void {
		Lifecycle::ensure_site();
		Pages::ensure_home();
		$this->row( 1, 'desktop', 'ok' );
		$this->row( 1, 'phone', 'timeout' );
		$html = $this->html();
		$this->assertStringContainsString( 'Phone: Too slow', $html );
		$this->assertStringContainsString( 'The page did not finish loading in 30 seconds.', $html );
		$this->assertStringNotContainsString( 'Before taken', (string) substr( $html, (int) strpos( $html, '<table' ), (int) strpos( $html, '<details' ) - (int) strpos( $html, '<table' ) ) );
	}

	public function test_skipped_notes(): void {
		Lifecycle::ensure_site();
		Pages::ensure_home();
		$this->row( 1, 'desktop', 'ok', $this->parts( 12, 7 ) );
		$this->row( 1, 'phone', 'ok', $this->parts( 12, 2 ) );
		$this->assertStringContainsString( 'Most of this page changes by itself, so a check can tell you little about it.', $this->html() );

		global $wpdb;
		$wpdb->update( Lifecycle::table(), array( 'skipped' => 3 ), array( 'width' => 'desktop' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertStringContainsString( '3 of 12 parts change by themselves and are left out', $this->html() );
	}

	public function test_busy_hides_add_and_remove(): void {
		Lifecycle::ensure_site();
		Pages::ensure_home();
		$user = self::factory()->user->create( array( 'display_name' => 'Ada' ) );
		Runs::start( 'before', null, $user );
		$html = $this->html();
		$this->assertStringContainsString( 'A run started by Ada at', $html );
		$this->assertStringContainsString( 'Cancel that run', $html );
		$this->assertStringNotContainsString( 'data-perfvrt-add', $html );
		$this->assertStringNotContainsString( 'data-perfvrt-remove', $html );
		$this->assertStringNotContainsString( 'Take Before', $html );
		$this->assertStringNotContainsString( 'Take the Before', $html );
		$this->assertStringNotContainsString( 'Check now', $html );
	}

	public function test_suggest_button_is_printed_with_an_empty_list_and_reads_nothing(): void {
		$before  = did_filter( 'perfvrt_suggestions' );
		$queries = array();
		$record  = static function ( $query ) use ( &$queries ) {
			$queries[] = $query;
			return $query;
		};
		add_filter( 'query', $record );
		$html = $this->html();
		remove_filter( 'query', $record );
		$this->assertSame( $before, did_filter( 'perfvrt_suggestions' ), 'Rendering must not run Suggestions.' );
		$this->assertSame( array(), preg_grep( '/nav_menu/', $queries ), 'Rendering must not read menus.' );
		$this->assertStringContainsString( 'data-perfvrt-suggest', $html );
		$this->assertStringContainsString( 'Suggest pages', $html );
		$this->assertStringContainsString( 'id="perfvrt-suggestions"', $html );
		$this->assertStringContainsString( 'aria-live="polite"', $html );
		$this->assertStringNotContainsString( '<li', substr( $html, (int) strpos( $html, 'id="perfvrt-suggestions"' ), 200 ) );
	}

	public function test_suggest_button_is_hidden_during_a_run(): void {
		Lifecycle::ensure_site();
		Pages::ensure_home();
		Runs::start( 'before', null, self::factory()->user->create() );
		$this->assertStringNotContainsString( 'data-perfvrt-suggest', $this->html() );
	}

	public function test_check_now_needs_an_ok_before(): void {
		Lifecycle::ensure_site();
		Pages::ensure_home();
		$html = $this->html();
		$this->assertMatchesRegularExpression( '/data-perfvrt-run="check" disabled aria-describedby="perfvrt-check-reason"/', $html );
		$this->assertStringContainsString( 'Take the Before first.', $html );

		$this->row( 1, 'desktop', 'timeout' );
		$this->assertStringContainsString( 'disabled aria-describedby="perfvrt-check-reason"', $this->html() );

		$this->row( 1, 'phone', 'ok' );
		$html = $this->html();
		$this->assertStringContainsString( 'data-perfvrt-run="check">Check now', $html );
		$this->assertStringNotContainsString( 'Take the Before first.', $html );
	}

	public function test_menu_is_under_tools_and_subscribers_cannot_open_it(): void {
		global $menu, $submenu, $_wp_submenu_nopriv, $_registered_pages, $_parent_pages;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		Screen::add_menu();
		$slugs = array_column( $submenu['tools.php'] ?? array(), 2 );
		$this->assertContains( Screen::SLUG, $slugs );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		Screen::add_menu();
		$this->assertNotContains( Screen::SLUG, array_column( $submenu['tools.php'] ?? array(), 2 ) );
	}

	public function test_expired_run_is_discarded_on_open(): void {
		Lifecycle::ensure_site();
		Pages::ensure_home();
		$user = self::factory()->user->create();
		Runs::start( 'before', null, $user );
		$run         = get_option( Runs::OPTION );
		$run['last'] = time() - Runs::EXPIRES - 5;
		update_option( Runs::OPTION, $run );
		$this->row( 1, 'desktop', 'ok', array( 'kind' => 'before_new' ) );
		$this->html();
		$this->assertFalse( get_option( Runs::OPTION ) );
		$this->assertSame( array(), \Performant\VisualRegression\CaptureStore::rows( array( 'kind' => 'before_new' ) ) );
	}

	public function test_pages_tab_shows_each_pages_widths_and_the_change_control(): void {
		Lifecycle::ensure_site();
		Pages::ensure_home();
		$html = $this->html();
		$this->assertStringContainsString( 'Widths: Same as the site', $html );
		$this->assertStringContainsString( 'data-perfvrt-widths-toggle', $html );
		$this->assertStringContainsString( 'Widths for this page', $html );
		$this->assertSame( 3, substr_count( $html, 'data-perfvrt-page-width=' ) ); // Tablet offered though the site's box is off.
		$this->assertStringContainsString( 'Use the site&#039;s widths', $html );

		Pages::set_widths( 1, array( 'phone' ) );
		$this->row( 1, 'phone', 'ok' );
		$html = $this->html();
		$this->assertStringContainsString( 'Widths: Phone', $html );
		$this->assertMatchesRegularExpression( '/Before taken [^<]*\(Phone\)/', $html );
	}

	public function test_no_change_control_during_a_run(): void {
		Lifecycle::ensure_site();
		Pages::ensure_home();
		Runs::start( 'before', null, self::factory()->user->create() );
		$html = $this->html();
		$this->assertStringContainsString( 'Widths: Same as the site', $html );
		$this->assertStringNotContainsString( 'data-perfvrt-widths-toggle', $html );
		$this->assertStringNotContainsString( 'data-perfvrt-page-width=', $html );
	}

	public function test_query_budget(): void {
		Lifecycle::ensure_site();
		Pages::ensure_home();
		global $wpdb;
		$before = $wpdb->num_queries;
		$html   = $this->html();
		// 14 on a single site, 16 on multisite: the Copy diagnostics block reads the table stats, the log and the theme (SPEC §10, #73).
		$this->assertLessThanOrEqual( is_multisite() ? 16 : 14, $wpdb->num_queries - $before );
		$this->assertNotSame( '', $html );
	}

	public function test_runner_settings_follow_the_filter_with_clamping(): void {
		$this->assertSame(
			array(
				'precheck' => 30,
				'load'     => 30,
				'settle'   => 10,
			),
			Screen::runner_settings()['timeouts']
		);
		$filter   = static fn() => array(
			'precheck' => 0,
			'load'     => 2,
			'settle'   => 9999,
		);
		add_filter( 'perfvrt_timeouts', $filter );
		$timeouts = Screen::runner_settings()['timeouts'];
		remove_filter( 'perfvrt_timeouts', $filter );
		$this->assertSame(
			array(
				'precheck' => 1,
				'load'     => 2,
				'settle'   => 120,
			),
			$timeouts
		);
		$this->assertSame( untrailingslashit( home_url() ), Screen::runner_settings()['origin'] );
	}

	public function test_scripts_are_enqueued_on_our_screen_only(): void {
		Screen::add_menu();
		$hook = get_plugin_page_hookname( Screen::SLUG, 'tools.php' );
		Screen::enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'perfvrt-runner', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'perfvrt-frame', 'enqueued' ) );
		Screen::register();
		Screen::enqueue( $hook );
		$this->assertTrue( wp_script_is( 'perfvrt-collector', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'perfvrt-runner', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'perfvrt-frame', 'enqueued' ) );
		$this->assertContains( 'perfvrt-frame', wp_scripts()->registered['perfvrt-runner']->deps );
	}

	public function test_map_script_is_enqueued_on_the_view_only(): void {
		Screen::add_menu();
		$hook = get_plugin_page_hookname( Screen::SLUG, 'tools.php' );
		Screen::register();
		Screen::enqueue( $hook );
		$this->assertFalse( wp_script_is( 'perfvrt-map', 'enqueued' ) );
		Screen::enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'perfvrt-map', 'enqueued' ) );
		$_GET['view'] = '1-desktop';
		Screen::enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'perfvrt-map', 'enqueued' ) );
		Screen::enqueue( $hook );
		unset( $_GET['view'] );
		$this->assertTrue( wp_script_is( 'perfvrt-map', 'enqueued' ) );
		$this->assertContains( 'wp-api-fetch', wp_scripts()->registered['perfvrt-map']->deps );
		$this->assertContains( 'wp-i18n', wp_scripts()->registered['perfvrt-map']->deps );
	}

	private function check_row( int $page, string $width, string $result ): void {
		$this->row(
			$page,
			$width,
			'ok',
			array(
				'kind'       => 'check',
				'run_id'     => str_repeat( 'b', 32 ),
				'taken'      => '2026-03-06 10:00:00',
				'result'     => $result,
				'diff_count' => 4,
			)
		);
	}

	public function test_results_tab_empty_states(): void {
		Lifecycle::ensure_site();
		$_GET['tab'] = 'results';
		$this->assertStringContainsString( 'No Before yet. Take one while the site looks right, then check after your next update.', $this->html() );
		$this->row( 1, 'desktop', 'ok' );
		$this->assertStringContainsString( 'No check yet. Run your updates, then press Check now.', $this->html() );
		unset( $_GET['tab'] );
	}

	public function test_results_tab_is_the_default_with_a_check(): void {
		Lifecycle::ensure_site();
		$this->row( 1, 'desktop', 'ok' );
		$this->check_row( 1, 'desktop', 'changed' );
		$html = $this->html();
		$this->assertStringContainsString( 'perfvrt-results', $html );
		$this->assertStringContainsString( 'Changed', $html );
		$this->assertStringContainsString( 'Not checked yet', $html );
		$this->assertStringContainsString( 'view=1-desktop', $html );
		$this->assertStringNotContainsString( 'perfvrt-pages', $html );
	}

	/**
	 * Each row's "View" link has its own screen-reader name (address and width), so the links tell apart.
	 */
	public function test_result_links_have_their_own_accessible_names(): void {
		Lifecycle::ensure_site();
		$desktop = Pages::add( home_url( '/links-a/' ) )['id'];
		$phone   = Pages::add( home_url( '/links-b/' ) )['id'];
		$this->row( $desktop, 'desktop', 'ok' );
		$this->check_row( $desktop, 'desktop', 'changed' );
		$this->row( $phone, 'phone', 'ok' );
		$this->check_row( $phone, 'phone', 'changed' );
		$_GET['tab'] = 'results';
		$html        = $this->html();
		unset( $_GET['tab'] );
		preg_match_all( '/View<span class="screen-reader-text"> ([^<]+)<\/span>/', $html, $matches );
		$this->assertCount( 2, $matches[1] );
		$this->assertStringContainsString( '/links-a/, Desktop', $html );
		$this->assertStringContainsString( '/links-b/, Phone', $html );
		$this->assertNotSame( $matches[1][0], $matches[1][1] );
	}

	/**
	 * The SQL that one render of the screen runs.
	 *
	 * @return string[]
	 */
	private function queries_of_html(): array {
		$queries = array();
		$record  = static function ( $sql ) use ( &$queries ) {
			$queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $record );
		$this->html();
		remove_filter( 'query', $record );
		return $queries;
	}

	public function test_results_tab_query_budget(): void {
		Lifecycle::ensure_site();
		for ( $i = 0; $i < 9; $i++ ) {
			Pages::add( home_url( "/p{$i}/" ) );
		}
		for ( $i = 1; $i <= 10; $i++ ) {
			$this->row( $i, 'desktop', 'ok' );
			$this->check_row( $i, 'desktop', 'same' );
		}
		// The explicit tab, then the default path (no tab: Results is shown because a check exists).
		foreach ( array( 'results', null ) as $tab ) {
			if ( null === $tab ) {
				unset( $_GET['tab'] );
			} else {
				$_GET['tab'] = $tab;
			}
			$queries = $this->queries_of_html();
			$ours    = array_filter( $queries, static fn( $q ) => false !== strpos( $q, 'perfvrt' ) );
			$this->assertLessThanOrEqual( 12, count( $ours ), "tab={$tab}\n" . implode( "\n", $ours ) );
			foreach ( $queries as $q ) {
				$this->assertDoesNotMatchRegularExpression( '/\b(data|skip|diff)\b\s*,|SELECT \*/', $q );
			}
		}
		unset( $_GET['tab'] );
	}

	/**
	 * The view of one changed result, with 10 watched pages, makes 12 queries of ours or fewer.
	 * SPEC §10, Our screen (14/16); #62 set 12 for the view. The render assertions stop an empty or error screen passing.
	 */
	public function test_result_view_query_budget(): void {
		Lifecycle::ensure_site();
		for ( $i = 0; $i < 9; $i++ ) {
			Pages::add( home_url( "/p{$i}/" ) );
		}
		for ( $i = 1; $i <= 10; $i++ ) {
			$this->row( $i, 'desktop', 'ok' );
			$this->check_row( $i, 'desktop', 1 === $i ? 'changed' : 'same' );
		}
		global $wpdb;
		$diff = array(
			array(
				'kind' => 'text',
				'name' => 'p1',
			),
		);

		$updated = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Lifecycle::table(),
			array(
				'diff'       => wp_json_encode( $diff ),
				'diff_count' => 1,
				'data'       => $this->capture(),
			),
			array(
				'kind'    => 'check',
				'page_id' => 1,
				'width'   => 'desktop',
			)
		);
		// Without this row the view is an empty or error screen and the budget would pass vacuously.
		$this->assertSame( 1, $updated );

		$queries = array();
		$record  = static function ( $sql ) use ( &$queries ) {
			$queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $record );
		$html = $this->view( '1-desktop' );
		remove_filter( 'query', $record );
		$this->assertStringContainsString( 'Review the differences.', $html );
		$this->assertStringContainsString( '<li>', $html );
		$this->assertStringContainsString( 'p1', $html );
		$ours = array_filter( $queries, static fn( $q ) => false !== strpos( $q, 'perfvrt' ) );
		$this->assertLessThanOrEqual( 12, count( $ours ), implode( "\n", $ours ) );
	}

	public function test_results_tab_says_when_the_page_was_edited_after_the_before(): void {
		Lifecycle::ensure_site();
		$edited = self::factory()->post->create();
		$kept   = self::factory()->post->create();
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => '2026-03-05 12:00:00' ), array( 'ID' => $edited ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => '2026-03-05 09:00:00' ), array( 'ID' => $kept ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $edited );
		clean_post_cache( $kept );
		// Desktop only, so each page has one row and the sentence can only come from the edited page.
		update_option( 'perfvrt_settings', array( 'widths' => array( 'desktop' ) ) );
		$edited_page = Pages::add( home_url( '/edited/' ) )['id']; // The home page is id 1.
		$kept_page   = Pages::add( home_url( '/kept/' ) )['id'];
		$this->set_page_post( $edited_page, $edited );
		$this->set_page_post( $kept_page, $kept );
		$this->row( $edited_page, 'desktop', 'ok' );
		$this->check_row( $edited_page, 'desktop', 'same' );
		$this->row( $kept_page, 'desktop', 'ok' );
		$this->check_row( $kept_page, 'desktop', 'same' );
		$_GET['tab'] = 'results';
		$html        = $this->html();
		unset( $_GET['tab'] );
		$sentence = 'This page was edited after the Before was taken, so some changes are expected.';
		$this->assertSame( 1, substr_count( $html, $sentence ) );
		$this->assertLessThan( strpos( $html, $sentence ), strpos( $html, '/edited/' ) );
		$this->assertGreaterThan( strpos( $html, $sentence ), strpos( $html, '/kept/' ) );
	}

	/**
	 * Point the watched page at a post (the page list is an option; see Pages::add()).
	 *
	 * @param int $id   The page.
	 * @param int $post The post.
	 */
	private function set_page_post( int $id, int $post ): void {
		$data = get_option( 'perfvrt_pages' );
		foreach ( $data['pages'] as $i => $page ) {
			if ( (int) $page['id'] === $id ) {
				$data['pages'][ $i ]['post_id'] = $post;
			}
		}
		update_option( 'perfvrt_pages', $data );
	}

	// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact fixtures.
	private function view( string $view ): string {
		$_GET['view'] = $view;
		$html         = $this->html();
		unset( $_GET['view'] );
		return $html;
	}

	private function capture(): string {
		return (string) wp_json_encode( array( 'docW' => 100, 'docH' => 200, 'truncated' => false, 'els' => array( array( 'k' => 'a', 'x' => 0, 'y' => 0, 'w' => 5, 'h' => 5 ) ) ) );
	}

	public function test_view_of_a_changed_result(): void {
		Lifecycle::ensure_site();
		$diff = array();
		for ( $i = 1; $i <= 200; $i++ ) {
			$diff[] = array( 'kind' => 'text', 'name' => "p{$i}" );
		}
		$this->row( 1, 'desktop', 'ok', array( 'data' => $this->capture() ) );
		$this->check_row( 1, 'desktop', 'changed' );
		global $wpdb;
		$wpdb->update( Lifecycle::table(), array( 'diff' => wp_json_encode( $diff ), 'diff_count' => 250, 'data' => $this->capture() ), array( 'kind' => 'check' ) ); // phpcs:ignore WordPress.DB
		$html = $this->view( '1-desktop' );
		$this->assertStringContainsString( 'Review the differences.', $html );
		$this->assertSame( 200, substr_count( $html, '<li>' ) );
		$this->assertStringContainsString( 'and 50 more', $html );
		$this->assertStringNotContainsString( 'Only the first 1,500 parts', $html );
		$this->assertStringNotContainsString( 'Nothing was captured.', $html );
		$this->assertSame( 2, substr_count( $html, '<canvas' ) );
		$this->assertStringContainsString( 'Back to results', $html );
	}

	public function test_view_truncated_note(): void {
		Lifecycle::ensure_site();
		$this->check_row( 1, 'desktop', 'changed' );
		global $wpdb;
		$wpdb->update( Lifecycle::table(), array( 'data' => str_replace( '"truncated":false', '"truncated":true', $this->capture() ) ), array( 'kind' => 'check' ) ); // phpcs:ignore WordPress.DB
		$this->assertStringContainsString( 'Only the first 1,500 parts of this page are compared.', $this->view( '1-desktop' ) );
	}

	public function test_view_missing_captures(): void {
		Lifecycle::ensure_site();
		$this->check_row( 1, 'desktop', 'http_error' );
		$html = $this->view( '1-desktop' );
		$this->assertSame( 2, substr_count( $html, 'Nothing was captured.' ) );
		$this->assertStringNotContainsString( '<ol', $html );
		$this->row( 1, 'phone', 'ok', array( 'data' => $this->capture() ) );
		$this->check_row( 1, 'phone', 'no_before' );
		global $wpdb;
		$wpdb->update( Lifecycle::table(), array( 'data' => $this->capture() ), array( 'kind' => 'check', 'width' => 'phone' ) ); // phpcs:ignore WordPress.DB
		$wpdb->delete( Lifecycle::table(), array( 'kind' => 'before' ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( 1, substr_count( $this->view( '1-phone' ), 'Nothing was captured.' ) );
	}

	public function test_view_unknown_result(): void {
		Lifecycle::ensure_site();
		foreach ( array( '99-desktop', '1-tablet', 'x' ) as $view ) {
			$this->assertStringContainsString( 'That result does not exist.', $this->view( $view ) );
		}
	}
	// phpcs:enable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

	public function test_status_header_shows_on_both_tabs(): void {
		Lifecycle::ensure_site();
		// The header sits outside the tab switch, so the same line must print on Pages and on Results. Match the
		// header's own markup: ResultsTab prints the same sentence in its empty state, which would hide a missing header.
		foreach ( array( 'pages', 'results' ) as $tab ) {
			$_GET['tab'] = $tab;
			$this->assertStringContainsString( 'data-perfvrt-status="grey">No Before yet. Take one while the site looks right, then check after your next update.</p>', $this->html(), "tab={$tab}" );
		}
		unset( $_GET['tab'] );
	}

	public function test_foot_on_both_tabs_with_the_three_labels(): void {
		foreach ( array( '', 'results' ) as $tab ) {
			$_GET['tab'] = $tab;
			$html        = $this->html();
			$this->assertStringContainsString( 'Desktop, 1280 pixels', $html );
			$this->assertStringContainsString( 'Phone, 390 pixels', $html );
			$this->assertStringContainsString( 'Keep data when the plugin is deleted', $html );
			$this->assertStringNotContainsString( 'disabled', $this->foot( $html ) );
		}
		unset( $_GET['tab'] );
	}

	public function test_foot_has_three_boxes_with_tablet_off_by_default(): void {
		foreach ( array( null, array( 'widths' => array( 'desktop', 'phone' ) ) ) as $option ) {
			delete_option( 'perfvrt_settings' );
			if ( $option ) {
				update_option( 'perfvrt_settings', $option, false );
			}
			$html = $this->html();
			$this->assertMatchesRegularExpression( '/data-perfvrt-width="desktop".*data-perfvrt-width="tablet".*data-perfvrt-width="phone"/s', $html );
			$this->assertStringContainsString( 'Tablet, 768 pixels', $html );
			$this->assertDoesNotMatchRegularExpression( '/data-perfvrt-width="tablet" checked/', $html );
		}
	}

	public function test_only_tablet_ticked_is_disabled_with_the_reason(): void {
		update_option( 'perfvrt_settings', array( 'widths' => array( 'tablet' ) ), false );
		$html = $this->html();
		$this->assertMatchesRegularExpression( '/data-perfvrt-width="tablet" checked=\'checked\' disabled/', $html );
		$this->assertStringContainsString( 'At least one width stays on.', $html );
	}

	public function test_tablet_bad_state_shows_its_label(): void {
		update_option( 'perfvrt_settings', array( 'widths' => array( 'desktop', 'tablet' ) ), false );
		Lifecycle::ensure_site();
		Pages::ensure_home();
		$this->row( 1, 'desktop', 'ok' );
		$this->row( 1, 'tablet', 'timeout' );
		$this->assertStringContainsString( 'Tablet: Too slow', $this->html() );
	}

	public function test_one_width_ticked_is_disabled_with_the_reason(): void {
		update_option( 'perfvrt_settings', array( 'widths' => array( 'phone' ) ), false );
		$html = $this->html();
		$this->assertMatchesRegularExpression( '/data-perfvrt-width="phone" checked=\'checked\' disabled aria-describedby="perfvrt-width-reason"/', $html );
		$this->assertStringContainsString( 'At least one width stays on.', $html );
	}

	public function test_the_screens_inputs_are_the_five(): void {
		// Fillable inputs only: the diagnostics textarea is readonly with no name, and its button is not an input (SPEC §12 P2).
		Pages::add( home_url( '/about/' ) );
		// Each row also holds F9's three boxes, shown only after "Change".
		$extra = 3 * count( Pages::all() );
		$this->assertSame( 5 + $extra, preg_match_all( '/<input /', $this->html() ) );
		$this->assertSame( 1, preg_match_all( '/type="url"/', $this->html() ) );
		$this->assertSame( 4 + $extra, preg_match_all( '/type="checkbox"/', $this->html() ) );
	}

	public function test_both_tabs_print_the_diagnostics_block(): void {
		foreach ( array( 'pages', 'results' ) as $tab ) {
			$_GET['tab'] = $tab;
			$html        = $this->html();
			$this->assertStringContainsString( '<summary>Diagnostics for support</summary>', $html );
			$this->assertStringContainsString( 'readonly>' . esc_textarea( Status::diagnostics_text() ) . '</textarea>', $html );
			$this->assertMatchesRegularExpression( '/<button type="button" class="button" hidden data-perfvrt-copy[^>]*>Copy diagnostics<\/button>/', $html );
			$this->assertStringContainsString( 'aria-live="polite"', $html );
		}
		unset( $_GET['tab'] );
	}

	private function foot( string $html ): string {
		$at = strpos( $html, 'perfvrt-foot' );
		return false === $at ? '' : substr( $html, $at );
	}
}
