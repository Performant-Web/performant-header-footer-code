<?php
/**
 * Tests for Lifecycle.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Lifecycle;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * SPEC §14 and §9's data table.
 */
class LifecycleTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Real tables, so SHOW TABLE STATUS can see them.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
	}

	public function tear_down() {
		$this->wipe();
		wp_clear_scheduled_hook( 'perfhfc_cleanup' );
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfhfc_snippets, {$wpdb->prefix}perfhfc_history" );
		foreach ( array( 'perfhfc_front', 'perfhfc_db_version', 'perfhfc_settings', 'perfhfc_state' ) as $name ) {
			delete_option( $name );
		}
	}

	private function autoload_of( string $name ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	}

	public function test_activation_creates_innodb_tables_with_columns_and_indexes() {
		global $wpdb;
		Lifecycle::activate();
		$this->assertSame( '', Lifecycle::verify() );

		$snippets = $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}perfhfc_snippets" );
		$this->assertSame( array( 'id', 'title', 'code', 'spot', 'rule', 'rule_values', 'audience', 'priority', 'status', 'revision' ), $snippets );
		$history = $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}perfhfc_history" );
		$this->assertSame( array( 'id', 'snippet_id', 'action', 'user_id', 'user_login', 'source', 'fields', 'before', 'after', 'created_at' ), $history );

		$index = $wpdb->get_results( "SHOW INDEX FROM {$wpdb->prefix}perfhfc_snippets WHERE Key_name = 'status_spot'", ARRAY_A );
		$this->assertSame( array( 'status', 'spot', 'priority', 'id' ), wp_list_pluck( $index, 'Column_name' ) );
		$index = $wpdb->get_results( "SHOW INDEX FROM {$wpdb->prefix}perfhfc_history WHERE Key_name = 'snippet'", ARRAY_A );
		$this->assertSame( array( 'snippet_id', 'id' ), wp_list_pluck( $index, 'Column_name' ) );
		$keys = array(
			'created' => 'created_at',
			'user'    => 'user_id',
		);
		foreach ( $keys as $key => $column ) {
			$index = $wpdb->get_results( $wpdb->prepare( "SHOW INDEX FROM {$wpdb->prefix}perfhfc_history WHERE Key_name = %s", $key ), ARRAY_A );
			$this->assertSame( array( $column ), wp_list_pluck( $index, 'Column_name' ) );
		}
	}

	public function test_verify_reports_a_missing_table() {
		global $wpdb;
		Lifecycle::activate();
		$wpdb->query( "DROP TABLE {$wpdb->prefix}perfhfc_history" );
		$this->assertNotSame( '', Lifecycle::verify() );
		$this->assertSame( '', Lifecycle::ensure() );
	}

	public function test_activation_options_and_idempotence() {
		Lifecycle::activate();
		$this->assertSame( Lifecycle::DB_VERSION, (int) get_option( 'perfhfc_db_version' ) );
		$this->assertSame( 'on', $this->autoload_of( 'perfhfc_db_version' ) );
		$this->assertSame(
			array(
				'alerts'          => false,
				'alerts_to'       => get_option( 'admin_email' ),
				'offer_dismissed' => false,
				'keep_data'       => false,
			),
			get_option( 'perfhfc_settings' )
		);
		$this->assertContains( $this->autoload_of( 'perfhfc_settings' ), array( 'off', 'no', 'auto-off' ) );
		$this->assertSame( 0, get_option( 'perfhfc_front' )['on'] );

		update_option(
			'perfhfc_settings',
			array(
				'alerts'    => true,
				'keep_data' => true,
			)
		);
		Lifecycle::activate();
		$this->assertSame(
			array(
				'alerts'    => true,
				'keep_data' => true,
			),
			get_option( 'perfhfc_settings' )
		);
	}

	public function test_activation_recounts_on_snippets_and_keeps_body_open() {
		global $wpdb;
		Lifecycle::activate();
		foreach ( array( 'on', 'on', 'off' ) as $status ) {
			$wpdb->insert(
				$wpdb->prefix . 'perfhfc_snippets',
				array(
					'title'       => 't',
					'code'        => 'c',
					'rule_values' => '',
					'status'      => $status,
				)
			);
		}
		update_option(
			'perfhfc_front',
			array(
				'on'        => 9,
				'body_open' => array(
					'theme' => 'x',
					'fires' => true,
				),
			)
		);
		Lifecycle::activate();
		$front = get_option( 'perfhfc_front' );
		$this->assertSame( 2, $front['on'] );
		$this->assertSame( 'x', $front['body_open']['theme'] );
	}

	public function test_autoloaded_options_stay_under_300_bytes() {
		Lifecycle::activate();
		update_option(
			'perfhfc_front',
			array(
				'on'        => 100,
				'body_open' => array(
					'theme' => str_repeat( 'a', 50 ),
					'fires' => false,
				),
			)
		);
		$size = strlen( serialize( get_option( 'perfhfc_front' ) ) ) + strlen( serialize( get_option( 'perfhfc_db_version' ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		$this->assertLessThan( 300, $size );
	}

	public function test_deactivation_clears_cron_and_keeps_data() {
		Lifecycle::activate();
		wp_schedule_event( time() + 3600, 'daily', 'perfhfc_cleanup' );
		$this->assertNotFalse( wp_next_scheduled( 'perfhfc_cleanup' ) );
		Lifecycle::deactivate();
		$this->assertFalse( wp_next_scheduled( 'perfhfc_cleanup' ) );
		$this->assertSame( '', Lifecycle::verify() );
		$this->assertNotFalse( get_option( 'perfhfc_settings' ) );
		$this->assertNotFalse( get_option( 'perfhfc_front' ) );
		$this->assertNotFalse( get_option( 'perfhfc_db_version' ) );
	}

	public function test_uninstall_removes_everything() {
		Lifecycle::activate();
		update_option( 'perfhfc_state', array( 'x' => 1 ) );
		wp_schedule_event( time() + 3600, 'daily', 'perfhfc_cleanup' );
		Lifecycle::uninstall();
		global $wpdb;
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'perfhfc\\_%'" ) );
		$this->assertNotSame( '', Lifecycle::verify() );
		$this->assertFalse( wp_next_scheduled( 'perfhfc_cleanup' ) );
	}

	public function test_uninstall_keeps_data_when_asked() {
		Lifecycle::activate();
		update_option( 'perfhfc_state', array( 'x' => 1 ) );
		$settings              = get_option( 'perfhfc_settings' );
		$settings['keep_data'] = true;
		update_option( 'perfhfc_settings', $settings );
		Lifecycle::uninstall();
		$this->assertSame( '', Lifecycle::verify() );
		$this->assertNotFalse( get_option( 'perfhfc_settings' ) );
		$this->assertNotFalse( get_option( 'perfhfc_state' ) );
		$this->assertFalse( get_option( 'perfhfc_front' ) );
		$this->assertFalse( get_option( 'perfhfc_db_version' ) );
	}

	public function test_new_site_gets_tables_and_deleted_site_loses_them() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		global $wpdb;
		add_filter( 'pre_site_option_active_sitewide_plugins', fn() => array( plugin_basename( PERFHFC_FILE ) => 1 ) );
		$id    = self::factory()->blog->create();
		$table = $wpdb->get_blog_prefix( $id ) . 'perfhfc_snippets';
		$this->assertSame( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) );
		wp_delete_site( $id );
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) );
	}

	public function test_ensure_site_creates_for_an_existing_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$id = self::factory()->blog->create();
		switch_to_blog( $id );
		$this->assertFalse( get_option( 'perfhfc_db_version', false ) );
		Lifecycle::ensure_site();
		$this->assertSame( '', Lifecycle::verify() );
		$this->assertSame( Lifecycle::DB_VERSION, (int) get_option( 'perfhfc_db_version' ) );
		restore_current_blog();
		wp_delete_site( $id );
	}

	public function test_new_site_schedules_its_own_cleanup() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$network_active = static fn() => array( plugin_basename( PERFHFC_FILE ) => 1 );
		add_filter( 'pre_site_option_active_sitewide_plugins', $network_active );
		$id             = self::factory()->blog->create();
		remove_filter( 'pre_site_option_active_sitewide_plugins', $network_active );
		switch_to_blog( $id );
		$this->assertNotFalse( wp_next_scheduled( 'perfhfc_cleanup' ) );
		restore_current_blog();
		wp_delete_site( $id );
	}

	public function test_ensure_site_schedules_cleanup_once_for_an_existing_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$id = self::factory()->blog->create();
		switch_to_blog( $id );
		$this->assertFalse( wp_next_scheduled( 'perfhfc_cleanup' ) );
		Lifecycle::ensure_site();
		$first = wp_next_scheduled( 'perfhfc_cleanup' );
		$this->assertNotFalse( $first );
		Lifecycle::ensure();
		$this->assertSame( $first, wp_next_scheduled( 'perfhfc_cleanup' ) );
		restore_current_blog();
		wp_delete_site( $id );
	}

	public function test_activation_schedules_cleanup_once_and_deactivation_clears_it() {
		Lifecycle::activate();
		$this->assertNotFalse( wp_next_scheduled( 'perfhfc_cleanup' ) );
		$first = wp_next_scheduled( 'perfhfc_cleanup' );
		Lifecycle::activate();
		$this->assertSame( $first, wp_next_scheduled( 'perfhfc_cleanup' ) );
		Lifecycle::deactivate();
		$this->assertFalse( wp_next_scheduled( 'perfhfc_cleanup' ) );
	}

	/**
	 * Uninstall leaves no job option, with and without "Keep data".
	 *
	 * @dataProvider keep_provider
	 *
	 * @param bool $keep Whether "Keep data" is on.
	 */
	public function test_uninstall_removes_job_options_and_event( bool $keep ) {
		global $wpdb;
		Lifecycle::activate();
		update_option( 'perfhfc_settings', array( 'keep_data' => $keep ), false );
		add_option( 'perfhfc_events', array( 'x' ), '', false );
		add_option( 'perfhfc_jobs', array( 'x' ), '', false );
		add_option( 'perfhfc_joblock_cleanup', 1, '', false );
		Lifecycle::uninstall();
		foreach ( array( 'perfhfc_events', 'perfhfc_jobs', 'perfhfc_joblock_cleanup' ) as $name ) {
			$this->assertFalse( get_option( $name, false ), $name );
		}
		$this->assertFalse( wp_next_scheduled( 'perfhfc_cleanup' ) );
		$this->assertSame( '0', (string) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'perfhfc\\_joblock%'" ) );
	}

	public function keep_provider(): array {
		return array(
			'keep'   => array( true ),
			'delete' => array( false ),
		);
	}
}
