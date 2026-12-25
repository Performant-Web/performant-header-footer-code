<?php
/**
 * Tests for ChangeService: every change and its history entry in one transaction (SPEC §8 F1, F3; Must never 7).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Snippets;
use WP_UnitTestCase;

// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * ChangeService against real InnoDB tables.
 */
class ChangeServiceTest extends WP_UnitTestCase {

	const GA = '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>';

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::activate();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	public function tear_down() {
		remove_all_filters( 'perfhfc_capability' );
		remove_all_filters( 'query' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfhfc_snippets, {$wpdb->prefix}perfhfc_history" );
		foreach ( array( 'perfhfc_front', 'perfhfc_db_version', 'perfhfc_settings', 'perfhfc_state' ) as $name ) {
			delete_option( $name );
		}
		wp_cache_delete( 'on', 'perfhfc' );
	}

	private function values( array $over = array() ): array {
		return array_merge(
			array(
				'title'       => 'GA',
				'code'        => self::GA,
				'spot'        => 'head',
				'rule'        => 'everywhere',
				'rule_values' => '',
				'audience'    => 'everyone',
				'priority'    => 10,
				'status'      => 'on',
			),
			$over
		);
	}

	private function add( array $over = array() ): array {
		return ChangeService::commit( 'added', 0, $this->values( $over ) );
	}

	private function entries(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . History::table() . ' ORDER BY id', ARRAY_A );
	}

	private function login_as( string $login ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator', 'user_login' => $login ) ) );
		grant_super_admin( get_current_user_id() );
	}

	public function test_added_stores_snippet_entry_count_and_fires_hook() {
		$fired = array();
		add_action(
			'perfhfc_changed',
			static function ( $action, $id, $history_id ) use ( &$fired ) {
				$fired[] = array( $action, $id, $history_id );
			},
			10,
			3
		);
		$r = $this->add();
		$this->assertSame( 'saved', $r['status'] );
		$this->assertSame( 1, $r['revision'] );
		$row = Snippets::get( $r['id'] );
		$this->assertSame( 'on', $row['status'] );
		$this->assertSame( 1, $row['revision'] );
		$entries = $this->entries();
		$this->assertCount( 1, $entries );
		$this->assertSame( 'added', $entries[0]['action'] );
		$this->assertNull( $entries[0]['before'] );
		$this->assertSame( self::GA, json_decode( $entries[0]['after'], true )['code'] );
		$this->assertSame( 1, get_option( 'perfhfc_front' )['on'] );
		$this->assertSame( array( array( 'added', $r['id'], $r['history_id'] ) ), $fired );
	}

	public function test_edit_logs_changed_field_and_unchanged_writes_nothing() {
		$this->login_as( 'maria' );
		$id = $this->add( array( 'code' => 'A' ) )['id'];
		$r  = ChangeService::commit( 'edited', $id, $this->values( array( 'code' => 'B' ) ), 1 );
		$this->assertSame( 'saved', $r['status'] );
		$this->assertSame( 2, $r['revision'] );
		$e = $this->entries()[1];
		$this->assertSame( 'edited', $e['action'] );
		$this->assertSame( 'maria', $e['user_login'] );
		$this->assertSame( 'code', $e['fields'] );
		$this->assertSame( 'A', json_decode( $e['before'], true )['code'] );
		$this->assertSame( 'B', json_decode( $e['after'], true )['code'] );

		$again = ChangeService::commit( 'edited', $id, $this->values( array( 'code' => 'B' ) ), 2 );
		$this->assertSame( 'unchanged', $again['status'] );
		$this->assertCount( 2, $this->entries() );
		$this->assertSame( 2, Snippets::get( $id )['revision'] );
	}

	public function test_conflicts_name_the_first_user() {
		$this->login_as( 'first' );
		$id = $this->add( array( 'code' => 'zero' ) )['id'];
		ChangeService::commit( 'edited', $id, $this->values( array( 'code' => 'one' ) ), 1 );
		ChangeService::commit( 'edited', $id, $this->values( array( 'code' => 'two' ) ), 2 );
		$this->assertSame( 3, Snippets::get( $id )['revision'] );

		$this->login_as( 'second' );
		$ok = ChangeService::commit( 'edited', $id, $this->values( array( 'code' => 'mine' ) ), 3 );
		$this->assertSame( 4, $ok['revision'] );
		$this->login_as( 'third' );
		$late = ChangeService::commit( 'edited', $id, $this->values( array( 'code' => 'late' ) ), 3 );
		$this->assertSame( 'conflict', $late['status'] );
		$this->assertSame( 'second', $late['by'] );
		$this->assertNotSame( '', $late['at'] );
		$this->assertSame( 'mine', Snippets::get( $id )['code'] );

		ChangeService::commit( 'off', $id );
		$after_off = ChangeService::commit( 'edited', $id, $this->values( array( 'code' => 'x' ) ), 4 );
		$this->assertSame( 'conflict', $after_off['status'] );
	}

	public function test_on_off_deleted_and_gone() {
		$id = $this->add()['id'];
		$this->assertSame( 'already', ChangeService::commit( 'on', $id )['status'] );
		$this->assertCount( 1, $this->entries() );

		$this->assertSame( 'saved', ChangeService::commit( 'off', $id )['status'] );
		$e = $this->entries()[1];
		$this->assertSame( array( 'status' => 'on' ), json_decode( $e['before'], true ) );
		$this->assertSame( 0, get_option( 'perfhfc_front' )['on'] );

		$this->assertSame( 'saved', ChangeService::commit( 'deleted', $id )['status'] );
		$last = $this->entries()[2];
		$this->assertSame( 'deleted', $last['action'] );
		$this->assertSame( self::GA, json_decode( $last['before'], true )['code'] );
		$this->assertNull( $last['after'] );
		$this->assertNull( Snippets::get( $id ) );

		foreach ( array( 'on', 'off', 'deleted', 'edited' ) as $action ) {
			$this->assertSame( 'gone', ChangeService::commit( $action, $id, $this->values() )['status'] );
		}
		$this->assertCount( 3, $this->entries() );
	}

	public function test_failed_history_insert_rolls_everything_back() {
		global $wpdb;
		$id = $this->add( array( 'code' => 'A' ) )['id'];
		add_filter(
			'query',
			static function ( $sql ) use ( $wpdb ) {
				if ( 0 === strpos( ltrim( $sql ), 'INSERT INTO `' . $wpdb->prefix . 'perfhfc_history`' ) ) {
					return str_replace( $wpdb->prefix . 'perfhfc_history', $wpdb->prefix . 'perfhfc_history_missing', $sql );
				}
				return $sql;
			}
		);
		$quiet = $wpdb->suppress_errors( true );
		$r     = ChangeService::commit( 'edited', $id, $this->values( array( 'code' => 'B' ) ), 1 );
		$wpdb->suppress_errors( $quiet );
		remove_all_filters( 'query' );
		$this->assertSame( 'db_error', $r['status'] );
		$this->assertStringContainsString( 'perfhfc_history_missing', $r['error'] );
		$row = Snippets::get( $id );
		$this->assertSame( 'A', $row['code'] );
		$this->assertSame( 1, $row['revision'] );
		$this->assertCount( 1, $this->entries() );
	}

	public function test_permissions() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		foreach ( ChangeService::ACTIONS as $action ) {
			$this->assertSame( 'denied', ChangeService::commit( $action, 1, $this->values() )['status'] );
		}
		$this->assertCount( 0, $this->entries() );

		$this->login_as( 'owner' );
		$id = $this->add()['id'];
		add_filter(
			'perfhfc_capability',
			static function () {
				return 'read';
			}
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 'saved', ChangeService::commit( 'off', $id )['status'] );
		foreach ( array( 'added', 'edited', 'on', 'deleted' ) as $action ) {
			$this->assertSame( 'denied', ChangeService::commit( $action, $id, $this->values( array( 'code' => 'z' ) ) )['status'] );
		}
	}

	public function test_object_cache_entry_is_cleared() {
		wp_cache_set( 'on', array( 'x' ), 'perfhfc' );
		$this->add();
		$this->assertFalse( wp_cache_get( 'on', 'perfhfc' ) );
	}

	public function test_query_budget() {
		global $wpdb;
		$before = $wpdb->num_queries;
		$id     = $this->add()['id'];
		$this->assertLessThanOrEqual( 15, $wpdb->num_queries - $before );
		$before = $wpdb->num_queries;
		ChangeService::commit( 'edited', $id, $this->values( array( 'code' => 'new' ) ), 1 );
		$this->assertLessThanOrEqual( 15, $wpdb->num_queries - $before );
	}

	private function setting( string $action, array $submitted ): array {
		// The dev site's lab answers pre_wp_mail itself; these tests use the suite's mock mailer.
		remove_all_filters( 'pre_wp_mail' );
		return ChangeService::commit_setting( $action, $submitted );
	}

	public function test_each_setting_action_writes_one_entry() {
		$admin = get_option( 'admin_email' );
		$r     = $this->setting( 'alerts_on', array( 'alerts' => true, 'alerts_to' => 'owner@example.test' ) );
		$this->assertSame( 'saved', $r['status'] );
		$this->assertSame( 0, $r['id'] );
		$r = $this->setting( 'alerts_to', array( 'alerts_to' => 'new@example.test' ) );
		$this->assertSame( 'saved', $r['status'] );
		$r = $this->setting( 'alerts_off', array( 'alerts' => false ) );
		$this->assertSame( 'saved', $r['status'] );
		$r = $this->setting( 'keep_data', array( 'keep_data' => true ) );
		$this->assertSame( 'saved', $r['status'] );

		$entries = $this->entries();
		$this->assertCount( 4, $entries );
		$this->assertSame( array( 'alerts_on', 'alerts_to', 'alerts_off', 'keep_data' ), array_column( $entries, 'action' ) );
		$this->assertSame( array( '0', '0', '0', '0' ), array_column( $entries, 'snippet_id' ) );
		$this->assertSame( array( 'alerts,alerts_to', 'alerts_to', 'alerts', 'keep_data' ), array_column( $entries, 'fields' ) );
		$this->assertSame( array( 'alerts' => false, 'alerts_to' => $admin ), json_decode( $entries[0]['before'], true ) );
		$this->assertSame( array( 'alerts' => true, 'alerts_to' => 'owner@example.test' ), json_decode( $entries[0]['after'], true ) );
		$this->assertSame( array( 'alerts' => true, 'alerts_to' => 'new@example.test' ), json_decode( $entries[1]['after'], true ) );
		$this->assertSame( array( 'alerts' => false, 'alerts_to' => 'new@example.test' ), json_decode( $entries[2]['after'], true ) );
		$this->assertSame( array( 'keep_data' => false ), json_decode( $entries[3]['before'], true ) );
		$this->assertSame( array( 'keep_data' => true ), json_decode( $entries[3]['after'], true ) );

		$settings = ChangeService::settings();
		$this->assertFalse( $settings['alerts'] );
		$this->assertSame( 'new@example.test', $settings['alerts_to'] );
		$this->assertTrue( $settings['keep_data'] );
	}

	public function test_setting_unchanged_and_denied_write_nothing() {
		$this->assertSame( 'unchanged', $this->setting( 'alerts_off', array( 'alerts' => false ) )['status'] );
		$this->assertSame( 'unchanged', $this->setting( 'keep_data', array( 'keep_data' => false ) )['status'] );
		add_filter(
			'perfhfc_capability',
			static function () {
				return 'read';
			}
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 'denied', $this->setting( 'alerts_on', array( 'alerts' => true ) )['status'] );
		$this->assertCount( 0, $this->entries() );
		$this->assertFalse( ChangeService::settings()['alerts'] );
	}

	public function test_failed_setting_history_insert_rolls_back_and_sends_nothing() {
		global $wpdb;
		reset_phpmailer_instance();
		add_filter(
			'query',
			static function ( $sql ) use ( $wpdb ) {
				if ( 0 === strpos( ltrim( $sql ), 'INSERT INTO `' . $wpdb->prefix . 'perfhfc_history`' ) ) {
					return str_replace( $wpdb->prefix . 'perfhfc_history', $wpdb->prefix . 'perfhfc_history_missing', $sql );
				}
				return $sql;
			}
		);
		$quiet = $wpdb->suppress_errors( true );
		$r     = $this->setting( 'alerts_on', array( 'alerts' => true, 'alerts_to' => 'owner@example.test' ) );
		$wpdb->suppress_errors( $quiet );
		remove_all_filters( 'query' );
		$this->assertSame( 'db_error', $r['status'] );
		wp_cache_flush();
		$this->assertFalse( ChangeService::settings()['alerts'] );
		$this->assertCount( 0, $this->entries() );
		$this->assertCount( 0, tests_retrieve_phpmailer_instance()->mock_sent );
	}

	public function test_query_budget_with_alerts_on() {
		global $wpdb;
		$this->assertSame( 'saved', $this->setting( 'alerts_on', array( 'alerts' => true, 'alerts_to' => 'owner@example.test' ) )['status'] );
		$this->assertTrue( ChangeService::settings()['alerts'] );
		reset_phpmailer_instance();
		$before = $wpdb->num_queries;
		$this->add();
		$this->assertLessThanOrEqual( 15, $wpdb->num_queries - $before );
		$this->assertCount( 1, tests_retrieve_phpmailer_instance()->mock_sent );
	}

	public function test_import_source_is_stored(): void {
		global $wpdb;
		$values = array(
			'title'       => 'T',
			'code'        => '<!-- x -->',
			'spot'        => 'head',
			'rule'        => 'everywhere',
			'rule_values' => '',
			'audience'    => 'everyone',
			'priority'    => 10,
			'status'      => 'off',
		);
		ChangeService::commit( 'added', 0, $values, null, 'import' );
		ChangeService::commit( 'added', 0, $values, null, 'cli' );
		ChangeService::commit( 'added', 0, $values );
		$this->assertSame( array( 'import', 'cli', 'screen' ), $wpdb->get_col( 'SELECT source FROM ' . History::table() . ' ORDER BY id' ) );
	}
}
