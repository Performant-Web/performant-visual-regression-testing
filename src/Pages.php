<?php
/**
 * Watched pages: the list, address checks, add and remove (SPEC §8 F1, §9).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

use WP_Error;

/**
 * Stores the watched pages in the `perfvrt_pages` option (autoload off). Nothing here makes a request.
 */
final class Pages {

	public const OPTION = 'perfvrt_pages';

	private const MAX_URL    = 500;
	private const MAX_KEY    = 310;
	private const MAX_NAME   = 100;
	public const MAX_IGNORES = 50;

	/**
	 * Add the home page as page 1 when no pages option exists. An existing option, even an empty one, is left alone.
	 */
	public static function ensure_home(): void {
		if ( false !== get_option( self::OPTION ) ) {
			return;
		}
		$data = array(
			'next_id' => 1,
			'pages'   => array(),
		);
		update_option( self::OPTION, $data, false );
		self::append( home_url( '/' ), $data );
	}

	/**
	 * All watched pages, in the order added.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		return self::load()['pages'];
	}

	/**
	 * One watched page.
	 *
	 * @param int $id Page id.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		foreach ( self::all() as $page ) {
			if ( $page['id'] === $id ) {
				return $page;
			}
		}
		return null;
	}

	/**
	 * The most pages that may be watched.
	 */
	public static function max_pages(): int {
		$max = (int) apply_filters( 'perfvrt_max_pages', 10 );
		return max( 1, min( 50, $max ) );
	}

	/**
	 * Check and add an address.
	 *
	 * @param string $input A full address or a path starting with "/".
	 * @return array<string, mixed>|WP_Error The new page.
	 */
	public static function add( string $input ) {
		$url   = self::normalise( $input );
		$error = self::check( $url );
		if ( $error ) {
			return $error;
		}
		$data = self::load();
		if ( self::is_watched( $url ) ) {
			return new WP_Error( 'perfvrt_duplicate', __( 'That page is already watched.', 'performant-visual-regression-testing' ), array( 'status' => 409 ) );
		}
		$cap = self::max_pages();
		if ( count( $data['pages'] ) >= $cap ) {
			/* translators: %d: the most pages that can be watched. */
			$message = sprintf( __( '%d pages is the limit. Remove one first.', 'performant-visual-regression-testing' ), $cap );
			return new WP_Error( 'perfvrt_cap', $message, array( 'status' => 409 ) );
		}
		return self::append( $url, $data );
	}

	/**
	 * Whether an address is already watched (F1's duplicate rule: a different trailing slash is the same page).
	 *
	 * @param string $url A full address or a path starting with "/".
	 */
	public static function is_watched( string $url ): bool {
		$want = untrailingslashit( self::normalise( $url ) );
		foreach ( self::all() as $page ) {
			if ( untrailingslashit( (string) $page['url'] ) === $want ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an address passes F1's checks 1 to 3 (shape, on this site, public).
	 *
	 * @param string $url A full address or a path starting with "/".
	 */
	public static function is_watchable( string $url ): bool {
		return null === self::check( self::normalise( $url ) );
	}

	/**
	 * Remove a page and its captures. Ids are never reused.
	 *
	 * @param int $id Page id.
	 * @return true|WP_Error
	 */
	public static function remove( int $id ) {
		$data = self::load();
		$kept = array_values(
			array_filter(
				$data['pages'],
				static function ( array $page ) use ( $id ): bool {
					return $page['id'] !== $id;
				}
			)
		);
		if ( count( $kept ) === count( $data['pages'] ) ) {
			return new WP_Error( 'perfvrt_no_page', __( 'That page is not watched.', 'performant-visual-regression-testing' ), array( 'status' => 404 ) );
		}
		$data['pages'] = $kept;
		update_option( self::OPTION, $data, false );
		CaptureStore::delete_page( $id );
		return true;
	}

	/**
	 * Add a part to a page's ignore list (F6). Listing a key twice changes nothing.
	 *
	 * @param int    $id   Page id.
	 * @param string $key  The part's key.
	 * @param string $name The part's name.
	 * @return array<string, mixed>|WP_Error The page.
	 */
	public static function ignore( int $id, string $key, string $name ) {
		$data  = self::load();
		$index = self::index( $data, $id );
		if ( null === $index ) {
			return self::no_page();
		}
		if ( '' === $key || strlen( $key ) > self::MAX_KEY || strlen( $name ) > self::MAX_NAME ) {
			return new WP_Error( 'perfvrt_bad_key', __( 'That part cannot be ignored.', 'performant-visual-regression-testing' ), array( 'status' => 400 ) );
		}
		$list = self::ignore_list( $data['pages'][ $index ] );
		if ( in_array( $key, array_column( $list, 'key' ), true ) ) {
			return $data['pages'][ $index ];
		}
		if ( count( $list ) >= self::MAX_IGNORES ) {
			return new WP_Error( 'perfvrt_ignore_cap', __( '50 ignored parts is the limit for a page.', 'performant-visual-regression-testing' ), array( 'status' => 409 ) );
		}
		$list[]                             = array(
			'key'  => $key,
			'name' => $name,
		);
		$data['pages'][ $index ]['ignores'] = $list;
		update_option( self::OPTION, $data, false );
		return $data['pages'][ $index ];
	}

	/**
	 * Take a part off a page's ignore list. A key that is not listed changes nothing.
	 *
	 * @param int    $id  Page id.
	 * @param string $key The part's key.
	 * @return array<string, mixed>|WP_Error The page.
	 */
	public static function unignore( int $id, string $key ) {
		$data  = self::load();
		$index = self::index( $data, $id );
		if ( null === $index ) {
			return self::no_page();
		}
		$list = self::ignore_list( $data['pages'][ $index ] );
		$kept = array_values(
			array_filter(
				$list,
				static function ( array $entry ) use ( $key ): bool {
					return $entry['key'] !== $key;
				}
			)
		);
		if ( count( $kept ) !== count( $list ) ) {
			$data['pages'][ $index ]['ignores'] = $kept;
			update_option( self::OPTION, $data, false );
		}
		return $data['pages'][ $index ];
	}

	/**
	 * Give a page its own list of widths, or take it back to the site's (F9).
	 * A list equal to the site's own removes the entry.
	 *
	 * @param int           $id     Page id.
	 * @param string[]|null $widths Known width names, or null for the site's.
	 * @return array<string, mixed>|WP_Error The page.
	 */
	public static function set_widths( int $id, ?array $widths ) {
		$data  = self::load();
		$index = self::index( $data, $id );
		if ( null === $index ) {
			return self::no_page();
		}
		$list = null === $widths ? array() : array_values( array_intersect( Widths::ALL, $widths ) );
		if ( null !== $widths && array() === $list ) {
			return new WP_Error( 'perfvrt_bad_width', __( 'Keep at least one width ticked.', 'performant-visual-regression-testing' ), array( 'status' => 400 ) );
		}
		if ( array() === $list || Widths::site() === $list ) {
			unset( $data['pages'][ $index ]['widths'] );
		} else {
			$data['pages'][ $index ]['widths'] = $list;
		}
		update_option( self::OPTION, $data, false );
		return $data['pages'][ $index ];
	}

	/**
	 * A page's ignored parts as `{ key, name }` entries (a bare key string is read as its own name).
	 *
	 * @param array<string, mixed> $page The page.
	 * @return array<int, array{key: string, name: string}>
	 */
	public static function ignore_list( array $page ): array {
		$list = array();
		foreach ( is_array( $page['ignores'] ?? null ) ? $page['ignores'] : array() as $entry ) {
			$key    = (string) ( is_array( $entry ) ? ( $entry['key'] ?? '' ) : $entry );
			$list[] = array(
				'key'  => $key,
				'name' => (string) ( is_array( $entry ) ? ( $entry['name'] ?? $key ) : $key ),
			);
		}
		return $list;
	}

	/**
	 * Where a page sits in the loaded list.
	 *
	 * @param array{next_id: int, pages: array<int, array<string, mixed>>} $data The option's value.
	 * @param int                                                          $id   Page id.
	 */
	private static function index( array $data, int $id ): ?int {
		foreach ( $data['pages'] as $index => $page ) {
			if ( (int) $page['id'] === $id ) {
				return $index;
			}
		}
		return null;
	}

	/**
	 * The 404 for an unknown page.
	 */
	private static function no_page(): WP_Error {
		return new WP_Error( 'perfvrt_no_page', __( 'That page is not watched.', 'performant-visual-regression-testing' ), array( 'status' => 404 ) );
	}

	/**
	 * Trim, drop the fragment and our capture parameter, and turn a path into a full address.
	 *
	 * @param string $input Raw input.
	 */
	private static function normalise( string $input ): string {
		$url = trim( $input );
		$pos = strpos( $url, '#' );
		if ( false !== $pos ) {
			$url = substr( $url, 0, $pos );
		}
		if ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) {
			$url = home_url( $url );
		}
		if ( false !== strpos( $url, 'perfvrt_capture' ) ) {
			$url = remove_query_arg( 'perfvrt_capture', $url );
		}
		return $url;
	}

	/**
	 * F1's checks, in order: shape, site, public. First failure wins.
	 *
	 * @param string $url Normalised address.
	 */
	private static function check( string $url ): ?WP_Error {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['host'], $parts['scheme'] ) || ! in_array( $parts['scheme'], array( 'http', 'https' ), true ) || strlen( $url ) > self::MAX_URL ) {
			/* translators: %s: an example address. */
			$message = sprintf( __( 'Enter a full address on this site, such as %s.', 'performant-visual-regression-testing' ), home_url( '/about/' ) );
			return new WP_Error( 'perfvrt_bad_url', $message, array( 'status' => 400 ) );
		}
		if ( self::origin( $parts ) !== self::origin( self::home_parts() ) ) {
			return new WP_Error( 'perfvrt_off_site', __( 'That address is not on this site.', 'performant-visual-regression-testing' ), array( 'status' => 400 ) );
		}
		if ( self::is_private( $parts ) ) {
			return new WP_Error( 'perfvrt_not_public', __( "Admin, login and API addresses can't be watched.", 'performant-visual-regression-testing' ), array( 'status' => 400 ) );
		}
		return null;
	}

	/**
	 * The home URL, parsed.
	 *
	 * @return array<string, mixed>
	 */
	private static function home_parts(): array {
		$parts = wp_parse_url( home_url( '/' ) );
		return is_array( $parts ) ? $parts : array();
	}

	/**
	 * Scheme, lower-cased host and port, with the default port filled in.
	 *
	 * @param array<int|string, mixed> $parts Parsed URL.
	 */
	private static function origin( array $parts ): string {
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$port   = (int) ( $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 ) );
		return $scheme . '://' . strtolower( (string) ( $parts['host'] ?? '' ) ) . ':' . $port;
	}

	/**
	 * Whether the address is an admin, login or REST address.
	 *
	 * @param array<int|string, mixed> $parts Parsed URL.
	 */
	private static function is_private( array $parts ): bool {
		// Check the path the browser will request, not the path as typed: `/x/../wp-admin/` is /wp-admin/.
		$path  = rtrim( self::resolved_path( (string) ( $parts['path'] ?? '/' ) ), '/' );
		$query = array();
		wp_parse_str( (string) ( $parts['query'] ?? '' ), $query );
		if ( isset( $query['rest_route'] ) || 'wp-login.php' === basename( $path ) ) {
			return true;
		}
		$base     = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$prefixes = array(
			rtrim( (string) wp_parse_url( admin_url(), PHP_URL_PATH ), '/' ),
			$base . '/' . rest_get_url_prefix(),
		);
		foreach ( $prefixes as $prefix ) {
			if ( $path === $prefix || 0 === strpos( $path, $prefix . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The path as a browser resolves it (RFC 3986 §6.2.2): unreserved characters decoded, dot segments removed.
	 *
	 * @param string $path Path as typed.
	 */
	private static function resolved_path( string $path ): string {
		$decoded  = preg_replace_callback(
			'/%([0-9A-Fa-f]{2})/',
			static function ( array $found ): string {
				$char = chr( (int) hexdec( $found[1] ) );
				return preg_match( '/[A-Za-z0-9._~-]/', $char ) ? $char : $found[0];
			},
			$path
		);
		$segments = array();
		foreach ( explode( '/', (string) $decoded ) as $segment ) {
			if ( '.' === $segment ) {
				continue;
			}
			if ( '..' === $segment ) {
				// Keep the leading empty segment, so the root stays put.
				if ( count( $segments ) > 1 ) {
					array_pop( $segments );
				}
				continue;
			}
			$segments[] = $segment;
		}
		return implode( '/', $segments );
	}

	/**
	 * Store a new page.
	 *
	 * @param string               $url  Normalised address.
	 * @param array<string, mixed> $data The option's current value.
	 * @return array<string, mixed>
	 */
	private static function append( string $url, array $data ): array {
		$page            = array(
			'id'      => $data['next_id'],
			'url'     => $url,
			'post_id' => self::post_id( $url ),
			'ignores' => array(),
			'added'   => gmdate( 'Y-m-d H:i:s' ),
		);
		$data['pages'][] = $page;
		++$data['next_id'];
		update_option( self::OPTION, $data, false );
		return $page;
	}

	/**
	 * The post behind an address: the static front page for the home page, else a lookup, else 0.
	 *
	 * @param string $url Normalised address.
	 */
	private static function post_id( string $url ): int {
		if ( home_url( '/' ) === $url && 'page' === get_option( 'show_on_front' ) ) {
			return (int) get_option( 'page_on_front' );
		}
		return (int) url_to_postid( $url );
	}

	/**
	 * The option, with its shape guaranteed.
	 *
	 * @return array{next_id: int, pages: array<int, array<string, mixed>>}
	 */
	private static function load(): array {
		$data  = get_option( self::OPTION, array() );
		$data  = is_array( $data ) ? $data : array();
		$pages = isset( $data['pages'] ) && is_array( $data['pages'] ) ? array_values( $data['pages'] ) : array();
		$next  = (int) ( $data['next_id'] ?? 1 );
		foreach ( $pages as $page ) {
			$next = max( $next, (int) $page['id'] + 1 );
		}
		return array(
			'next_id' => max( 1, $next ),
			'pages'   => $pages,
		);
	}
}
