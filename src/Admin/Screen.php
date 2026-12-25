<?php
/**
 * The admin screen: Tools → Visual Regression Testing (SPEC F7), with its Pages tab (F1, F4).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Admin;

use Performant\VisualRegression\CaptureStore;
use Performant\VisualRegression\Lifecycle;
use Performant\VisualRegression\Pages;
use Performant\VisualRegression\Results;
use Performant\VisualRegression\Rest;
use Performant\VisualRegression\Runs;
use Performant\VisualRegression\Status;
use Performant\VisualRegression\Widths;

/**
 * Renders the screen on the server; every action is a call to a REST route from assets/screen.js.
 */
final class Screen {

	public const SLUG = 'performant-visual-regression-testing';

	/**
	 * The hook suffix add_management_page() returned.
	 *
	 * @var string|false
	 */
	private static $hook = false;

	/**
	 * Hook the menu and the assets.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Add the one entry under Tools.
	 */
	public static function add_menu(): void {
		$title      = __( 'Visual Regression Testing', 'performant-visual-regression-testing' );
		self::$hook = add_management_page( $title, $title, (string) apply_filters( 'perfvrt_capability', 'manage_options' ), self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Load the screen's script and style on this screen only.
	 *
	 * @param string $hook_suffix The current admin page.
	 */
	public static function enqueue( string $hook_suffix ): void {
		if ( false === self::$hook || $hook_suffix !== self::$hook ) {
			return;
		}
		$url = plugins_url( 'assets/', PERFVRT_FILE );
		wp_enqueue_style( 'perfvrt-screen', $url . 'screen.css', array(), PERFVRT_VERSION );
		wp_enqueue_script( 'perfvrt-screen', $url . 'screen.js', array( 'wp-api-fetch' ), PERFVRT_VERSION, true );
		self::enqueue_runner( $url );
		if ( isset( $_GET['view'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- Only chooses which script to load.
			wp_enqueue_script( 'perfvrt-map', $url . 'map.js', array( 'wp-api-fetch', 'wp-i18n' ), PERFVRT_VERSION, true );
			wp_set_script_translations( 'perfvrt-map', 'performant-visual-regression-testing' );
		}
		wp_localize_script(
			'perfvrt-screen',
			'perfvrtScreen',
			array(
				'namespace' => Rest::NAMESPACE,
				/* translators: %s: the address of the page. */
				'confirm'   => __( 'Stop watching %s? Its Before and results are deleted.', 'performant-visual-regression-testing' ),
				'failed'    => __( 'That did not work. Reload the screen and try again.', 'performant-visual-regression-testing' ),
				'suggest'   => array(
					'empty' => __( 'Nothing to suggest: every public page of this site that we found is already watched.', 'performant-visual-regression-testing' ),
					/* translators: %s: the error. */
					'error' => __( 'Suggestions could not be loaded: %s.', 'performant-visual-regression-testing' ),
					/* translators: %d: the most pages that can be watched. */
					'cap'   => __( '%d pages is the limit. Remove one first.', 'performant-visual-regression-testing' ),
					'add'   => __( 'Add', 'performant-visual-regression-testing' ),
					'retry' => __( 'Retry', 'performant-visual-regression-testing' ),
					'cap_n' => Pages::max_pages(),
				),
			)
		);
	}

	/**
	 * The run loop and the collector it reads pages with (SPEC F3), on this screen only.
	 *
	 * @param string $url The assets folder's address.
	 */
	private static function enqueue_runner( string $url ): void {
		wp_enqueue_script( 'perfvrt-collector', $url . 'collector.js', array(), PERFVRT_VERSION, true );
		wp_enqueue_script( 'perfvrt-frame', $url . 'frame.js', array( 'perfvrt-collector' ), PERFVRT_VERSION, true );
		wp_enqueue_script( 'perfvrt-runner', $url . 'runner.js', array( 'perfvrt-frame', 'perfvrt-collector', 'wp-api-fetch', 'wp-i18n' ), PERFVRT_VERSION, true );
		wp_set_script_translations( 'perfvrt-runner', 'performant-visual-regression-testing' );
		wp_add_inline_script( 'perfvrt-runner', 'window.perfvrtRunner = ' . wp_json_encode( self::runner_settings() ) . ';', 'before' );
	}

	/**
	 * What the runner needs: the dashboard's origin and F3's three waits, in seconds, each clamped to 1–120.
	 *
	 * @return array<string, mixed>
	 */
	public static function runner_settings(): array {
		$timeouts = array(
			'precheck' => 30,
			'load'     => 30,
			'settle'   => 10,
		);
		$filtered = apply_filters( 'perfvrt_timeouts', $timeouts );
		$filtered = is_array( $filtered ) ? $filtered : array();
		foreach ( $timeouts as $name => $default ) {
			$value             = isset( $filtered[ $name ] ) && is_numeric( $filtered[ $name ] ) ? (int) $filtered[ $name ] : $default;
			$timeouts[ $name ] = max( 1, min( 120, $value ) );
		}
		$parts  = wp_parse_url( admin_url() );
		$parts  = is_array( $parts ) ? $parts : array();
		$origin = ( $parts['scheme'] ?? 'http' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		return array(
			'namespace' => Rest::NAMESPACE,
			'origin'    => $origin,
			'timeouts'  => $timeouts,
		);
	}

	/**
	 * Print the screen.
	 */
	public static function render(): void {
		Lifecycle::ensure_site();
		Runs::discard_expired();
		$run = Runs::active();

		echo '<div class="wrap perfvrt-screen"><h1>' . esc_html__( 'Visual Regression Testing', 'performant-visual-regression-testing' ) . '</h1>';
		echo '<p>' . esc_html__( 'This is a layout check. It compares where each part of a page sits, its size, colours and fonts, and what failed to load. It does not compare the content of images, video, maps or drawings.', 'performant-visual-regression-testing' ) . '</p>';
		$rows = CaptureStore::rows(); // One read for the header and the diagnostics block.
		self::header( $rows );
		echo '<noscript><p>' . esc_html__( 'Checks and the buttons on this screen need JavaScript. You can still read the last results.', 'performant-visual-regression-testing' ) . '</p></noscript>';
		self::actions( $run );
		if ( isset( $_GET['view'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- Reads which result to show.
			ResultsTab::view( sanitize_text_field( wp_unslash( $_GET['view'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
			echo '</div>';
			return;
		}
		$tab = ResultsTab::nav();
		'results' === $tab ? ResultsTab::render() : self::pages_tab( $run );
		self::foot( $run );
		self::diagnostics( $rows );
		echo '</div>';
	}

	/**
	 * Copy diagnostics (F7, CORE C8): a read-only block to paste into a support request. Changes nothing, sends nothing.
	 *
	 * @param array<int, array<string, mixed>> $rows The capture rows.
	 */
	private static function diagnostics( array $rows ): void {
		echo '<details class="perfvrt-diagnostics"><summary>' . esc_html__( 'Diagnostics for support', 'performant-visual-regression-testing' ) . '</summary>';
		echo '<p><label for="perfvrt-diagnostics">' . esc_html__( 'Copy this block into your support request.', 'performant-visual-regression-testing' ) . '</label></p>';
		echo '<p><textarea id="perfvrt-diagnostics" class="large-text code" rows="12" readonly>' . esc_textarea( Status::diagnostics_text( $rows ) ) . '</textarea></p>';
		echo '<p><button type="button" class="button" hidden data-perfvrt-copy data-copied="' . esc_attr__( 'Copied.', 'performant-visual-regression-testing' ) . '" data-select="' . esc_attr__( 'Select the text and copy it.', 'performant-visual-regression-testing' ) . '">' . esc_html__( 'Copy diagnostics', 'performant-visual-regression-testing' ) . '</button> ';
		echo '<span id="perfvrt-copy-status" role="status" aria-live="polite"></span></p></details>';
	}

	/**
	 * The foot of both tabs (F7): the widths in use and "Keep data". Saved on change; hidden during a run.
	 *
	 * @param array<string, mixed>|null $run The active run.
	 */
	private static function foot( ?array $run ): void {
		if ( null !== $run ) {
			return;
		}
		$use    = array_keys( Runs::widths() );
		$px     = Runs::sizes();
		$labels = array(
			/* translators: %d: width in pixels. */
			'desktop' => __( 'Desktop, %d pixels', 'performant-visual-regression-testing' ),
			/* translators: %d: width in pixels. */
			'tablet'  => __( 'Tablet, %d pixels', 'performant-visual-regression-testing' ),
			/* translators: %d: width in pixels. */
			'phone'   => __( 'Phone, %d pixels', 'performant-visual-regression-testing' ),
		);
		echo '<fieldset class="perfvrt-foot"><legend>' . esc_html__( 'Widths', 'performant-visual-regression-testing' ) . '</legend>';
		foreach ( $labels as $width => $label ) {
			$only = array( $width ) === $use;
			$size = $px[ $width ];
			echo '<label><input type="checkbox" data-perfvrt-width="' . esc_attr( $width ) . '"' . checked( in_array( $width, $use, true ), true, false ) . ( $only ? ' disabled aria-describedby="perfvrt-width-reason"' : '' ) . ' /> ' . esc_html( sprintf( $label, $size ) ) . '</label> ';
		}
		if ( 1 === count( $use ) ) {
			echo '<span id="perfvrt-width-reason">' . esc_html__( 'At least one width stays on.', 'performant-visual-regression-testing' ) . '</span>';
		}
		echo '</fieldset>';
		echo '<p><label><input type="checkbox" data-perfvrt-keep' . checked( (bool) get_option( 'perfvrt_keep_data' ), true, false ) . ' /> ' . esc_html__( 'Keep data when the plugin is deleted', 'performant-visual-regression-testing' ) . '</label></p>';
		echo '<p id="perfvrt-foot-error" class="perfvrt-error" role="alert"></p>';
	}

	/**
	 * The status header (F7): one coloured line, WordPress's own notice classes.
	 *
	 * @param array<int, array<string, mixed>> $rows The capture rows.
	 */
	private static function header( array $rows ): void {
		$header  = Status::header( $rows );
		$classes = array(
			'red'   => 'notice-error',
			'amber' => 'notice-warning',
			'green' => 'notice-success',
			'grey'  => 'notice-info',
		);
		echo '<p class="notice inline ' . esc_attr( $classes[ $header['colour'] ] ?? 'notice-info' ) . ' perfvrt-status" data-perfvrt-status="' . esc_attr( $header['colour'] ) . '">' . esc_html( $header['text'] ) . '</p>';
	}

	/**
	 * The top buttons, or the busy message.
	 *
	 * @param array<string, mixed>|null $run The active run.
	 */
	private static function actions( ?array $run ): void {
		if ( null !== $run ) {
			self::busy( $run );
		} else {
			echo '<p><button type="button" class="button button-primary" data-perfvrt-run="before">' . esc_html__( 'Take the Before', 'performant-visual-regression-testing' ) . '</button> ';
			self::check_button();
			echo '<a class="button" href="' . esc_url( admin_url( 'update-core.php' ) ) . '">' . esc_html__( 'Go to Updates', 'performant-visual-regression-testing' ) . '</a></p>';
		}
	}

	/**
	 * "Check now" (F5): disabled, with the reason, while no width in use has an `ok` Before.
	 */
	private static function check_button(): void {
		$ready = Results::has_before();
		$label = esc_html__( 'Check now', 'performant-visual-regression-testing' );
		if ( $ready ) {
			echo '<button type="button" class="button button-primary" data-perfvrt-run="check">' . $label . '</button> '; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		echo '<button type="button" class="button button-primary" data-perfvrt-run="check" disabled aria-describedby="perfvrt-check-reason">' . $label . '</button> '; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<span id="perfvrt-check-reason">' . esc_html__( 'Take the Before first.', 'performant-visual-regression-testing' ) . '</span> ';
	}

	/**
	 * F4's message for a run that is going on, with its cancel button.
	 *
	 * @param array<string, mixed> $run The active run.
	 */
	private static function busy( array $run ): void {
		$user = get_userdata( (int) $run['user'] );
		$name = $user ? $user->display_name : '';
		$time = wp_date( get_option( 'time_format' ), (int) $run['started'] );
		echo '<div class="notice notice-warning inline perfvrt-busy"><p>';
		/* translators: 1: the name of the user who started the run, 2: the time it started. */
		echo esc_html( sprintf( __( 'A run started by %1$s at %2$s is in progress.', 'performant-visual-regression-testing' ), $name, (string) $time ) );
		echo ' <button type="button" class="button" data-perfvrt-cancel>' . esc_html__( 'Cancel that run', 'performant-visual-regression-testing' ) . '</button></p></div>';
	}

	/**
	 * The Pages tab.
	 *
	 * @param array<string, mixed>|null $run The active run.
	 */
	private static function pages_tab( ?array $run ): void {
		$pages = Pages::all();
		$busy  = null !== $run;
		if ( array() === $pages ) {
			echo '<p>' . esc_html__( 'No pages are watched. Add your home page or any other address on this site.', 'performant-visual-regression-testing' ) . '</p>';
		} else {
			self::table( $pages, $busy );
		}
		if ( ! $busy ) {
			self::add_form();
		}
	}

	/**
	 * The list of watched pages.
	 *
	 * @param array<int, array<string, mixed>> $pages The pages.
	 * @param bool                             $busy  Whether a run is going on.
	 */
	private static function table( array $pages, bool $busy ): void {
		$before = self::before_rows();
		echo '<div class="perfvrt-table"><table class="widefat striped perfvrt-pages"><thead><tr><th>' . esc_html__( 'Page', 'performant-visual-regression-testing' ) . '</th><th>' . esc_html__( 'Before', 'performant-visual-regression-testing' ) . '</th><th>' . esc_html__( 'Ignored', 'performant-visual-regression-testing' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $pages as $page ) {
			$id      = (int) $page['id'];
			$ignored = count( Pages::ignore_list( $page ) );
			echo '<tr><td><a href="' . esc_url( $page['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $page['url'] ) . '</a>';
			self::widths_line( $page, $busy );
			echo '</td>';
			$use = Widths::for_page( $page );
			echo '<td>' . wp_kses( self::before_cell( $before[ $id ] ?? array(), $use ), array( 'br' => array() ) ) . '</td>';
			/* translators: %d: the number of ignored parts. */
			echo '<td>' . esc_html( sprintf( __( '%d ignored', 'performant-visual-regression-testing' ), $ignored ) );
			if ( ! $busy ) {
				self::ignored_parts( $page );
			}
			echo '</td><td>';
			if ( ! $busy ) {
				echo '<button type="button" class="button" data-perfvrt-run="before" data-perfvrt-page="' . esc_attr( (string) $id ) . '">' . esc_html__( 'Take Before', 'performant-visual-regression-testing' ) . '</button> ';
				echo '<button type="button" class="button-link-delete button-link" data-perfvrt-remove="' . esc_attr( (string) $id ) . '" data-perfvrt-url="' . esc_attr( $page['url'] ) . '">' . esc_html__( 'Remove', 'performant-visual-regression-testing' ) . '</button>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * A page's "Widths:" line (F9) and, outside a run, its "Change" control (needs JavaScript).
	 *
	 * @param array<string, mixed> $page The page.
	 * @param bool                 $busy Whether a run is going on.
	 */
	private static function widths_line( array $page, bool $busy ): void {
		$id  = (int) $page['id'];
		$own = Widths::own( $page );
		$use = Widths::for_page( $page );
		$now = array() === $own
			? __( 'Same as the site', 'performant-visual-regression-testing' )
			: implode( ', ', array_map( array( Widths::class, 'label' ), $own ) );
		/* translators: %s: "Same as the site" or the names of the widths. */
		echo '<br>' . esc_html( sprintf( __( 'Widths: %s', 'performant-visual-regression-testing' ), $now ) );
		if ( $busy ) {
			return;
		}
		$box = 'perfvrt-widths-' . $id;
		echo ' <button type="button" class="button-link" aria-expanded="false" aria-controls="' . esc_attr( $box ) . '" data-perfvrt-widths-toggle>' . esc_html__( 'Change', 'performant-visual-regression-testing' ) . '</button>';
		echo '<fieldset id="' . esc_attr( $box ) . '" class="perfvrt-page-widths" data-perfvrt-page-widths="' . esc_attr( (string) $id ) . '" hidden><legend>' . esc_html__( 'Widths for this page', 'performant-visual-regression-testing' ) . '</legend>';
		$px = Runs::sizes();
		foreach ( Widths::ALL as $width ) {
			$only = array( $width ) === $use;
			/* translators: 1: Desktop, Tablet or Phone, 2: width in pixels. */
			$text = sprintf( __( '%1$s, %2$d pixels', 'performant-visual-regression-testing' ), Widths::label( $width ), $px[ $width ] );
			echo '<label><input type="checkbox" data-perfvrt-page-width="' . esc_attr( $width ) . '"' . checked( in_array( $width, $use, true ), true, false ) . ( $only ? ' disabled aria-describedby="' . esc_attr( $box ) . '-reason"' : '' ) . ' /> ' . esc_html( $text ) . '</label> ';
		}
		if ( 1 === count( $use ) ) {
			echo '<span id="' . esc_attr( $box ) . '-reason">' . esc_html__( 'At least one width stays on.', 'performant-visual-regression-testing' ) . '</span> ';
		}
		echo '<button type="button" class="button" data-perfvrt-widths-site>' . esc_html__( "Use the site's widths", 'performant-visual-regression-testing' ) . '</button>';
		echo '<span class="perfvrt-error" role="alert"></span></fieldset>';
	}

	/**
	 * "Ignored parts:" with each name and its "Stop ignoring" button.
	 *
	 * @param array<string, mixed> $page The page.
	 */
	private static function ignored_parts( array $page ): void {
		$list = Pages::ignore_list( $page );
		if ( array() === $list ) {
			return;
		}
		echo '<br>' . esc_html__( 'Ignored parts:', 'performant-visual-regression-testing' ) . '<ul class="perfvrt-ignored">';
		foreach ( $list as $entry ) {
			echo '<li>' . esc_html( $entry['name'] ) . ' <button type="button" class="button-link" data-perfvrt-unignore="' . esc_attr( $entry['key'] ) . '" data-perfvrt-for="' . esc_attr( (string) $page['id'] ) . '">' . esc_html__( 'Stop ignoring', 'performant-visual-regression-testing' ) . '</button></li>';
		}
		echo '</ul>';
	}

	/**
	 * The Add field and button.
	 */
	private static function add_form(): void {
		echo '<p class="perfvrt-add"><label for="perfvrt-url">' . esc_html__( 'Page address', 'performant-visual-regression-testing' ) . '</label> ';
		echo '<input type="url" id="perfvrt-url" class="regular-text" aria-describedby="perfvrt-url-error" /> ';
		echo '<button type="button" class="button" data-perfvrt-add>' . esc_html__( 'Add', 'performant-visual-regression-testing' ) . '</button></p>';
		echo '<p id="perfvrt-url-error" class="perfvrt-error" role="alert"></p>';
		// F10: shown by the script; nothing is read until it is pressed.
		echo '<p><button type="button" class="button button-secondary" data-perfvrt-suggest hidden>' . esc_html__( 'Suggest pages', 'performant-visual-regression-testing' ) . '</button></p>';
		echo '<div id="perfvrt-suggestions" class="perfvrt-suggestions"><p id="perfvrt-suggest-status" aria-live="polite"></p><ul></ul></div>';
	}

	/**
	 * The `before` rows of the widths in use, by page id (one query, no capture data).
	 *
	 * @return array<int, array<string, array<string, mixed>>> Page id → width → row.
	 */
	private static function before_rows(): array {
		$use = Results::page_widths();
		$out = array();
		foreach ( CaptureStore::rows( array( 'kind' => 'before' ) ) as $row ) {
			if ( in_array( $row['width'], $use[ (int) $row['page_id'] ] ?? array(), true ) ) {
				$out[ (int) $row['page_id'] ][ $row['width'] ] = $row;
			}
		}
		return $out;
	}

	/**
	 * F4's line for one page's Before.
	 *
	 * @param array<string, array<string, mixed>> $rows The page's rows by width.
	 * @param string[]                            $widths The widths in use for the page.
	 * @return string Text with at most a <br> in it; escape before printing.
	 */
	private static function before_cell( array $rows, array $widths ): string {
		$none = esc_html__( 'No Before yet', 'performant-visual-regression-testing' );
		if ( array() === $rows ) {
			return $none;
		}
		foreach ( array( 'unreachable', 'http_error', 'timeout', 'blocked', 'off_site', 'redirected', 'not_marked', 'rejected' ) as $state ) {
			foreach ( $rows as $width => $row ) {
				if ( $state === $row['state'] ) {
					$status = isset( $row['http_status'] ) ? (int) $row['http_status'] : null;
					$prefix = Widths::label( $width );
					return esc_html( $prefix . ': ' . Status::label( $state, $status ) ) . '<br>' . esc_html( Status::fix( $state, $status ) );
				}
			}
		}
		$oldest = min( array_map( static fn( $row ) => (int) strtotime( $row['taken'] . ' UTC' ), $rows ) );
		/* translators: %s: the date and time the Before was taken. */
		$text  = sprintf( __( 'Before taken %s', 'performant-visual-regression-testing' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $oldest ) );
		$names = implode( ', ', array_map( array( Widths::class, 'label' ), $widths ) );
		return esc_html( $text . ' (' . $names . ')' ) . self::skipped_note( $rows );
	}

	/**
	 * The "parts change by themselves" note, from the row with the larger `skipped`.
	 *
	 * @param array<string, array<string, mixed>> $rows The page's rows by width.
	 */
	private static function skipped_note( array $rows ): string {
		$top = null;
		foreach ( $rows as $row ) {
			if ( null === $top || (int) $row['skipped'] > (int) $top['skipped'] ) {
				$top = $row;
			}
		}
		$n = null === $top ? 0 : (int) $top['skipped'];
		$m = null === $top ? 0 : (int) $top['parts'];
		if ( $n <= 0 ) {
			return '';
		}
		if ( $n > $m / 2 ) {
			return '<br>' . esc_html__( 'Most of this page changes by itself, so a check can tell you little about it.', 'performant-visual-regression-testing' );
		}
		/* translators: 1: parts that change by themselves, 2: all parts of the page. */
		return '<br>' . esc_html( sprintf( __( '%1$d of %2$d parts change by themselves and are left out', 'performant-visual-regression-testing' ), $n, $m ) );
	}
}
