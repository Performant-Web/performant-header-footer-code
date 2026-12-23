<?php
/**
 * Tests for History's reads (SPEC §8 F3).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Lifecycle;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * History::latest_for() against the real table.
 */
class HistoryTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::activate();
	}

	public function tear_down() {
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfhfc_snippets, {$wpdb->prefix}perfhfc_history" );
		foreach ( array( 'perfhfc_front', 'perfhfc_db_version', 'perfhfc_settings', 'perfhfc_state' ) as $name ) {
			delete_option( $name );
		}
	}

	private function log( int $snippet, string $login ): int {
		return History::insert(
			array(
				'snippet_id' => $snippet,
				'action'     => 'edited',
				'user_id'    => 1,
				'user_login' => $login,
				'source'     => 'screen',
				'fields'     => 'code',
				'before'     => null,
				'after'      => null,
				'created_at' => '2026-01-01 10:00:00',
			)
		);
	}

	public function test_latest_for_returns_newest_entry_per_snippet_in_one_query() {
		global $wpdb;
		$this->log( 1, 'a' );
		$this->log( 2, 'b' );
		$this->log( 1, 'c' );

		$before = $wpdb->num_queries;
		$latest = History::latest_for( array( 1, 2, 3 ) );
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame( 'c', $latest[1]['user_login'] );
		$this->assertSame( 'b', $latest[2]['user_login'] );
		$this->assertArrayNotHasKey( 3, $latest );
		$this->assertSame( array(), History::latest_for( array() ) );
	}

	public function test_erase_user_is_one_update_and_with_address_matches_case_insensitively() {
		global $wpdb;
		$this->log( 1, 'a' );
		$this->log( 2, 'a' );
		History::insert(
			array(
				'snippet_id' => 0,
				'action'     => 'alerts_to',
				'user_id'    => 2,
				'user_login' => 'b',
				'source'     => 'screen',
				'fields'     => 'alerts_to',
				'before'     => '{"alerts":true,"alerts_to":"Maria@Example.com"}',
				'after'      => '{"alerts":true,"alerts_to":"other@example.com"}',
				'created_at' => '2026-01-01 10:00:00',
			)
		);

		$held = History::with_address( 'maria@example.com', 1 );
		$this->assertCount( 1, $held['rows'] );
		$this->assertFalse( $held['full'] );
		$this->assertSame( array(), History::with_address( 'aria@example.com', 1 )['rows'] );

		$before = $wpdb->num_queries;
		$this->assertSame( 2, History::erase_user( 1 ) );
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame( array(), History::by_user( 1, 1 ) );
		$this->assertCount( 1, History::by_user( 2, 1 ) );
	}
}
