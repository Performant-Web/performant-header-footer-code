<?php
/**
 * Tests for Events.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Core\Events;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery

/**
 * CORE C6.
 */
class EventsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'perfhfc_events' );
	}

	public function test_old_and_surplus_entries_are_dropped_on_write() {
		$old = array();
		for ( $i = 0; $i < 1001; $i++ ) {
			$old[] = array(
				'time' => time() - 10,
				'type' => 'n' . $i,
				'data' => array(),
			);
		}
		$old[] = array(
			'time' => time() - 31 * DAY_IN_SECONDS,
			'type' => 'ancient',
			'data' => array(),
		);
		update_option( 'perfhfc_events', $old, false );
		Events::record( 'new' );
		$types = wp_list_pluck( Events::recent( 5000 ), 'type' );
		$this->assertCount( 1000, $types );
		$this->assertNotContains( 'ancient', $types );
		$this->assertNotContains( 'n0', $types );
		$this->assertSame( 'new', $types[0] );
	}

	public function test_not_autoloaded() {
		global $wpdb;
		Events::record( 'x' );
		$this->assertSame( 'off', $wpdb->get_var( "SELECT autoload FROM {$wpdb->options} WHERE option_name = 'perfhfc_events'" ) );
	}
}
