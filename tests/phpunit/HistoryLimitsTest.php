<?php
/**
 * SPEC §12 "Must never 8": the history caps, in one place (split out of LimitsTest to stay under ~300 lines).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Jobs\CleanupJob;
use Performant\HeaderFooterCode\Lifecycle;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

/**
 * Must never 8 (SPEC §12), history: the row cap, the 365-day age, the per-run delete limit and the filter ranges.
 */
class HistoryLimitsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Real tables, so the queries run against InnoDB as they do in production.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::ensure();
		$this->wipe();
	}

	public function tear_down() {
		remove_all_filters( 'perfhfc_history_days' );
		remove_all_filters( 'perfhfc_history_max_rows' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . History::table() );
	}

	/**
	 * Insert history rows, all created the same number of days ago.
	 *
	 * @param int $count    The number of rows.
	 * @param int $days_ago How many days back they are dated.
	 */
	private function add_history( int $count, int $days_ago ): void {
		global $wpdb;
		$at = gmdate( 'Y-m-d H:i:s', time() - $days_ago * DAY_IN_SECONDS );
		$wpdb->query( 'INSERT INTO ' . History::table() . " (action, created_at) VALUES ('edit', '$at')" . str_repeat( ", ('edit', '$at')", $count - 1 ) );
	}

	public function test_history_cap_1000_and_age_365_after_one_run() {
		global $wpdb;
		// The old rows get the newest ids, so the row cap (which keeps the newest 1000 by id) cannot remove them: only the age delete can.
		$this->add_history( 1090, 0 );
		$this->add_history( 10, 400 );
		CleanupJob::run( 0.0 );

		$this->assertSame( 1000, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . History::table() ) );
		$this->assertSame( 0, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . History::table() . " WHERE created_at < '" . gmdate( 'Y-m-d H:i:s', time() - 365 * DAY_IN_SECONDS ) . "'" ) );
	}

	public function test_history_run_issues_at_most_two_limited_deletes() {
		$this->add_history( 500, 400 );
		$this->add_history( 1100, 0 );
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
	}

	public function test_history_filters_clamp_to_their_ranges() {
		add_filter( 'perfhfc_history_max_rows', static fn() => 1 );
		$this->assertSame( 100, CleanupJob::max_rows() );
		remove_all_filters( 'perfhfc_history_max_rows' );
		add_filter( 'perfhfc_history_max_rows', static fn() => 999999 );
		$this->assertSame( 10000, CleanupJob::max_rows() );
		remove_all_filters( 'perfhfc_history_max_rows' );

		add_filter( 'perfhfc_history_days', static fn() => 1 );
		$this->assertSame( 30, CleanupJob::days() );
		remove_all_filters( 'perfhfc_history_days' );
		add_filter( 'perfhfc_history_days', static fn() => 99999 );
		$this->assertSame( 3650, CleanupJob::days() );
	}
}
