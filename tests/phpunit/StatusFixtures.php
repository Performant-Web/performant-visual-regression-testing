<?php
/**
 * Shared fixtures for the Status test classes: a fresh table, staged and committed rows, and the lab plugin.
 *
 * Using classes define the BEFORE and CHECK run ids (PHP 8.0 has no constants in traits).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\CaptureStore;
use Performant\VisualRegression\Lifecycle;
use Performant\VisualRegression\Pages;
use Performant\VisualRegression\Versions;

trait StatusFixtures {

	private function fresh(): void {
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perfvrt_pages', 'perfvrt_state', 'perfvrt_snapshots', 'perfvrt_settings' ) as $option ) {
			delete_option( $option );
		}
		Lifecycle::install_site();
		Pages::add( home_url( '/about/' ) );
		$this->snapshots();
	}

	/**
	 * The lab plugin folder, set by test_line_5. Removed in tear_down so a failed assertion cannot leak it.
	 *
	 * @var string|null
	 */
	private $lab_dir = null;

	/**
	 * The active-plugins filter test_line_5 adds; removed with the folder.
	 *
	 * @var callable|null
	 */
	private $lab_filter = null;

	public function tear_down() {
		$this->remove_lab_plugin();
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		parent::tear_down();
	}

	/**
	 * Write one row the way a finished run does: stage it, then commit its slot. Going through CaptureStore means
	 * a schema change breaks these tests too. The taken time is set by CaptureStore, so tests read it back.
	 *
	 * @param int                  $page  The page.
	 * @param string               $width The width.
	 * @param string               $kind  `before` or `check`.
	 * @param array<string, mixed> $extra Columns to override (result, state, ...).
	 */
	private function row( int $page, string $width, string $kind, array $extra = array() ): void {
		$is_check = 'check' === $kind;
		$run      = $is_check ? self::CHECK : self::BEFORE;
		$staged   = $is_check ? 'check_new' : 'before_new';
		$row      = array_merge(
			array(
				'page_id' => $page,
				'width'   => $width,
				'kind'    => $staged,
				'run_id'  => $run,
				'state'   => 'ok',
				'result'  => $is_check ? 'same' : null,
			),
			$extra
		);
		$this->assertTrue( CaptureStore::put_staged( $row ) );
		$this->assertTrue( CaptureStore::commit( $run, $staged, array( $page ), array( $width ) ) );
	}

	/**
	 * The taken time of page 1's desktop row, as stored (UTC, MySQL format).
	 *
	 * @param string $kind `before` or `check`.
	 */
	private function taken( string $kind ): string {
		$row = CaptureStore::get( 1, 'desktop', $kind );
		$this->assertIsArray( $row, $kind );
		return (string) $row['taken'];
	}

	private function snapshots(): void {
		foreach ( array(
			self::BEFORE => '2026-03-05 10:00:00',
			self::CHECK  => '2026-03-06 10:00:00',
		) as $run => $taken ) {
			$snap          = Versions::snapshot();
			$snap['taken'] = $taken;
			Versions::store( $run, $snap );
		}
	}

	/**
	 * Removes the lab plugin's file, folder and active-plugins filter. Runs from tear_down(), so it happens
	 * whether or not an assertion failed.
	 */
	private function remove_lab_plugin(): void {
		if ( null !== $this->lab_filter ) {
			remove_filter( 'option_active_plugins', $this->lab_filter );
			$this->lab_filter = null;
		}
		if ( null === $this->lab_dir ) {
			return;
		}
		if ( is_file( $this->lab_dir . '/lab.php' ) ) {
			unlink( $this->lab_dir . '/lab.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		if ( is_dir( $this->lab_dir ) ) {
			rmdir( $this->lab_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		$this->lab_dir = null;
	}
}
