<?php
/**
 * Tests for CleanupJob and History::prune().
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Core\Events;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Jobs\CleanupJob;
use Performant\HeaderFooterCode\Lifecycle;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * SPEC §8 F3 retention, §10, LimitsTest's filter part.
 */
class CleanupJobTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::ensure();
		$this->wipe();
	}

	public function tear_down() {
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . History::table() );
		delete_option( 'perfhfc_state' );
		delete_option( 'perfhfc_events' );
	}

	private function add( int $count, int $days_ago ): void {
		global $wpdb;
		$at = gmdate( 'Y-m-d H:i:s', time() - $days_ago * DAY_IN_SECONDS );
		$wpdb->query( 'INSERT INTO ' . History::table() . " (action, created_at) VALUES ('edit', '$at')" . str_repeat( ", ('edit', '$at')", $count - 1 ) );
	}

	private function rows(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . History::table() );
	}

	public function test_cap_keeps_the_newest_thousand() {
		global $wpdb;
		$this->add( 1005, 0 );
		CleanupJob::run( 0.0 );
		$this->assertSame( 1000, $this->rows() );
		$lowest  = (int) $wpdb->get_var( 'SELECT MIN(id) FROM ' . History::table() );
		$highest = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . History::table() );
		$this->assertSame( 999, $highest - $lowest );
	}

	public function test_age_limit() {
		$this->add( 1, 366 );
		$this->add( 1, 364 );
		CleanupJob::run( 0.0 );
		$this->assertSame( 1, $this->rows() );
	}

	public function test_batches_of_5000_and_state() {
		$this->add( 3000, 400 );
		$this->add( 3000, 400 );
		CleanupJob::run( 0.0 );
		$this->assertSame( 1000, $this->rows() );
		$this->assertSame( 5000, get_option( 'perfhfc_state' )['cleanup']['deleted'] );
		$this->assertSame( 'cleanup', Events::recent( 1 )[0]['type'] );
		CleanupJob::run( 0.0 );
		$this->assertSame( 0, $this->rows() );
	}

	/**
	 * A run that needs both deletes (old rows for the age delete, and more than the cap kept) issues exactly 2.
	 */
	public function test_at_most_two_deletes_each_limited() {
		global $wpdb;
		$this->add( 500, 400 );
		$this->add( 1100, 0 );
		$deletes = array();
		$spy     = static function ( $sql ) use ( &$deletes ) {
			if ( 0 === strpos( $sql, 'DELETE' ) && false !== strpos( $sql, History::table() ) ) {
				$deletes[] = $sql;
			}
			return $sql;
		};
		add_filter( 'query', $spy );
		CleanupJob::run( 0.0 );
		remove_filter( 'query', $spy );
		$this->assertCount( 2, $deletes );
		foreach ( $deletes as $sql ) {
			$this->assertStringContainsString( 'LIMIT 5000', $sql );
		}
		$this->assertSame( 1000, $this->rows() );
		$this->assertSame( 0, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . History::table() . " WHERE created_at < '" . gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) . "'" ) );
	}

	public function test_nothing_to_delete_changes_nothing() {
		$this->add( 10, 1 );
		CleanupJob::run( 0.0 );
		$this->assertSame( 10, $this->rows() );
	}

	public function test_filters_are_clamped() {
		$set = static function ( $value ) {
			return static fn() => $value;
		};
		foreach ( array(
			array( 'perfhfc_history_days', 1, 30, 'days' ),
			array( 'perfhfc_history_days', 99999, 3650, 'days' ),
			array( 'perfhfc_history_days', 'abc', 365, 'days' ),
			array( 'perfhfc_history_max_rows', 5, 100, 'max_rows' ),
			array( 'perfhfc_history_max_rows', 99999, 10000, 'max_rows' ),
			array( 'perfhfc_history_max_rows', 'abc', 1000, 'max_rows' ),
		) as list( $filter, $in, $out, $method ) ) {
			$cb = $set( $in );
			add_filter( $filter, $cb );
			$this->assertSame( $out, CleanupJob::$method() );
			remove_filter( $filter, $cb );
		}
	}

	public function test_missing_table_records_a_failure() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE ' . History::table() );
		$this->assertFalse( CleanupJob::run( 0.0 ) );
		$this->assertSame( 'failure', Events::recent( 1 )[0]['type'] );
		$this->assertSame( 'cleanup', Events::recent( 1 )[0]['source'] );
		$this->assertNotSame( '', Events::recent( 1 )[0]['error'] );
		$this->assertFalse( get_option( 'perfhfc_state', false ) );
		Lifecycle::ensure();
	}
}
