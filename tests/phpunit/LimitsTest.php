<?php
/**
 * SPEC §12 "Must never 8": every limit holds at full size, in one place.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Admin\Actions;
use Performant\HeaderFooterCode\CodeCheck;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Jobs\CleanupJob;
use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Rules;
use Performant\HeaderFooterCode\Snippets;
use Performant\HeaderFooterCode\Transfer;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
// phpcs:disable WordPress.Security.NonceVerification, WordPress.NamingConventions.PrefixAllGlobals

/**
 * Must never 8 (SPEC §12): the snippet cap, the code size, the history caps and Rules at scale.
 */
class LimitsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Real tables, so the queries run against InnoDB as they do in production.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::ensure();
		$this->wipe();
	}

	public function tear_down() {
		remove_all_filters( 'perfhfc_max_snippets' );
		remove_all_filters( 'perfhfc_history_days' );
		remove_all_filters( 'perfhfc_history_max_rows' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . Snippets::table() );
		$wpdb->query( 'TRUNCATE TABLE ' . History::table() );
		delete_option( 'perfhfc_state' );
		delete_option( 'perfhfc_events' );
	}

	/**
	 * Insert $count snippets with the given values, in one query.
	 *
	 * @param int                 $count The number of rows.
	 * @param array<string,mixed> $over  Values that differ from the defaults.
	 */
	private function add_snippets( int $count, array $over = array() ): void {
		global $wpdb;
		for ( $i = 1; $i <= $count; $i++ ) {
			Snippets::insert(
				array_merge(
					array(
						'title'       => "S$i",
						'code'        => '<!-- x -->',
						'spot'        => 'head',
						'rule'        => 'everywhere',
						'rule_values' => '',
						'audience'    => 'everyone',
						'priority'    => 10,
						'status'      => 'on',
					),
					$over
				)
			);
		}
	}

	/**
	 * A one-snippet export in the format Transfer::check_import() reads.
	 */
	private function export_text(): string {
		return (string) wp_json_encode(
			array(
				'plugin'   => 'performant-header-footer-code',
				'format'   => 1,
				'snippets' => array(
					array(
						'title'       => 'One',
						'code'        => '<!-- one -->',
						'spot'        => 'head',
						'rule'        => 'everywhere',
						'rule_values' => '',
						'audience'    => 'everyone',
						'priority'    => 10,
					),
				),
			)
		);
	}

	/**
	 * Post a new snippet (id 0) through the admin-post save handler, as an administrator.
	 *
	 * @return string The redirect location the handler tried.
	 */
	private function submit_new(): string {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );
		Actions::register();
		$location = '';
		add_filter(
			'wp_redirect',
			static function ( $to ) use ( &$location ) {
				$location = (string) $to;
				throw new \RuntimeException( 'redirected' );
			}
		);
		$_POST    = wp_slash(
			array(
				'action'   => 'perfhfc_save',
				'id'       => 0,
				'_wpnonce' => wp_create_nonce( 'perfhfc_save_0' ),
				'title'    => 'Over the cap',
				'code'     => '<!-- over -->',
				'spot'     => 'head',
				'rule'     => 'everywhere',
				'audience' => 'everyone',
				'priority' => '10',
				'status'   => 'on',
				'revision' => '0',
			)
		);
		$_REQUEST = $_POST;
		try {
			do_action( 'admin_post_perfhfc_save' );
		} catch ( \RuntimeException $e ) {
			return $location;
		} finally {
			$_POST    = array();
			$_REQUEST = array();
			remove_all_filters( 'wp_redirect' );
		}
		return '';
	}

	public function test_snippet_cap_at_100_refuses_new_saves_and_imports() {
		$this->add_snippets( 100 );
		$this->assertSame( 100, Snippets::count() );
		$this->assertTrue( Snippets::at_cap() );

		$location = $this->submit_new();
		parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $args );
		$this->assertSame( 'add', $args['view'] ?? null );
		$stash = get_transient( 'perfhfc_form_' . get_current_user_id() );
		$this->assertIsArray( $stash );
		$this->assertSame(
			'100 snippets is the limit. Delete a snippet, or raise it with the perfhfc_max_snippets filter.',
			$stash['message']
		);
		$this->assertSame( 100, Snippets::count() );

		$import = Transfer::check_import( $this->export_text() );
		$this->assertFalse( $import['ok'] );
		$this->assertStringStartsWith( '100 snippets is the limit.', $import['error'] );
		$this->assertSame( 100, Snippets::count() );
	}

	public function test_snippet_cap_clamps_the_filter_to_1_and_500() {
		$this->assertSame( 100, Snippets::max() );
		add_filter( 'perfhfc_max_snippets', static fn() => 0 );
		$this->assertSame( 1, Snippets::max() );
		remove_all_filters( 'perfhfc_max_snippets' );
		add_filter( 'perfhfc_max_snippets', static fn() => 1000 );
		$this->assertSame( 500, Snippets::max() );
	}

	public function test_code_is_saved_up_to_32_kb_and_refused_above() {
		$this->assertTrue( CodeCheck::check( array( 'code' => str_repeat( 'a', CodeCheck::MAX_BYTES ) ) )['ok'] );
		$refused = CodeCheck::check( array( 'code' => str_repeat( 'a', CodeCheck::MAX_BYTES + 1 ) ) );
		$this->assertFalse( $refused['ok'] );
		$this->assertSame( 'This code is 33 KB. The limit is 32 KB.', $refused['error'] );
	}

	public function test_a_40_kb_row_is_listed_by_size_and_not_put_in_the_editor() {
		global $wpdb;
		$id = Snippets::insert(
			array(
				'title'       => 'Big',
				'code'        => '<!-- x -->',
				'spot'        => 'head',
				'rule'        => 'everywhere',
				'rule_values' => '',
				'audience'    => 'everyone',
				'priority'    => 10,
				'status'      => 'on',
			)
		);
		// Written around the plugin, as the lab does: the limit is for what we show.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}perfhfc_snippets SET code = REPEAT('a', %d) WHERE id = %d", 40 * 1024, $id ) );

		$row = Snippets::get( $id );
		$this->assertSame( 40 * 1024, $row['code_bytes'] );
		$this->assertTrue( $row['too_big'] );
		$this->assertSame( Snippets::SHOW_LIMIT, strlen( $row['code'] ) );
		$this->assertSame( 40 * 1024, Snippets::list()[0]['code_bytes'] );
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
		$this->add_history( 10, 400 );
		$this->add_history( 1090, 0 );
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

	/**
	 * Go to an address the way a visitor's request names it.
	 *
	 * @param string $uri The request URI.
	 */
	private function visit( string $uri ): void {
		$this->go_to( $uri );
		$_SERVER['REQUEST_URI'] = $uri;
	}

	public function test_rules_at_scale_add_no_query_and_are_timed() {
		global $wpdb;
		$addresses = array();
		for ( $i = 1; $i <= 20; $i++ ) {
			$addresses[] = "/page-$i/*";
		}
		$snippets = array();
		for ( $i = 1; $i <= 100; $i++ ) {
			$snippets[] = array(
				'rule'        => 'urls',
				'rule_values' => implode( "\n", $addresses ),
				'audience'    => 'everyone',
			);
			$snippets[] = array(
				'rule'        => 'archives',
				'rule_values' => 'taxonomy,author,date,post_type',
				'audience'    => 'everyone',
			);
		}
		$this->visit( '/shop/boots/' );

		$before = $wpdb->num_queries;
		$start  = microtime( true );
		$hits   = 0;
		foreach ( $snippets as $snippet ) {
			$hits += Rules::applies( $snippet ) ? 1 : 0;
		}
		$elapsed = microtime( true ) - $start;

		$this->assertSame( $before, $wpdb->num_queries );
		$this->assertSame( 0, $hits );
		// Recorded, not asserted: a fixed threshold would fail on a slow runner (SPEC §10 asks for a timing, not a gate).
		fwrite( STDERR, sprintf( "\nRules over 200 snippets (100 urls x 20 addresses, 100 archives): %.3f ms\n", $elapsed * 1000 ) );
	}
}
