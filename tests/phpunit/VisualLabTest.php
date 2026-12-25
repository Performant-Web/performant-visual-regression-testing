<?php
/**
 * The visual lab (tests/fixtures/visual-lab, SPEC §12): its pages, headers and break switch.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/visual-lab/visual-lab.php';

/**
 * Covers perfvrt_lab_route().
 */
class VisualLabTest extends WP_UnitTestCase {

	/**
	 * Requests the lab made through the HTTP API (there must be none).
	 *
	 * @var int
	 */
	private int $http_calls = 0;

	public function set_up(): void {
		parent::set_up();
		add_filter(
			'pre_http_request',
			function ( $pre ) {
				++$this->http_calls;
				return $pre;
			}
		);
		add_action(
			'wp_head',
			static function () {
				echo '<meta name="head-ran">';
			}
		);
	}

	public function tear_down(): void {
		delete_option( 'vrtlab_break' );
		delete_option( 'vrtlab_gone' );
		parent::tear_down();
	}

	private function page( string $path ): array {
		$response = perfvrt_lab_route( $path );
		$this->assertNotNull( $response, $path );
		return array(
			'status'  => $response[0],
			'headers' => $response[1],
			'body'    => $response[2],
		);
	}

	private function broken( string $value ): string {
		update_option( 'vrtlab_break', $value );
		return $this->page( '/lab-break/' )['body'];
	}

	public function test_tablet_page_has_nav_and_menu_button(): void {
		$page = $this->page( '/lab-tablet/' );
		$this->assertSame( 200, $page['status'] );
		$this->assertStringContainsString( '<nav class="bar"', $page['body'] );
		$this->assertStringContainsString( 'class="menu-toggle"', $page['body'] );
	}

	public function test_statuses_and_headers(): void {
		$this->assertSame( 500, $this->page( '/lab-500/' )['status'] );
		$this->assertSame( 'DENY', $this->page( '/lab-deny/' )['headers']['X-Frame-Options'] );
		$away = $this->page( '/lab-away/' );
		$this->assertSame( 302, $away['status'] );
		$this->assertSame( 'https://elsewhere.invalid/', $away['headers']['Location'] );
		$moved = $this->page( '/lab-moved/' );
		$this->assertSame( 301, $moved['status'] );
		$this->assertStringEndsWith( '/lab-stable/', $moved['headers']['Location'] );
	}

	public function test_gone_page_answers_404_once_the_option_is_set(): void {
		$this->assertSame( 200, $this->page( '/lab-gone/' )['status'] );
		$this->assertSame( $this->page( '/lab-stable/' )['body'], $this->page( '/lab-gone/' )['body'] );
		update_option( 'vrtlab_gone', 1 );
		$this->assertSame( 404, $this->page( '/lab-gone/' )['status'] );
	}

	public function test_tologin_redirects_to_the_login_screen(): void {
		$page = $this->page( '/lab-tologin/' );
		$this->assertSame( 302, $page['status'] );
		$this->assertSame( wp_login_url(), $page['headers']['Location'] );
	}

	public function test_same_page_is_stable_with_sameorigin(): void {
		$page = $this->page( '/lab-same/' );
		$this->assertSame( 200, $page['status'] );
		$this->assertSame( 'SAMEORIGIN', $page['headers']['X-Frame-Options'] );
		$this->assertSame( $this->page( '/lab-stable/' )['body'], $page['body'] );
	}

	public function test_slow_page_waits_five_seconds(): void {
		$this->assertSame( 5, perfvrt_lab_route( '/lab-slow/' )[3] );
	}

	public function test_break_switch_changes_the_page(): void {
		$none = $this->broken( 'none' );
		$this->assertStringContainsString( 'class="cta"', $none );
		$this->assertStringNotContainsString( 'notice-bar', $none );

		$this->assertStringNotContainsString( 'class="cta"', $this->broken( 'gone' ) );
		$this->assertStringContainsString( '<body><div class="notice-bar">', $this->broken( 'shift' ) );
		$this->assertStringContainsString( 'lab-assets/missing.css', $this->broken( 'css' ) );
		$this->assertStringContainsString( 'lab boom', $this->broken( 'error' ) );
		$this->assertStringContainsString( 'lab-assets/missing.png" width="64" height="64"', $this->broken( 'image' ) );
		$this->assertStringContainsString( 'Different words here', $this->broken( 'text' ) );
		$this->assertStringContainsString( 'left:2px', $this->broken( 'nudge' ) );
		$this->assertStringContainsString( 'left:3px', $this->broken( 'nudge3' ) );

		update_option( 'vrtlab_break', '500' );
		$this->assertSame( 500, $this->page( '/lab-break/' )['status'] );
	}

	public function test_cached_page_has_no_head_output(): void {
		$this->assertStringContainsString( 'head-ran', $this->page( '/lab-stable/' )['body'] );
		$this->assertStringNotContainsString( 'head-ran', $this->page( '/lab-cached/' )['body'] );
	}

	public function test_private_page(): void {
		wp_set_current_user( 0 );
		$out = $this->page( '/lab-private/' )['body'];
		$this->assertStringContainsString( 'Please log in', $out );
		$this->assertStringNotContainsString( 'admin-only', $out );

		$admin = self::factory()->user->create(
			array(
				'role'         => 'administrator',
				'display_name' => 'Ada Lab',
			)
		);
		wp_set_current_user( $admin );
		$out = $this->page( '/lab-private/' )['body'];
		$this->assertStringContainsString( 'Ada Lab', $out );
		$this->assertStringContainsString( 'admin-only', $out );
		$this->assertStringNotContainsString( 'Please log in', $out );
	}

	public function test_big_page_has_3000_elements(): void {
		$this->assertGreaterThanOrEqual( 3000, substr_count( $this->page( '/lab-big/' )['body'], '<div' ) );
	}

	public function test_shaky_page_has_clock_and_promo(): void {
		$body = $this->page( '/lab-shaky/' )['body'];
		$this->assertStringContainsString( 'id="clock"', $body );
		$this->assertStringContainsString( 'class="promo"', $body );
	}

	public function test_non_lab_path_is_left_to_wordpress(): void {
		$this->assertNull( perfvrt_lab_route( '/about/' ) );
		$this->assertNull( perfvrt_lab_route( '/' ) );
	}

	public function test_lab_makes_no_http_request(): void {
		foreach ( array( 'stable', 'shaky', 'break', 'private', '500', 'deny', 'cached', 'buster', 'big', 'lazy', 'slow', 'away', 'moved', 'reveal', 'host' ) as $name ) {
			$this->assertNotNull( perfvrt_lab_route( "/lab-{$name}/" ) );
		}
		$this->assertSame( 0, $this->http_calls );
	}

	public function test_content_set_is_idempotent_and_removable(): void {
		perfvrt_lab_content_add();
		perfvrt_lab_content_add();
		$status = array(
			'Lab Menu Page' => 'publish',
			'Lab Page'      => 'publish',
			'Lab Draft'     => 'draft',
			'Lab Secret'    => 'publish',
			'Lab Private'   => 'private',
			'Lab Post'      => 'publish',
		);
		foreach ( $status as $title => $expected ) {
			$found = get_posts(
				array(
					'post_type'   => 'any',
					'post_status' => 'any',
					'numberposts' => -1,
					'title'       => $title,
				)
			);
			$this->assertCount( 1, $found, $title );
			$this->assertSame( $expected, $found[0]->post_status, $title );
		}
		$secret = get_posts(
			array(
				'post_type'   => 'page',
				'numberposts' => 1,
				'title'       => 'Lab Secret',
			)
		);
		$this->assertSame( 'x', $secret[0]->post_password );

		$menus = wp_get_nav_menus( array( 'name' => 'Lab menu' ) );
		$this->assertCount( 1, $menus );
		$items = wp_get_nav_menu_items( $menus[0]->term_id );
		$this->assertCount( 1, $items );
		$this->assertSame( 'Lab Menu Page', get_the_title( (int) $items[0]->object_id ) );

		perfvrt_lab_content_remove();
		$left = get_posts(
			array(
				'post_type'   => 'any',
				'post_status' => 'any',
				'numberposts' => -1,
				's'           => 'Lab ',
			)
		);
		$this->assertSame( array(), wp_list_pluck( $left, 'post_title' ) );
		$this->assertFalse( wp_get_nav_menu_object( 'Lab menu' ) );
	}
}
