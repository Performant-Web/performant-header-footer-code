<?php
/**
 * Tests for the header-footer lab and the product fixture (SPEC §12).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Snippets;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.WP.AlternativeFunctions

require_once dirname( __DIR__ ) . '/e2e/fixtures/hfc-lab.php';

/**
 * The lab's functions and hooks, and the seven-snippet fixture.
 */
class LabTest extends WP_UnitTestCase {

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
		$this->clean_logs();
	}

	public function tear_down() {
		remove_filter( 'query', 'perfhfc_lab_query' );
		remove_filter( 'pre_http_request', 'perfhfc_lab_pre_http', PHP_INT_MAX );
		remove_filter( 'pre_wp_mail', 'perfhfc_lab_pre_mail', PHP_INT_MAX );
		delete_option( 'perfhfc_lab_fail_insert' );
		delete_option( 'perfhfc_lab_mail_fail' );
		$this->clean_logs();
		$this->wipe();
		parent::tear_down();
	}

	private function clean_logs(): void {
		foreach ( array( 'http', 'mail' ) as $kind ) {
			if ( file_exists( perfhfc_lab_log_file( $kind ) ) ) {
				unlink( perfhfc_lab_log_file( $kind ) );
			}
		}
	}

	private function log_lines( string $kind ): int {
		$file = perfhfc_lab_log_file( $kind );
		return file_exists( $file ) ? count( array_filter( explode( "\n", (string) file_get_contents( $file ) ) ) ) : 0;
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfhfc_snippets, {$wpdb->prefix}perfhfc_history" );
		foreach ( array( 'perfhfc_front', 'perfhfc_db_version', 'perfhfc_settings', 'perfhfc_state' ) as $name ) {
			delete_option( $name );
		}
		wp_cache_delete( 'on', 'perfhfc' );
	}

	private function values( string $code = '<!-- x -->' ): array {
		return array(
			'title'       => 'T',
			'code'        => $code,
			'spot'        => 'head',
			'rule'        => 'everywhere',
			'rule_values' => '',
			'audience'    => 'everyone',
			'priority'    => 10,
			'status'      => 'on',
		);
	}

	public function test_tamper_changes_code_without_a_history_entry() {
		$id = ChangeService::commit( 'added', 0, $this->values() )['id'];
		$this->assertTrue( perfhfc_lab_tamper( 'snippets', $id, 'code', '<!-- y -->' ) );
		$this->assertSame( '<!-- y -->', Snippets::get( $id )['code'] );
		$this->assertSame( 1, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . History::table() ) );
	}

	public function test_insert_raw_stores_a_php_row() {
		$id = perfhfc_lab_insert_raw( 'snippets', $this->values( "<?php echo 'PWNED-' . ( 6 * 7 ); ?>" ) + array( 'revision' => 1 ) );
		$this->assertGreaterThan( 0, $id );
		$this->assertSame( "<?php echo 'PWNED-' . ( 6 * 7 ); ?>", Snippets::get( $id )['code'] );
	}

	public function test_fail_next_insert_fails_once() {
		add_filter( 'query', 'perfhfc_lab_query' );
		perfhfc_lab_fail_next_insert( 'history' );
		$GLOBALS['wpdb']->suppress_errors( true ); // The failure is the point.
		$first = ChangeService::commit( 'added', 0, $this->values() );
		$GLOBALS['wpdb']->suppress_errors( false );
		$this->assertSame( 'db_error', $first['status'] );
		$this->assertNotSame( '', $first['error'] );
		$this->assertSame( 'saved', ChangeService::commit( 'added', 0, $this->values() )['status'] );
	}

	public function test_mail_is_captured_and_can_fail() {
		add_filter( 'pre_wp_mail', 'perfhfc_lab_pre_mail', PHP_INT_MAX, 2 );
		$this->assertTrue( wp_mail( 'a@example.test', 'Hi', 'Body' ) );
		$this->assertSame( 1, $this->log_lines( 'mail' ) );
		update_option( 'perfhfc_lab_mail_fail', '1' );
		$this->assertFalse( wp_mail( 'a@example.test', 'Hi', 'Body' ) );
	}

	public function test_outside_requests_are_logged_and_fail() {
		add_filter( 'pre_http_request', 'perfhfc_lab_pre_http', PHP_INT_MAX, 3 );
		$this->assertWPError( wp_remote_get( 'https://example.test/' ) );
		$this->assertSame( 1, $this->log_lines( 'http' ) );
	}

	private function run_fixture(): void {
		ob_start();
		require dirname( __DIR__ ) . '/fixtures/snippets.php';
		ob_end_clean();
	}

	public function test_fixture_makes_seven_snippets_and_is_repeatable() {
		$this->run_fixture();
		$this->run_fixture();
		$rows = Snippets::list();
		$this->assertCount( 7, $rows );
		$this->assertSame( 6, Snippets::count( 'on' ) );
		$this->assertSame( 1, Snippets::count( 'off' ) );
		$this->assertSame( 7, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . History::table() . " WHERE action = 'added'" ) );
		$this->assertSame( 6, (int) get_option( 'perfhfc_front' )['on'] );
		$by_title = array_column( $rows, null, 'title' );
		$about    = get_page_by_path( 'about' );
		$this->assertSame( (string) $about->ID, $by_title['Fixture chat widget']['rule_values'] );
		$this->assertSame( 'except_ids', $by_title['Fixture chat widget']['rule'] );
		$this->assertSame( 'body_open', $by_title['Fixture GTM noscript']['spot'] );
		$this->assertSame( 'front_page', $by_title['Fixture verification']['rule'] );
		$this->assertSame( 'post', $by_title['Fixture style']['rule_values'] );
		$this->assertSame( 'logged_out', $by_title['Fixture logged out']['audience'] );
	}
}
