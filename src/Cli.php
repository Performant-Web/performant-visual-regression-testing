<?php
/**
 * WP-CLI commands (SPEC F7): `wp performant-vrt pages|results|status`.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

use WP_Error;

/**
 * Each command is a public method returning code, lines and optional rows, so PHPUnit runs without WP-CLI.
 * The shell user counts as the owner, so no capability is checked. No command runs a check.
 */
final class Cli {

	private const FORMATS = array( 'table', 'json', 'csv' );

	/**
	 * Register the command, only under WP-CLI.
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'performant-vrt', self::class );
		}
	}

	/**
	 * Manage watched pages: list, add <url>, remove <id>, widths <id> <list|site>.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, add, remove or widths.
	 *
	 * [<value>]
	 * : The address (add), or the id (remove and widths).
	 *
	 * [<list>]
	 * : widths only: comma list of desktop, tablet and phone, or site.
	 *
	 * [--format=<format>]
	 * : table, json or csv (list only).
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Flags.
	 */
	public function pages( array $args, array $assoc = array() ): void {
		$action = $args[0] ?? '';
		$value  = $args[1] ?? '';
		if ( 'list' === $action ) {
			$result = $this->pages_list( (string) ( $assoc['format'] ?? 'table' ) );
		} elseif ( 'add' === $action ) {
			$result = $this->pages_add( $value );
		} elseif ( 'remove' === $action ) {
			$result = $this->pages_remove( $value );
		} elseif ( 'widths' === $action ) {
			$result = $this->pages_widths( $value, (string) ( $args[2] ?? '' ) );
		} else {
			$result = array(
				'code'  => 2,
				'lines' => array( 'Use: pages list, pages add <url>, pages remove <id> or pages widths <id> <list|site>.' ),
			);
		}
		$this->finish( $result, array( 'id', 'url', 'post_id', 'ignored', 'before_taken', 'widths' ), (string) ( $assoc['format'] ?? 'table' ) );
	}

	/**
	 * Show the last check, one row per page and width.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 *
	 * @param array<int, string>   $args  Unused.
	 * @param array<string, mixed> $assoc Flags.
	 */
	public function results( array $args = array(), array $assoc = array() ): void {
		unset( $args );
		$format = (string) ( $assoc['format'] ?? 'table' );
		$this->finish( $this->results_run( $format ), array( 'page_id', 'url', 'width', 'result', 'differences', 'checked' ), $format );
	}

	/**
	 * Show the status header.
	 *
	 * @param array<int, string>   $args  Unused.
	 * @param array<string, mixed> $assoc Unused.
	 */
	public function status( array $args = array(), array $assoc = array() ): void {
		unset( $args, $assoc );
		$this->finish( $this->status_run(), array(), 'table' );
	}

	/**
	 * `pages list`.
	 *
	 * @param string $format table, json or csv.
	 * @return array{code: int, lines: list<string>, rows?: list<array<string, mixed>>}
	 */
	public function pages_list( string $format = 'table' ): array {
		$fail = $this->start( $format );
		if ( null !== $fail ) {
			return $fail;
		}
		$pages = Pages::all();
		if ( array() === $pages ) {
			return $this->empty_list( $format, 'No pages are watched.' );
		}
		$firsts = $this->before_taken();
		$rows   = array();
		foreach ( $pages as $page ) {
			$id     = (int) $page['id'];
			$rows[] = array(
				'id'           => $id,
				'url'          => (string) $page['url'],
				'post_id'      => (int) ( $page['post_id'] ?? 0 ),
				'ignored'      => count( Pages::ignore_list( $page ) ),
				'before_taken' => $firsts[ $id ] ?? '',
				'widths'       => $this->widths_text( $page ),
			);
		}
		return array(
			'code'  => 0,
			'lines' => array(),
			'rows'  => $rows,
		);
	}

	/**
	 * `pages add <url>`.
	 *
	 * @param string $url The address.
	 * @return array{code: int, lines: list<string>}
	 */
	public function pages_add( string $url ): array {
		$fail = $this->start( 'table' ) ?? $this->busy();
		if ( null !== $fail ) {
			return $fail;
		}
		$page = Pages::add( $url );
		if ( $page instanceof WP_Error ) {
			return $this->failed( $page, 2 );
		}
		/* translators: 1: the address, 2: the page id. */
		return $this->done( sprintf( __( 'Watching %1$s (id %2$d).', 'performant-visual-regression-testing' ), $page['url'], $page['id'] ) );
	}

	/**
	 * `pages remove <id>`.
	 *
	 * @param string $id The page id.
	 * @return array{code: int, lines: list<string>}
	 */
	public function pages_remove( string $id ): array {
		$fail = $this->start( 'table' ) ?? $this->busy();
		if ( null !== $fail ) {
			return $fail;
		}
		$number = (int) $id;
		if ( null === Pages::get( $number ) ) {
			/* translators: %s: the page id. */
			return $this->fail( sprintf( __( 'No watched page has id %s.', 'performant-visual-regression-testing' ), $id ), 2 );
		}
		$done = Pages::remove( $number );
		if ( $done instanceof WP_Error ) {
			return $this->failed( $done, 1 );
		}
		/* translators: %d: the page id. */
		return $this->done( sprintf( __( 'Removed page %d.', 'performant-visual-regression-testing' ), $number ) );
	}

	/**
	 * `pages widths <id> <list|site>` (F9). `site` takes the page back to the site's widths.
	 *
	 * @param string $id   The page id.
	 * @param string $spec A comma list of width names, or `site`.
	 * @return array{code: int, lines: list<string>}
	 */
	public function pages_widths( string $id, string $spec ): array {
		$fail = $this->start( 'table' ) ?? $this->busy();
		if ( null !== $fail ) {
			return $fail;
		}
		$names = $this->width_names( $spec );
		if ( $names instanceof WP_Error ) {
			return $this->failed( $names, 2 );
		}
		$saved = Pages::set_widths( (int) $id, $names );
		if ( $saved instanceof WP_Error ) {
			return $this->failed( $saved, 2 );
		}
		/* translators: 1: the page id, 2: the widths the page uses: site, or a comma list. */
		return $this->done( sprintf( __( 'Success: page %1$d uses %2$s.', 'performant-visual-regression-testing' ), (int) $saved['id'], $this->widths_text( $saved ) ) );
	}

	/**
	 * The width names in a `<list>` argument, or null for `site`.
	 *
	 * @param string $spec The argument.
	 * @return string[]|null|WP_Error
	 */
	private function width_names( string $spec ) {
		if ( 'site' === $spec ) {
			return null;
		}
		$names = array_values(
			array_filter(
				array_map( 'trim', explode( ',', $spec ) ),
				static function ( string $name ): bool {
					return '' !== $name;
				}
			)
		);
		foreach ( $names as $name ) {
			if ( ! in_array( $name, Widths::ALL, true ) ) {
				/* translators: %s: the width name asked for. */
				return new WP_Error( 'perfvrt_bad_width', sprintf( __( 'Unknown width: %s.', 'performant-visual-regression-testing' ), $name ) );
			}
		}
		if ( array() === $names ) {
			return new WP_Error( 'perfvrt_bad_width', __( 'Give at least one width (desktop, tablet or phone), or site.', 'performant-visual-regression-testing' ) );
		}
		return $names;
	}

	/**
	 * A page's widths as the list shows them: `site`, or its own list as a comma list in ALL order.
	 *
	 * @param array<string, mixed> $page The page record.
	 */
	private function widths_text( array $page ): string {
		$own = Widths::own( $page );
		return array() === $own ? 'site' : implode( ',', $own );
	}

	/**
	 * `results`.
	 *
	 * @param string $format table, json or csv.
	 * @return array{code: int, lines: list<string>, rows?: list<array<string, mixed>>}
	 */
	public function results_run( string $format = 'table' ): array {
		$fail = $this->start( $format );
		if ( null !== $fail ) {
			return $fail;
		}
		$rows = array();
		foreach ( Results::summary()['rows'] as $row ) {
			if ( null === $row['result'] ) {
				continue;
			}
			$rows[] = array(
				'page_id'     => $row['page_id'],
				'url'         => $row['url'],
				'width'       => $row['width'],
				'result'      => $row['result'],
				'differences' => $row['diff_count'],
				'checked'     => $row['checked'],
			);
		}
		if ( array() === $rows ) {
			return $this->empty_list( $format, 'No check yet.' );
		}
		return array(
			'code'  => 0,
			'lines' => array(),
			'rows'  => $rows,
		);
	}

	/**
	 * `status`.
	 *
	 * @return array{code: int, lines: list<string>}
	 */
	public function status_run(): array {
		$fail = $this->start( 'table' );
		if ( null !== $fail ) {
			return $fail;
		}
		$header = Status::header();
		return array(
			'code'  => 0,
			'lines' => array(
				$header['colour'] . ': ' . $header['text'],
				__( 'Checks run from the dashboard, in a browser.', 'performant-visual-regression-testing' ),
			),
		);
	}

	/**
	 * A list with nothing in it. A table gets the plain line; a machine format gets an
	 * empty row set, so a script reads [] (JSON) or the header row (CSV), not text.
	 *
	 * @param string $format table, json or csv.
	 * @param string $line   The plain line for a table.
	 * @return array{code: int, lines: list<string>, rows?: list<array<string, mixed>>}
	 */
	private function empty_list( string $format, string $line ): array {
		if ( 'table' === $format ) {
			return array(
				'code'  => 0,
				'lines' => array( $line ),
			);
		}
		return array(
			'code'  => 0,
			'lines' => array(),
			'rows'  => array(),
		);
	}

	/**
	 * Common start: a known format, and the site's table exists.
	 *
	 * @param string $format The requested format.
	 * @return array{code: int, lines: list<string>}|null A failure, or null to go on.
	 */
	private function start( string $format ): ?array {
		if ( ! in_array( $format, self::FORMATS, true ) ) {
			/* translators: %s: the format asked for. */
			return $this->fail( sprintf( __( 'Unknown format: %s.', 'performant-visual-regression-testing' ), $format ), 2 );
		}
		Lifecycle::ensure_site();
		$state = get_option( 'perfvrt_state', array() );
		if ( is_array( $state ) && ! empty( $state['table_error'] ) ) {
			return $this->fail( (string) $state['table_error'], 1 );
		}
		return null;
	}

	/**
	 * F4's message while a run is active.
	 *
	 * @return array{code: int, lines: list<string>}|null
	 */
	private function busy(): ?array {
		$run = Runs::active();
		if ( null === $run ) {
			return null;
		}
		$user = get_userdata( (int) $run['user'] );
		$name = $user ? $user->display_name : '';
		$time = wp_date( get_option( 'time_format' ), (int) $run['started'] );
		/* translators: 1: the name of the user who started the run, 2: the time it started. */
		return $this->fail( sprintf( __( 'A run started by %1$s at %2$s is in progress.', 'performant-visual-regression-testing' ), $name, (string) $time ), 1 );
	}

	/**
	 * Oldest `ok` Before's `taken` per page, in the widths in use.
	 *
	 * @return array<int, string>
	 */
	private function before_taken(): array {
		$use   = Results::page_widths();
		$taken = array();
		foreach ( CaptureStore::rows( array( 'kind' => 'before' ) ) as $row ) {
			if ( 'ok' !== $row['state'] || ! in_array( $row['width'], $use[ (int) $row['page_id'] ] ?? array(), true ) ) {
				continue;
			}
			$id = (int) $row['page_id'];
			if ( ! isset( $taken[ $id ] ) || $row['taken'] < $taken[ $id ] ) {
				$taken[ $id ] = (string) $row['taken'];
			}
		}
		return $taken;
	}

	/**
	 * A success result.
	 *
	 * @param string $line The message.
	 * @return array{code: int, lines: list<string>}
	 */
	private function done( string $line ): array {
		return array(
			'code'  => 0,
			'lines' => array( $line ),
		);
	}

	/**
	 * A failure result.
	 *
	 * @param string $line The message.
	 * @param int    $code Exit code.
	 * @return array{code: int, lines: list<string>}
	 */
	private function fail( string $line, int $code ): array {
		return array(
			'code'  => $code,
			'lines' => array( $line ),
		);
	}

	/**
	 * A failure result from a WP_Error.
	 *
	 * @param WP_Error $error The error.
	 * @param int      $code  Exit code.
	 * @return array{code: int, lines: list<string>}
	 */
	private function failed( WP_Error $error, int $code ): array {
		return $this->fail( $error->get_error_message(), $code );
	}

	/**
	 * Print a result and exit with its code.
	 *
	 * @param array<string, mixed> $result  The result: code, lines, optional rows.
	 * @param string[]             $columns Row columns.
	 * @param string               $format  Output format.
	 */
	private function finish( array $result, array $columns, string $format ): void {
		if ( ! class_exists( '\WP_CLI' ) ) {
			return;
		}
		if ( $result['code'] > 0 ) {
			foreach ( $result['lines'] as $line ) {
				\WP_CLI::line( $line );
			}
			\WP_CLI::halt( $result['code'] );
			return;
		}
		foreach ( $result['lines'] as $line ) {
			\WP_CLI::line( $line );
		}
		// Machine formats still reach the formatter when empty: JSON prints [], CSV the header row.
		if ( isset( $result['rows'] ) ) {
			// @phpstan-ignore-next-line argument.type
			call_user_func( '\WP_CLI\Utils\format_items', $format, $result['rows'], $columns );
		}
	}
}
