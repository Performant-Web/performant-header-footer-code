<?php
/**
 * Tests for ThemeSupport: whether the current theme fires wp_body_open (SPEC §8 F2, §9, §10; issue #25).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Printer;
use Performant\HeaderFooterCode\ThemeSupport;
use WP_UnitTestCase;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- wp_body_open and wp_footer are WordPress's hooks, which the theme fires

/**
 * ThemeSupport against real tables, with the request's hooks run by hand.
 */
class ThemeSupportTest extends WP_UnitTestCase {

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
		$this->forget_body_open();
	}

	public function tear_down() {
		remove_action( 'wp_footer', array( ThemeSupport::class, 'record' ), PHP_INT_MAX );
		remove_all_filters( 'stylesheet' );
		$this->forget_body_open();
		$this->go_to( '/' );
		$this->wipe();
		Printer::prepare();
		wp_set_current_user( 0 );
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

	/**
	 * Clear the wp_body_open count: did_action() counts for the whole PHP process, so each test starts from zero.
	 */
	private function forget_body_open(): void {
		global $wp_actions;
		unset( $wp_actions['wp_body_open'] );
	}

	/**
	 * Add a snippet through ChangeService.
	 *
	 * @param array<string, mixed> $over Values to change.
	 */
	private function add( array $over = array() ): void {
		$result = ChangeService::commit(
			'added',
			0,
			array_merge(
				array(
					'title'       => 'Snippet',
					'code'        => '<!-- test -->',
					'spot'        => 'body_open',
					'rule'        => 'everywhere',
					'rule_values' => '',
					'audience'    => 'everyone',
					'priority'    => 10,
					'status'      => 'on',
				),
				$over
			)
		);
		$this->assertSame( 'saved', $result['status'] );
	}

	/**
	 * One front-end page: prepare, then the theme fires wp_body_open (or not), then wp_footer.
	 * The theme's own callbacks on those hooks are cleared (WordPress restores hooks after each test), so only
	 * ThemeSupport and the count of wp_body_open are under test.
	 *
	 * @param bool $body_open Whether the theme fires wp_body_open on this page.
	 */
	private function view( bool $body_open ): void {
		$this->go_to( '/' );
		remove_all_actions( 'wp_body_open' );
		remove_all_actions( 'wp_footer' );
		Printer::prepare();
		ob_start(); // Our own printers echo the snippets; the page's output is not under test here.
		if ( $body_open ) {
			do_action( 'wp_body_open' );
		}
		do_action( 'wp_footer' );
		ob_end_clean();
	}

	private function stored(): array {
		$front = get_option( 'perfhfc_front' );
		return is_array( $front ) ? $front : array();
	}

	public function test_records_that_the_theme_does_not_fire_body_open_and_claims_it_missing() {
		$this->add();
		$this->view( false );

		$front = $this->stored();
		$this->assertSame( array( 'theme' => get_stylesheet(), 'fires' => false ), $front['body_open'] );
		$this->assertTrue( ThemeSupport::missing() );
		$this->assertSame( 1, (int) $front['on'] );
	}

	public function test_a_second_identical_page_makes_no_write() {
		$this->add();
		$this->view( false );

		$writes = 0;
		$count  = function () use ( &$writes ) {
			++$writes;
		};
		add_action( 'update_option_perfhfc_front', $count );
		$this->view( false );
		$this->view( false );

		$this->assertSame( 0, $writes );
	}

	public function test_records_that_the_theme_fires_body_open_and_claims_nothing_missing() {
		$this->add();
		$this->view( true );

		$this->assertSame( array( 'theme' => get_stylesheet(), 'fires' => true ), $this->stored()['body_open'] );
		$this->assertFalse( ThemeSupport::missing() );
	}

	public function test_a_record_for_another_theme_is_not_claimed_missing_until_this_theme_is_seen() {
		$this->add();
		update_option( 'perfhfc_front', array( 'on' => 1, 'body_open' => array( 'theme' => 'some-other-theme', 'fires' => false ) ) );
		$this->assertFalse( ThemeSupport::missing() );

		$this->view( false );
		$this->assertSame( array( 'theme' => get_stylesheet(), 'fires' => false ), $this->stored()['body_open'] );
		$this->assertTrue( ThemeSupport::missing() );
	}

	public function test_a_request_with_only_head_or_footer_snippets_adds_no_callback_and_writes_nothing() {
		$this->add( array( 'spot' => 'head', 'code' => '<!-- head -->' ) );
		$this->add( array( 'spot' => 'footer', 'code' => '<!-- foot -->' ) );
		$this->go_to( '/' );
		Printer::prepare();

		$this->assertFalse( has_action( 'wp_footer', array( ThemeSupport::class, 'record' ) ) );
		$this->assertArrayNotHasKey( 'body_open', $this->stored() );
	}

	public function test_the_recorded_option_stays_under_the_size_budget() {
		$theme = function () {
			return 'twentytwentyfive';
		};
		add_filter( 'stylesheet', $theme );
		$this->add();
		$this->view( false );

		$front_size   = strlen( serialize( get_option( 'perfhfc_front' ) ) );
		$version_size = strlen( serialize( get_option( 'perfhfc_db_version' ) ) );
		$this->assertLessThan( 200, $front_size );
		$this->assertLessThan( 300, $front_size + $version_size );
	}
}
