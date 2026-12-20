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
}
