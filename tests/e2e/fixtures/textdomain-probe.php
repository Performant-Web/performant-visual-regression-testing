<?php
/**
 * Test-only probe (QUALITY §8.1 positive control for the org textdomain spec). tests/ never ships (.distignore).
 *
 * tests/e2e/org/textdomain.spec.ts copies this file into the tests site's wp-content/mu-plugins before
 * its real check. Must-use plugins load before `init`, so this translation call is the early one the
 * spec must see logged. The spec removes the file afterwards.
 *
 * @package Performant\VisualRegression
 */

__( 'probe', 'performant-visual-regression-testing' );
