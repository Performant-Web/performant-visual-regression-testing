<?php
/**
 * Check mode: how the site answers a capture request (SPEC §8 F2).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

/**
 * A request without the `perfvrt_capture` parameter costs one isset(). A request with the active run's id is
 * rendered logged out and uncached, with a marker, two error lists and frozen animations (Must never 2, 3).
 */
final class CaptureMode {

	public const PARAM = 'perfvrt_capture';

	private const STYLE = '*,*::before,*::after{animation:none!important;transition:none!important;scroll-behavior:auto!important}';

	/**
	 * The run id of this request, once it is a capture request.
	 *
	 * @var string
	 */
	private static string $run_id = '';

	/**
	 * Look for the parameter; do nothing more when it is absent.
	 */
	public static function register(): void {
		if ( ! isset( $_GET[ self::PARAM ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only comparison with the run id.
			return;
		}
		$value = sanitize_key( wp_unslash( $_GET[ self::PARAM ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised here.
		if ( '' === $value || ! self::is_front_end() ) {
			return;
		}
		$run = Runs::active();
		if ( null === $run || ! hash_equals( (string) $run['id'], $value ) ) {
			return;
		}
		self::$run_id = $value;
		add_filter( 'determine_current_user', '__return_false', PHP_INT_MAX );
		add_action( 'send_headers', 'nocache_headers' );
		add_action( 'wp_head', array( self::class, 'print_head' ), 1 );
	}

	/**
	 * Forget the run id of this request. For tests: the id is static and would outlive the test that set it.
	 *
	 * @internal
	 */
	public static function reset(): void {
		self::$run_id = '';
	}

	/**
	 * Print the marker script and the animation-freezing style.
	 */
	public static function print_head(): void {
		$source = file_get_contents( PERFVRT_DIR . '/assets/capture-head.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
		wp_print_inline_script_tag( 'window.perfvrtCapture=' . wp_json_encode( self::$run_id ) . ';' . $source );
		echo '<style id="perfvrt-capture">' . self::STYLE . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant.
	}

	/**
	 * Whether this is a page request, not admin, Ajax, REST, cron or login.
	 */
	private static function is_front_end(): bool {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only searched.
		return false === strpos( (string) $uri, '/' . rest_get_url_prefix() . '/' ) && false === strpos( (string) $uri, 'wp-login.php' );
	}
}
