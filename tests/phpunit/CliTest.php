<?php
/**
 * Tests for Cli: the four commands' output and exit codes (SPEC §8 F6).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\Cli;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Snippets;
use WP_UnitTestCase;

// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Cli against real tables.
 */
class CliTest extends WP_UnitTestCase {

	const GA = '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>';

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::activate();
		$this->admin();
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

	private function admin(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator', 'user_login' => 'admin' . wp_rand() ) ) );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	private function add( string $code = self::GA, string $status = 'on' ): int {
		$result = ChangeService::commit(
			'added',
			0,
			array(
				'title'       => 'GA',
				'code'        => $code,
				'spot'        => 'head',
				'rule'        => 'everywhere',
				'rule_values' => '',
				'audience'    => 'everyone',
				'priority'    => 10,
				'status'      => $status,
			)
		);
		return $result['id'];
	}

	private function status( int $id ): string {
		return Snippets::get( $id )['status'];
	}

	public function test_off_without_a_user_changes_nothing(): void {
		$id = $this->add();
		wp_set_current_user( 0 );
		$r = Cli::off( array( $id ) );
		$this->assertSame( 1, $r['code'] );
		$this->assertStringContainsString( '--user', $r['err'][0] );
		$this->assertSame( 'on', $this->status( $id ) );
	}

	public function test_off_as_admin_records_cli(): void {
		$id = $this->add();
		$r  = Cli::off( array( $id ) );
		$this->assertSame( 0, $r['code'] );
		$this->assertSame( 'off', $this->status( $id ) );
		$entry = History::list( $id, 1, 1 )[0];
		$this->assertSame( 'off', $entry['action'] );
		$this->assertSame( 'cli', $entry['source'] );
		$this->assertSame( wp_get_current_user()->user_login, $entry['user_login'] );
	}

	public function test_off_with_a_missing_id_exits_2_and_still_turns_the_rest_off(): void {
		$id = $this->add();
		$r  = Cli::off( array( $id, 99999 ) );
		$this->assertSame( 2, $r['code'] );
		$this->assertSame( 'off', $this->status( $id ) );
		$this->assertStringContainsString( '99999', implode( "\n", $r['err'] ) );
		$this->assertSame( 2, Cli::off( array( 'abc' ) )['code'] );
	}

	public function test_a_database_error_wins_over_a_missing_id(): void {
		global $wpdb;
		$id = $this->add();
		add_filter(
			'query',
			static fn( $q ) => 0 === strpos( ltrim( $q ), 'INSERT INTO `' . $wpdb->prefix . 'perfhfc_history`' )
				? str_replace( $wpdb->prefix . 'perfhfc_history', $wpdb->prefix . 'perfhfc_history_missing', $q )
				: $q
		);
		$wpdb->suppress_errors( true );
		$r = Cli::off( array( $id, 99999 ) );
		$wpdb->suppress_errors( false );
		$this->assertSame( 1, $r['code'] );
		$this->assertSame( 'on', $this->status( $id ) );
	}

	public function test_off_on_an_off_snippet_and_permissions(): void {
		$id = $this->add( self::GA, 'off' );
		$r  = Cli::off( array( $id ) );
		$this->assertSame( 0, $r['code'] );
		$this->assertStringContainsString( 'already off', $r['out'][0] );

		$on = $this->add();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 1, Cli::off( array( $on ) )['code'] );
		$this->assertSame( 'on', $this->status( $on ) );
		add_filter( 'perfhfc_capability', static fn() => 'read' );
		$this->assertSame( 0, Cli::off( array( $on ) )['code'] );
		$this->assertSame( 'off', $this->status( $on ) );
	}

	public function test_history_limit_and_rows(): void {
		$this->assertSame( 2, Cli::history( array( 'limit' => 0 ) )['code'] );
		$this->assertSame( 2, Cli::history( array( 'limit' => '1001' ) )['code'] );
		$this->assertSame( 2, Cli::history( array( 'limit' => 'x' ) )['code'] );
		$id = $this->add();
		for ( $i = 0; $i < 12; $i++ ) {
			ChangeService::commit( 'off', $id );
			ChangeService::commit( 'on', $id );
		}
		$r     = Cli::history( array() );
		$lines = explode( "\n", trim( $r['out'][0] ) );
		$this->assertSame( 0, $r['code'] );
		$this->assertCount( 21, $lines );
		$this->assertSame( 8, count( explode( "\t", $lines[0] ) ) );
		$this->assertSame( 'id', explode( "\t", $lines[0] )[0] );
		$this->assertGreaterThan( (int) explode( "\t", $lines[2] )[0], (int) explode( "\t", $lines[1] )[0] );
		$this->assertSame( 2, Cli::history( array( 'snippet' => 'x' ) )['code'] );
	}

	public function test_list_columns_hosts_and_refusals(): void {
		$this->add();
		$r     = Cli::list_snippets( array() );
		$lines = explode( "\n", trim( $r['out'][0] ) );
		$this->assertSame( 0, $r['code'] );
		$this->assertSame( "id\ttitle\tspot\trule\taudience\tpriority\tstatus\thosts\tchanged\tby", $lines[0] );
		$this->assertStringContainsString( 'www.googletagmanager.com', $lines[1] );
		$this->assertSame( 2, Cli::list_snippets( array( 'status' => 'maybe' ) )['code'] );
		$this->assertSame( 2, Cli::list_snippets( array( 'format' => 'xml' ) )['code'] );
		$this->assertCount( 1, explode( "\n", trim( Cli::list_snippets( array( 'status' => 'off' ) )['out'][0] ) ) );
	}

	public function test_show_returns_the_code_byte_for_byte(): void {
		$code = "<p>caf\u{e9} \u{1F600}  </p>\n\n";
		$id   = $this->add( $code );
		$r    = Cli::show( array( (string) $id ) );
		$this->assertSame( 0, $r['code'] );
		$this->assertSame( array( $code ), $r['out'] );
		$this->assertSame( 2, Cli::show( array( '99999' ) )['code'] );
	}

	public function test_no_command_writes_code(): void {
		foreach ( array( 'on', 'add', 'edit', 'delete' ) as $name ) {
			$this->assertFalse( method_exists( Cli::class, $name ), $name );
		}
	}
}
