<?php
/**
 * The visual lab (SPEC §12): a dev-only mu-plugin that serves fixed pages with exact numbers, so every
 * criterion of F2 to F6 can be proven without contacting another host. Never shipped (tests/ is in .distignore).
 *
 * @package Performant\VisualRegression
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The lab page for a path ("lab-stable" and so on): array( status, headers, body, delay ), or null if it is not a lab path.
 *
 * @param string $path The request path, relative to the home URL.
 * @return array|null
 */
function perfvrt_lab_route( string $path ): ?array {
	$path   = trim( $path, '/' );
	$mode   = (string) get_option( 'vrtlab_break', 'none' );
	$status = 200;
	$extra  = array();
	$delay  = 0;

	switch ( $path ) {
		case 'lab-assets/lab.css':
			$font = includes_url( 'fonts/dashicons.woff2' );
			$css  = str_replace( '{{font}}', $font, (string) file_get_contents( __DIR__ . '/lab.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			return array( 200, array( 'Content-Type' => 'text/css; charset=utf-8' ), $css, 0 );
		case 'lab-form-target':
			if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
				$posts   = (array) get_option( 'vrtlab_posts', array() );
				$posts[] = array( 'time' => time() );
				update_option( 'vrtlab_posts', $posts, false );
			}
			return array( 200, array( 'Content-Type' => 'text/plain; charset=utf-8' ), 'ok', 0 );
		case 'lab-away':
			return array( 302, array( 'Location' => 'https://elsewhere.invalid/' ), '', 0 );
		case 'lab-moved':
			return array( 301, array( 'Location' => home_url( '/lab-stable/' ) ), '', 0 );
		case 'lab-host':
			return array( 200, array(), perfvrt_lab_document( '', '' ), 0 );
		case 'lab-cached':
			return array( 200, array(), perfvrt_lab_document( perfvrt_lab_main(), '', false ), 0 );
		case 'lab-gone':
			// Answers like the stable page until the option `vrtlab_gone` is set, then 404.
			if ( get_option( 'vrtlab_gone' ) ) {
				$status = 404;
			}
			break;
		case 'lab-tologin':
			return array( 302, array( 'Location' => wp_login_url() ), '', 0 );
		case 'lab-same':
			$extra = array( 'X-Frame-Options' => 'SAMEORIGIN' );
			break;
		case 'lab-500':
			$status = 500;
			break;
		case 'lab-deny':
			$extra = array( 'X-Frame-Options' => 'DENY' );
			break;
		case 'lab-slow':
			$delay = 5;
			break;
		case 'lab-stable':
		case 'lab-tablet':
		case 'lab-shaky':
		case 'lab-break':
		case 'lab-private':
		case 'lab-buster':
		case 'lab-big':
		case 'lab-lazy':
		case 'lab-reveal':
			break;
		default:
			return null;
	}

	if ( 'lab-break' === $path && '500' === $mode ) {
		$status = 500;
	}
	$headers = array_merge( array( 'Content-Type' => 'text/html; charset=utf-8' ), $extra );
	return array( $status, $headers, perfvrt_lab_page( $path, $mode ), $delay );
}

/**
 * The whole document of one page.
 *
 * @param string $path   The lab path.
 * @param string $mode The value of the lab switch.
 * @return string
 */
function perfvrt_lab_page( string $path, string $mode ): string {
	$before = '';
	$after  = '';
	$main   = perfvrt_lab_main( 'lab-break' === $path ? $mode : 'none', 'lab-shaky' === $path );
	$css    = 'lab-break' === $path && 'css' === $mode ? 'lab-assets/missing.css' : 'lab-assets/lab.css';

	if ( 'lab-break' === $path && 'shift' === $mode ) {
		$before = '<div class="notice-bar"></div>';
	}
	if ( 'lab-break' === $path && 'error' === $mode ) {
		$after = '<script>throw new Error( "lab boom" );</script>';
	}
	if ( 'lab-tablet' === $path ) {
		$main = '<nav class="bar">Menu</nav><button class="menu-toggle" type="button">Menu</button>' . $main . '<div class="gap" style="height:1200px"></div>';
	}
	if ( 'lab-private' === $path ) {
		$main = perfvrt_lab_private();
	}
	if ( 'lab-big' === $path ) {
		$main .= '<div class="grid">' . str_repeat( '<div class="cell"></div>', 3000 ) . '</div>';
	}
	if ( 'lab-lazy' === $path ) {
		$main .= '<div class="gap"></div><img loading="lazy" src="' . esc_url( includes_url( 'images/w-logo-blue.png' ) ) . '" width="64" height="64" alt="">';
	}
	if ( 'lab-reveal' === $path ) {
		$main .= '<section id="reveal">Revealed</section><script>' . perfvrt_lab_reveal_script() . '</script>';
	}
	if ( 'lab-buster' === $path ) {
		$after = '<form id="bust" method="post" action="' . esc_url( home_url( '/lab-form-target/' ) ) . '"><input type="hidden" name="x" value="1"></form>'
			. '<script>top.location = ' . wp_json_encode( home_url( '/lab-moved/' ) ) . '; alert( "lab alert" ); document.getElementById( "bust" ).submit();</script>';
	}
	return perfvrt_lab_document( $main, $after, true, $before, $css );
}

/**
 * A full HTML document.
 *
 * @param string $main   The body's content.
 * @param string $after  Markup after wp_footer().
 * @param bool   $head   False leaves out wp_head() and wp_footer() (the page behind a cache).
 * @param string $before Markup at the start of the body.
 * @param string $css    The stylesheet's path.
 * @return string
 */
function perfvrt_lab_document( string $main, string $after, bool $head = true, string $before = '', string $css = 'lab-assets/lab.css' ): string {
	ob_start();
	echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Lab</title>';
	echo '<link rel="stylesheet" href="' . esc_url( home_url( '/' . $css ) ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet
	if ( $head ) {
		wp_head();
	}
	echo '</head><body>' . $before . $main; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	if ( $head ) {
		wp_footer();
	}
	echo $after . '</body></html>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	return (string) ob_get_clean();
}

/**
 * The stable page's body: 12 parts.
 *
 * @param string $mode The lab switch value.
 * @param bool   $shaky  Adds the clock and the promo.
 * @return string
 */
function perfvrt_lab_main( string $mode = 'none', bool $shaky = false ): string {
	$logo    = 'image' === $mode ? home_url( '/lab-assets/missing.png' ) : includes_url( 'images/w-logo-blue.png' );
	$heading = 'text' === $mode ? 'Different words here' : 'The visual lab';
	$nudge   = array(
		'nudge'  => 2,
		'nudge3' => 3,
	);
	$style   = isset( $nudge[ $mode ] ) ? ' style="position:relative;left:' . $nudge[ $mode ] . 'px"' : '';
	$cta     = 'gone' === $mode ? '' : '<a class="cta" href="#buy">Buy now</a>';
	$out     = '<header class="site-header"><img src="' . esc_url( $logo ) . '" width="64" height="64" alt=""></header>'
		. '<main id="content"><h1>' . esc_html( $heading ) . '</h1>'
		. '<div class="columns"><div class="col-a"><p>Left column.</p></div><div class="col-b"><p>Right column.</p></div></div>'
		. '<div class="cta-box"' . $style . '>' . $cta . '</div>'
		. '<footer class="site-footer">Footer</footer>';
	if ( $shaky ) {
		$out .= '<div id="clock">' . esc_html( (string) microtime( true ) ) . '</div>'
			. '<div class="promo" style="height:' . wp_rand( 100, 300 ) . 'px"></div>';
	}
	return $out . '</main>';
}

/** The private page: what a logged-out and a logged-in visitor see. */
function perfvrt_lab_private(): string {
	$out = '<main id="content"><h1>Private</h1>';
	if ( is_user_logged_in() ) {
		$out .= '<p>' . esc_html( wp_get_current_user()->display_name ) . '</p>';
		$out .= '<div class="admin-only">Only for administrators</div>';
	} else {
		$out .= '<p>Please log in</p>';
	}
	return $out . '<div class="gap" style="height:1200px"></div></main>';
}

/** Keeps the reveal section at opacity 0 until it is scrolled into view. */
function perfvrt_lab_reveal_script(): string {
	return 'var s = document.getElementById( "reveal" ); s.style.opacity = "0"; s.style.transition = "none";'
		. 'new IntersectionObserver( function ( e ) { if ( e[ 0 ].isIntersecting ) { s.style.opacity = "1"; } } ).observe( s );';
}

/** Answers a lab path and exits; every other request is left to WordPress. */
function perfvrt_lab_serve(): void {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
	$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	if ( '' !== $base && 0 === strpos( $uri, $base ) ) {
		$uri = substr( $uri, strlen( $base ) );
	}
	$response = perfvrt_lab_route( $uri );
	if ( null === $response ) {
		return;
	}
	list( $status, $headers, $body, $delay ) = $response;
	status_header( $status );
	foreach ( $headers as $name => $value ) {
		header( $name . ': ' . $value );
	}
	if ( $delay > 0 ) {
		flush();
		sleep( $delay );
	}
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}

add_action( 'parse_request', 'perfvrt_lab_serve', 0 );

// The lab drives the public filter: the option `vrtlab_timeouts`, like array( 'load' => 2 ), sets the runner's waits.
add_filter(
	'perfvrt_timeouts',
	static function ( $timeouts ) {
		$set = get_option( 'vrtlab_timeouts' );
		return is_array( $set ) ? array_merge( (array) $timeouts, $set ) : $timeouts;
	}
);

// The lab's refusal: while the option `vrtlab_reject` is "<path> <width>" (like "/lab-stable/ desktop"), the save of that
// item's capture answers 400 `perfvrt_bad_capture`. A save with no capture (a state only) is left alone.
add_filter(
	'rest_pre_dispatch',
	static function ( $result, $server, $request ) {
		$reject = (string) get_option( 'vrtlab_reject', '' );
		if ( '' === $reject || 'POST' !== $request->get_method() || ! preg_match( '#^/performant-vrt/v1/runs/[^/]+/captures$#', $request->get_route() ) ) {
			return $result;
		}
		if ( null === $request->get_param( 'capture' ) || '' === (string) $request->get_param( 'capture' ) ) {
			return $result;
		}
		if ( ! class_exists( '\Performant\VisualRegression\Pages' ) ) {
			return $result;
		}
		foreach ( \Performant\VisualRegression\Pages::all() as $page ) {
			$item = wp_parse_url( $page['url'], PHP_URL_PATH ) . ' ' . $request->get_param( 'width' );
			if ( (int) $page['id'] === (int) $request->get_param( 'page' ) && $item === $reject ) {
				return new WP_Error( 'perfvrt_bad_capture', 'The lab refuses this capture.', array( 'status' => 400 ) );
			}
		}
		return $result;
	},
	10,
	3
);

/**
 * The lab content set (SPEC §12 v0.2): six items for the Pages tab's suggestions. Idempotent.
 */
function perfvrt_lab_content_add(): void {
	perfvrt_lab_content_remove();
	$menu_page = wp_insert_post(
		array(
			'post_title'  => 'Lab Menu Page',
			'post_type'   => 'page',
			'post_status' => 'publish',
		)
	);
	wp_insert_post(
		array(
			'post_title'  => 'Lab Page',
			'post_type'   => 'page',
			'post_status' => 'publish',
		)
	);
	wp_insert_post(
		array(
			'post_title'  => 'Lab Draft',
			'post_type'   => 'page',
			'post_status' => 'draft',
		)
	);
	wp_insert_post(
		array(
			'post_title'    => 'Lab Secret',
			'post_type'     => 'page',
			'post_status'   => 'publish',
			'post_password' => 'x',
		)
	);
	wp_insert_post(
		array(
			'post_title'  => 'Lab Private',
			'post_status' => 'private',
		)
	);
	wp_insert_post(
		array(
			'post_title'  => 'Lab Post',
			'post_status' => 'publish',
		)
	);
	$menu = wp_create_nav_menu( 'Lab menu' );
	if ( ! is_wp_error( $menu ) ) {
		wp_update_nav_menu_item(
			$menu,
			0,
			array(
				'menu-item-object-id' => $menu_page,
				'menu-item-object'    => 'page',
				'menu-item-type'      => 'post_type',
				'menu-item-status'    => 'publish',
			)
		);
	}
}

/**
 * Removes the lab content set: the "Lab " posts and the "Lab menu".
 */
function perfvrt_lab_content_remove(): void {
	$titles = array( 'Lab Menu Page', 'Lab Page', 'Lab Draft', 'Lab Secret', 'Lab Private', 'Lab Post' );
	foreach ( get_posts(
		array(
			'post_type'   => 'any',
			'post_status' => 'any',
			'numberposts' => -1,
		)
	) as $post ) {
		if ( in_array( $post->post_title, $titles, true ) ) {
			wp_delete_post( $post->ID, true );
		}
	}
	wp_delete_nav_menu( 'Lab menu' );
}
