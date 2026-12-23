<?php
/**
 * Tests for Alerts: the change-alert emails (SPEC §8 F5; Must never 4 and 7).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\Core\Events;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Lifecycle;
use WP_UnitTestCase;

// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Emails captured with the test suite's mock mailer.
 */
class AlertsTest extends WP_UnitTestCase {

	const GA = '<script async src="https://www.googletagmanager.com/gtag/js?id=G-SECRETCODE"></script>';

	/**
	 * The login of this test's user; unique, as ChangeService's COMMIT keeps users between tests.
	 *
	 * @var string
	 */
	private $login = '';

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		// The dev site's lab answers pre_wp_mail itself; these tests use the suite's mock mailer.
		remove_all_filters( 'pre_wp_mail' );
		$this->wipe();
		Lifecycle::activate();
		update_option( 'blogname', 'Test Site' );
		$this->login = 'owner_' . strtolower( wp_generate_password( 8, false, false ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator', 'user_login' => $this->login ) ) );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			grant_super_admin( get_current_user_id() );
		}
		reset_phpmailer_instance();
	}

	public function tear_down() {
		remove_all_filters( 'pre_wp_mail' );
		remove_all_filters( 'query' );
		$this->wipe();
		reset_phpmailer_instance();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfhfc_snippets, {$wpdb->prefix}perfhfc_history" );
		foreach ( array( 'perfhfc_front', 'perfhfc_db_version', 'perfhfc_settings', 'perfhfc_state', 'perfhfc_events' ) as $name ) {
			delete_option( $name );
		}
		wp_cache_delete( 'on', 'perfhfc' );
	}

	private function values( array $over = array() ): array {
		return array_merge(
			array(
				'title'       => 'Analytics tag',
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

	private function add(): int {
		return ChangeService::commit( 'added', 0, $this->values() )['id'];
	}

	private function mails(): array {
		return tests_retrieve_phpmailer_instance()->mock_sent;
	}

	private function to( array $mail ): string {
		return $mail['to'][0][0];
	}

	private function alerts_on( string $to = 'owner@example.test' ): void {
		$this->assertSame( 'saved', ChangeService::commit_setting( 'alerts_on', array( 'alerts' => true, 'alerts_to' => $to ) )['status'] );
		reset_phpmailer_instance();
	}

	private function fail_mail(): void {
		add_filter( 'pre_wp_mail', '__return_false' );
	}

	public function test_fresh_install_sends_nothing() {
		$id = $this->add();
		ChangeService::commit( 'edited', $id, $this->values( array( 'title' => 'Renamed' ) ) );
		ChangeService::commit( 'off', $id );
		ChangeService::commit( 'deleted', $id );
		$this->assertCount( 0, $this->mails() );
		global $wpdb;
		$this->assertSame( '0', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . History::table() . " WHERE action LIKE 'alerts%'" ) );
	}

	public function test_edit_and_delete_send_one_email_without_the_code() {
		$id = $this->add();
		$this->alerts_on();
		ChangeService::commit( 'edited', $id, $this->values( array( 'priority' => 5 ) ) );
		$mails = $this->mails();
		$this->assertCount( 1, $mails );
		$this->assertSame( 'owner@example.test', $this->to( $mails[0] ) );
		$this->assertSame( '[Test Site] Header and footer code: Edited "Analytics tag"', $mails[0]['subject'] );
		$body = $mails[0]['body'];
		$this->assertStringContainsString( 'Change: Edited', $body );
		$this->assertStringContainsString( 'Snippet: Analytics tag', $body );
		$this->assertStringContainsString( 'Who: ' . $this->login, $body );
		$this->assertStringContainsString( 'Where: In <head>', $body );
		$this->assertStringContainsString( 'www.googletagmanager.com', $body );
		$this->assertStringContainsString( 'tab=history', $body );
		$this->assertStringNotContainsString( 'SECRETCODE', $body );
		$this->assertStringNotContainsString( '<script', $body );

		reset_phpmailer_instance();
		ChangeService::commit( 'deleted', $id );
		$mails = $this->mails();
		$this->assertCount( 1, $mails );
		$this->assertSame( '[Test Site] Header and footer code: Deleted "Analytics tag"', $mails[0]['subject'] );
	}

	public function test_alerts_on_and_off_confirmations() {
		$id = $this->add();
		ChangeService::commit_setting( 'alerts_on', array( 'alerts' => true, 'alerts_to' => 'owner@example.test' ) );
		$mails = $this->mails();
		$this->assertCount( 1, $mails );
		$this->assertSame( 'owner@example.test', $this->to( $mails[0] ) );
		$this->assertSame( '[Test Site] Header and footer code: Alerts turned on', $mails[0]['subject'] );
		$this->assertStringContainsString( 'switched on by ' . $this->login, $mails[0]['body'] );

		reset_phpmailer_instance();
		ChangeService::commit_setting( 'alerts_off', array( 'alerts' => false ) );
		$mails = $this->mails();
		$this->assertCount( 1, $mails );
		$this->assertSame( 'owner@example.test', $this->to( $mails[0] ) );
		$this->assertSame( '[Test Site] Header and footer code: Alerts turned off', $mails[0]['subject'] );
		$this->assertStringContainsString( 'turned off by ' . $this->login, $mails[0]['body'] );

		reset_phpmailer_instance();
		ChangeService::commit( 'edited', $id, $this->values( array( 'priority' => 3 ) ) );
		$this->assertCount( 0, $this->mails() );
	}

	public function test_address_change_goes_to_the_old_address_then_the_new() {
		$id = $this->add();
		$this->alerts_on();
		$r = ChangeService::commit_setting( 'alerts_to', array( 'alerts_to' => 'new@example.test' ) );
		$this->assertSame( 'saved', $r['status'] );
		$mails = $this->mails();
		$this->assertCount( 1, $mails );
		$this->assertSame( 'owner@example.test', $this->to( $mails[0] ) );
		$this->assertSame( '[Test Site] Header and footer code: Alert address changed', $mails[0]['subject'] );
		$this->assertStringContainsString( 'new@example.test', $mails[0]['body'] );

		reset_phpmailer_instance();
		ChangeService::commit( 'edited', $id, $this->values( array( 'priority' => 4 ) ) );
		$mails = $this->mails();
		$this->assertCount( 1, $mails );
		$this->assertSame( 'new@example.test', $this->to( $mails[0] ) );
	}

	public function test_address_change_with_alerts_off_sends_nothing() {
		$r = ChangeService::commit_setting( 'alerts_to', array( 'alerts_to' => 'new@example.test' ) );
		$this->assertSame( 'saved', $r['status'] );
		$this->assertSame( 'alerts_to', History::get( $r['history_id'] )['action'] );
		$this->assertCount( 0, $this->mails() );
	}

	public function test_invalid_address_stores_nothing() {
		$before = get_option( 'perfhfc_settings' );
		$r      = ChangeService::commit_setting( 'alerts_to', array( 'alerts_to' => 'not-an-email' ) );
		$this->assertSame( 'invalid', $r['status'] );
		$this->assertSame( $before, get_option( 'perfhfc_settings' ) );
		global $wpdb;
		$this->assertSame( '0', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . History::table() ) );
		$this->assertCount( 0, $this->mails() );
	}

	public function test_keep_data_change_sends_one_email_when_alerts_are_on() {
		$this->alerts_on();
		ChangeService::commit_setting( 'keep_data', array( 'keep_data' => true ) );
		$mails = $this->mails();
		$this->assertCount( 1, $mails );
		$this->assertSame( '[Test Site] Header and footer code: "Keep data" changed', $mails[0]['subject'] );
		$this->assertStringContainsString( 'Keep snippets and history when the plugin is deleted: on', $mails[0]['body'] );
	}

	public function test_failed_mail_is_recorded_without_address_or_title() {
		$id = $this->add();
		$this->alerts_on();
		$this->fail_mail();
		$r = ChangeService::commit( 'edited', $id, $this->values( array( 'priority' => 7 ) ) );
		$this->assertSame( 'saved', $r['status'] );
		$state = get_option( 'perfhfc_state' );
		$this->assertSame( 'wp_mail() returned false', $state['alert_error']['reason'] );
		$event = Events::recent( 1 )[0];
		$this->assertSame( 'alert', $event['type'] );
		$this->assertSame( array( 'result' => 'failed', 'action' => 'edited' ), $event['data'] );
		$stored = wp_json_encode( array( $state, Events::recent() ) );
		$this->assertStringNotContainsString( 'owner@example.test', $stored );
		$this->assertStringNotContainsString( 'Analytics tag', $stored );
		$this->assertStringNotContainsString( $this->login, $stored );

		remove_all_filters( 'pre_wp_mail' );
		ChangeService::commit( 'edited', $id, $this->values( array( 'priority' => 8 ) ) );
		$this->assertArrayNotHasKey( 'alert_error', get_option( 'perfhfc_state' ) );
		$this->assertSame( 'sent', Events::recent( 1 )[0]['data']['result'] );

		$this->fail_mail();
		ChangeService::commit( 'edited', $id, $this->values( array( 'priority' => 9 ) ) );
		$this->assertArrayHasKey( 'alert_error', get_option( 'perfhfc_state' ) );
		ChangeService::commit_setting( 'alerts_off', array( 'alerts' => false ) );
		$this->assertArrayNotHasKey( 'alert_error', get_option( 'perfhfc_state' ) );
	}
}
