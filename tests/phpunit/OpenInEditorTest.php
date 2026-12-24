<?php
/**
 * Tests for "Open in the editor" on the History tab (SPEC §8 F3, F4).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Admin\Actions;
use Performant\HeaderFooterCode\Admin\Screen;
use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Snippets;
use WP_UnitTestCase;
use WPDieException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security, WordPress.Arrays.ArrayDeclarationSpacing, WordPress.NamingConventions.PrefixAllGlobals, Generic.Formatting.MultipleStatementAlignment, WordPress.WP.AlternativeFunctions, WordPress.PHP.DevelopmentFunctions, PEAR.Functions.FunctionCallSignature

/**
 * The perfhfc_open handler through do_action(), and the screen rendered with output buffering.
 */
class OpenInEditorTest extends WP_UnitTestCase {

	/**
	 * The redirect location the handler tried.
	 *
	 * @var string
	 */
	private string $location = '';

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::activate();
		Actions::register();
		$this->as_admin();
		add_filter(
			'wp_redirect',
			function ( $location ) {
				$this->location = (string) $location;
				throw new \RuntimeException( 'redirected' );
			}
		);
		add_filter( 'wp_die_handler', static fn() => static function ( $message, $title = '', $args = array() ) {
			throw new WPDieException( (string) ( is_array( $args ) ? ( $args['response'] ?? 0 ) : $args ) . ':' . $message );
		} );
	}

	public function tear_down() {
		remove_all_filters( 'perfhfc_capability' );
		$_GET = array();
		$_REQUEST = array();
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

	private function as_admin(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	private function values( string $code ): array {
		return array(
			'title'       => 'GA',
			'code'        => $code,
			'spot'        => 'footer',
			'rule'        => 'everywhere',
			'rule_values' => '',
			'audience'    => 'everyone',
			'priority'    => 10,
			'status'      => 'on',
		);
	}

	/** Snippet edited A, B, C. Returns the id and the history id of the first edit. */
	private function edited_twice(): array {
		$id = ChangeService::commit( 'added', 0, $this->values( '<!-- A -->' ) )['id'];
		$b  = ChangeService::commit( 'edited', $id, $this->values( '<!-- B -->' ), 1 );
		ChangeService::commit( 'edited', $id, $this->values( '<!-- C -->' ), 2 );
		return array( $id, $b['history_id'] );
	}

	/**
	 * Run the handler; returns 'redirect', 'die:<code>' or 'none'.
	 *
	 * @param int         $entry History id.
	 * @param string|null $nonce Nonce override.
	 * @return string
	 */
	private function open( int $entry, ?string $nonce = null ): string {
		$_GET           = array(
			'action'   => 'perfhfc_open',
			'entry'    => $entry,
			'_wpnonce' => $nonce ?? wp_create_nonce( 'perfhfc_open_' . $entry ),
		);
		$_REQUEST       = $_GET;
		$this->location = '';
		try {
			do_action( 'admin_post_perfhfc_open' );
		} catch ( \RuntimeException $e ) {
			return 'redirect';
		} catch ( WPDieException $e ) {
			return 'die:' . explode( ':', $e->getMessage() )[0];
		}
		return 'none';
	}

	/**
	 * Render the screen at the redirect's query, or at $query when given.
	 *
	 * @param string $query Query string.
	 * @return string
	 */
	private function render( string $query = '' ): string {
		$_GET = array();
		parse_str( '' !== $query ? $query : (string) wp_parse_url( $this->location, PHP_URL_QUERY ), $_GET );
		ob_start();
		try {
			Screen::render();
		} finally {
			$html = (string) ob_get_clean();
		}
		return $html;
	}

	private function counts(): array {
		global $wpdb;
		return array(
			(int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Snippets::table() ),
			(int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . History::table() ),
		);
	}

	private function history_tab(): string {
		return $this->render( 'page=' . Screen::SLUG . '&tab=history' );
	}

	public function test_an_old_edit_opens_at_the_current_revision_and_saves_as_a_new_one(): void {
		list( $id, $entry ) = $this->edited_twice();
		$before             = $this->counts();
		$row                = Snippets::get( $id );

		$this->assertSame( 'redirect', $this->open( $entry ) );
		$this->assertStringContainsString( 'view=edit', $this->location );
		$this->assertStringContainsString( 'id=' . $id, $this->location );
		$html = $this->render();
		$this->assertStringContainsString( '&lt;!-- B --&gt;', $html );
		$this->assertStringContainsString( 'name="revision" value="3"', $html );
		$this->assertStringContainsString( 'This is the version from', $html );
		$this->assertSame( 1, substr_count( $html, 'id="perfhfc-trust"' ) );
		$this->assertMatchesRegularExpression( '#id="perfhfc-trust">[^<]*</p><textarea id="perfhfc-code"[^>]*aria-describedby="perfhfc-trust"#', $html );
		$this->assertSame( $before, $this->counts() );
		$this->assertSame( $row['code'], Snippets::get( $id )['code'] );
		$this->assertSame( $row['revision'], Snippets::get( $id )['revision'] );

		$saved = ChangeService::commit( 'edited', $id, $this->values( '<!-- B -->' ), 3 );
		$this->assertSame( 'saved', $saved['status'] );
		$this->assertSame( 4, (int) Snippets::get( $id )['revision'] );
		$this->assertSame( $before[1] + 1, $this->counts()[1] );
	}

	public function test_a_deleted_snippet_opens_as_a_new_one_with_on_unticked(): void {
		$id = ChangeService::commit( 'added', 0, $this->values( '<!-- gone -->' ) )['id'];
		$h  = ChangeService::commit( 'deleted', $id )['history_id'];
		$this->assertSame( 'redirect', $this->open( $h ) );
		$this->assertStringContainsString( 'view=add', $this->location );
		$html = $this->render();
		$this->assertStringContainsString( 'value="GA"', $html );
		$this->assertStringContainsString( '&lt;!-- gone --&gt;', $html );
		$this->assertStringContainsString( 'name="id" value="0"', $html );
		$this->assertMatchesRegularExpression( '#name="spot" value="footer" checked#', $html );
		$this->assertDoesNotMatchRegularExpression( '#name="status"[^>]*checked#', $html );

		$new = ChangeService::commit( 'added', 0, array( 'status' => 'off' ) + $this->values( '<!-- gone -->' ) );
		$this->assertNotSame( $id, $new['id'] );
		$this->assertSame( 'off', Snippets::get( $new['id'] )['status'] );
	}

	public function test_refusals_change_nothing(): void {
		list( , $entry ) = $this->edited_twice();
		$before          = $this->counts();

		$this->set_after( $entry, 'not json' );
		$this->assertSame( 'redirect', $this->open( $entry ) );
		$this->assertStringContainsString( 'tab=history', $this->location );
		$this->assertStringContainsString( 'This version can&#039;t be opened: its record is incomplete.', $this->render() );

		$this->set_after( $entry, (string) wp_json_encode( array( 'code' => str_repeat( 'a', 40000 ) ) ) );
		$this->open( $entry );
		$this->assertStringContainsString( 'its code is over the 32 KB limit.', $this->render() );

		$this->open( 99999 );
		$this->assertStringContainsString( 'This change is no longer in the history.', $this->render() );

		global $wpdb;
		$wpdb->insert(
			History::table(),
			array(
				'snippet_id' => 0,
				'action'     => 'alerts_on',
				'user_id'    => 1,
				'user_login' => 'x',
				'source'     => 'screen',
				'after'      => '{"code":"x"}',
				'created_at' => '2026-01-01 00:00:00',
			)
		);
		$this->assertSame( 'incomplete', History::open_values( (int) $wpdb->insert_id )['reason'] );
		$this->assertSame( $before[0], $this->counts()[0] );
	}

	private function set_after( int $entry, string $json ): void {
		global $wpdb;
		$wpdb->update( History::table(), array( 'after' => $json ), array( 'id' => $entry ) );
	}

	public function test_the_link_is_for_editors_only_and_the_handler_checks_nonce_and_permission(): void {
		list( , $entry ) = $this->edited_twice();
		$this->assertSame( 3, substr_count( $this->history_tab(), 'Open in the editor' ) );
		$this->assertFalse( has_action( 'admin_post_nopriv_perfhfc_open' ) );

		$this->assertStringStartsWith( 'die:', $this->open( $entry, 'wrong' ) );

		add_filter( 'perfhfc_capability', static fn() => 'read' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertStringNotContainsString( 'Open in the editor', $this->history_tab() );
		$this->assertSame( 'die:403', $this->open( $entry ) );
	}

	public function test_a_request_with_no_nonce_at_all_is_refused_and_changes_nothing(): void {
		list( , $entry ) = $this->edited_twice();
		$before          = $this->counts();
		$_GET            = array(
			'action' => 'perfhfc_open',
			'entry'  => $entry,
		);
		$_REQUEST        = $_GET;
		$this->location  = '';
		$result          = 'none';
		try {
			do_action( 'admin_post_perfhfc_open' );
		} catch ( \RuntimeException $e ) {
			$result = 'redirect';
		} catch ( WPDieException $e ) {
			$result = 'die:' . explode( ':', $e->getMessage() )[0];
		}
		$this->assertSame( 'die:403', $result );
		$this->assertSame( '', $this->location );
		$this->assertSame( $before, $this->counts() );
	}

	public function test_a_row_over_70000_bytes_is_too_big_even_when_its_code_is_small(): void {
		list( , $entry ) = $this->edited_twice();
		$this->set_after( $entry, (string) wp_json_encode( array( 'code' => str_repeat( 'a', 30000 ), 'pad' => str_repeat( 'b', 45000 ) ) ) );
		$this->assertSame( 'too_big', History::open_values( $entry )['reason'] );
		$this->assertSame( 'redirect', $this->open( $entry ) );
		$this->assertStringContainsString( 'tab=history', $this->location );
	}

	public function test_a_row_without_a_string_code_is_incomplete(): void {
		list( , $entry ) = $this->edited_twice();
		$this->set_after( $entry, (string) wp_json_encode( array( 'title' => 'GA' ) ) );
		$this->assertSame( 'incomplete', History::open_values( $entry )['reason'] );
		$this->set_after( $entry, (string) wp_json_encode( array( 'code' => 5 ) ) );
		$this->assertSame( 'incomplete', History::open_values( $entry )['reason'] );
	}
}
