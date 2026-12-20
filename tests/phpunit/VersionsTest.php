<?php
/**
 * Versions: the version snapshot taken at the start of a run.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Versions;
use WP_UnitTestCase;

/**
 * Covers Versions::snapshot(), store(), get() and prune().
 */
class VersionsTest extends WP_UnitTestCase {

	/** Plugin folders written by these tests, removed in tearDown. */
	private const TEST_PLUGIN_DIRS = array( 'perfvrt-test-a', 'perfvrt-test-b' );

	/**
	 * The active_plugins filter this test added; removed in tearDown.
	 *
	 * @var callable|null
	 */
	private $plugins_filter = null;

	protected function setUp(): void {
		parent::setUp();
		$this->write_plugin( 'perfvrt-test-a', 'Alpha Test', '1.2.3' );
		$this->write_plugin( 'perfvrt-test-b', 'Beta Test', '4.5.6' );
	}

	protected function tearDown(): void {
		if ( null !== $this->plugins_filter ) {
			remove_filter( 'option_active_plugins', $this->plugins_filter );
			$this->plugins_filter = null;
		}
		foreach ( self::TEST_PLUGIN_DIRS as $dir ) {
			$file = WP_PLUGIN_DIR . '/' . $dir . '/' . str_replace( 'perfvrt-test-', '', $dir ) . '.php';
			if ( file_exists( $file ) ) {
				unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
			if ( is_dir( WP_PLUGIN_DIR . '/' . $dir ) ) {
				rmdir( WP_PLUGIN_DIR . '/' . $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			}
		}
		if ( is_multisite() ) {
			delete_site_option( 'active_sitewide_plugins' );
		}
		parent::tearDown();
	}

	/**
	 * Write a minimal plugin file so get_plugin_data() can read its headers.
	 *
	 * @param string $dir     Plugin folder name under WP_PLUGIN_DIR.
	 * @param string $name    Plugin Name header.
	 * @param string $version Version header.
	 */
	private function write_plugin( string $dir, string $name, string $version ): void {
		$path = WP_PLUGIN_DIR . '/' . $dir;
		if ( ! is_dir( $path ) ) {
			mkdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		}
		$header = "<?php\n/*\nPlugin Name: {$name}\nVersion: {$version}\n*/\n";
		file_put_contents( $path . '/' . str_replace( 'perfvrt-test-', '', $dir ) . '.php', $header ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Make the site's active plugin list exactly $files.
	 *
	 * @param string[] $files Plugin files, in the order WordPress would return them.
	 */
	private function set_active_plugins( array $files ): void {
		$this->plugins_filter = static function () use ( $files ) {
			return $files;
		};
		add_filter( 'option_active_plugins', $this->plugins_filter );
	}

	public function test_snapshot_has_core_and_active_theme(): void {
		$snapshot = Versions::snapshot();

		$this->assertSame( get_bloginfo( 'version' ), $snapshot['core'] );
		$theme = wp_get_theme();
		$this->assertSame(
			array(
				'name'    => $theme->get( 'Name' ),
				'version' => $theme->get( 'Version' ),
			),
			$snapshot['theme']
		);
		if ( false === $theme->parent() ) {
			$this->assertNull( $snapshot['parent'] );
		}
	}

	public function test_snapshot_lists_active_plugins_in_file_order_with_headers(): void {
		$this->set_active_plugins( array( 'perfvrt-test-b/b.php', 'perfvrt-test-a/a.php' ) );

		$plugins = Versions::snapshot()['plugins'];

		$this->assertSame(
			array(
				array(
					'file'    => 'perfvrt-test-a/a.php',
					'name'    => 'Alpha Test',
					'version' => '1.2.3',
				),
				array(
					'file'    => 'perfvrt-test-b/b.php',
					'name'    => 'Beta Test',
					'version' => '4.5.6',
				),
			),
			$plugins
		);
	}

	public function test_snapshot_keeps_the_first_300_plugins_and_lists_a_missing_file_with_empty_version(): void {
		$files = array();
		for ( $i = 300; $i >= 0; $i-- ) {
			$files[] = sprintf( 'zz-%03d/zz.php', $i );
		}
		$this->set_active_plugins( $files );

		$plugins = Versions::snapshot()['plugins'];

		$this->assertCount( 300, $plugins );
		$this->assertSame( 'zz-000/zz.php', $plugins[0]['file'] );
		$this->assertSame( 'zz-299/zz.php', $plugins[299]['file'] );
		$this->assertNotContains( 'zz-300/zz.php', array_column( $plugins, 'file' ) );
		$this->assertSame(
			array(
				'file'    => 'zz-000/zz.php',
				'name'    => 'zz-000/zz.php',
				'version' => '',
			),
			$plugins[0]
		);
	}

	public function test_network_active_plugins_count_as_active_on_multisite(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network-active plugins exist only on multisite; the multisite run covers this.' );
		}
		$this->set_active_plugins( array( 'perfvrt-test-a/a.php' ) );
		update_site_option( 'active_sitewide_plugins', array( 'perfvrt-test-b/b.php' => time() ) );

		$files = array_column( Versions::snapshot()['plugins'], 'file' );

		$this->assertSame( array( 'perfvrt-test-a/a.php', 'perfvrt-test-b/b.php' ), $files );
	}

	public function test_store_then_get_round_trips(): void {
		$snapshot = Versions::snapshot();

		Versions::store( 'run-a', $snapshot );

		$this->assertSame( $snapshot, Versions::get( 'run-a' ) );
	}

	public function test_get_of_an_unknown_run_is_null(): void {
		$this->assertNull( Versions::get( 'no-such-run' ) );
	}

	public function test_prune_keeps_only_the_listed_runs(): void {
		Versions::store( 'a', Versions::snapshot() );
		Versions::store( 'b', Versions::snapshot() );

		Versions::prune( array( 'a' ) );

		$this->assertNotNull( Versions::get( 'a' ) );
		$this->assertNull( Versions::get( 'b' ) );
	}

	public function test_prune_with_no_runs_leaves_an_empty_map(): void {
		Versions::store( 'a', Versions::snapshot() );

		Versions::prune( array() );

		$this->assertNull( Versions::get( 'a' ) );
		$this->assertSame( array(), get_option( 'perfvrt_snapshots' ) );
	}

	public function test_snapshots_option_is_not_autoloaded(): void {
		Versions::store( 'a', Versions::snapshot() );

		$this->assertArrayNotHasKey( 'perfvrt_snapshots', wp_load_alloptions() );
	}

	/**
	 * A hand-built snapshot, for the comparison tests that need no live site.
	 *
	 * @param array<string, mixed> $parts Keys to replace in the default snapshot.
	 * @return array<string, mixed>
	 */
	private function built( array $parts = array() ): array {
		return array_merge(
			array(
				'taken'   => '2026-01-01 00:00:00',
				'core'    => '6.4',
				'theme'   => array(
					'name'    => 'Twenty',
					'version' => '1.0',
				),
				'parent'  => null,
				'plugins' => array(),
			),
			$parts
		);
	}

	/**
	 * One plugin entry for a hand-built snapshot.
	 *
	 * @param string $file    Plugin file.
	 * @param string $name    Plugin name.
	 * @param string $version Plugin version.
	 * @return array{file: string, name: string, version: string}
	 */
	private function plugin( string $file, string $name, string $version ): array {
		return array(
			'file'    => $file,
			'name'    => $name,
			'version' => $version,
		);
	}

	public function test_equal_snapshots_have_no_changes(): void {
		$snapshot = $this->built( array( 'plugins' => array( $this->plugin( 'a/a.php', 'Alpha', '1.0' ) ) ) );

		$this->assertSame( array(), Versions::changes( $snapshot, $snapshot ) );
	}

	public function test_a_plugin_version_change_is_one_updated_line(): void {
		$from = $this->built( array( 'plugins' => array( $this->plugin( 'lab/lab.php', 'Lab Plugin', '1.0.0' ) ) ) );
		$to   = $this->built( array( 'plugins' => array( $this->plugin( 'lab/lab.php', 'Lab Plugin', '1.1.0' ) ) ) );

		$changes = Versions::changes( $from, $to );

		$this->assertSame(
			array(
				array(
					'what'   => 'plugin',
					'name'   => 'Lab Plugin',
					'change' => 'updated',
					'from'   => '1.0.0',
					'to'     => '1.1.0',
				),
			),
			$changes
		);
		$this->assertSame( 'Lab Plugin 1.0.0 → 1.1.0', Versions::describe( $changes[0] ) );
	}

	public function test_a_plugin_only_in_the_older_snapshot_is_switched_off_and_one_only_in_the_newer_is_switched_on(): void {
		$from = $this->built( array( 'plugins' => array( $this->plugin( 'a/a.php', 'Alpha', '1.0' ) ) ) );
		$to   = $this->built( array( 'plugins' => array( $this->plugin( 'b/b.php', 'Beta', '2.0' ) ) ) );

		$changes = Versions::changes( $from, $to );

		$this->assertSame(
			array(
				array(
					'what'   => 'plugin',
					'name'   => 'Alpha',
					'change' => 'switched_off',
					'from'   => '1.0',
					'to'     => null,
				),
				array(
					'what'   => 'plugin',
					'name'   => 'Beta',
					'change' => 'switched_on',
					'from'   => null,
					'to'     => '2.0',
				),
			),
			$changes
		);
		$this->assertSame( 'Alpha switched off', Versions::describe( $changes[0] ) );
		$this->assertSame( 'Beta switched on', Versions::describe( $changes[1] ) );
	}

	public function test_a_wordpress_change_comes_first_and_plugins_follow_in_file_name_order(): void {
		$from = $this->built(
			array(
				'core'    => '6.4',
				'plugins' => array(
					$this->plugin( 'z/z.php', 'Zed', '1.0' ),
					$this->plugin( 'a/a.php', 'Alpha', '1.0' ),
				),
			)
		);
		$to   = $this->built(
			array(
				'core'    => '6.5',
				'plugins' => array(
					$this->plugin( 'z/z.php', 'Zed', '2.0' ),
					$this->plugin( 'a/a.php', 'Alpha', '2.0' ),
				),
			)
		);

		$changes = Versions::changes( $from, $to );

		$this->assertSame( array( 'core', 'plugin', 'plugin' ), array_column( $changes, 'what' ) );
		$this->assertSame( array( 'WordPress', 'Alpha', 'Zed' ), array_column( $changes, 'name' ) );
		$this->assertSame( 'WordPress 6.4 → 6.5', Versions::describe( $changes[0] ) );
	}

	public function test_a_theme_switch_gives_an_off_line_then_an_on_line(): void {
		$from = $this->built();
		$to   = $this->built(
			array(
				'theme' => array(
					'name'    => 'Lab Theme',
					'version' => '2.0',
				),
			)
		);

		$changes = Versions::changes( $from, $to );

		$this->assertSame(
			array(
				array(
					'what'   => 'theme',
					'name'   => 'Twenty',
					'change' => 'switched_off',
					'from'   => '1.0',
					'to'     => null,
				),
				array(
					'what'   => 'theme',
					'name'   => 'Lab Theme',
					'change' => 'switched_on',
					'from'   => null,
					'to'     => '2.0',
				),
			),
			$changes
		);
	}

	public function test_a_theme_with_the_same_name_and_a_new_version_is_updated(): void {
		$from = $this->built();
		$to   = $this->built(
			array(
				'theme' => array(
					'name'    => 'Twenty',
					'version' => '1.1',
				),
			)
		);

		$changes = Versions::changes( $from, $to );

		$this->assertSame( array( 'theme' ), array_column( $changes, 'what' ) );
		$this->assertSame( 'updated', $changes[0]['change'] );
		$this->assertSame( 'Twenty 1.0 → 1.1', Versions::describe( $changes[0] ) );
	}

	public function test_a_parent_theme_present_on_one_side_only_is_switched_on(): void {
		$from = $this->built();
		$to   = $this->built(
			array(
				'parent' => array(
					'name'    => 'Parent Theme',
					'version' => '3.0',
				),
			)
		);

		$changes = Versions::changes( $from, $to );

		$this->assertSame(
			array(
				array(
					'what'   => 'parent',
					'name'   => 'Parent Theme',
					'change' => 'switched_on',
					'from'   => null,
					'to'     => '3.0',
				),
			),
			$changes
		);
	}

	public function test_an_empty_version_is_shown_as_a_question_mark(): void {
		$change = array(
			'what'   => 'plugin',
			'name'   => 'Lab Plugin',
			'change' => 'updated',
			'from'   => '',
			'to'     => '1.1.0',
		);

		$this->assertSame( 'Lab Plugin ? → 1.1.0', Versions::describe( $change ) );
	}

	public function test_a_lab_plugin_version_header_change_between_two_live_snapshots_is_one_line(): void {
		$this->set_active_plugins( array( 'perfvrt-test-a/a.php' ) );
		$this->write_plugin( 'perfvrt-test-a', 'Lab Plugin', '1.0.0' );
		$before = Versions::snapshot();

		$this->write_plugin( 'perfvrt-test-a', 'Lab Plugin', '1.1.0' );
		$after = Versions::snapshot();

		$changes = Versions::changes( $before, $after );

		$this->assertCount( 1, $changes );
		$this->assertSame( 'Lab Plugin 1.0.0 → 1.1.0', Versions::describe( $changes[0] ) );
	}
}
