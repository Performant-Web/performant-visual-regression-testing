<?php
/**
 * Uninstall. Removes the plugin's data (SPEC §14); Lifecycle holds the list of what goes.
 *
 * @package Performant\VisualRegression
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\VisualRegression\Autoloader::register( __DIR__ . '/src' );

Performant\VisualRegression\Lifecycle::uninstall();
