<?php
/**
 * The Results tab (SPEC F6): what was updated and the list of the last check.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Admin;

use Performant\VisualRegression\Results;
use Performant\VisualRegression\Runs;
use Performant\VisualRegression\Status;

/**
 * Prints the tab and the view of one result (`&view=<page id>-<width>`).
 */
final class ResultsTab {

	/**
	 * The summary read for this request. The screen is read-only, so it cannot go stale within one request;
	 * reading it once keeps the list query to one per render.
	 *
	 * @var array{rows: list<array<string, mixed>>, counts: array<string, int>, updates: array<string, mixed>}|null
	 */
	private static ?array $summary = null;

	/**
	 * The summary, read once per request.
	 *
	 * @return array{rows: list<array<string, mixed>>, counts: array<string, int>, updates: array<string, mixed>}
	 */
	private static function summary(): array {
		if ( null === self::$summary ) {
			self::$summary = Results::summary();
		}
		return self::$summary;
	}

	/**
	 * Forget the summary read so far (tests render more than once per process).
	 */
	public static function reset(): void {
		self::$summary = null;
	}

	/**
	 * Whether a check has been stored (the default tab is Results then).
	 */
	public static function has_check(): bool {
		return self::any_check( self::summary()['rows'] );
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
		$summary = self::summary();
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
		if ( null === Runs::active() ) {
			echo '<p><button type="button" class="button" data-perfvrt-accept="all">' . esc_html__( 'Accept all as the new Before', 'performant-visual-regression-testing' ) . '</button></p>';
		}
		echo '<div class="perfvrt-table"><table class="widefat striped perfvrt-results"><thead><tr>';
		foreach ( array( __( 'Address', 'performant-visual-regression-testing' ), __( 'Width', 'performant-visual-regression-testing' ), __( 'Result', 'performant-visual-regression-testing' ), __( 'Differences', 'performant-visual-regression-testing' ), __( 'Checked', 'performant-visual-regression-testing' ), '' ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $summary['rows'] as $row ) {
			self::row( $row );
		}
		echo '</tbody></table></div>';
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
		// The visible text stays "View" (SPEC F6). The hidden part gives each link its own name for screen readers.
		$name = sprintf(
			/* translators: 1: page address, 2: width label, for example "Phone". */
			__( '%1$s, %2$s', 'performant-visual-regression-testing' ),
			$row['url'],
			$width
		);
		echo '<td><a href="' . esc_url( $link ) . '">' . esc_html__( 'View', 'performant-visual-regression-testing' ) . '<span class="screen-reader-text"> ' . esc_html( $name ) . '</span></a></td></tr>';
	}

	/**
	 * Print the view of one result (F6), or "That result does not exist."
	 *
	 * @param string $view `<page id>-<width>`.
	 */
	public static function view( string $view ): void {
		$back   = '<p><a href="' . esc_url( admin_url( 'tools.php?page=' . Screen::SLUG . '&tab=results' ) ) . '">' . esc_html__( 'Back to results', 'performant-visual-regression-testing' ) . '</a></p>';
		$parts  = explode( '-', $view );
		$detail = 2 === count( $parts ) && ctype_digit( $parts[0] ) ? Results::detail( (int) $parts[0], $parts[1] ) : null;
		if ( null === $detail ) {
			echo '<p>' . esc_html__( 'That result does not exist.', 'performant-visual-regression-testing' ) . '</p>' . $back; // phpcs:ignore WordPress.Security.EscapeOutput -- Built above from escaped parts.
			return;
		}
		$width = 'phone' === $detail['width'] ? __( 'Phone', 'performant-visual-regression-testing' ) : __( 'Desktop', 'performant-visual-regression-testing' );
		echo '<h2>' . esc_html( $detail['url'] . ' (' . $width . ')' ) . '</h2>';
		if ( $detail['edited'] ) {
			echo '<p>' . esc_html__( 'This page was edited after the Before was taken, so some changes are expected.', 'performant-visual-regression-testing' ) . '</p>';
		}
		if ( null === $detail['result'] ) {
			echo '<p>' . esc_html__( 'Not checked yet', 'performant-visual-regression-testing' ) . '</p>' . $back; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		self::verdict( $detail );
		if ( null === Runs::active() ) {
			echo '<p><button type="button" class="button" data-perfvrt-accept="' . esc_attr( (string) $detail['page_id'] ) . '">' . esc_html__( 'Accept as the new Before', 'performant-visual-regression-testing' ) . '</button></p>';
		}
		self::differences( $detail );
		self::drawings( $detail );
		echo $back; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/**
	 * The label, the fix and the guide link.
	 *
	 * @param array<string, mixed> $detail From Results::detail().
	 */
	private static function verdict( array $detail ): void {
		$result = (string) $detail['result'];
		$status = $detail['http_status'];
		echo '<p><strong>' . esc_html( Status::label( $result, $status ) ) . '</strong></p>';
		$fix  = Status::fix( $result, $status );
		$more = Status::learn_more( $result );
		if ( '' !== $fix || '' !== $more ) {
			echo '<p>' . esc_html( $fix ) . ' ' . wp_kses( $more, array( 'a' => array_fill_keys( array( 'href', 'target', 'rel' ), true ) ) ) . '</p>';
		}
	}

	/**
	 * The numbered list, "and n more" and the truncated note.
	 *
	 * @param array<string, mixed> $detail From Results::detail().
	 */
	private static function differences( array $detail ): void {
		if ( array() !== $detail['diff'] ) {
			echo '<ol class="perfvrt-diff">';
			$idle = null === Runs::active();
			foreach ( $detail['diff'] as $diff ) {
				echo '<li>' . Results::line( (array) $diff ); // phpcs:ignore WordPress.Security.EscapeOutput -- Results::line() escapes.
				if ( $idle && ! empty( $diff['key'] ) ) {
					echo ' <button type="button" class="button-link" data-perfvrt-ignore="' . esc_attr( (string) $diff['key'] ) . '" data-perfvrt-for="' . esc_attr( (string) $detail['page_id'] ) . '">' . esc_html__( 'Ignore this part', 'performant-visual-regression-testing' ) . '</button>';
				}
				echo '</li>';
			}
			echo '</ol>';
			$more = (int) $detail['diff_count'] - count( $detail['diff'] );
			if ( $more > 0 ) {
				/* translators: %d: how many more differences there are than listed. */
				echo '<p>' . esc_html( sprintf( __( 'and %d more', 'performant-visual-regression-testing' ), $more ) ) . '</p>';
			}
		}
		if ( is_array( $detail['now'] ) && ! empty( $detail['now']['truncated'] ) ) {
			echo '<p>' . esc_html__( 'Only the first 1,500 parts of this page are compared.', 'performant-visual-regression-testing' ) . '</p>';
		}
	}

	/**
	 * The two canvases for assets/map.js, or "Nothing was captured." on a side with no capture.
	 *
	 * @param array<string, mixed> $detail From Results::detail().
	 */
	private static function drawings( array $detail ): void {
		$sides = array(
			'before' => __( 'Before', 'performant-visual-regression-testing' ),
			'now'    => __( 'Now', 'performant-visual-regression-testing' ),
		);
		echo '<div class="perfvrt-maps">';
		foreach ( $sides as $side => $title ) {
			echo '<div><h3>' . esc_html( $title ) . '</h3>';
			if ( null === $detail[ $side ] ) {
				echo '<p>' . esc_html__( 'Nothing was captured.', 'performant-visual-regression-testing' ) . '</p>';
			} else {
				echo '<canvas class="perfvrt-map" data-perfvrt-map="' . esc_attr( $side ) . '" data-perfvrt-page="' . esc_attr( (string) $detail['page_id'] ) . '" data-perfvrt-width="' . esc_attr( (string) $detail['width'] ) . '"></canvas>';
			}
			echo '</div>';
		}
		echo '</div>';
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
