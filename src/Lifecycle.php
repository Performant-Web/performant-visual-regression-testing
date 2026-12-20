<?php
/**
 * Activation, schema versions, uninstall and multisite setup (SPEC §9, §14).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

use WP_Site;

/**
 * Owns the captures table and the options that describe it. Nothing here makes a request or schedules an event.
 */
final class Lifecycle {

	/**
	 * The schema version this code expects.
	 */
	public const DB_VERSION = 1;

	/**
	 * Options removed on every uninstall.
	 */
	public const ALWAYS_REMOVED = array( 'perfvrt_run', 'perfvrt_db_version', 'perfvrt_keep_data' );

	/**
	 * Options (and the table) removed unless "Keep data" is on. Later components add theirs here.
	 */
	public const REMOVED_UNLESS_KEPT = array( 'perfvrt_pages', 'perfvrt_snapshots', 'perfvrt_state', 'perfvrt_settings', 'perfvrt_log' );

	/**
	 * Hook the parts that run after activation.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'maybe_upgrade' ) );
		add_action( 'wp_initialize_site', array( self::class, 'on_new_site' ), 200 );
		add_action( 'wp_uninitialize_site', array( self::class, 'on_deleted_site' ) );
	}

	/**
	 * The prefixed table name for the current site.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfvrt_captures';
	}

	/**
	 * Activation hook. A network-wide activation sets nothing up: each site is set up by ensure_site() when first used.
	 *
	 * @param bool $network_wide Whether activated for the whole network.
	 */
	public static function activate( bool $network_wide ): void {
		if ( ! $network_wide ) {
			self::install_site();
		}
	}

	/**
	 * Deactivation hook: an active run is cancelled; the Before stays (SPEC §14).
	 */
	public static function deactivate(): void {
		Runs::cancel();
	}

	/**
	 * Set the current site up when it has no schema version. Idempotent.
	 */
	public static function ensure_site(): void {
		if ( false === get_option( 'perfvrt_db_version' ) ) {
			self::install_site();
		}
	}

	/**
	 * Create the table, check it, and record the version. A failure is stored, never thrown.
	 */
	public static function install_site(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$wpdb->last_error = '';
		dbDelta( self::schema( $wpdb->get_charset_collate() ) );
		$error = self::last_error();

		if ( ! self::table_exists() && '' === $error ) {
			$error = 'table missing after create';
		}

		$state = get_option( 'perfvrt_state', array() );
		$state = is_array( $state ) ? $state : array();
		if ( '' !== $error ) {
			$state['table_error'] = $error;
		} else {
			unset( $state['table_error'] );
		}
		update_option( 'perfvrt_state', $state, false );
		update_option( 'perfvrt_db_version', self::DB_VERSION, true );
		Pages::ensure_home();
	}

	/**
	 * Run each migration step above the stored version, in order. Admin requests only (SPEC §10: front end +0).
	 */
	public static function maybe_upgrade(): void {
		$stored = (int) get_option( 'perfvrt_db_version', 0 );
		if ( $stored >= self::DB_VERSION ) {
			return;
		}
		for ( $step = $stored + 1; $step <= self::DB_VERSION; $step++ ) {
			self::migrate( $step );
		}
		update_option( 'perfvrt_db_version', self::DB_VERSION, true );
	}

	/**
	 * Set up a site created while the plugin is network-active.
	 *
	 * @param WP_Site $new_site The new site.
	 */
	public static function on_new_site( $new_site ): void {
		if ( ! self::network_active() ) {
			return;
		}
		switch_to_blog( (int) $new_site->blog_id );
		self::install_site();
		restore_current_blog();
	}

	/**
	 * Remove a deleted site's table and options (WordPress only drops its own tables).
	 *
	 * @param WP_Site $old_site The site being deleted.
	 */
	public static function on_deleted_site( $old_site ): void {
		switch_to_blog( (int) $old_site->blog_id );
		self::remove_site( false );
		restore_current_blog();
	}

	/**
	 * Uninstall: every site on multisite (100 at a time), else this one.
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::remove_site( true );
			return;
		}
		$offset = 0;
		do {
			$ids = get_sites(
				array(
					'number' => 100,
					'offset' => $offset,
					'fields' => 'ids',
				)
			);
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				self::remove_site( true );
				restore_current_blog();
			}
			$offset += 100;
			$more    = count( $ids ) >= 100;
		} while ( $more );
	}

	/**
	 * Remove the current site's data.
	 *
	 * @param bool $respect_keep Honour "Keep data" (uninstall); false removes everything (the site is going away).
	 */
	private static function remove_site( bool $respect_keep ): void {
		global $wpdb;

		$keep = $respect_keep && (bool) get_option( 'perfvrt_keep_data' );
		foreach ( self::ALWAYS_REMOVED as $name ) {
			delete_option( $name );
		}
		if ( $keep ) {
			return;
		}
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( self::table() ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our own table name; no placeholder for identifiers.
		foreach ( self::REMOVED_UNLESS_KEPT as $name ) {
			delete_option( $name );
		}
	}

	/**
	 * One migration step. v0.1 has only step 1, the first install.
	 *
	 * @param int $step The schema version the step brings the site to.
	 */
	private static function migrate( int $step ): void {
		if ( 1 === $step ) {
			self::install_site();
		}
	}

	/**
	 * Whether the plugin is network-active.
	 */
	private static function network_active(): bool {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active_for_network( plugin_basename( PERFVRT_FILE ) );
	}

	/**
	 * The database's last error ('' when none).
	 */
	private static function last_error(): string {
		global $wpdb;
		return (string) $wpdb->last_error;
	}

	/**
	 * Whether the captures table exists.
	 */
	private static function table_exists(): bool {
		global $wpdb;
		$table = self::table();
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A schema check; nothing to cache.
	}

	/**
	 * The table definition (SPEC §9).
	 *
	 * @param string $charset Charset and collation clause.
	 */
	private static function schema( string $charset ): string {
		$table = self::table();
		return "CREATE TABLE {$table} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  page_id INT UNSIGNED NOT NULL,
  width VARCHAR(10) NOT NULL,
  kind VARCHAR(12) NOT NULL,
  run_id CHAR(32) NOT NULL,
  taken DATETIME NOT NULL,
  state VARCHAR(12) NOT NULL,
  http_status SMALLINT UNSIGNED NULL,
  result VARCHAR(12) NULL,
  diff_count INT UNSIGNED NOT NULL DEFAULT 0,
  parts INT UNSIGNED NOT NULL DEFAULT 0,
  skipped INT UNSIGNED NOT NULL DEFAULT 0,
  data LONGTEXT NULL,
  skip LONGTEXT NULL,
  diff LONGTEXT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slot (page_id,width,kind),
  KEY kind (kind),
  KEY run (run_id)
) {$charset};";
	}
}
