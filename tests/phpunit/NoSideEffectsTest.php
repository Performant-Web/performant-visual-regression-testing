<?php
/**
 * NoSideEffects: the plugin never updates, rolls back or switches off anything (SPEC §6 Must never 4).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Lifecycle;
use Performant\VisualRegression\Pages;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers SPEC §6 Must never 4 and STANDARDS N9: no upgrader, activation or theme call in the plugin,
 * and plugin and theme state identical after a full run and its Accept.
 */
class NoSideEffectsTest extends WP_UnitTestCase {

	private const NS = '/performant-vrt/v1';

	/**
	 * Functions and classes that would update, roll back or switch off plugins, themes or core.
	 */
	private const FORBIDDEN = array(
		'Plugin_Upgrader',
		'Theme_Upgrader',
		'Core_Upgrader',
		'Language_Pack_Upgrader',
		'WP_Upgrader',
		'activate_plugin',
		'activate_plugins',
		'deactivate_plugins',
		'delete_plugins',
		'switch_theme',
		'delete_theme',
		'wp_update_plugins',
		'wp_update_themes',
		'wp_maybe_auto_update',
	);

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
		$this->drop_table();
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		parent::tear_down();
	}

	private function drop_table(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
	}

	public function test_source_never_calls_an_upgrader_or_activation_function(): void {
		$files = $this->source_files();
		$this->assertNotEmpty( $files, 'The scan found no source files, so it proves nothing.' );
		$pattern = '/\b(' . implode( '|', self::FORBIDDEN ) . ')\b/';
		$hits    = array();
		foreach ( $files as $file ) {
			foreach ( (array) file( $file, FILE_IGNORE_NEW_LINES ) as $number => $line ) {
				if ( preg_match( $pattern, $line, $match ) ) {
					$hits[] = str_replace( PERFVRT_DIR . '/', '', $file ) . ':' . ( $number + 1 ) . ' ' . $match[1];
				}
			}
		}
		$this->assertSame( array(), $hits, "Calls that change plugin, theme or core state:\n" . implode( "\n", $hits ) );
	}

	/**
	 * Every PHP file under src/ and every JavaScript file under assets/.
	 *
	 * @return string[] Absolute paths.
	 */
	private function source_files(): array {
		$files = array();
		$tree  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( PERFVRT_DIR . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $tree as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}
		return array_merge( $files, (array) glob( PERFVRT_DIR . '/assets/*.js' ) );
	}

	/**
	 * What WordPress would change if the plugin acted on it.
	 *
	 * @return array
	 */
	private function state(): array {
		return array(
			'active_plugins'          => get_option( 'active_plugins' ),
			'active_sitewide_plugins' => get_site_option( 'active_sitewide_plugins' ),
			'template'                => get_option( 'template' ),
			'stylesheet'              => get_option( 'stylesheet' ),
			'version'                 => get_bloginfo( 'version' ),
		);
	}

	/**
	 * Call a REST route as the current user.
	 *
	 * @param string $method Method.
	 * @param string $route  Route under the namespace.
	 * @param array  $params Body.
	 */
	private function rest( string $method, string $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, self::NS . $route );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $params ) );
		return rest_do_request( $request );
	}

	/**
	 * Start a run, save every item on each pass from one fixture, and finish it.
	 *
	 * @param string $type     before or check.
	 * @param array  $passes   Map of pass number to fixture name.
	 */
	private function run_through_rest( string $type, array $passes ): void {
		$start = $this->rest( 'POST', '/runs', array( 'type' => $type ) );
		$this->assertSame( 201, $start->get_status() );
		$run = $start->get_data()['run']['id'];
		foreach ( $start->get_data()['items'] as $item ) {
			foreach ( $passes as $pass => $fixture ) {
				$saved = $this->rest(
					'POST',
					"/runs/{$run}/captures",
					array(
						'page'    => $item['page'],
						'width'   => $item['width'],
						'pass'    => $pass,
						'state'   => 'ok',
						'capture' => (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/captures/' . $fixture . '.json' ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local fixture.
					)
				);
				$this->assertLessThan( 300, $saved->get_status() );
			}
		}
		$this->assertSame( 200, $this->rest( 'POST', "/runs/{$run}/finish" )->get_status() );
	}

	public function test_a_before_a_check_an_ignore_an_accept_and_a_setting_leave_plugin_and_theme_state_unchanged(): void {
		$before = $this->state();

		$this->run_through_rest(
			'before',
			array(
				1 => 'lab-stable',
				2 => 'lab-stable',
			)
		);
		$this->run_through_rest(
			'check',
			array(
				1 => 'lab-break-shift',
			)
		);
		$this->assertSame( 200, $this->rest( 'GET', '/results' )->get_status() );
		$this->assertSame( 200, $this->rest( 'POST', '/pages/1/ignores', array( 'key' => 'main>a.cta[1]' ) )->get_status() );
		$this->assertSame( 200, $this->rest( 'DELETE', '/pages/1/ignores', array( 'key' => 'main>a.cta[1]' ) )->get_status() );
		$this->assertSame( 200, $this->rest( 'POST', '/results/accept', array( 'pages' => 'all' ) )->get_status() );
		$this->assertSame( 200, $this->rest( 'POST', '/settings', array( 'widths' => array( 'phone' ) ) )->get_status() );

		$this->assertSame( $before, $this->state() );
	}
}
