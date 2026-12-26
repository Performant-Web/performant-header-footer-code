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

require_once dirname( __DIR__ ) . '/e2e/fixtures/hfc-lab.php';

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

	private function export_of( int $n ): string {
		$snippets = array();
		for ( $i = 1; $i <= $n; $i++ ) {
			$snippets[] = array(
				'title'       => "S$i",
				'code'        => "<!-- s$i -->",
				'spot'        => 'head',
				'rule'        => 'everywhere',
				'rule_values' => '',
				'audience'    => 'everyone',
				'priority'    => 10,
				'extra'       => 'ignored',
			);
		}
		return wp_json_encode(
			array(
				'plugin'   => 'performant-header-footer-code',
				'format'   => 1,
				'snippets' => $snippets,
			)
		);
	}

	private function run_import( string $text ): array {
		$check = Transfer::check_import( $text );
		return $check['ok'] ? Transfer::import( $check['snippets'] ) : array( 'ok' => false, 'message' => $check['error'] );
	}

	private function history_rows(): int {
		return (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . History::table() );
	}

	public function test_import_adds_every_snippet_off_with_history(): void {
		$result = $this->run_import( $this->export_of( 7 ) );
		$this->assertSame( 'Imported 7 snippets. They are all off: check each one, then turn it on.', $result['message'] );
		$this->assertSame( 7, Snippets::count( 'off' ) );
		$this->assertSame( 7, Snippets::count() );
		$this->assertSame( 0, Snippets::counts()['on'] );
		$this->assertSame( 0, (int) get_option( 'perfhfc_front' )['on'] );
		$this->assertSame( 7, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . History::table() . " WHERE action = 'added' AND source = 'import'" ) );
		$this->run_import( $this->export_of( 7 ) );
		$this->assertSame( 14, Snippets::count() );
	}

	public function test_missing_priority_is_10_and_unknown_keys_are_ignored(): void {
		$data = json_decode( $this->export_of( 1 ), true );
		unset( $data['snippets'][0]['priority'] );
		$this->run_import( wp_json_encode( $data ) );
		$this->assertSame( 10, (int) Snippets::list()[0]['priority'] );
	}

	public function test_refusals_store_nothing(): void {
		$php = json_decode( $this->export_of( 3 ), true );

		$php['snippets'][1]['code'] = '<?php echo 1;';

		$ids = json_decode( $this->export_of( 1 ), true );

		$ids['snippets'][0]['rule'] = 'only_ids';

		$ids['snippets'][0]['rule_values'] = '999999';

		$not_ours = "This isn't an export from this plugin.";

		$cases = array(
			array( 'Snippet 2: This code contains PHP', wp_json_encode( $php ) ),
			array( 'Snippet 1: Enter at least one ID of an existing post or page.', wp_json_encode( $ids ) ),
			array( 'An import takes 1 to 20 snippets.', $this->export_of( 21 ) ),
			array( 'An import takes 1 to 20 snippets.', '{"plugin":"performant-header-footer-code","format":1,"snippets":[]}' ),
			array( $not_ours, '{"plugin":"x"}' ),
			array( $not_ours, 'not json' ),
			array( $not_ours, "\xEF\xBB\xBF" . $this->export_of( 1 ) ),
			array( 'Paste the exported text first.', "  \n" ),
			array( 'This text is over 1 MB. An export of 20 snippets is smaller.', str_repeat( 'a', 1000001 ) ),
		);
		foreach ( $cases as list( $message, $text ) ) {
			$result = $this->run_import( $text );
			$this->assertStringStartsWith( trim( $message ), $result['message'] );
		}
		$this->assertSame( 0, Snippets::count() );
		$this->assertSame( 0, $this->history_rows() );
	}

	public function test_cap_refuses_the_whole_import(): void {
		add_filter( 'perfhfc_max_snippets', static fn() => 10 );
		$this->run_import( $this->export_of( 6 ) );
		$result = $this->run_import( $this->export_of( 6 ) );
		remove_all_filters( 'perfhfc_max_snippets' );
		$this->assertStringStartsWith( '10 snippets is the limit.', $result['message'] );
		$this->assertSame( 6, Snippets::count() );
	}

	public function test_a_failed_commit_stops_the_import(): void {
		add_filter( 'query', 'perfhfc_lab_query' );
		$GLOBALS['wpdb']->suppress_errors( true );
		// Let two commits through, then fail the third history insert.
		$count = 0;
		add_filter(
			'query',
			static function ( $query ) use ( &$count ) {
				if ( false !== strpos( $query, 'INSERT INTO `' . Snippets::table() . '`' ) && 3 === ++$count ) {
					perfhfc_lab_fail_next_insert( 'history' );
				}
				return $query;
			},
			1
		);
		$result = $this->run_import( $this->export_of( 5 ) );
		$GLOBALS['wpdb']->suppress_errors( false );
		remove_all_filters( 'query' );
		$this->assertStringStartsWith( 'Imported 2 of 5 snippets, then: ', $result['message'] );
		$this->assertSame( 2, Snippets::count() );
		$this->assertSame( 2, $this->history_rows() );
	}

	public function test_alerts_send_one_mail_each_without_code(): void {
		update_option( 'perfhfc_settings', array( 'alerts' => true, 'alerts_to' => 'a@example.com' ) );
		$mails = array();
		add_filter(
			'pre_wp_mail',
			static function ( $pre, $atts ) use ( &$mails ) {
				$mails[] = $atts;
				return true;
			},
			10,
			2
		);
		$this->run_import( $this->export_of( 3 ) );
		remove_all_filters( 'pre_wp_mail' );
		$this->assertCount( 3, $mails );
		foreach ( $mails as $mail ) {
			$this->assertStringNotContainsString( '<!-- s', $mail['message'] );
		}
	}

	public function test_import_query_budget_and_no_http(): void {
		$http = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$http ) {
				++$http;
				return new \WP_Error( 'blocked' );
			}
		);
		$before = get_num_queries();
		$this->run_import( $this->export_of( 20 ) );
		$this->assertLessThanOrEqual( 20 * 15 + 3, get_num_queries() - $before );
		$this->assertSame( 0, $http );
		$this->assertSame( 20, Snippets::count() );
	}

	public function test_viewer_gets_403_on_import(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_REQUEST['_wpnonce']    = wp_create_nonce( 'perfhfc_import' );
		$_POST['perfhfc_import'] = wp_slash( $this->export_of( 1 ) );
		try {
			TransferActions::import();
			$this->fail( 'Expected wp_die.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 403, $e->getCode() );
		}
		$this->assertSame( 0, Snippets::count() );
		$_POST = array();
	}

	public function test_import_form_is_for_editors_only(): void {
		$this->assertStringContainsString( 'Check and import', TransferView::section() );
		$this->assertStringContainsString( 'Paste an export here', TransferView::section() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertStringNotContainsString( 'Check and import', TransferView::section() );
	}

	private function run_fixture(): void {
		ob_start();
		require dirname( __DIR__ ) . '/fixtures/snippets.php';
		ob_end_clean();
	}

	public function test_product_fixture_exports_seven_snippets_in_list_order(): void {
		$this->run_fixture();
		$titles  = array_column( Snippets::list(), 'title' );
		$history = $this->history_rows();
		$data    = json_decode( Transfer::export_payload()['json'], true );
		$this->assertCount( 7, $data['snippets'] );
		$this->assertSame( $titles, array_column( $data['snippets'], 'title' ) );
		foreach ( $data['snippets'] as $snippet ) {
			$this->assertSame( Transfer::KEYS, array_keys( $snippet ) );
		}
		$this->assertSame( $history, $this->history_rows() );
	}

	public function test_multisite_site_admin_sees_export_but_no_import_and_gets_403_on_import(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: run the multisite suite.' );
		}
		$this->add();
		$site_admin = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertFalse( is_super_admin( $site_admin ) );
		wp_set_current_user( $site_admin );
		$html = TransferView::section();
		$this->assertStringContainsString( '>Export</button>', $html );
		$this->assertStringNotContainsString( 'Check and import', $html );

		$_REQUEST['_wpnonce']    = wp_create_nonce( 'perfhfc_import' );
		$_POST['perfhfc_import'] = wp_slash( $this->export_of( 1 ) );
		try {
			TransferActions::import();
			$this->fail( 'Expected wp_die.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 403, $e->getCode() );
		}
		$this->assertSame( 1, Snippets::count() );
		$_POST = array();
	}
}
