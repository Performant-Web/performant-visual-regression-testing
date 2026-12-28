<?php
/**
 * Large-data fixture: 10,000 published posts and 500 published pages (QUALITY §4, SPEC §10).
 *
 * Only posts and pages are seeded because they are all this plugin reads beyond its own option and table.
 * Run it with `wp eval-file tests/fixtures/large/seed.php`, or `require` it from a test; it returns the counts.
 * Every row has a fixed slug (`vrt-large-post-<n>`, `vrt-large-page-<n>`) and a fixed date (2026-01-01 plus n
 * minutes), so every run gets the same data. Running it again deletes its own earlier rows first.
 *
 * @package Performant\VisualRegression
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A bulk seed; prepared per row below.

global $wpdb;

$perfvrt_large_delete = static function () use ( $wpdb ): void {
	$like = $wpdb->esc_like( 'vrt-large-' ) . '%';
	$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name LIKE %s", $like ) );
	foreach ( array_chunk( array_map( 'intval', $ids ), 500 ) as $chunk ) {
		$in = implode( ',', $chunk );
		$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ($in)" );
		$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE ID IN ($in)" );
	}
	wp_cache_flush();
};

$perfvrt_large_insert = static function ( string $type, int $count ) use ( $wpdb ): void {
	$author = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->users} ORDER BY ID ASC LIMIT 1" );
	$start  = strtotime( '2026-01-01 00:00:00 UTC' );
	for ( $from = 1; $from <= $count; $from += 500 ) {
		$values = array();
		for ( $n = $from; $n < $from + 500 && $n <= $count; $n++ ) {
			$date     = gmdate( 'Y-m-d H:i:s', $start + $n * 60 );
			$slug     = "vrt-large-$type-$n";
			$values[] = $wpdb->prepare(
				'(%d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)',
				$author,
				$date,
				$date,
				"Content of $type $n",
				"Large $type $n",
				'',
				'publish',
				$slug,
				$date,
				$date,
				'',
				'',
				'',
				$type,
				home_url( "/?vrt-large=$type-$n" )
			);
		}
		$wpdb->query( "INSERT INTO {$wpdb->posts} (post_author, post_date, post_date_gmt, post_content, post_title, post_excerpt, post_status, post_name, post_modified, post_modified_gmt, to_ping, pinged, post_content_filtered, post_type, guid) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Each row was prepared above.
		if ( '' !== $wpdb->last_error ) {
			throw new RuntimeException( 'Large fixture seed failed: ' . $wpdb->last_error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}
};

$perfvrt_large_delete();
$perfvrt_large_insert( 'post', 10000 );
$perfvrt_large_insert( 'page', 500 );
wp_cache_flush();

$perfvrt_large_counts = array(
	'posts' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish' AND post_name LIKE %s", $wpdb->esc_like( 'vrt-large-' ) . '%' ) ),
	'pages' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_name LIKE %s", $wpdb->esc_like( 'vrt-large-' ) . '%' ) ),
);
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::success( sprintf( '%d posts and %d pages.', $perfvrt_large_counts['posts'], $perfvrt_large_counts['pages'] ) );
}
return $perfvrt_large_counts;
