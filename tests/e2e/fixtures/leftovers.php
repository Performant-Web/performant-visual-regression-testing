<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\VisualRegression
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfvrt_like  = '%' . $wpdb->esc_like( 'perfvrt' ) . '%';
$perfvrt_found = array();
$perfvrt_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfvrt_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfvrt_found[] = $where . ':' . $name;
	}
};

$perfvrt_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfvrt_sites as $perfvrt_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfvrt_site );
	}
	$perfvrt_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfvrt_like ) );
	$perfvrt_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfvrt_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfvrt_hooks ) {
		foreach ( array_keys( (array) $perfvrt_hooks ) as $perfvrt_hook ) {
			if ( false !== strpos( (string) $perfvrt_hook, 'perfvrt' ) ) {
				$perfvrt_found[] = 'cron:' . $perfvrt_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfvrt_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfvrt' ) . '%' ) );
	$perfvrt_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfvrt_groups ) ) ) ) {
		$perfvrt_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfvrt_groups} WHERE slug LIKE %s", $perfvrt_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfvrt_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfvrt_like ) );
}
$perfvrt_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfvrt_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfvrt*' ) as $perfvrt_path ) {
	$perfvrt_found[] = 'uploads:' . basename( (string) $perfvrt_path );
}

$perfvrt_found = array_values( array_unique( $perfvrt_found ) );
sort( $perfvrt_found );
echo wp_json_encode( $perfvrt_found );
