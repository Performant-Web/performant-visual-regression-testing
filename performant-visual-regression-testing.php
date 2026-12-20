<?php
/**
 * Plugin Name:       Performant Visual Regression Testing
 * Description:       See what an update changed on your pages: parts that moved, vanished or broke. Runs in your own browser. No account, nothing leaves your site.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-visual-regression-testing
 *
 * @package Performant\VisualRegression
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFVRT_VERSION', '0.1.0' );
define( 'PERFVRT_FILE', __FILE__ );
define( 'PERFVRT_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\VisualRegression\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\VisualRegression\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\VisualRegression\Autoloader::register( __DIR__ . '/src' );

add_action( 'plugins_loaded', array( Performant\VisualRegression\Plugin::class, 'boot' ) );

register_activation_hook( __FILE__, array( Performant\VisualRegression\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Performant\VisualRegression\Lifecycle::class, 'deactivate' ) );
