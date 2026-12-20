<?php
/**
 * Must-use loader for the visual lab (test-only). Copied into the site's wp-content/mu-plugins by tests/e2e/utils/lab.ts.
 *
 * @package Performant\VisualRegression
 */

defined( 'ABSPATH' ) || exit;

require WP_PLUGIN_DIR . '/performant-visual-regression-testing/tests/fixtures/visual-lab/visual-lab.php';
