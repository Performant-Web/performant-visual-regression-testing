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
	 * What changed between two snapshots: WordPress first, then the theme and its parent, then the plugins by file
	 * name. Equal snapshots give an empty list. The `taken` field is ignored.
	 *
	 * @param array<string, mixed> $from The older snapshot.
	 * @param array<string, mixed> $to   The newer snapshot.
	 * @return list<array{what: string, name: string, change: string, from: ?string, to: ?string}>
	 */
	public static function changes( array $from, array $to ): array {
		$changes  = array();
		$was_core = (string) ( $from['core'] ?? '' );
		$now_core = (string) ( $to['core'] ?? '' );
		if ( $was_core !== $now_core ) {
			$changes[] = self::line( 'core', 'WordPress', 'updated', $was_core, $now_core );
		}
		/**
		 * The older snapshot's plugins.
		 *
		 * @var list<array{file: string, name: string, version: string}> $was_plugins
		 */
		$was_plugins = $from['plugins'] ?? array();
		/**
		 * The newer snapshot's plugins.
		 *
		 * @var list<array{file: string, name: string, version: string}> $now_plugins
		 */
		$now_plugins = $to['plugins'] ?? array();

		return array_merge(
			$changes,
			self::theme_changes( 'theme', $from['theme'] ?? null, $to['theme'] ?? null ),
			self::theme_changes( 'parent', $from['parent'] ?? null, $to['parent'] ?? null ),
			self::plugin_changes( $was_plugins, $now_plugins )
		);
	}

	/**
	 * One change as words, for the Results tab and the status header. Translatable.
	 *
	 * @param array{what: string, name: string, change: string, from: ?string, to: ?string} $change A line from changes().
	 * @return string For example "Lab Plugin 1.0.0 → 1.1.0", "Lab Plugin switched on" or "Lab Plugin switched off".
	 */
	public static function describe( array $change ): string {
		$name = (string) $change['name'];
		if ( 'switched_on' === $change['change'] ) {
			/* translators: %s: the name of a plugin, a theme or WordPress. */
			return sprintf( __( '%s switched on', 'performant-visual-regression-testing' ), $name );
		}
		if ( 'switched_off' === $change['change'] ) {
			/* translators: %s: the name of a plugin, a theme or WordPress. */
			return sprintf( __( '%s switched off', 'performant-visual-regression-testing' ), $name );
		}

		return sprintf(
			/* translators: 1: the name, 2: the older version, 3: the newer version. */
			__( '%1$s %2$s → %3$s', 'performant-visual-regression-testing' ),
			$name,
			self::version_text( $change['from'] ),
			self::version_text( $change['to'] )
		);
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
	 * The change to a theme slot ('theme' or 'parent') between two snapshots. A different name is a switch: the old
	 * theme is switched off and the new one switched on. The same name with a new version is an update.
	 *
	 * @param string                                    $what The slot: 'theme' or 'parent'.
	 * @param array{name: string, version: string}|null $was  The older snapshot's theme, or null.
	 * @param array{name: string, version: string}|null $now  The newer snapshot's theme, or null.
	 * @return list<array{what: string, name: string, change: string, from: ?string, to: ?string}>
	 */
	private static function theme_changes( string $what, ?array $was, ?array $now ): array {
		if ( null === $was && null === $now ) {
			return array();
		}
		if ( null === $was ) {
			return array( self::line( $what, $now['name'], 'switched_on', null, $now['version'] ) );
		}
		if ( null === $now ) {
			return array( self::line( $what, $was['name'], 'switched_off', $was['version'], null ) );
		}
		if ( $was['name'] !== $now['name'] ) {
			return array(
				self::line( $what, $was['name'], 'switched_off', $was['version'], null ),
				self::line( $what, $now['name'], 'switched_on', null, $now['version'] ),
			);
		}
		if ( $was['version'] === $now['version'] ) {
			return array();
		}

		return array( self::line( $what, $now['name'], 'updated', $was['version'], $now['version'] ) );
	}

	/**
	 * The plugin changes between two plugin lists. Plugins are matched by file, since a file is a plugin's identity
	 * in WordPress and its name can change in an update; the lines follow the file-name order.
	 *
	 * @param list<array{file: string, name: string, version: string}> $was The older snapshot's plugins.
	 * @param list<array{file: string, name: string, version: string}> $now The newer snapshot's plugins.
	 * @return list<array{what: string, name: string, change: string, from: ?string, to: ?string}>
	 */
	private static function plugin_changes( array $was, array $now ): array {
		$was_by_file = array_column( $was, null, 'file' );
		$now_by_file = array_column( $now, null, 'file' );
		$files       = array_unique( array_merge( array_keys( $was_by_file ), array_keys( $now_by_file ) ) );
		sort( $files, SORT_STRING );

		$changes = array();
		foreach ( $files as $file ) {
			$line = self::plugin_line( $was_by_file[ $file ] ?? null, $now_by_file[ $file ] ?? null );
			if ( null !== $line ) {
				$changes[] = $line;
			}
		}

		return $changes;
	}

	/**
	 * The change to one plugin file between two snapshots, or null when it did not change.
	 *
	 * @param array{file: string, name: string, version: string}|null $before The plugin in the older snapshot, or null.
	 * @param array{file: string, name: string, version: string}|null $after  The plugin in the newer snapshot, or null.
	 * @return array{what: string, name: string, change: string, from: ?string, to: ?string}|null
	 */
	private static function plugin_line( ?array $before, ?array $after ): ?array {
		if ( null !== $after && null === $before ) {
			return self::line( 'plugin', $after['name'], 'switched_on', null, $after['version'] );
		}
		if ( null !== $before && null === $after ) {
			return self::line( 'plugin', $before['name'], 'switched_off', $before['version'], null );
		}
		if ( null !== $after && $before['version'] !== $after['version'] ) {
			return self::line( 'plugin', $after['name'], 'updated', $before['version'], $after['version'] );
		}

		return null;
	}

	/**
	 * One line of changes(), in its shape.
	 *
	 * @param string  $what   'core', 'theme', 'parent' or 'plugin'.
	 * @param string  $name   The name to show.
	 * @param string  $change 'updated', 'switched_on' or 'switched_off'.
	 * @param ?string $from   The older version, or null.
	 * @param ?string $to     The newer version, or null.
	 * @return array{what: string, name: string, change: string, from: ?string, to: ?string}
	 */
	private static function line( string $what, string $name, string $change, ?string $from, ?string $to ): array {
		return array(
			'what'   => $what,
			'name'   => $name,
			'change' => $change,
			'from'   => $from,
			'to'     => $to,
		);
	}

	/**
	 * A version for display: a version the snapshot has no value for shows as "?".
	 *
	 * @param ?string $version The version, or null.
	 * @return string
	 */
	private static function version_text( ?string $version ): string {
		return null === $version || '' === $version ? '?' : $version;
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
