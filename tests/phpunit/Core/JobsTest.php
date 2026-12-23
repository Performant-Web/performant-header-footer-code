<?php
/**
 * Tests for Jobs.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Core\Events;
use Performant\HeaderFooterCode\Core\Jobs;
use WP_UnitTestCase;

/**
 * CORE C5 on the WP-Cron runner.
 */
class JobsTest extends WP_UnitTestCase {

	/**
	 * Callback calls.
	 *
	 * @var int
	 */
	public static int $calls = 0;

	/**
	 * Whether the callback throws.
	 *
	 * @var bool
	 */
	public static bool $throw = false;

	public function set_up() {
		parent::set_up();
		Jobs::$force_wp_cron = true;
		self::$calls         = 0;
		self::$throw         = false;
		delete_option( 'perfhfc_events' );
		delete_option( 'perfhfc_joblock_cleanup' );
		wp_clear_scheduled_hook( 'perfhfc_cleanup' );
		Jobs::register(
			'cleanup',
			array(
				'callback'   => array( self::class, 'job' ),
				'time_limit' => 20,
			)
		);
	}

	public function tear_down() {
		Jobs::$force_wp_cron = false;
		wp_clear_scheduled_hook( 'perfhfc_cleanup' );
		delete_option( 'perfhfc_joblock_cleanup' );
		parent::tear_down();
	}

	public static function job(): bool {
		++self::$calls;
		if ( self::$throw ) {
			throw new \RuntimeException( 'boom' );
		}
		return false;
	}

	public function test_daily_schedules_once() {
		Jobs::daily( 'cleanup' );
		Jobs::daily( 'cleanup' );
		$this->assertNotFalse( wp_next_scheduled( 'perfhfc_cleanup' ) );
		$count = 0;
		foreach ( _get_cron_array() as $hooks ) {
			$count += isset( $hooks['perfhfc_cleanup'] ) ? count( $hooks['perfhfc_cleanup'] ) : 0;
		}
		$this->assertSame( 1, $count );
		Jobs::unschedule_all();
		$this->assertFalse( wp_next_scheduled( 'perfhfc_cleanup' ) );
	}

	public function test_held_lock_blocks_and_stale_lock_is_taken_over() {
		add_option( 'perfhfc_joblock_cleanup', time(), '', false );
		Jobs::run( 'cleanup' );
		$this->assertSame( 0, self::$calls );
		update_option( 'perfhfc_joblock_cleanup', time() - 81, false );
		Jobs::run( 'cleanup' );
		$this->assertSame( 1, self::$calls );
		$this->assertFalse( get_option( 'perfhfc_joblock_cleanup', false ) );
	}

	public function test_throwing_callback_is_logged_and_lock_released() {
		self::$throw = true;
		Jobs::run( 'cleanup' );
		$this->assertSame( 'failure', Events::recent( 1 )[0]['type'] );
		$this->assertCount( 1, Events::recent() );
		$this->assertFalse( get_option( 'perfhfc_joblock_cleanup', false ) );
	}
}
