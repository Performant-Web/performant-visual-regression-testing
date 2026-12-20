<?php
/**
 * The Results tab (SPEC F6): what was updated and the list of the last check.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Admin;

use Performant\VisualRegression\Results;
use Performant\VisualRegression\Status;

/**
 * Prints the tab. The view of one result comes later.
 */
final class ResultsTab {

	/**
	 * Whether a check has been stored (the default tab is Results then).
	 */
	public static function has_check(): bool {
		return self::any_check( Results::summary()['rows'] );
	}

	/**
	 * Print the tab links.
	 *
	 * @return string The tab shown: pages or results.
	 */
	public static function nav(): string {
		$tab = self::current();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( array(
			'results' => __( 'Results', 'performant-visual-regression-testing' ),
			'pages'   => __( 'Pages', 'performant-visual-regression-testing' ),
		) as $slug => $label ) {
			echo '<a href="' . esc_url( admin_url( 'tools.php?page=' . Screen::SLUG . '&tab=' . $slug ) ) . '" class="nav-tab' . ( $slug === $tab ? ' nav-tab-active' : '' ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		return $tab;
	}

	/**
	 * The tab to show: the one asked for, else Results when a check exists, else Pages.
	 */
	private static function current(): string {
		$asked = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Reads which tab to show.
		if ( in_array( $asked, array( 'pages', 'results' ), true ) ) {
			return $asked;
		}
		return self::has_check() ? 'results' : 'pages';
	}

	/**
	 * Print the tab.
	 */
	public static function render(): void {
		$summary = Results::summary();
		if ( ! self::any_check( $summary['rows'] ) ) {
			$text = Results::has_before()
				? __( 'No check yet. Run your updates, then press Check now.', 'performant-visual-regression-testing' )
				: __( 'No Before yet. Take one while the site looks right, then check after your next update.', 'performant-visual-regression-testing' );
			echo '<p>' . esc_html( $text ) . '</p>';
			return;
		}
		if ( '' !== $summary['updates']['text'] ) {
			echo '<p class="perfvrt-updates">' . esc_html( $summary['updates']['text'] ) . '</p>';
		}
		echo '<table class="widefat striped perfvrt-results"><thead><tr>';
		foreach ( array( __( 'Address', 'performant-visual-regression-testing' ), __( 'Width', 'performant-visual-regression-testing' ), __( 'Result', 'performant-visual-regression-testing' ), __( 'Differences', 'performant-visual-regression-testing' ), __( 'Checked', 'performant-visual-regression-testing' ), '' ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $summary['rows'] as $row ) {
			self::row( $row );
		}
		echo '</tbody></table>';
	}

	/**
	 * One row of the list.
	 *
	 * @param array<string, mixed> $row A row from Results::summary().
	 */
	private static function row( array $row ): void {
		$width = 'phone' === $row['width'] ? __( 'Phone', 'performant-visual-regression-testing' ) : __( 'Desktop', 'performant-visual-regression-testing' );
		echo '<tr><td>' . esc_html( $row['url'] );
		if ( $row['edited'] ) {
			echo '<br>' . esc_html__( 'This page was edited after the Before was taken, so some changes are expected.', 'performant-visual-regression-testing' );
		}
		echo '</td><td>' . esc_html( $width ) . '</td>';
		if ( null === $row['result'] ) {
			echo '<td>' . esc_html__( 'Not checked yet', 'performant-visual-regression-testing' ) . '</td><td></td><td></td><td></td></tr>';
			return;
		}
		$when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $row['checked'] . ' UTC' ) );
		$link = admin_url( 'tools.php?page=' . Screen::SLUG . '&view=' . (int) $row['page_id'] . '-' . $row['width'] );
		echo '<td>' . esc_html( Status::label( $row['result'], $row['http_status'] ) ) . '</td>';
		echo '<td>' . esc_html( (string) $row['diff_count'] ) . '</td><td>' . esc_html( (string) $when ) . '</td>';
		echo '<td><a href="' . esc_url( $link ) . '">' . esc_html__( 'View', 'performant-visual-regression-testing' ) . '</a></td></tr>';
	}

	/**
	 * Whether any row has a result.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 */
	private static function any_check( array $rows ): bool {
		foreach ( $rows as $row ) {
			if ( null !== $row['result'] ) {
				return true;
			}
		}
		return false;
	}
}
