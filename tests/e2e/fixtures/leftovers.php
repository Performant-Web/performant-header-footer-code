<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\HeaderFooterCode
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfhfc_like  = '%' . $wpdb->esc_like( 'perfhfc' ) . '%';
$perfhfc_found = array();
$perfhfc_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfhfc_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfhfc_found[] = $where . ':' . $name;
	}
};

$perfhfc_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfhfc_sites as $perfhfc_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfhfc_site );
	}
	$perfhfc_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfhfc_like ) );
	$perfhfc_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfhfc_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfhfc_hooks ) {
		foreach ( array_keys( (array) $perfhfc_hooks ) as $perfhfc_hook ) {
			if ( false !== strpos( (string) $perfhfc_hook, 'perfhfc' ) ) {
				$perfhfc_found[] = 'cron:' . $perfhfc_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfhfc_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfhfc' ) . '%' ) );
	$perfhfc_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfhfc_groups ) ) ) ) {
		$perfhfc_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfhfc_groups} WHERE slug LIKE %s", $perfhfc_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfhfc_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfhfc_like ) );
}
$perfhfc_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfhfc_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfhfc*' ) as $perfhfc_path ) {
	$perfhfc_found[] = 'uploads:' . basename( (string) $perfhfc_path );
}

$perfhfc_found = array_values( array_unique( $perfhfc_found ) );
sort( $perfhfc_found );
echo wp_json_encode( $perfhfc_found );
