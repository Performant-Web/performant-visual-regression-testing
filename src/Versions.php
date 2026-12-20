<?php
/**
 * The version snapshot taken when a run starts (SPEC F4 step 1).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

use WP_Theme;

/**
 * Records which WordPress, theme and plugin versions a Before was taken with, so a later check can name the
 * updates made in between. Snapshots are stored by run id in one option that is not autoloaded.
 */
final class Versions {

	public const OPTION      = 'perfvrt_snapshots';
	public const MAX_PLUGINS = 300;

	/**
	 * The current versions of WordPress, the active theme and its parent, and the active plugins.
	 *
	 * @return array{taken: string, core: string, theme: array{name: string, version: string}, parent: ?array{name: string, version: string}, plugins: list<array{file: string, name: string, version: string}>}
	 */
	public static function snapshot(): array {
		$theme  = wp_get_theme();
		$parent = $theme->parent();

		return array(
			'taken'   => gmdate( 'Y-m-d H:i:s' ),
			'core'    => (string) get_bloginfo( 'version' ),
			'theme'   => self::theme_entry( $theme ),
			'parent'  => false === $parent ? null : self::theme_entry( $parent ),
			'plugins' => self::plugins(),
		);
	}

	/**
	 * Save a snapshot under its run id.
	 *
	 * @param string               $run_id   The run's id.
	 * @param array<string, mixed> $snapshot A snapshot from snapshot().
	 */
	public static function store( string $run_id, array $snapshot ): void {
		// Create the option with autoload off; update_option() on an existing option keeps that setting.
		add_option( self::OPTION, array(), '', false );
		$all            = self::all();
		$all[ $run_id ] = $snapshot;
		update_option( self::OPTION, $all, false );
	}

	/**
	 * The snapshot stored for a run.
	 *
	 * @param string $run_id The run's id.
	 * @return array<string, mixed>|null The snapshot, or null when there is none.
	 */
	public static function get( string $run_id ): ?array {
		return self::all()[ $run_id ] ?? null;
	}

	/**
	 * Delete every snapshot whose run id is not in the list.
	 *
	 * @param string[] $keep_run_ids The run ids that rows still refer to.
	 */
	public static function prune( array $keep_run_ids ): void {
		update_option( self::OPTION, array_intersect_key( self::all(), array_fill_keys( $keep_run_ids, true ) ), false );
	}

	/**
	 * Every stored snapshot, by run id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function all(): array {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * One theme as the snapshot stores it.
	 *
	 * @param WP_Theme $theme The theme.
	 * @return array{name: string, version: string}
	 */
	private static function theme_entry( WP_Theme $theme ): array {
		return array(
			'name'    => (string) $theme->get( 'Name' ),
			'version' => (string) $theme->get( 'Version' ),
		);
	}

	/**
	 * The active plugins, by file name, the first MAX_PLUGINS of them.
	 *
	 * @return list<array{file: string, name: string, version: string}>
	 */
	private static function plugins(): array {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$files = self::active_files();
		sort( $files, SORT_STRING );

		return array_map( array( self::class, 'plugin_entry' ), array_slice( $files, 0, self::MAX_PLUGINS ) );
	}

	/**
	 * The site's active plugin files and, on multisite, the network-active ones; each file once.
	 *
	 * @return string[]
	 */
	private static function active_files(): array {
		$files = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$files = array_merge( $files, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return array_values( array_unique( array_filter( $files, 'is_string' ) ) );
	}

	/**
	 * One plugin as the snapshot stores it.
	 *
	 * @param string $file The plugin file, relative to the plugins folder.
	 * @return array{file: string, name: string, version: string}
	 */
	private static function plugin_entry( string $file ): array {
		$path = WP_PLUGIN_DIR . '/' . $file;
		// A missing or unreadable file is still listed, so the list matches what WordPress calls active.
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return array(
				'file'    => $file,
				'name'    => $file,
				'version' => '',
			);
		}
		// No translation and no markup: the snapshot is stored data, not a display.
		$data = get_plugin_data( $path, false, false );

		return array(
			'file'    => $file,
			'name'    => (string) $data['Name'],
			'version' => (string) $data['Version'],
		);
	}
}
