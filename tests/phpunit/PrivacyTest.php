<?php
/**
 * Tests for Privacy: the personal-data exporter, the eraser and the privacy-policy text (SPEC §13, CORE C13).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Plugin;
use Performant\HeaderFooterCode\Privacy;
use Performant\HeaderFooterCode\Snippets;
use WP_UnitTestCase;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Privacy against real InnoDB tables, through the callbacks WordPress's privacy tools call.
 */
class PrivacyTest extends WP_UnitTestCase {

	/**
	 * User IDs by login.
	 *
	 * @var array<string, int>
	 */
	private array $users = array();

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		remove_all_filters( 'pre_wp_mail' );
		$this->wipe();
		Lifecycle::activate();
		Plugin::boot();
		foreach ( array( 'maria', 'sam', 'boss' ) as $login ) {
			// ChangeService commits, so users made by an earlier test are still there.
			$user                  = get_user_by( 'login', $login );
			$this->users[ $login ] = $user ? (int) $user->ID : self::factory()->user->create(
				array( 'role' => 'administrator', 'user_login' => $login, 'user_email' => $login . '@example.com' )
			);
			if ( is_multisite() ) {
				grant_super_admin( $this->users[ $login ] );
			}
		}
	}

	public function tear_down() {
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

	private function as_user( string $login ): void {
		wp_set_current_user( $this->users[ $login ] );
	}

	private function snippet( string $title ): int {
		return (int) ChangeService::commit(
			'added',
			0,
			array( 'title' => $title, 'code' => '<!-- x -->', 'spot' => 'head', 'rule' => 'everywhere', 'rule_values' => '', 'audience' => 'everyone', 'priority' => 10, 'status' => 'on' )
		)['id'];
	}

	private function edit( int $id, string $title ): void {
		$revision = (int) Snippets::get( $id )['revision'];
		ChangeService::commit( 'edited', $id, array_merge( Snippets::get( $id ), array( 'title' => $title ) ), $revision );
	}

	/** Maria adds and edits a snippet; boss points alerts at maria, then at owner; sam edits once. */
	private function scenario(): void {
		$this->as_user( 'maria' );
		$id = $this->snippet( 'GA' );
		$this->edit( $id, 'GA 4' );
		$this->as_user( 'boss' );
		$this->assertSame( 'saved', ChangeService::commit_setting( 'alerts_on', array( 'alerts' => true, 'alerts_to' => 'maria@example.com' ) )['status'] );
		$this->assertSame( 'saved', ChangeService::commit_setting( 'alerts_to', array( 'alerts_to' => 'owner@example.com' ) )['status'] );
		$this->as_user( 'sam' );
		$this->edit( $id, 'GA by Sam' );
	}

	private function registered( string $filter ): callable {
		$all = apply_filters( $filter, array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- core's filter.
		$this->assertArrayHasKey( 'performant-header-footer-code', $all );
		$this->assertSame( 'Header & Footer Code', $all['performant-header-footer-code'][ str_contains( $filter, 'export' ) ? 'exporter_friendly_name' : 'eraser_friendly_name' ] );
		return $all['performant-header-footer-code']['callback'];
	}

	private function export( string $email, int $page = 1 ): array {
		return call_user_func( $this->registered( 'wp_privacy_personal_data_exporters' ), $email, $page );
	}

	private function erase( string $email, int $page = 1 ): array {
		return call_user_func( $this->registered( 'wp_privacy_personal_data_erasers' ), $email, $page );
	}

	private function fields( array $item ): array {
		return array_column( $item['data'], 'value', 'name' );
	}

	private function in_group( array $items, string $group ): array {
		return array_values( array_filter( $items, static fn( $item ) => $group === $item['group_id'] ) );
	}

	public function test_exporter_returns_a_users_entries_and_the_entries_holding_their_address() {
		$this->scenario();
		$result = $this->export( 'maria@example.com' );
		$this->assertTrue( $result['done'] );
		$this->assertSame( array(), $this->in_group( $result['data'], 'perfhfc-settings' ) );
		$items = $this->in_group( $result['data'], 'perfhfc-history' );
		$this->assertCount( 4, $items );
		$actions = array_map( fn( $item ) => $this->fields( $item )['Action'], $items );
		$this->assertSame( array( 'Added', 'Edited', 'Alerts turned on', 'Alert address changed' ), $actions );
		foreach ( $items as $item ) {
			$fields = $this->fields( $item );
			$this->assertArrayHasKey( 'Time', $fields );
			$this->assertArrayHasKey( 'Snippet', $fields );
			$this->assertStringStartsWith( 'perfhfc-history-', $item['item_id'] );
			$this->assertSame( 'Header & Footer Code history', $item['group_label'] );
		}
		$this->assertSame( 'GA', $this->fields( $items[0] )['Snippet'] );
		$this->assertSame( 'screen', $this->fields( $items[0] )['Source'] );
		$this->assertSame( 'Settings', $this->fields( $items[2] )['Snippet'] );
		$this->assertSame( 'maria@example.com', $this->fields( $items[2] )['Alert address'] );
		$this->assertNotContains( 'GA by Sam', array_map( fn( $item ) => $this->fields( $item )['Snippet'], $items ) );
	}

	public function test_exporter_does_not_repeat_an_entry_that_is_both_theirs_and_holds_their_address() {
		$this->as_user( 'maria' );
		ChangeService::commit_setting( 'alerts_on', array( 'alerts' => true, 'alerts_to' => 'maria@example.com' ) );
		$result = $this->export( 'maria@example.com' );
		$this->assertCount( 1, $this->in_group( $result['data'], 'perfhfc-history' ) );
		$this->assertCount( 1, $this->in_group( $result['data'], 'perfhfc-settings' ) );
	}

	public function test_exporter_for_the_live_address_returns_its_entry_and_the_settings_item() {
		$this->scenario();
		$result  = $this->export( 'OWNER@example.com' );
		$history = $this->in_group( $result['data'], 'perfhfc-history' );
		$this->assertCount( 1, $history );
		$this->assertSame( 'Alert address changed', $this->fields( $history[0] )['Action'] );
		$settings = $this->in_group( $result['data'], 'perfhfc-settings' );
		$this->assertCount( 1, $settings );
		$this->assertSame( 'Header & Footer Code settings', $settings[0]['group_label'] );
		$this->assertSame( 'owner@example.com', $this->fields( $settings[0] )['Change-alert address'] );
	}

	public function test_eraser_blanks_the_user_and_the_address_and_changes_no_snippet() {
		global $wpdb;
		$this->scenario();
		$snippets = $wpdb->get_results( 'SELECT * FROM ' . Snippets::table() . ' ORDER BY id', ARRAY_A );
		$count    = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . History::table() );
		$sam      = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . History::table() . ' WHERE user_id = %d', $this->users['sam'] ), ARRAY_A );

		$result = $this->erase( 'maria@example.com' );
		$this->assertTrue( $result['items_removed'] );
		$this->assertFalse( $result['items_retained'] );
		$this->assertTrue( $result['done'] );

		$this->assertSame( 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . History::table() . ' WHERE user_id = %d', $this->users['maria'] ) ) );
		$this->assertSame( 2, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . History::table() . " WHERE user_id = 0 AND user_login = '(erased)'" ) );
		$this->assertSame( 0, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . History::table() . " WHERE `before` LIKE '%maria@%' OR `after` LIKE '%maria@%'" ) );
		$alerts = $wpdb->get_results( 'SELECT `before`, `after` FROM ' . History::table() . " WHERE action IN ('alerts_on','alerts_to') ORDER BY id", ARRAY_A );
		$this->assertSame( '(erased)', json_decode( $alerts[0]['after'], true )['alerts_to'] );
		$this->assertSame( '(erased)', json_decode( $alerts[1]['before'], true )['alerts_to'] );
		$this->assertSame( 'owner@example.com', json_decode( $alerts[1]['after'], true )['alerts_to'] );

		$this->assertSame( $sam, $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . History::table() . ' WHERE id = %d', $sam['id'] ), ARRAY_A ) );
		$this->assertSame( $snippets, $wpdb->get_results( 'SELECT * FROM ' . Snippets::table() . ' ORDER BY id', ARRAY_A ) );
		$this->assertSame( $count, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . History::table() ) );
		$this->assertFalse( $this->erase( 'maria@example.com' )['items_removed'] );
	}

	public function test_eraser_retains_the_live_alert_address_with_the_message() {
		$this->scenario();
		$result = $this->erase( 'owner@example.com' );
		$this->assertTrue( $result['items_retained'] );
		$this->assertSame( array( Privacy::RETAINED ), $result['messages'] );
		$this->assertSame( 'The change-alert address is a site setting: change it on Settings → Header & Footer Code.', Privacy::RETAINED );
		$this->assertSame( 'owner@example.com', ChangeService::settings()['alerts_to'] );
	}

	public function test_exporter_pages_100_entries_by_id() {
		$this->as_user( 'maria' );
		for ( $i = 1; $i <= 150; $i++ ) {
			History::insert(
				array( 'snippet_id' => $i, 'action' => 'edited', 'user_id' => $this->users['maria'], 'user_login' => 'maria', 'source' => 'cli', 'fields' => 'code', 'before' => null, 'after' => null, 'created_at' => '2026-12-01 10:00:00' )
			);
		}
		$first = $this->export( 'maria@example.com', 1 );
		$this->assertCount( 100, $first['data'] );
		$this->assertFalse( $first['done'] );
		$this->assertSame( 'Snippet #1', $this->fields( $first['data'][0] )['Snippet'] );
		$this->assertSame( 'cli', $this->fields( $first['data'][0] )['Source'] );
		$second = $this->export( 'maria@example.com', 2 );
		$this->assertCount( 50, $second['data'] );
		$this->assertTrue( $second['done'] );
		$this->assertSame( 'Snippet #101', $this->fields( $second['data'][0] )['Snippet'] );
	}

	public function test_callbacks_return_quietly_without_the_table() {
		global $wpdb;
		$this->scenario();
		$wpdb->query( 'DROP TABLE IF EXISTS ' . History::table() );
		$errors = array();
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			static function ( $errno, $message ) use ( &$errors ) {
				$errors[] = $message;
				return true;
			}
		);
		$export = $this->export( 'maria@example.com' );
		$erase  = $this->erase( 'maria@example.com' );
		restore_error_handler();
		$this->assertSame( array(), $errors );
		$this->assertSame( array(), $export['data'] );
		$this->assertTrue( $export['done'] );
		$this->assertFalse( $erase['items_removed'] );
		$this->assertTrue( $erase['done'] );
	}

	public function test_policy_text_is_added_on_admin_init() {
		$this->assertNotFalse( has_action( 'admin_init', array( Privacy::class, 'policy_text' ) ) );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		set_current_screen( 'dashboard' );
		$content = new \ReflectionProperty( \WP_Privacy_Policy_Content::class, 'policy_content' );
		$content->setAccessible( true );
		$previous = $content->getValue();
		$content->setValue( null, array() );
		// Only ours runs: wp_add_privacy_policy_content() refuses to work outside admin_init. The test case restores hooks.
		remove_all_actions( 'admin_init' );
		Privacy::register();
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's action.
		$added = array_column( $content->getValue(), 'policy_text', 'plugin_name' );
		$content->setValue( null, $previous );
		set_current_screen( 'front' );
		$this->assertArrayHasKey( 'Performant Header Footer Code', $added );
		$this->assertStringContainsString( '365 days', $added['Performant Header Footer Code'] );
		$this->assertStringContainsString( 'no cookies', $added['Performant Header Footer Code'] );
	}
}
