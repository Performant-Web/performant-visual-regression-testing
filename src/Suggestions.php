<?php
/**
 * Suggested pages: public addresses worth watching, read from the site's own content (SPEC §8 F10).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

use WP_Post;
use WP_Query;

/**
 * Works the list out when asked; stores nothing and makes no request. Reads at most 20 posts in all.
 */
final class Suggestions {

	private const MAX_LIST  = 10;
	private const MAX_READ  = 20;
	private const MAX_TITLE = 200;

	/**
	 * Posts still allowed to be read.
	 *
	 * @var int
	 */
	private static $budget = self::MAX_READ;

	/**
	 * Up to 10 suggestions, each `{ url, title }`.
	 *
	 * @return array<int, array{url: string, title: string}>
	 */
	public static function all(): array {
		self::$budget = self::MAX_READ;
		$found        = array();
		foreach ( self::posts_page() as $post ) {
			self::offer( $found, $post );
		}
		foreach ( self::menu_posts() as $post ) {
			self::offer( $found, $post );
		}
		$orders = array(
			'page' => 'post_modified',
			'post' => 'post_date',
		);
		foreach ( $orders as $type => $order ) {
			if ( count( $found ) >= self::MAX_LIST || self::$budget < 1 ) {
				break;
			}
			foreach ( self::query(
				array(
					'post_type' => $type,
					'orderby'   => array(
						$order => 'DESC',
						'ID'   => 'DESC',
					),
				)
			) as $post ) {
				self::offer( $found, $post );
			}
		}
		return self::filtered( array_values( $found ) );
	}

	/**
	 * The posts page, when the site has one.
	 *
	 * @return WP_Post[]
	 */
	private static function posts_page(): array {
		$id = (int) get_option( 'page_for_posts' );
		if ( 'page' !== get_option( 'show_on_front' ) || $id < 1 ) {
			return array();
		}
		return self::query( array( 'post__in' => array( $id ) ) );
	}

	/**
	 * Content in the first classic menu that has items, in menu order. WordPress loads the items' posts
	 * together with the items, so they are read from its cache; at most 20 items are asked for.
	 *
	 * @return WP_Post[]
	 */
	private static function menu_posts(): array {
		$out = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			$items = wp_get_nav_menu_items(
				$menu->term_id,
				array(
					'posts_per_page'         => self::$budget,
					'update_post_term_cache' => false,
				)
			);
			if ( empty( $items ) ) {
				continue;
			}
			foreach ( $items as $item ) {
				$post = 'post_type' === $item->type ? get_post( (int) $item->object_id ) : null;
				if ( $post instanceof WP_Post && 'attachment' !== $post->post_type ) {
					$out[ $post->ID ] = $post;
				}
			}
			break;
		}
		$out = array_slice( array_values( $out ), 0, self::$budget );
		self::spend( count( $out ) );
		return $out;
	}

	/**
	 * One bounded read of published posts, charged against the 20-post budget.
	 *
	 * @param array<string, mixed> $args Extra query arguments.
	 * @return WP_Post[]
	 */
	private static function query( array $args ): array {
		$types = array_values( array_diff( array_filter( get_post_types( array( 'public' => true ) ), 'is_post_type_viewable' ), array( 'attachment' ) ) );
		$query = new WP_Query(
			array_merge(
				array(
					'post_type'              => $types,
					'post_status'            => 'publish',
					'has_password'           => false,
					'posts_per_page'         => self::$budget,
					'no_found_rows'          => true,
					'ignore_sticky_posts'    => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					'suppress_filters'       => false,
				),
				$args
			)
		);
		$posts = array_slice( (array) $query->posts, 0, self::$budget );
		self::spend( count( $posts ) );
		return array_values( array_filter( $posts, static fn( $post ) => $post instanceof WP_Post ) );
	}

	/**
	 * Take posts off the read budget.
	 *
	 * @param int $count Posts just read.
	 */
	private static function spend( int $count ): void {
		self::$budget -= $count;
	}

	/**
	 * Add a post to the list when it qualifies and is not listed yet.
	 *
	 * @param array<string, array{url: string, title: string}> $found List so far, by address.
	 * @param WP_Post                                          $post  The post.
	 */
	private static function offer( array &$found, WP_Post $post ): void {
		if ( count( $found ) >= self::MAX_LIST || 'publish' !== $post->post_status || '' !== $post->post_password || ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}
		$url = (string) get_permalink( $post );
		if ( '' === $url || isset( $found[ $url ] ) || ! Pages::is_watchable( $url ) || Pages::is_watched( $url ) ) {
			return;
		}
		$found[ $url ] = array(
			'url'   => $url,
			'title' => self::title( $post, $url ),
		);
	}

	/**
	 * Plain-text title, at most 200 characters; the address's path when the post has none.
	 *
	 * @param WP_Post $post The post.
	 * @param string  $url  Its permalink.
	 */
	private static function title( WP_Post $post, string $url ): string {
		$title = trim( html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $title ) {
			$title = (string) wp_parse_url( $url, PHP_URL_PATH );
		}
		return mb_substr( $title, 0, self::MAX_TITLE );
	}

	/**
	 * Apply `perfvrt_suggestions`, then keep only well-formed entries, at most 10.
	 *
	 * @param array<int, array{url: string, title: string}> $items The list.
	 * @return array<int, array{url: string, title: string}>
	 */
	private static function filtered( array $items ): array {
		$items = apply_filters( 'perfvrt_suggestions', $items );
		if ( ! is_array( $items ) ) {
			return array();
		}
		$kept = array();
		foreach ( $items as $entry ) {
			if ( is_array( $entry ) && isset( $entry['url'], $entry['title'] ) && is_string( $entry['url'] ) && is_string( $entry['title'] ) ) {
				$kept[] = array(
					'url'   => $entry['url'],
					'title' => $entry['title'],
				);
			}
		}
		return array_slice( $kept, 0, self::MAX_LIST );
	}
}
