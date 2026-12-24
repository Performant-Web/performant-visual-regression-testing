<?php
/**
 * Status diagnostics: the Copy diagnostics text, the Site Health section and their query budget.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Core\Events;
use Performant\VisualRegression\Lifecycle;
use Performant\VisualRegression\Pages;
use Performant\VisualRegression\Status;
use WP_UnitTestCase;

/**
 * Covers Status::diagnostics_text(), the Site Health section and the query budget of the diagnostics block.
 */
class StatusDiagnosticsTest extends WP_UnitTestCase {

	use StatusFixtures;

	private const BEFORE = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
	private const CHECK  = 'cccccccccccccccccccccccccccccccc';

	public function test_diagnostics_on_a_fresh_site(): void {
		$this->fresh();
		$text = Status::diagnostics_text();
		$this->assertStringStartsWith( 'Performant Visual Regression Testing ' . PERFVRT_VERSION, $text );
		$this->assertStringContainsString( 'Watched pages: ' . count( Pages::all() ), $text );
		$this->assertStringContainsString( 'Before taken: none', $text );
		$this->assertStringContainsString( 'Run active: no', $text );
		$this->assertStringContainsString( 'Last log lines: none', $text );
	}

	public function test_diagnostics_after_a_before_and_a_check(): void {
		$this->fresh();
		delete_option( Events::OPTION );
		$this->row( 1, 'desktop', 'before' );
		$this->row( 1, 'desktop', 'check', array( 'result' => 'changed' ) );
		Events::record(
			'before',
			array(
				'pages'      => 3,
				'loaded'     => 3,
				'not_loaded' => 0,
				'seconds'    => 42,
			)
		);
		Events::record(
			'check',
			array(
				'same'    => 2,
				'changed' => 1,
			)
		);
		$text = Status::diagnostics_text();
		$this->assertStringContainsString( 'Before taken: ' . substr( $this->taken( 'before' ), 0, 16 ), $text );
		$this->assertStringContainsString( 'Last check: ' . substr( $this->taken( 'check' ), 0, 16 ) . ': changed 1', $text );
		$this->assertMatchesRegularExpression( '/check: changed 1, same 2\n.* before: 3 pages, 3 loaded, 0 not loaded, 42 s/', $text );
	}

	public function test_diagnostics_hold_no_address(): void {
		$this->fresh();
		Pages::add( 'https://example.test/secret-page/' );
		$text = Status::diagnostics_text();
		$this->assertStringNotContainsString( 'secret-page', $text );
		$this->assertStringNotContainsString( home_url(), $text );
	}

	public function test_diagnostics_list_the_active_plugins(): void {
		$dir = WP_PLUGIN_DIR . '/perfvrt-test-lab';
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		}
		$this->lab_dir = $dir;
		file_put_contents( $dir . '/lab.php', "<?php\n/*\nPlugin Name: Lab Plugin\nVersion: 1.0.0\n*/\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->lab_filter = static fn() => array( 'perfvrt-test-lab/lab.php' );
		add_filter( 'option_active_plugins', $this->lab_filter );
		$this->fresh();
		$this->assertStringContainsString( 'Lab Plugin 1.0.0', Status::diagnostics_text() );
	}

	public function test_diagnostics_with_the_table_missing(): void {
		$this->fresh();
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		ob_start();
		$text = Status::diagnostics_text();
		$out  = ob_get_clean();
		$this->assertStringContainsString( 'Table: missing', $text );
		// A missing table must not print an error; the DB error goes to the log, not the output.
		$this->assertSame( '', $out );
	}

	public function test_site_health_section(): void {
		$this->fresh();
		$info    = apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's hook.
		$section = $info['performant-visual-regression-testing'];
		$this->assertSame( count( Status::diagnostics() ), count( $section['fields'] ) );
		$this->assertContains( 'Watched pages', array_column( $section['fields'], 'label' ) );
	}

	public function test_diagnostics_use_at_most_four_queries_of_ours(): void {
		$this->fresh();
		$n     = 0;
		$count = static function ( $sql ) use ( &$n ) {
			// Our table; the few option reads (settings, run, log) are separate lookups.
			if ( false !== strpos( (string) $sql, 'perfvrt_captures' ) ) {
				++$n;
			}
			return $sql;
		};
		add_filter( 'query', $count );
		Status::diagnostics_text();
		remove_filter( 'query', $count );
		$this->assertLessThanOrEqual( 4, $n );
	}
}
