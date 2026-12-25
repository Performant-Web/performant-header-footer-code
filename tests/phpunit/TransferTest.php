<?php
/**
 * Tests for the export (SPEC §8 F11; §10; §12).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Admin\Screen;
use Performant\HeaderFooterCode\Admin\TransferActions;
use Performant\HeaderFooterCode\Admin\TransferView;
use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Snippets;
use Performant\HeaderFooterCode\Transfer;
use WP_UnitTestCase;
use WPDieException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security.NonceVerification, WordPress.Arrays.ArrayDeclarationSpacing

/**
 * Transfer::export_payload() and the export section and handler.
 */
class TransferTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::activate();
		$this->login_as_admin();
	}

	public function tear_down() {
		$this->wipe();
		$_REQUEST = array();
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

	private function login_as_admin(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	private function add( array $over = array() ): int {
		$values = array_merge(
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
		return (int) ChangeService::commit( 'added', 0, $values )['id'];
	}

	public function test_payload_has_the_seven_keys_in_list_order(): void {
		$this->add( array( 'title' => 'Footer', 'spot' => 'footer' ) );
		$this->add( array( 'title' => 'Head B', 'priority' => 20 ) );
		$this->add( array( 'title' => 'Head A', 'priority' => 5, 'status' => 'off' ) );
		$history = (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . History::table() );
		$before  = get_num_queries();
		$payload = Transfer::export_payload();
		$this->assertLessThanOrEqual( 2, get_num_queries() - $before );
		$this->assertSame( $history, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . History::table() ) );
		$data = json_decode( $payload['json'], true );
		$this->assertSame( 'performant-header-footer-code', $data['plugin'] );
		$this->assertSame( 1, $data['format'] );
		$this->assertSame( 3, $payload['count'] );
		$this->assertSame( array( 'Head A', 'Head B', 'Footer' ), array_column( $data['snippets'], 'title' ) );
		foreach ( $data['snippets'] as $snippet ) {
			$this->assertSame( Transfer::KEYS, array_keys( $snippet ) );
			$this->assertIsInt( $snippet['priority'] );
		}
	}

	public function test_multibyte_code_round_trips(): void {
		$code = "<!-- caf\u{e9} \u{65e5}\u{672c}\u{8a9e} \u{1F600} / -->";
		$this->add( array( 'code' => $code ) );
		$data = json_decode( Transfer::export_payload()['json'], true );
		$this->assertSame( $code, $data['snippets'][0]['code'] );
	}

	public function test_snippet_over_32kb_is_left_out_and_reported(): void {
		global $wpdb;
		$id = $this->add();
		$this->add( array( 'title' => 'Small' ) );
		$wpdb->update( Snippets::table(), array( 'code' => str_repeat( 'a', 40 * 1024 ) ), array( 'id' => $id ) );
		$payload = Transfer::export_payload();
		$this->assertSame( 1, $payload['skipped'] );
		$this->assertSame( 1, $payload['count'] );
		$this->assertStringContainsString( '1 snippets over 32 KB were not exported.', TransferView::section() );
	}

	public function test_empty_section_has_no_button(): void {
		$html = TransferView::section();
		$this->assertStringContainsString( 'Export and import', $html );
		$this->assertStringContainsString( 'No snippets to export.', $html );
		$this->assertStringNotContainsString( '>Export</button>', $html );
	}

	public function test_section_has_button_for_a_viewer(): void {
		$this->add();
		$this->assertStringContainsString( '>Export</button>', TransferView::section() );
		$this->assertStringContainsString( 'perfhfc_export', TransferView::section() );
	}

	public function test_subscriber_gets_403(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'perfhfc_export' );
		try {
			TransferActions::export();
			$this->fail( 'Expected wp_die.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 403, $e->getCode() );
		}
	}

	public function test_bad_nonce_dies(): void {
		$_REQUEST['_wpnonce'] = 'nope';
		$this->expectException( WPDieException::class );
		TransferActions::export();
	}
}
