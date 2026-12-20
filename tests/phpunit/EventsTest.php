<?php
/**
 * The event log (CORE C6).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use Performant\VisualRegression\Core\Events;
use WP_UnitTestCase;

/**
 * Covers SPEC §9's event log: 30 days, cap 1,000, not autoloaded.
 */
class EventsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Events::OPTION );
	}

	public function test_record_appends_and_empty_reads_empty(): void {
		$this->assertSame( array(), Events::latest( 5 ) );
		Events::record( 'before', array( 'pages' => 2 ) );
		Events::record( 'check', array( 'same' => 2 ) );
		$log = Events::latest( 5 );
		$this->assertCount( 2, $log );
		$this->assertSame( 'check', $log[0]['kind'] );
		$this->assertSame( array( 'pages' => 2 ), $log[1]['data'] );
	}

	public function test_old_entries_are_dropped(): void {
		update_option(
			Events::OPTION,
			array(
				array(
					't'    => time() - 31 * DAY_IN_SECONDS,
					'kind' => 'before',
					'data' => array(),
				),
			),
			false
		);
		Events::record( 'check', array() );
		$this->assertCount( 1, Events::latest( 5 ) );
		$this->assertSame( 'check', Events::latest( 1 )[0]['kind'] );
	}

	public function test_cap_keeps_the_newest_1000(): void {
		$log = array();
		for ( $i = 0; $i < 1000; $i++ ) {
			$log[] = array(
				't'    => time() - 1000 + $i,
				'kind' => 'check',
				'data' => array( 'n' => $i ),
			);
		}
		update_option( Events::OPTION, $log, false );
		Events::record( 'check', array( 'n' => 1000 ) );
		$all = get_option( Events::OPTION );
		$this->assertCount( 1000, $all );
		$this->assertSame( 1, $all[0]['data']['n'] );
		$this->assertCount( 20, Events::latest( 20 ) );
		$this->assertSame( 1000, Events::latest( 20 )[0]['data']['n'] );
	}

	public function test_option_is_not_autoloaded(): void {
		Events::record( 'before', array() );
		$this->assertArrayNotHasKey( Events::OPTION, wp_load_alloptions( true ) );
	}
}
