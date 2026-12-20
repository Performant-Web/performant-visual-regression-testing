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

	private const MAX_URL = 500;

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
		foreach ( $data['pages'] as $page ) {
			if ( $page['url'] === $url ) {
				return new WP_Error( 'perfvrt_duplicate', __( 'That page is already watched.', 'performant-visual-regression-testing' ), array( 'status' => 409 ) );
			}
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
		$path  = rtrim( (string) ( $parts['path'] ?? '/' ), '/' );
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
