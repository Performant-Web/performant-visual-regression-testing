<?php
/**
 * Plugin entry point.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Lifecycle::register();
		CaptureMode::register();
		Rest::register();
		Admin\Screen::register();
		Cli::register();
		add_filter( 'debug_information', array( Status::class, 'site_health' ) );

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfvrt_loaded' );
	}
}
