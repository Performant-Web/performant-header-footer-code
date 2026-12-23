<?php
/**
 * Tests for the History tab and "Show the code" (SPEC §8 F3, F4, F6; Must never 8; §10).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Admin\Screen;
use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Snippets;
use WP_UnitTestCase;
use WPDieException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security.NonceVerification, WordPress.Arrays.ArrayDeclarationSpacing

/**
 * Renders the History tab with output buffering.
 */
class HistoryTabTest extends WP_UnitTestCase {

	const FOOT  = 'History is kept for 365 days, 1,000 entries at most. It records changes made on this screen and with WP-CLI.';
	const EMPTY = 'No changes yet. Every change to a snippet will be listed here: who, when and what.';

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::activate();
		$_GET = array();
	}

	public function tear_down() {
		$this->wipe();
		$_GET = array();
		remove_all_filters( 'perfhfc_capability' );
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

	private function login_as( string $login = '' ): void {
		// ChangeService's COMMIT also commits the test's transaction, so a named user can outlive its test.
		$user = '' === $login ? false : get_user_by( 'login', $login );
		$args = array( 'role' => 'administrator' );
		if ( '' !== $login ) {
			$args['user_login'] = $login;
		}
		wp_set_current_user( $user ? $user->ID : self::factory()->user->create( $args ) );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	private function values( array $over = array() ): array {
		return array_merge(
			array(
				'title'       => 'GA tag',
				'code'        => '<!-- alpha -->',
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

	private function render( array $get ): string {
		$_GET = $get;
		ob_start();
		try {
			Screen::render();
		} finally {
			$html = (string) ob_get_clean();
		}
		return $html;
	}

	/**
	 * Each line's action label, in order, from the tab's table.
	 *
	 * @param string $html Rendered tab.
	 * @return string[]
	 */
	private function labels( string $html ): array {
		preg_match_all( '#<td class="perfhfc-action">([^<]*)</td>#', $html, $m );
		return $m[1];
	}

	/**
	 * The four changes of the issue: added, edited by maria, turned off, deleted.
	 *
	 * @return int The snippet id.
	 */
	private function lifecycle(): int {
		$this->login_as();
		$id = ChangeService::commit( 'added', 0, $this->values() )['id'];
		$this->login_as( 'maria' );
		ChangeService::commit( 'edited', $id, $this->values( array( 'code' => '<!-- bravo -->' ) ) );
		$this->login_as();
		ChangeService::commit( 'off', $id );
		ChangeService::commit( 'deleted', $id );
		return $id;
	}

	private function bulk_entries( int $count, int $snippet_id = 1 ): void {
		global $wpdb;
		for ( $i = 0; $i < $count; $i += 100 ) {
			$values = array();
			$end    = min( $count, $i + 100 );
			for ( $j = $i; $j < $end; $j++ ) {
				$values[] = $wpdb->prepare( '(%d, %s, 1, %s, %s, %s, %s, %s)', $snippet_id, 'edited', 'boss', 'screen', 'title', '{"title":"Bulk"}', '2026-01-01 10:00:00' );
			}
			$wpdb->query( 'INSERT INTO ' . History::table() . ' (snippet_id, action, user_id, user_login, source, fields, after, created_at) VALUES ' . implode( ',', $values ) );
		}
	}

	private function entry_id( string $action ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . History::table() . ' WHERE action = %s ORDER BY id DESC LIMIT 1', $action ) );
	}

	public function test_lines_newest_first_with_labels_who_title_and_fields() {
		$id   = $this->lifecycle();
		$html = $this->render( array( 'tab' => 'history' ) );
		$this->assertSame( array( 'Deleted', 'Turned off', 'Edited', 'Added' ), $this->labels( $html ) );
		$this->assertMatchesRegularExpression( '#<td>maria</td>\s*<td class="perfhfc-action">Edited</td>\s*<td>GA tag</td>\s*<td>code</td>#', $html );
		$this->assertSame( 4, substr_count( $html, '<td>GA tag</td>' ) );
		$this->assertStringContainsString( self::FOOT, $html );

		$this->assertStringContainsString( '<option value="' . $id . '">Deleted: GA tag</option>', $html );
		$this->login_as();
		ChangeService::commit( 'added', 0, $this->values( array( 'title' => 'Other' ) ) );
		$filtered = $this->render( array( 'tab' => 'history', 'snippet' => (string) $id ) );
		$this->assertSame( array( 'Deleted', 'Turned off', 'Edited', 'Added' ), $this->labels( $filtered ) );
		$this->assertStringContainsString( '<option value="' . $id . '" selected=\'selected\'>Deleted: GA tag</option>', $filtered );
		$this->assertCount( 5, $this->labels( $this->render( array( 'tab' => 'history' ) ) ) );
	}

	public function test_fifty_a_page() {
		$this->login_as();
		$this->bulk_entries( 60 );
		$this->assertCount( 50, $this->labels( $this->render( array( 'tab' => 'history' ) ) ) );
		$this->assertCount( 10, $this->labels( $this->render( array( 'tab' => 'history', 'paged' => '2' ) ) ) );
	}

	public function test_empty_state_and_foot() {
		$this->login_as();
		$html = $this->render( array( 'tab' => 'history' ) );
		$this->assertStringContainsString( self::EMPTY, $html );
		$this->assertStringContainsString( self::FOOT, $html );
	}

	public function test_show_the_code_offered_on_added_edited_code_and_deleted_only() {
		$this->lifecycle();
		$html = $this->render( array( 'tab' => 'history' ) );
		foreach ( array( 'added', 'edited', 'deleted' ) as $action ) {
			$this->assertMatchesRegularExpression( '/tab=history(&#038;|&amp;|&)entry=' . $this->entry_id( $action ) . '"/', $html );
		}
		$this->assertDoesNotMatchRegularExpression( '/tab=history(&#038;|&amp;|&)entry=' . $this->entry_id( 'off' ) . '"/', $html );
		$this->assertSame( 3, substr_count( $html, 'Show the code' ) );
	}

	public function test_edited_view_is_a_side_by_side_diff() {
		$this->lifecycle();
		$html = $this->render( array( 'tab' => 'history', 'entry' => (string) $this->entry_id( 'edited' ) ) );
		$this->assertStringContainsString( "<table class='diff", $html );
		$this->assertStringContainsString( 'alpha', $html );
		$this->assertStringContainsString( 'bravo', $html );
	}

	public function test_over_32_kb_shows_sizes_and_first_32_kb() {
		global $wpdb;
		$this->lifecycle();
		$entry = $this->entry_id( 'added' );
		$code  = str_repeat( 'a', 32768 ) . str_repeat( 'z', 40000 - 32768 );
		$wpdb->update( History::table(), array( 'after' => wp_json_encode( array( 'title' => 'Big', 'code' => $code ) ) ), array( 'id' => $entry ) );
		$html = $this->render( array( 'tab' => 'history', 'entry' => (string) $entry ) );
		$this->assertStringNotContainsString( "<table class='diff", $html );
		$this->assertStringContainsString( 'After: 40 KB', $html );
		$this->assertStringContainsString( str_repeat( 'a', 32768 ), $html );
		$this->assertStringNotContainsString( 'z', substr( $html, strpos( $html, str_repeat( 'a', 32768 ) ), 32800 ) );
	}

	public function test_unreadable_after_shows_snippet_number_without_notice() {
		global $wpdb;
		$id = $this->lifecycle();
		$wpdb->update( History::table(), array( 'after' => 'not json' ), array( 'id' => $this->entry_id( 'edited' ) ) );
		$html = $this->render( array( 'tab' => 'history' ) );
		$this->assertStringContainsString( '<td>Snippet #' . $id . '</td>', $html );
		$view = $this->render( array( 'tab' => 'history', 'entry' => (string) $this->entry_id( 'edited' ) ) );
		$this->assertStringContainsString( 'alpha', $view );
	}

	public function test_missing_entry_says_so() {
		$this->login_as();
		$html = $this->render( array( 'tab' => 'history', 'entry' => '999' ) );
		$this->assertStringContainsString( 'This change is no longer in the history.', $html );
	}

	public function test_stored_values_are_escaped() {
		global $wpdb;
		$this->lifecycle();
		$bad = '</textarea><script>window.pwned=1</script>';
		$wpdb->query( 'UPDATE ' . History::table() . ' SET user_login = ' . $wpdb->prepare( '%s', $bad ) . ', fields = ' . $wpdb->prepare( '%s', $bad ) );
		$wpdb->update( History::table(), array( 'before' => wp_json_encode( array( 'title' => $bad, 'code' => $bad . str_repeat( 'x', 40000 ) ) ) ), array( 'id' => $this->entry_id( 'deleted' ) ) );
		$wpdb->update( History::table(), array( 'after' => wp_json_encode( array( 'title' => $bad, 'code' => $bad ) ) ), array( 'id' => $this->entry_id( 'edited' ) ) );
		$this->assertStringNotContainsString( '<script>window.pwned', $this->render( array( 'tab' => 'history' ) ) );
		$this->assertStringNotContainsString( '<script>window.pwned', $this->render( array( 'tab' => 'history', 'entry' => (string) $this->entry_id( 'deleted' ) ) ) );
		$this->assertStringNotContainsString( '<script>window.pwned', $this->render( array( 'tab' => 'history', 'entry' => (string) $this->entry_id( 'edited' ) ) ) );
	}

	public function test_subscriber_gets_403() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->expectException( WPDieException::class );
		$this->render( array( 'tab' => 'history' ) );
	}

	public function test_viewer_who_cannot_edit_sees_the_tab() {
		$this->lifecycle();
		add_filter( 'perfhfc_capability', static fn() => 'edit_posts' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$html = $this->render( array( 'tab' => 'history' ) );
		$this->assertSame( array( 'Deleted', 'Turned off', 'Edited', 'Added' ), $this->labels( $html ) );
	}

	public function test_query_budget_at_100_snippets_and_1000_entries() {
		global $wpdb;
		$this->login_as();
		for ( $i = 0; $i < 100; $i++ ) {
			$wpdb->insert( Snippets::table(), $this->values( array( 'title' => "S$i", 'revision' => 1 ) ) );
		}
		$this->bulk_entries( 1000 );
		$before = $wpdb->num_queries;
		$html   = $this->render( array( 'tab' => 'history' ) );
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
		$this->assertCount( 50, $this->labels( $html ) );
		$this->assertStringContainsString( '>S99</option>', $html );
	}
}
