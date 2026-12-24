<?php
/**
 * Tests for the alert offer, the Alerts and Keep data sections and their handlers (SPEC §8 F5, F6; issue #33).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Admin\Actions;
use Performant\HeaderFooterCode\Admin\Screen;
use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Lifecycle;
use WP_UnitTestCase;
use WPDieException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput, WordPress.Arrays.ArrayDeclarationSpacing, WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.NamingConventions.PrefixAllGlobals, PEAR.Functions.FunctionCallSignature, Squiz.PHP.DisallowMultipleAssignments, Generic.Formatting.MultipleStatementAlignment, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Renders the Snippets tab and calls the handlers through do_action().
 */
class AlertsScreenTest extends WP_UnitTestCase {

	const OFFER = 'Email me when a snippet changes, so I know if someone else adds a script.';
	const KEEP  = 'When this is off, deleting the plugin deletes every snippet and its history.';

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::activate();
		Actions::register();
		$this->as_editor();
		add_filter( 'wp_redirect', static function () {
			throw new \RuntimeException( 'redirected' );
		} );
		add_filter( 'wp_die_handler', static fn() => static function ( $message, $title = '', $args = array() ) {
			throw new WPDieException( (string) ( is_array( $args ) ? ( $args['response'] ?? 0 ) : $args ) );
		} );
		add_filter( 'pre_wp_mail', '__return_true' );
	}

	public function tear_down() {
		remove_all_filters( 'perfhfc_capability' );
		remove_all_filters( 'pre_wp_mail' );
		$_POST = array();
		$_GET  = array();
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfhfc_snippets, {$wpdb->prefix}perfhfc_history" );
		foreach ( array( 'perfhfc_front', 'perfhfc_db_version', 'perfhfc_settings', 'perfhfc_state' ) as $name ) {
			delete_option( $name );
		}
	}

	private function as_editor(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	private function as_viewer(): void {
		add_filter( 'perfhfc_capability', static fn() => 'read' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
	}

	private function render(): string {
		$_GET = array();
		ob_start();
		try {
			Screen::render();
		} finally {
			$html = (string) ob_get_clean();
		}
		return $html;
	}

	/**
	 * Run a handler: 'redirect', or 'die:<code>'.
	 *
	 * @param string              $action Action without prefix.
	 * @param array<string,mixed> $fields POST fields.
	 * @param string|null         $nonce  Nonce override.
	 */
	private function post( string $action, array $fields = array(), ?string $nonce = null ): string {
		$_POST = wp_slash( array_merge( array( '_wpnonce' => $nonce ?? wp_create_nonce( 'perfhfc_' . $action . '_0' ) ), $fields ) );
		$_REQUEST = $_POST;
		try {
			do_action( 'admin_post_perfhfc_' . $action );
		} catch ( \RuntimeException $e ) {
			return 'redirect';
		} catch ( WPDieException $e ) {
			return 'die:' . $e->getMessage();
		}
		return 'none';
	}

	private function entries(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . History::table() );
	}

	public function test_offer_shows_for_an_editor_on_a_fresh_install_and_writes_no_entry() {
		$html = $this->render();
		$this->assertSame( 1, substr_count( $html, self::OFFER ) );
		$this->assertStringContainsString( 'No thanks', $html );
		$this->assertSame( 0, $this->entries() );
	}

	public function test_offer_is_not_shown_to_a_user_who_can_only_view() {
		$this->as_viewer();
		$this->assertStringNotContainsString( self::OFFER, $this->render() );
	}

	/**
	 * Multisite: a site administrator who is not a super admin can view but not edit (SPEC F4), so no offer.
	 */
	public function test_offer_is_not_shown_to_a_multisite_site_admin() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: run the multisite suite.' );
		}
		$site_admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $site_admin );
		$this->assertFalse( current_user_can( 'unfiltered_html' ) );
		$html = $this->render();
		$this->assertStringNotContainsString( self::OFFER, $html );
		$this->assertStringContainsString( 'Change alerts are off.', $html );
	}

	public function test_no_thanks_writes_no_entry_and_no_email_and_hides_the_offer() {
		$mails = 0;
		add_filter( 'pre_wp_mail', static function () use ( &$mails ) {
			++$mails;
			return true;
		} );
		$this->assertSame( 'redirect', $this->post( 'alerts', array( 'offer' => '1', 'dismiss' => '1', 'alerts_to' => 'x@example.test' ) ) );
		$this->assertTrue( ChangeService::settings()['offer_dismissed'] );
		$this->assertFalse( ChangeService::settings()['alerts'] );
		$this->assertSame( 0, $this->entries() );
		$this->assertSame( 0, $mails );
		$this->assertStringNotContainsString( self::OFFER, $this->render() );
	}

	public function test_saving_the_offer_ticked_turns_alerts_on_with_one_entry() {
		$this->assertSame( 'redirect', $this->post( 'alerts', array( 'offer' => '1', 'alerts' => '1', 'alerts_to' => 'owner@example.test' ) ) );
		$settings = ChangeService::settings();
		$this->assertTrue( $settings['alerts'] );
		$this->assertSame( 'owner@example.test', $settings['alerts_to'] );
		$this->assertTrue( $settings['offer_dismissed'] );
		global $wpdb;
		$this->assertSame( array( 'alerts_on' ), $wpdb->get_col( 'SELECT action FROM ' . History::table() ) );
		$this->assertStringNotContainsString( self::OFFER, $this->render() );
	}

	public function test_saving_the_offer_unticked_also_hides_it() {
		$this->post( 'alerts', array( 'offer' => '1', 'alerts_to' => get_option( 'admin_email' ) ) );
		$this->assertTrue( ChangeService::settings()['offer_dismissed'] );
		$this->assertFalse( ChangeService::settings()['alerts'] );
		$this->assertSame( 0, $this->entries() );
	}

	public function test_a_bad_address_is_refused_and_nothing_is_stored() {
		$this->assertSame( 'redirect', $this->post( 'alerts', array( 'offer' => '1', 'alerts' => '1', 'alerts_to' => 'not-an-email' ) ) );
		$this->assertFalse( ChangeService::settings()['alerts'] );
		$this->assertFalse( ChangeService::settings()['offer_dismissed'] );
		$this->assertSame( 0, $this->entries() );
		$html = $this->render();
		$this->assertStringContainsString( 'Enter a valid email address.', $html );
		$this->assertStringContainsString( 'value="not-an-email"', $html );
	}

	public function test_alerts_section_form_for_an_editor_and_text_for_a_viewer() {
		$this->post( 'alerts', array( 'offer' => '1', 'alerts_to' => get_option( 'admin_email' ) ) );
		$html = $this->render();
		$this->assertStringContainsString( '<h2>Alerts</h2>', $html );
		$this->assertStringContainsString( 'Email me when a snippet changes</label>', $html );
		$this->as_viewer();
		$html = $this->render();
		$this->assertStringContainsString( 'Change alerts are off.', $html );
		$this->assertStringNotContainsString( 'name="alerts_to"', $html );
	}

	public function test_keep_data_saves_with_one_entry_and_the_description_shows() {
		$this->assertStringContainsString( self::KEEP, $this->render() );
		$this->assertSame( 'redirect', $this->post( 'keep_data', array( 'keep_data' => '1' ) ) );
		$this->assertTrue( ChangeService::settings()['keep_data'] );
		global $wpdb;
		$this->assertSame( array( 'keep_data' ), $wpdb->get_col( 'SELECT action FROM ' . History::table() ) );
	}

	public function test_a_subscriber_and_a_viewer_get_403_and_nothing_changes() {
		foreach ( array( 'subscriber', 'viewer' ) as $who ) {
			if ( 'viewer' === $who ) {
				$this->as_viewer();
			} else {
				wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			}
			$this->assertSame( 'die:403', $this->post( 'alerts', array( 'alerts' => '1', 'alerts_to' => 'a@example.test' ) ) );
			$this->assertSame( 'die:403', $this->post( 'keep_data', array( 'keep_data' => '1' ) ) );
		}
		$this->assertFalse( ChangeService::settings()['alerts'] );
		$this->assertFalse( ChangeService::settings()['keep_data'] );
		$this->assertSame( 0, $this->entries() );
	}
}
