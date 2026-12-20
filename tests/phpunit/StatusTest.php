<?php
/**
 * Status: the words of F5's result table.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Status;
use WP_UnitTestCase;

/**
 * Covers label() and fix() for all twelve results.
 */
class StatusTest extends WP_UnitTestCase {

	public function test_every_result_has_a_label(): void {
		$this->assertCount( 12, Status::RESULTS );
		foreach ( Status::RESULTS as $result ) {
			$this->assertNotSame( '', Status::label( $result, 500 ), $result );
		}
	}

	public function test_labels(): void {
		$expected = array(
			'unreachable' => 'Did not load',
			'timeout'     => 'Too slow',
			'blocked'     => 'Framing blocked',
			'off_site'    => 'Other address',
			'redirected'  => 'Redirects',
			'not_marked'  => 'No check mode',
			'rejected'    => 'Not saved',
			'no_before'   => 'No Before',
			'changed'     => 'Changed',
			'text_only'   => 'Wording only',
			'same'        => 'Same',
		);
		foreach ( $expected as $result => $label ) {
			$this->assertSame( $label, Status::label( $result ), $result );
		}
		$this->assertSame( 'Error 500', Status::label( 'http_error', 500 ) );
	}

	public function test_fixes_fill_in_the_status(): void {
		$this->assertStringContainsString( 'error 503. Open it', Status::fix( 'http_error', 503 ) );
		$this->assertStringContainsString( '(error 413)', Status::fix( 'rejected', 413 ) );
		$this->assertSame( 'The page did not finish loading in 30 seconds.', Status::fix( 'timeout' ) );
		$this->assertSame( 'Take the Before for this page first.', Status::fix( 'no_before' ) );
		$this->assertSame( '', Status::fix( 'same' ) );
		$this->assertSame( '', Status::fix( 'text_only' ) );
	}

	public function test_no_guides_means_no_link(): void {
		$this->assertSame( array(), Status::GUIDES );
		$this->assertSame( '', Status::learn_more( 'timeout' ) );
	}

	public function test_page_result_is_the_earliest(): void {
		$this->assertSame( 'http_error', Status::page_result( array( 'same', 'http_error' ) ) );
		$this->assertSame( 'changed', Status::page_result( array( 'text_only', 'changed' ) ) );
		$this->assertSame( 'same', Status::page_result( array( 'same' ) ) );
	}
}
