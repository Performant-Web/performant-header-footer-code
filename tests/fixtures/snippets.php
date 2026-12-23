<?php
/**
 * The product fixture (SPEC §12): seven snippets made through ChangeService as an administrator.
 * Run: wp eval-file wp-content/plugins/performant-header-footer-code/tests/fixtures/snippets.php --user=admin
 * Replaces every snippet and history entry, and prints the new IDs as JSON.
 *
 * @package Performant\HeaderFooterCode
 */

use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\Snippets;
use Performant\HeaderFooterCode\History;

global $wpdb;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.WP.GlobalVariablesOverride
$wpdb->query( 'DELETE FROM ' . Snippets::table() );
$wpdb->query( 'DELETE FROM ' . History::table() );
// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
wp_cache_delete( 'on', 'perfhfc' );

$perfhfc_about = get_page_by_path( 'about' );
$perfhfc_about = $perfhfc_about ? (int) $perfhfc_about->ID : (int) wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'About',
		'post_name'    => 'about',
		'post_content' => 'About this site.',
	)
);

$perfhfc_rows = array(
	array( 'Fixture GA tag', '<script async src="https://www.googletagmanager.com/gtag/js?id=G-TEST123"></script>', 'head', 'everywhere', '', 'everyone', 'on' ),
	array( 'Fixture GTM noscript', '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-TEST123" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>', 'body_open', 'everywhere', '', 'everyone', 'on' ),
	array( 'Fixture verification', '<meta name="google-site-verification" content="perfhfc-test-verification" />', 'head', 'front_page', '', 'everyone', 'on' ),
	array( 'Fixture chat widget', '<script src="https://chat.example.test/widget.js" async></script>', 'footer', 'except_ids', (string) $perfhfc_about, 'everyone', 'on' ),
	array( 'Fixture style', '<style>.perfhfc-fixture{color:#123456}</style>', 'head', 'post_types', 'post', 'everyone', 'on' ),
	array( 'Fixture off', '<!-- perfhfc-fixture-off -->', 'footer', 'everywhere', '', 'everyone', 'off' ),
	array( 'Fixture logged out', '<!-- perfhfc-fixture-logged-out -->', 'footer', 'everywhere', '', 'logged_out', 'on' ),
);

$perfhfc_ids = array();
foreach ( $perfhfc_rows as $perfhfc_row ) {
	$perfhfc_result = ChangeService::commit(
		'added',
		0,
		array(
			'title'       => $perfhfc_row[0],
			'code'        => $perfhfc_row[1],
			'spot'        => $perfhfc_row[2],
			'rule'        => $perfhfc_row[3],
			'rule_values' => $perfhfc_row[4],
			'audience'    => $perfhfc_row[5],
			'priority'    => 10,
			'status'      => $perfhfc_row[6],
		)
	);
	if ( 'saved' !== $perfhfc_result['status'] ) {
		throw new RuntimeException( 'Fixture: could not add ' . $perfhfc_row[0] . ' (' . $perfhfc_result['status'] . ').' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}
	$perfhfc_ids[ $perfhfc_row[0] ] = $perfhfc_result['id'];
}

echo wp_json_encode( array( 'ids' => $perfhfc_ids, 'about' => $perfhfc_about ) ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.Arrays.ArrayDeclarationSpacing
