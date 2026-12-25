<?php
/**
 * Lifecycle: the captures table, schema version, uninstall and multisite setup.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Lifecycle;
use Performant\VisualRegression\Pages;
use Performant\VisualRegression\Runs;
use WP_UnitTestCase;

/**
 * Covers SPEC §9 and §14.
 */
class LifecycleTest extends WP_UnitTestCase {

	/**
	 * Real tables, not the suite's temporary ones: SHOW TABLES and SHOW INDEX must see ours.
	 */
	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop_table();
		delete_option( 'perfvrt_db_version' );
		delete_option( 'perfvrt_state' );
	}

	public function tear_down() {
		$this->drop_table();
		foreach ( array_merge( Lifecycle::ALWAYS_REMOVED, Lifecycle::REMOVED_UNLESS_KEPT ) as $name ) {
			delete_option( $name );
		}
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		parent::tear_down();
	}

	private function drop_table(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
	}

	private function table_exists(): bool {
		global $wpdb;
		return Lifecycle::table() === $wpdb->get_var( "SHOW TABLES LIKE '" . Lifecycle::table() . "'" ); // phpcs:ignore WordPress.DB
	}

	public function test_activate_creates_table_keys_and_version() {
		global $wpdb;
		Lifecycle::activate( false );

		$this->assertTrue( $this->table_exists() );
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- SHOW INDEX's column names.
		$keys = array();
		foreach ( $wpdb->get_results( 'SHOW INDEX FROM `' . Lifecycle::table() . '`' ) as $row ) { // phpcs:ignore WordPress.DB
			$keys[ $row->Key_name ][] = $row->Column_name;
			if ( 'slot' === $row->Key_name ) {
				$this->assertSame( '0', (string) $row->Non_unique );
			}
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$this->assertSame( array( 'page_id', 'width', 'kind' ), $keys['slot'] );
		$this->assertSame( array( 'kind' ), $keys['kind'] );
		$this->assertSame( array( 'run_id' ), $keys['run'] );

		$this->assertSame( 1, (int) get_option( 'perfvrt_db_version' ) );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'perfvrt_db_version' ) ); // phpcs:ignore WordPress.DB
		$this->assertContains( $autoload, array( 'yes', 'on', 'auto', 'auto-on' ) );

		foreach ( array_keys( (array) _get_cron_array() ) as $time ) {
			foreach ( array_keys( _get_cron_array()[ $time ] ) as $hook ) {
				$this->assertStringStartsNotWith( 'perfvrt_', $hook );
			}
		}
	}

	public function test_activate_twice_changes_nothing() {
		Lifecycle::activate( false );
		$state = get_option( 'perfvrt_state' );
		Lifecycle::activate( false );
		$this->assertTrue( $this->table_exists() );
		$this->assertSame( $state, get_option( 'perfvrt_state' ) );
		$this->assertSame( 1, (int) get_option( 'perfvrt_db_version' ) );
	}

	public function test_failed_create_is_stored_and_cleared_by_a_later_success() {
		$reject = static function ( $query ) {
			return str_starts_with( ltrim( $query ), 'CREATE TABLE' ) ? '' : $query;
		};
		add_filter( 'query', $reject );
		Lifecycle::activate( false );
		remove_filter( 'query', $reject );

		$this->assertFalse( $this->table_exists() );
		$state = get_option( 'perfvrt_state' );
		$this->assertNotEmpty( $state['table_error'] );

		Lifecycle::install_site();
		$this->assertTrue( $this->table_exists() );
		$state = get_option( 'perfvrt_state' );
		$this->assertArrayNotHasKey( 'table_error', $state );
	}

	public function test_maybe_upgrade_from_zero_runs_step_one() {
		update_option( 'perfvrt_db_version', 0, true );
		Lifecycle::maybe_upgrade();
		$this->assertTrue( $this->table_exists() );
		$this->assertSame( 1, (int) get_option( 'perfvrt_db_version' ) );
	}

	public function test_uninstall_removes_everything_without_keep_data() {
		Lifecycle::activate( false );
		foreach ( array_merge( Lifecycle::ALWAYS_REMOVED, Lifecycle::REMOVED_UNLESS_KEPT ) as $name ) {
			update_option( $name, 'x', false );
		}
		update_option( 'perfvrt_keep_data', '', false );
		Lifecycle::uninstall();

		$this->assertFalse( $this->table_exists() );
		foreach ( array_merge( Lifecycle::ALWAYS_REMOVED, Lifecycle::REMOVED_UNLESS_KEPT ) as $name ) {
			$this->assertFalse( get_option( $name ), $name );
		}
	}

	public function test_uninstall_with_keep_data_keeps_the_data() {
		Lifecycle::activate( false );
		foreach ( array_merge( Lifecycle::ALWAYS_REMOVED, Lifecycle::REMOVED_UNLESS_KEPT ) as $name ) {
			update_option( $name, 'x', false );
		}
		update_option( 'perfvrt_keep_data', '1', false );
		Lifecycle::uninstall();

		$this->assertTrue( $this->table_exists() );
		foreach ( Lifecycle::REMOVED_UNLESS_KEPT as $name ) {
			$this->assertSame( 'x', get_option( $name ), $name );
		}
		foreach ( Lifecycle::ALWAYS_REMOVED as $name ) {
			$this->assertFalse( get_option( $name ), $name );
		}
	}

	public function test_ensure_site_installs_only_when_version_is_missing() {
		Lifecycle::ensure_site();
		$this->assertTrue( $this->table_exists() );
		$this->assertSame( 1, (int) get_option( 'perfvrt_db_version' ) );
	}

	/**
	 * Needs a multisite install.
	 *
	 * @group ms-required
	 */
	public function test_new_site_gets_its_own_table_and_deletion_removes_it() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		global $wpdb;
		update_site_option( 'active_sitewide_plugins', array( plugin_basename( PERFVRT_FILE ) => time() ) );

		$id = wp_insert_site(
			array(
				'domain' => 'lifecycle.example.org',
				'path'   => '/',
			)
		);
		$this->assertIsInt( $id );
		switch_to_blog( $id );
		$table = Lifecycle::table();
		$this->assertSame( $table, $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( 1, (int) get_option( 'perfvrt_db_version' ) );
		restore_current_blog();

		wp_delete_site( $id );
		$this->assertNull( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) ); // phpcs:ignore WordPress.DB

		delete_site_option( 'active_sitewide_plugins' );
	}

	/**
	 * Needs a multisite install.
	 *
	 * @group ms-required
	 */
	public function test_ensure_site_creates_both_on_a_site_without_the_version() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$id = self::factory()->blog->create();
		switch_to_blog( $id );
		// The suite may already have the plugin network-active, which sets the new site up: undo that first.
		delete_option( 'perfvrt_db_version' );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		$this->assertFalse( get_option( 'perfvrt_db_version' ) );
		Lifecycle::ensure_site();
		$this->assertSame( 1, (int) get_option( 'perfvrt_db_version' ) );
		$this->assertSame( Lifecycle::table(), $GLOBALS['wpdb']->get_var( "SHOW TABLES LIKE '" . Lifecycle::table() . "'" ) ); // phpcs:ignore WordPress.DB
		restore_current_blog();
	}

	/**
	 * SPEC §12 v0.2 "Upgrade": a v0.1 site keeps every option and row byte for byte, and its next Before run
	 * is the same as v0.1's (each page at desktop and phone).
	 */
	public function test_v01_site_upgrades_without_changing_its_data() {
		global $wpdb;
		Lifecycle::install_site();
		delete_option( 'perfvrt_pages' );
		delete_option( 'perfvrt_run' );
		Pages::add( home_url( '/about/' ) );
		update_option( 'perfvrt_settings', array( 'widths' => array( 'desktop', 'phone' ) ), false );
		update_option( 'perfvrt_db_version', 1, true );
		foreach ( array( 'desktop', 'phone' ) as $width ) {
			foreach ( array( 'before', 'check' ) as $kind ) {
				$wpdb->insert( // phpcs:ignore WordPress.DB
					Lifecycle::table(),
					array(
						'page_id' => 1,
						'width'   => $width,
						'kind'    => $kind,
						'run_id'  => str_repeat( 'a', 32 ),
						'taken'   => '2026-01-01 00:00:00',
						'state'   => 'ok',
						'data'    => "{$width}-{$kind}",
					)
				);
			}
		}
		// Options as their stored bytes (option_value), rows as JSON in id order.
		$snapshot = static function (): array {
			global $wpdb;
			$option = static fn( string $name ) => $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB
			return array(
				'pages'    => $option( 'perfvrt_pages' ),
				'settings' => $option( 'perfvrt_settings' ),
				'version'  => $option( 'perfvrt_db_version' ),
				'rows'     => wp_json_encode( $wpdb->get_results( 'SELECT * FROM `' . Lifecycle::table() . '` ORDER BY id ASC', ARRAY_A ) ), // phpcs:ignore WordPress.DB
			);
		};

		$before = $snapshot();

		Lifecycle::maybe_upgrade();

		$this->assertSame( $before, $snapshot() );
		$this->assertSame( 1, (int) get_option( 'perfvrt_db_version' ) );

		$user = self::factory()->user->create();
		$run  = Runs::start( 'before', null, $user );
		$this->assertSame( array( 'desktop', 'phone' ), array_column( $run['items'], 'width' ) );
		$this->assertSame( array( 1, 1 ), array_column( $run['items'], 'page' ) );
	}
}
