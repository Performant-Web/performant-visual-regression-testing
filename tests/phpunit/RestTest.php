<?php
/**
 * Rest: the milestone 1 routes, permissions and the busy rule.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Lifecycle;
use Performant\VisualRegression\Pages;
use Performant\VisualRegression\Runs;
use Performant\VisualRegression\Widths;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;

/**
 * Covers SPEC §9 REST and F1, F3, F4 through the routes.
 */
class RestTest extends WP_UnitTestCase {

	private const NS = '/performant-vrt/v1';

	/**
	 * Administrator id.
	 *
	 * @var int
	 */
	private $admin;

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop_table();
		foreach ( array( 'perfvrt_pages', 'perfvrt_run', 'perfvrt_snapshots', 'perfvrt_settings', 'perfvrt_keep_data' ) as $option ) {
			delete_option( $option );
		}
		Lifecycle::install_site();
		Pages::add( home_url( '/about/' ) );
		$this->admin = self::factory()->user->create(
			array(
				'role'         => 'administrator',
				'display_name' => 'Ada',
			)
		);
		wp_set_current_user( $this->admin );
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
	}

	public function tear_down() {
		unset( $GLOBALS['wp_rest_auth_cookie'], $_SERVER['HTTP_X_WP_NONCE'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$this->drop_table();
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		parent::tear_down();
	}

	private function drop_table(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
	}

	private function call( string $method, string $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, self::NS . $route );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $params ) );
		$response = rest_do_request( $request );
		return $response;
	}

	private function json( array $over = array() ): string {
		return (string) wp_json_encode(
			array_merge(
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
				),
				$over
			)
		);
	}

	private function save( string $run, array $item, string $capture, int $pass = 1 ) {
		return $this->call(
			'POST',
			"/runs/{$run}/captures",
			array(
				'page'    => $item['page'],
				'width'   => $item['width'],
				'pass'    => $pass,
				'state'   => 'ok',
				'capture' => $capture,
			)
		);
	}

	private function routes(): array {
		$run = str_repeat( 'a', 32 );
		return array(
			array( 'GET', '/pages', array() ),
			array( 'GET', '/results', array() ),
			array( 'GET', '/suggestions', array() ),
			array( 'GET', '/results/1/desktop', array() ),
			array( 'POST', '/pages', array( 'url' => '/x/' ) ),
			array( 'DELETE', '/pages/1', array() ),
			array( 'POST', '/runs', array( 'type' => 'before' ) ),
			array(
				'POST',
				"/runs/{$run}/captures",
				array(
					'page'  => 1,
					'width' => 'desktop',
					'pass'  => 1,
					'state' => 'timeout',
				),
			),
			array( 'POST', "/runs/{$run}/finish", array() ),
			array( 'POST', '/runs/cancel', array() ),
			array( 'POST', '/results/accept', array( 'pages' => 'all' ) ),
			array( 'POST', '/pages/1/widths', array( 'widths' => null ) ),
			array( 'POST', '/pages/1/ignores', array( 'key' => 'k' ) ),
			array( 'DELETE', '/pages/1/ignores', array( 'key' => 'k' ) ),
			array( 'POST', '/settings', array( 'keep_data' => true ) ),
		);
	}

	public function test_logged_out_and_subscriber_are_refused(): void {
		foreach ( $this->routes() as $route ) {
			$before = array( get_option( 'perfvrt_pages' ), get_option( 'perfvrt_settings' ) );
			wp_set_current_user( 0 );
			$this->assertSame( 401, $this->call( ...$route )->get_status(), $route[1] );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			$this->assertSame( 403, $this->call( ...$route )->get_status(), $route[1] );
			$this->assertSame( $before, array( get_option( 'perfvrt_pages' ), get_option( 'perfvrt_settings' ) ), $route[1] );
		}
	}

	/**
	 * Cookie authentication (the REST nonce) guards every route: core's rest_cookie_check_errors()
	 * is what checks X-WP-Nonce, so these run it directly, as WP_REST_Server does on a real request.
	 */
	public function test_cookie_auth_needs_a_valid_nonce(): void {
		$GLOBALS['wp_rest_auth_cookie'] = true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- core global that core checks.
		foreach ( $this->routes() as $route ) {
			wp_set_current_user( $this->admin );
			rest_cookie_check_errors( null ); // No nonce: core treats the request as anonymous.
			$this->assertSame( 0, get_current_user_id(), $route[1] );
			$this->assertSame( 401, $this->call( ...$route )->get_status(), $route[1] );
		}

		wp_set_current_user( $this->admin );
		$_SERVER['HTTP_X_WP_NONCE'] = 'not-a-nonce'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$error                      = rest_cookie_check_errors( null );
		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'rest_cookie_invalid_nonce', $error->get_error_code() );
		$this->assertSame( 403, $error->get_error_data()['status'] );

		wp_set_current_user( $this->admin );
		$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		rest_cookie_check_errors( null );
		$this->assertSame( $this->admin, get_current_user_id() );
		$this->assertSame( 200, $this->call( 'GET', '/pages' )->get_status() );
		$this->assertSame( 200, $this->call( 'GET', '/results' )->get_status() );
		$this->assertSame( 200, $this->call( 'GET', '/suggestions' )->get_status() );
		// No result exists yet: 404 means the permission passed and the handler said so.
		$this->assertSame( 404, $this->call( 'GET', '/results/1/desktop' )->get_status() );
	}

	public function test_capability_filter(): void {
		add_filter(
			'perfvrt_capability',
			static function () {
				return 'read';
			}
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 200, $this->call( 'GET', '/pages' )->get_status() );
	}

	public function test_pages(): void {
		$res = $this->call( 'POST', '/pages', array( 'url' => '/team/' ) );
		$this->assertSame( 201, $res->get_status() );
		$this->assertSame( home_url( '/team/' ), $res->get_data()['url'] );
		$res = $this->call( 'POST', '/pages', array( 'url' => 'https://other.test/' ) );
		$this->assertSame( 400, $res->get_status() );
		$this->assertSame( 'perfvrt_off_site', $res->get_data()['code'] );
		$this->assertSame( 'That address is not on this site.', $res->get_data()['message'] );
		$this->assertSame( 404, $this->call( 'DELETE', '/pages/99' )->get_status() );
		$this->assertSame( 'perfvrt_no_page', $this->call( 'DELETE', '/pages/99' )->get_data()['code'] );
		$res = $this->call( 'DELETE', '/pages/2' );
		$this->assertSame(
			array(
				'deleted' => true,
				'id'      => 2,
			),
			$res->get_data()
		);
		$this->assertCount( 2, $this->call( 'GET', '/pages' )->get_data() );
	}

	public function test_page_cap(): void {
		for ( $i = 0; $i < 8; $i++ ) {
			$this->assertSame( 201, $this->call( 'POST', '/pages', array( 'url' => "/p{$i}/" ) )->get_status() );
		}
		$res = $this->call( 'POST', '/pages', array( 'url' => '/last/' ) );
		$this->assertSame( 409, $res->get_status() );
		$this->assertSame( 'perfvrt_cap', $res->get_data()['code'] );
	}

	public function test_full_before_run_and_busy_rule(): void {
		$res = $this->call( 'POST', '/runs', array( 'type' => 'bogus' ) );
		$this->assertSame( 400, $res->get_status() );
		$this->assertSame( 'rest_invalid_param', $res->get_data()['code'] );

		$res = $this->call( 'POST', '/runs', array( 'type' => 'before' ) );
		$this->assertSame( 201, $res->get_status() );
		$run   = $res->get_data()['run']['id'];
		$items = $res->get_data()['items'];

		$busy = $this->call( 'POST', '/runs', array( 'type' => 'before' ) );
		$this->assertSame( 409, $busy->get_status() );
		$this->assertSame( 'perfvrt_busy', $busy->get_data()['code'] );
		$this->assertStringContainsString( 'A run started by Ada at ', $busy->get_data()['message'] );
		$this->assertSame( 'Ada', $busy->get_data()['data']['user'] );
		$this->assertSame( 'perfvrt_busy', $this->call( 'POST', '/pages', array( 'url' => '/z/' ) )->get_data()['code'] );
		$this->assertSame( 409, $this->call( 'DELETE', '/pages/1' )->get_status() );

		$this->assertSame( 409, $this->call( 'POST', "/runs/{$run}/finish" )->get_status() );
		$this->assertSame( 'perfvrt_incomplete', $this->call( 'POST', "/runs/{$run}/finish" )->get_data()['code'] );

		$big = $this->save( $run, $items[0], $this->json( array( 'title' => str_repeat( 'x', 600000 ) ) ) );
		$this->assertSame( 413, $big->get_status() );
		$this->assertSame( 'perfvrt_too_large', $big->get_data()['code'] );
		$bad = $this->save( $run, $items[0], str_replace( '"els":[]', '"els":{"a":1}', $this->json() ) );
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'perfvrt_bad_capture', $bad->get_data()['code'] );

		foreach ( $items as $item ) {
			$ok = $this->save( $run, $item, $this->json() );
			$this->assertSame( 200, $ok->get_status() );
			$this->assertSame( array( 'saved' => true ), $ok->get_data() );
			$this->assertSame( 200, $this->save( $run, $item, $this->json(), 2 )->get_status() );
		}
		$done = $this->call( 'POST', "/runs/{$run}/finish" );
		$this->assertSame( 200, $done->get_status() );
		$this->assertSame( 2, $done->get_data()['pages'] );

		global $wpdb;
		$table = Lifecycle::table();
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE kind = 'before_new'" ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( count( $items ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE kind = 'before'" ) ); // phpcs:ignore WordPress.DB
	}

	public function test_cancel(): void {
		$this->assertSame( array( 'cancelled' => false ), $this->call( 'POST', '/runs/cancel' )->get_data() );
		$res   = $this->call( 'POST', '/runs', array( 'type' => 'before' ) );
		$run   = $res->get_data()['run']['id'];
		$items = $res->get_data()['items'];
		$this->assertSame( array( 'cancelled' => true ), $this->call( 'POST', '/runs/cancel' )->get_data() );
		$after = $this->save( $run, $items[0], $this->json() );
		$this->assertSame( 404, $after->get_status() );
		$this->assertSame( 'perfvrt_no_run', $after->get_data()['code'] );
	}

	public function test_save_query_budget(): void {
		global $wpdb;
		$res   = $this->call( 'POST', '/runs', array( 'type' => 'before' ) );
		$run   = $res->get_data()['run']['id'];
		$items = $res->get_data()['items'];
		$json  = $this->json();
		$this->save( $run, $items[0], $json );
		$before = $wpdb->num_queries;
		$this->save( $run, $items[1], $json );
		$this->assertLessThanOrEqual( 8, $wpdb->num_queries - $before );
	}

	public function test_check_run_needs_a_before(): void {
		$res = $this->call( 'POST', '/runs', array( 'type' => 'check' ) );
		$this->assertSame( 409, $res->get_status() );
		$this->assertSame( 'perfvrt_no_before', $res->get_data()['code'] );
		$res = $this->call( 'POST', '/runs', array( 'type' => 'before' ) );
		$run = $res->get_data()['run']['id'];
		foreach ( $res->get_data()['items'] as $item ) {
			$this->save( $run, $item, $this->json() );
			$this->save( $run, $item, $this->json(), 2 );
		}
		$this->assertSame( 200, $this->call( 'POST', "/runs/{$run}/finish" )->get_status() );
		$res = $this->call( 'POST', '/runs', array( 'type' => 'check' ) );
		$this->assertSame( 201, $res->get_status() );
		$this->assertArrayHasKey( 'items', $res->get_data() );
		$this->assertSame( 1, $res->get_data()['items'][0]['passes'] );
	}

	public function test_results_with_no_check_is_200(): void {
		$res = $this->call( 'GET', '/results' );
		$this->assertSame( 200, $res->get_status() );
		$this->assertSame( array( 'rows', 'counts', 'updates' ), array_keys( $res->get_data() ) );
	}

	// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact fixtures.
	public function test_result_route(): void {
		global $wpdb;
		$capture = $this->json( array( 'els' => array( array( 'k' => 'a', 'x' => 1, 'y' => 2, 'w' => 3, 'h' => 4, 'tx' => 'secret' ) ) ) );
		$base    = array( 'page_id' => 1, 'width' => 'desktop', 'run_id' => str_repeat( 'a', 32 ), 'taken' => '2026-03-06 10:00:00', 'state' => 'ok' );
		$this->assertSame( 404, $this->call( 'GET', '/results/1/desktop' )->get_status() );
		$wpdb->insert( Lifecycle::table(), array_merge( $base, array( 'kind' => 'check', 'result' => 'changed', 'data' => $capture, 'diff' => '[]' ) ) ); // phpcs:ignore WordPress.DB
		$response = $this->call( 'GET', '/results/1/desktop' );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertNull( $data['before'] );
		$this->assertSame( array( 'k' => 'a', 'x' => 1, 'y' => 2, 'w' => 3, 'h' => 4 ), $data['now']['els'][0] );
		$this->assertSame( 'perfvrt_no_result', $this->call( 'GET', '/results/1/tablet' )->get_data()['code'] );
		$this->assertSame( 404, $this->call( 'GET', '/results/1/phone' )->get_status() );
	}
	// phpcs:enable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

	public function test_ignore_routes(): void {
		$this->assertSame( 404, $this->call( 'POST', '/pages/99/ignores', array( 'key' => 'k' ) )->get_status() );
		$this->assertSame( 404, $this->call( 'DELETE', '/pages/99/ignores', array( 'key' => 'k' ) )->get_status() );
		$ok = $this->call( 'POST', '/pages/1/ignores', array( 'key' => 'main>a.cta[1]' ) );
		$this->assertSame( 200, $ok->get_status() );
		$this->assertSame( 'a.cta[1]', $ok->get_data()['ignores'][0]['name'] );
		$gone = $this->call( 'DELETE', '/pages/1/ignores', array( 'key' => 'main>a.cta[1]' ) );
		$this->assertSame( array(), $gone->get_data()['ignores'] );

		$this->call( 'POST', '/runs', array( 'type' => 'before' ) );
		foreach ( array( 'POST', 'DELETE' ) as $method ) {
			$busy = $this->call( $method, '/pages/1/ignores', array( 'key' => 'k' ) );
			$this->assertSame( 409, $busy->get_status() );
			$this->assertSame( 'perfvrt_busy', $busy->get_data()['code'] );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->call( 'POST', '/pages/1/ignores', array( 'key' => 'k' ) )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->call( 'DELETE', '/pages/1/ignores', array( 'key' => 'k' ) )->get_status() );
	}

	public function test_accept_route_busy_and_permissions(): void {
		$this->assertSame( 409, $this->call( 'POST', '/results/accept', array( 'pages' => 'all' ) )->get_status() );
		$this->call( 'POST', '/runs', array( 'type' => 'before' ) );
		$busy = $this->call( 'POST', '/results/accept', array( 'pages' => 'all' ) );
		$this->assertSame( 409, $busy->get_status() );
		$this->assertSame( 'perfvrt_busy', $busy->get_data()['code'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->call( 'POST', '/results/accept', array( 'pages' => 'all' ) )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->call( 'POST', '/results/accept', array( 'pages' => 'all' ) )->get_status() );
	}

	public function test_settings_widths_and_keep_data(): void {
		$res = $this->call( 'POST', '/settings', array( 'widths' => array( 'phone' ) ) );
		$this->assertSame( 200, $res->get_status() );
		$this->assertSame( array( 'phone' ), $res->get_data()['widths'] );
		$this->assertSame( array( 'widths' => array( 'phone' ) ), get_option( 'perfvrt_settings' ) );
		$this->assertCount( 2, Runs::start( 'before', null, $this->admin )['items'] );
		Runs::cancel();

		foreach ( array( array(), 'phone', array( array( 'phone' ) ), array( 1 ) ) as $bad ) {
			$res = $this->call( 'POST', '/settings', array( 'widths' => $bad ) );
			$this->assertSame( 400, $res->get_status() );
			$this->assertSame( 'perfvrt_bad_settings', $res->get_data()['code'] );
			$this->assertSame( 'widths', $res->get_data()['data']['field'] );
			$this->assertSame( 'Keep at least one width ticked.', $res->get_data()['message'] );
		}
		$this->assertSame( array( 'widths' => array( 'phone' ) ), get_option( 'perfvrt_settings' ) );

		$res = $this->call( 'POST', '/settings', array( 'keep_data' => 'yes' ) );
		$this->assertSame( 'keep_data', $res->get_data()['data']['field'] );
		$this->assertSame( 200, $this->call( 'POST', '/settings', array( 'keep_data' => true ) )->get_status() );
		$this->assertTrue( (bool) get_option( 'perfvrt_keep_data' ) );
		$this->assertArrayNotHasKey( 'perfvrt_keep_data', wp_load_alloptions( true ) );
		$this->assertArrayNotHasKey( 'perfvrt_settings', wp_load_alloptions( true ) );
	}

	public function test_settings_tablet_and_unknown_width(): void {
		$res = $this->call( 'POST', '/settings', array( 'widths' => array( 'desktop', 'tablet' ) ) );
		$this->assertSame( 200, $res->get_status() );
		$this->assertSame( array( 'desktop', 'tablet' ), $res->get_data()['widths'] );
		$this->assertSame( array( 'widths' => array( 'desktop', 'tablet' ) ), get_option( 'perfvrt_settings' ) );

		$res = $this->call( 'POST', '/settings', array( 'widths' => array( 'desktop', 'watch' ) ) );
		$this->assertSame( 400, $res->get_status() );
		$this->assertSame( 'perfvrt_bad_width', $res->get_data()['code'] );
		$this->assertSame( 'widths', $res->get_data()['data']['field'] );
		$this->assertSame( array( 'widths' => array( 'desktop', 'tablet' ) ), get_option( 'perfvrt_settings' ) );

		update_option( 'perfvrt_settings', array( 'widths' => array( 'desktop', 'phone' ) ), false );
		$this->assertSame( array( 'desktop', 'phone' ), Widths::site() );
	}

	public function test_settings_busy_and_permissions(): void {
		$this->call( 'POST', '/runs', array( 'type' => 'before' ) );
		$busy = $this->call( 'POST', '/settings', array( 'keep_data' => true ) );
		$this->assertSame( 409, $busy->get_status() );
		$this->assertSame( 'perfvrt_busy', $busy->get_data()['code'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->call( 'POST', '/settings', array( 'keep_data' => true ) )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->call( 'POST', '/settings', array( 'keep_data' => true ) )->get_status() );
	}

	public function test_page_widths_route(): void {
		$res = $this->call( 'POST', '/pages/1/widths', array( 'widths' => array( 'phone' ) ) );
		$this->assertSame( 200, $res->get_status() );
		$this->assertSame(
			array(
				'id'     => 1,
				'widths' => array( 'phone' ),
				'own'    => true,
			),
			$res->get_data()
		);
		$listed = $this->call( 'GET', '/pages' )->get_data()[0];
		$this->assertSame( array( 'phone' ), $listed['widths'] );
		$this->assertTrue( $listed['own'] );
		$off = $this->call( 'POST', '/pages/1/widths', array( 'widths' => null ) );
		$this->assertSame( array( 'desktop', 'phone' ), $off->get_data()['widths'] );
		$this->assertFalse( $off->get_data()['own'] );

		foreach ( array( array(), array( 'watch' ), 'phone', array( 1 ) ) as $bad ) {
			$res = $this->call( 'POST', '/pages/1/widths', array( 'widths' => $bad ) );
			$this->assertSame( 400, $res->get_status() );
			$this->assertSame( 'perfvrt_bad_width', $res->get_data()['code'] );
			$this->assertSame( 'widths', $res->get_data()['data']['field'] );
		}
		$this->assertSame( 'perfvrt_no_page', $this->call( 'POST', '/pages/999/widths', array( 'widths' => null ) )->get_data()['code'] );
		$this->call( 'POST', '/runs', array( 'type' => 'before' ) );
		$busy = $this->call( 'POST', '/pages/1/widths', array( 'widths' => array( 'phone' ) ) );
		$this->assertSame( 409, $busy->get_status() );
		$this->assertSame( 'perfvrt_busy', $busy->get_data()['code'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->call( 'POST', '/pages/1/widths', array( 'widths' => null ) )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->call( 'POST', '/pages/1/widths', array( 'widths' => null ) )->get_status() );
	}

	public function test_suggestions_route(): void {
		$res = $this->call( 'GET', '/suggestions' );
		$this->assertSame( 200, $res->get_status() );
		$this->assertSame( array( 'suggestions', 'at_cap' ), array_keys( $res->get_data() ) );
		$this->assertFalse( $res->get_data()['at_cap'] );
		for ( $i = 0; $i < 9; $i++ ) {
			Pages::add( home_url( "/cap$i/" ) );
		}
		$this->assertTrue( $this->call( 'GET', '/suggestions' )->get_data()['at_cap'] );
		Runs::start( 'before', null, $this->admin );
		$this->assertSame( 200, $this->call( 'GET', '/suggestions' )->get_status() );
		Runs::cancel();
	}
}
