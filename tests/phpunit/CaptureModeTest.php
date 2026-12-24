<?php
/**
 * Check mode (F2).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\CaptureMode;
use WP_UnitTestCase;

/**
 * Covers SPEC §8 F2 and open question 5.
 */
class CaptureModeTest extends WP_UnitTestCase {

	/**
	 * The administrator.
	 *
	 * @var int
	 */
	private $admin;

	public function set_up() {
		parent::set_up();
		delete_option( 'perfvrt_run' );
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
	}

	public function tear_down() {
		unset( $_GET['perfvrt_capture'] );
		CaptureMode::reset();
		delete_option( 'perfvrt_run' );
		parent::tear_down();
	}

	private function run_id( int $age = 0 ): string {
		$id = bin2hex( random_bytes( 16 ) );
		update_option(
			'perfvrt_run',
			array(
				'id'   => $id,
				'last' => time() - $age,
			)
		);
		return $id;
	}

	private function head(): string {
		ob_start();
		do_action( 'wp_head' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a core hook.
		return (string) ob_get_clean();
	}

	private function request( string $value ): void {
		$admin = $this->admin;
		add_filter(
			'determine_current_user',
			static function () use ( $admin ) {
				return $admin;
			}
		);
		$_GET['perfvrt_capture'] = $value;
		CaptureMode::register();
		unset( $GLOBALS['current_user'] );
	}

	private function ours( string $head ): bool {
		return false !== strpos( $head, 'perfvrtCapture' ) || false !== strpos( $head, 'perfvrt-capture' );
	}

	public function test_capture_request_is_logged_out_marked_and_small() {
		$id = $this->run_id();
		remove_all_actions( 'wp_head' );
		$this->request( $id );
		$this->assertSame( 0, get_current_user_id() );
		$this->assertFalse( is_admin_bar_showing() );
		$head = $this->head();
		$this->assertStringContainsString( 'window.perfvrtCapture="' . $id . '"', $head );
		$this->assertStringContainsString( 'animation:none', $head );
		$this->assertLessThanOrEqual( 2048, strlen( $head ) );
	}

	/**
	 * PHPUnit has already written output, so nocache_headers() returns at headers_sent() and cannot be observed
	 * through its filter here: the test asserts what it would send, and that `send_headers` runs it (an
	 * administrator's request is logged in, so without ours WordPress would send those headers anyway).
	 */
	public function test_nocache_headers_are_sent() {
		remove_all_actions( 'send_headers' );
		$this->assertFalse( has_action( 'send_headers', 'nocache_headers' ) );
		$this->request( $this->run_id() );
		$this->assertSame( 10, has_action( 'send_headers', 'nocache_headers' ) );
		$headers = wp_get_nocache_headers();
		$this->assertArrayHasKey( 'Cache-Control', $headers );
		$this->assertStringContainsString( 'no-cache', $headers['Cache-Control'] );
	}

	public function test_nocache_headers_are_not_requested_without_a_matching_run() {
		remove_all_actions( 'send_headers' );
		$this->run_id();
		$this->request( 'wrong' );
		$this->assertFalse( has_action( 'send_headers', 'nocache_headers' ) );
	}

	/**
	 * Other requests are untouched.
	 *
	 * @dataProvider untouched
	 * @param string $kind Which case.
	 */
	public function test_other_requests_are_untouched( string $kind ) {
		$value = 'abc';
		if ( 'expired' === $kind ) {
			$value = $this->run_id( 11 * 60 );
		} elseif ( 'wrong' === $kind ) {
			$this->run_id();
		}
		$this->request( $value );
		$this->assertSame( $this->admin, get_current_user_id() );
		$this->assertFalse( $this->ours( $this->head() ) );
	}

	public function untouched(): array {
		return array(
			'no run'  => array( 'none' ),
			'wrong'   => array( 'wrong' ),
			'expired' => array( 'expired' ),
		);
	}

	public function test_no_parameter_costs_nothing() {
		$this->run_id();
		global $wpdb;
		$before = $wpdb->num_queries;
		CaptureMode::register();
		$this->assertSame( $before, $wpdb->num_queries );
		$this->assertFalse( $this->ours( $this->head() ) );
	}

	/**
	 * Open question 5: the parameter alone never causes a redirect.
	 */
	public function test_parameter_does_not_cause_a_redirect() {
		$this->set_permalink_structure( '/%postname%/' );
		flush_rewrite_rules();
		$cat  = self::factory()->category->create( array( 'slug' => 'news' ) );
		$post = self::factory()->post->create( array( 'post_category' => array( $cat ) ) );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		self::factory()->post->create_many( 12, array( 'post_category' => array( $cat ) ) );
		$id   = $this->run_id();
		$urls = array(
			home_url( '/' ),
			get_permalink( $post ),
			get_permalink( $page ),
			home_url( '/category/news/' ),
			home_url( '/category/news/page/2/' ),
		);
		foreach ( $urls as $url ) {
			$with = add_query_arg( 'perfvrt_capture', $id, $url );
			$this->go_to( $with );
			$this->assertEmpty( redirect_canonical( $with, false ), $url );
		}
	}
}
