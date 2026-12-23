<?php
/**
 * Tests for Copy diagnostics and Site Health → Info (SPEC §8 F6, CORE C8; issue #35).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Admin\SettingsView;
use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\CodeCheck;
use Performant\HeaderFooterCode\Core\Events;
use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Snippets;
use Performant\HeaderFooterCode\Status;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

/**
 * What the block holds, what it never holds, and what it costs.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	const LOGIN = 'secret_login_name';

	const EMAIL = 'owner@example.test';

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::activate();
		$id = self::factory()->user->create( array( 'role' => 'administrator', 'user_login' => self::LOGIN . wp_generate_password( 4, false ), 'user_email' => 'admin-mail' . wp_generate_password( 4, false ) . '@example.test' ) );
		wp_set_current_user( $id );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			grant_super_admin( $id );
		}
	}

	public function tear_down() {
		$this->wipe();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfhfc_snippets, {$wpdb->prefix}perfhfc_history" );
		foreach ( array( 'perfhfc_front', 'perfhfc_db_version', 'perfhfc_settings', 'perfhfc_state', 'perfhfc_events' ) as $name ) {
			delete_option( $name );
		}
	}

	/**
	 * The fixture: three snippets made through ChangeService.
	 *
	 * @return string[] Every code string and title.
	 */
	private function fixture(): array {
		$rows = array(
			array( 'Zebra title', '<!-- https://a.example.org/x.js --> CODE-ONE', 'head', 'everywhere', 'on' ),
			array( 'Yak title', '<!-- https://b.example.org/y.js --> CODE-TWO', 'footer', 'home', 'on' ),
			array( 'Xerus title', '<!-- https://a.example.org/z.js --> CODE-THREE', 'body_open', 'everywhere', 'off' ),
		);
		$seen = array();
		foreach ( $rows as $row ) {
			$result = ChangeService::commit(
				'added',
				0,
				array( 'title' => $row[0], 'code' => $row[1], 'spot' => $row[2], 'rule' => $row[3], 'rule_values' => '', 'audience' => 'everyone', 'priority' => 10, 'status' => $row[4] )
			);
			$this->assertSame( 'saved', $result['status'] );
			$seen[] = $row[0];
			$seen[] = $row[1];
		}
		return $seen;
	}

	public function test_the_text_has_the_counts_and_none_of_the_private_values() {
		$seen = $this->fixture();
		ChangeService::commit_setting( 'alerts_on', array( 'alerts' => true, 'alerts_to' => self::EMAIL ) );
		$text = Status::diagnostics();

		foreach ( array_merge( $seen, array( self::LOGIN, self::EMAIL, 'admin-mail', 'CODE-ONE', 'a.example.org' ) ) as $private ) {
			$this->assertStringNotContainsString( $private, $text );
		}
		$this->assertStringContainsString( 'alerts: on', $text );
		$this->assertStringContainsString( 'on head=1', $text );
		$this->assertStringContainsString( 'on footer=1', $text );
		$this->assertStringContainsString( 'off body_open=1', $text );
		$this->assertStringContainsString( 'everywhere=2', $text );
		$this->assertStringContainsString( 'home=1', $text );
		$hosts = array_unique( array_merge( CodeCheck::hosts( $seen[1] ), CodeCheck::hosts( $seen[3] ) ) );
		$this->assertStringContainsString( 'Different hosts named by on snippets: ' . count( $hosts ), $text );
		$this->assertStringContainsString( 'History entries: ', $text );
	}

	public function test_the_last_line_is_the_newest_event_and_at_most_20_are_listed() {
		Events::record( 'cleanup', array( 'by_age' => 3 ) );
		$lines = explode( "\n", Status::diagnostics() );
		$this->assertStringContainsString( 'cleanup, ok, by_age=3', end( $lines ) );

		for ( $i = 0; $i < 25; $i++ ) {
			Events::failure( 'cleanup', 'oops ' . $i );
		}
		$events = array_filter( explode( "\n", Status::diagnostics() ), static fn( $l ) => 0 === strpos( $l, 'Event ' ) );
		$this->assertCount( 20, $events );
		$this->assertStringContainsString( 'oops 24', reset( $events ) );
	}

	public function test_site_health_has_our_section_with_the_same_labels() {
		$this->fixture();
		$info   = Status::site_health_info( array() );
		$labels = array_column( $info['performant-header-footer-code']['fields'], 'label' );
		$this->assertSame( array_keys( Status::diagnostic_fields() ), $labels );
		$this->assertSame( 'Performant Header Footer Code', $info['performant-header-footer-code']['label'] );
		foreach ( $info['performant-header-footer-code']['fields'] as $field ) {
			$this->assertFalse( $field['private'] );
			foreach ( array( 'Zebra title', self::LOGIN, self::EMAIL ) as $private ) {
				$this->assertStringNotContainsString( $private, $field['value'] );
			}
		}
	}

	public function test_missing_tables_show_the_line_and_run_no_further_query() {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfhfc_snippets, {$wpdb->prefix}perfhfc_history" );
		$count = 0;
		$watch = static function ( $sql ) use ( &$count ) {
			if ( false !== strpos( $sql, 'perfhfc_' ) && false === strpos( $sql, 'SHOW TABLE STATUS' ) && false === strpos( $sql, 'options' ) ) {
				++$count;
			}
			return $sql;
		};
		add_filter( 'query', $watch );
		$text = Status::diagnostics();
		remove_filter( 'query', $watch );
		$this->assertStringContainsString( 'Snippets: tables missing: ', $text );
		$this->assertStringContainsString( 'History entries: tables missing: ', $text );
		$this->assertSame( 0, $count );
	}

	public function test_the_filter_is_registered_on_admin_screens_without_a_query() {
		set_current_screen( 'dashboard' );
		$count = 0;
		$watch = static function ( $sql ) use ( &$count ) {
			if ( false !== strpos( $sql, 'perfhfc_' ) ) {
				++$count;
			}
			return $sql;
		};
		add_filter( 'query', $watch );
		add_filter( 'debug_information', array( Status::class, 'site_health_info' ) );
		remove_filter( 'query', $watch );
		$this->assertSame( 0, $count );
	}

	public function test_the_block_stays_within_the_budget_and_is_there_for_a_view_only_user() {
		global $wpdb;
		$this->fixture();
		for ( $i = 0; $i < 100; $i++ ) {
			Snippets::insert( array( 'title' => 'S' . $i, 'code' => '<!-- ' . $i . ' -->', 'spot' => 'head', 'rule' => 'everywhere', 'rule_values' => '', 'audience' => 'everyone', 'priority' => 10, 'status' => 'on' ) );
		}
		$table = History::table();
		$copy  = "INSERT INTO {$table} (snippet_id, action, user_id, user_login, source, fields, created_at) SELECT snippet_id, action, user_id, user_login, source, fields, created_at FROM {$table}";
		for ( $i = 0; $i < 10; $i++ ) {
			$wpdb->query( $copy ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL, table names only.
		}
		$viewer = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $viewer );
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps, 10, 2 );

		$count = 0;
		$watch = static function ( $sql ) use ( &$count ) {
			if ( false !== strpos( $sql, 'perfhfc_' ) ) {
				++$count;
			}
			return $sql;
		};
		add_filter( 'query', $watch );
		$html = SettingsView::foot();
		remove_filter( 'query', $watch );

		$this->assertLessThanOrEqual( 4, $count );
		$this->assertStringContainsString( '<textarea id="perfhfc-diagnostics"', $html );
		$this->assertStringContainsString( 'readonly', $html );
		$this->assertStringNotContainsString( 'Zebra title', $html );
	}
}
