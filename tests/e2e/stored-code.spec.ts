import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Locator, Page } from '@playwright/test';
import { OUR_SCREEN, setPluginStatus } from './utils/main-flow';
import { testsCli } from './utils/debug-log';
import { lab, labPhp } from './utils/lab';

// SPEC §12 stored-code.spec: strings that would run script or break out of a field, written straight into
// every field our screens read, run nothing when each screen opens and show as text (STANDARDS §3.2).
// Self-check (#114): with esc_textarea() removed from the code field in src/Admin/Editor.php:170, 'the editor of the tampered snippet' fails on its toHaveValue assertion.
// Self-check (#114): with esc_html() removed from the title in src/Admin/ListView.php:111, 'the Snippets list' fails on its shown() assertion.
const SCREEN = OUR_SCREEN as string;
const A = '</textarea><script>window.pwned=1</script>';
const B = '"><img src=x onerror=window.pwned=1>';
// spot, rule and audience columns hold 10, 12 and 10 characters: these are the longest payloads that fit.
// Not exercised for those three columns: the full SPEC §12 strings A and B (the script tag, the onerror image); only
// a quote/tag break-out ("><b>x</b>, "><i>x</i>) and a closing </textarea> are tried there.
const SPOT = '"><b>x</b>';
const RULE = '</textarea>';
const AUDIENCE = '"><i>x</i>';

let snippetId = 0;
let entryId = 0;

/** Wait for the screen's own content (a sign the field was read), then check nothing ran. */
async function expectInert( page: Page, ready: Locator ): Promise< void > {
	await expect( ready ).toBeVisible();
	await page.waitForLoadState( 'load' );
	expect( await page.evaluate( () => ( window as any ).pwned ) ).toBeUndefined();
}

/** The payload shows as text on the screen. */
function shown( page: Page, text: string ): Locator {
	return page.getByText( text, { exact: false } ).first();
}

test.describe( 'Stored code stays text on every screen (§12)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
		const out = labPhp( `
global $wpdb;
$wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\Snippets::table() );
$wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\History::table() );
$id = Performant\\HeaderFooterCode\\ChangeService::commit( 'added', 0, array( 'title' => 'Tampered', 'code' => '<!-- ok -->', 'spot' => 'footer', 'rule' => 'everywhere', 'rule_values' => '', 'audience' => 'everyone', 'priority' => 10, 'status' => 'off' ) );
$id = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . Performant\\HeaderFooterCode\\Snippets::table() );
$a = ${ JSON.stringify( A ) }; $b = ${ JSON.stringify( B ) };
foreach ( array( 'code' => $a, 'title' => $b, 'rule_values' => $a, 'spot' => ${ JSON.stringify( SPOT ) }, 'rule' => ${ JSON.stringify( RULE ) }, 'audience' => ${ JSON.stringify( AUDIENCE ) } ) as $f => $v ) { perfhfc_lab_tamper( 'snippets', $id, $f, $v ); }
wp_cache_flush();
$e = perfhfc_lab_insert_raw( 'history', array( 'snippet_id' => $id, 'action' => 'edited', 'user_id' => 1, 'user_login' => $a, 'source' => 'screen', 'fields' => $b . ',code', 'before' => wp_json_encode( array( 'title' => $b, 'code' => $a ) ), 'after' => wp_json_encode( array( 'title' => $b, 'code' => $b ) ), 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
update_option( 'perfhfc_settings', array( 'alerts' => true, 'alerts_to' => $a ), false );
update_option( 'perfhfc_state', array( 'alert_error' => array( 'time' => $a, 'reason' => $b ) ), false );
update_option( 'perfhfc_front', array( 'body_open' => array( 'theme' => $a, 'fires' => true ) ), true );
update_option( 'perfhfc_events', array( array( 'time' => time(), 'type' => $a, 'data' => array( 'x' => $b ) ), array( 'time' => time(), 'type' => 'failure', 'source' => $b, 'error' => $a, 'data' => array() ) ), false );
$uid = wp_insert_user( array( 'user_login' => 'perfhfc-stored', 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
$wpdb->update( $wpdb->users, array( 'user_login' => $a, 'display_name' => $b ), array( 'ID' => $uid ) );
clean_user_cache( $uid );
echo "\\nIDS:" . wp_json_encode( array( $id, $e ) );
` );
		[ snippetId, entryId ] = JSON.parse( out.split( 'IDS:' ).pop() as string );
	} );

	test.afterAll( () => {
		labPhp( `
global $wpdb;
require_once ABSPATH . 'wp-admin/includes/user.php';
$uid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE user_login = %s", ${ JSON.stringify( A ) } ) );
if ( $uid ) { wp_delete_user( $uid ); }
$wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\Snippets::table() );
$wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\History::table() );
Performant\\HeaderFooterCode\\Snippets::recount_front();
foreach ( array( 'perfhfc_settings', 'perfhfc_state', 'perfhfc_front', 'perfhfc_events' ) as $o ) { delete_option( $o ); }
wp_cache_delete( 'on', 'perfhfc' );
` );
		lab( 'off' );
	} );

	test( 'the Snippets list', async ( { page } ) => {
		await page.goto( SCREEN );
		await expectInert( page, shown( page, B ) );
	} );

	test( 'the editor of the tampered snippet', async ( { page } ) => {
		await page.goto( `${ SCREEN }&view=edit&id=${ snippetId }` );
		await expect( page.locator( '#perfhfc-title' ) ).toHaveValue( B );
		await expect( page.locator( '#perfhfc-code' ) ).toHaveValue( A );
		await expectInert( page, page.locator( '#perfhfc-title' ) );
	} );

	test( 'the History tab', async ( { page } ) => {
		await page.goto( `${ SCREEN }&tab=history` );
		await expectInert( page, shown( page, A ) );
	} );

	test( 'Show the code', async ( { page } ) => {
		await page.goto( `${ SCREEN }&tab=history&entry=${ entryId }` );
		await expectInert( page, shown( page, A ) );
	} );

	test( 'Open in the editor', async ( { page } ) => {
		await page.goto( `${ SCREEN }&tab=history` );
		await page.locator( `a[href*="action=perfhfc_open"][href*="entry=${ entryId }&"], a[href*="action=perfhfc_open"][href$="entry=${ entryId }"]` ).first().click();
		await expect( page.locator( '#perfhfc-code' ) ).toHaveValue( /pwned=1/ );
		await expectInert( page, page.locator( '#perfhfc-title' ) );
	} );

	test( 'the Alerts section', async ( { page } ) => {
		await page.goto( SCREEN );
		await expect( page.locator( '#perfhfc-alerts-to' ) ).toHaveValue( A );
		await expectInert( page, page.getByText( "The last change alert could not be sent" ).first() );
	} );

	test( 'Copy diagnostics', async ( { page } ) => {
		await page.goto( SCREEN );
		await expect( page.locator( '#perfhfc-diagnostics' ) ).toContainText( 'Snippets by page rule: ' + RULE );
		await expect( page.locator( '#perfhfc-diagnostics' ) ).toContainText( ', failed, ' ); // the tampered event-log line, tags stripped
		await expectInert( page, page.locator( '#perfhfc-diagnostics' ) );
	} );

	test( 'Site Health → Info', async ( { page } ) => {
		await page.goto( '/wp-admin/site-health.php?tab=debug' );
		await page.getByRole( 'button', { name: /Performant Header Footer Code/ } ).click();
		await expect( page.getByRole( 'row', { name: /Status header/ } ) ).toBeVisible();
		await expectInert( page, page.getByRole( 'row', { name: /Status header/ } ) );
	} );
} );

// SPEC §12 v0.2 edge cases: the new rule values, a term named with </script>, a custom taxonomy labelled with
// the attribute payload, a page titled with it in the post editor box, and the import text area.
test.describe( 'Stored code stays text on the v0.2 inputs (§12)', () => {
	const ids: { tampered: Record< string, number >; terms: number; box: number; page: number } = { tampered: {}, terms: 0, box: 0, page: 0 };

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
		const out = labPhp( `
$a = ${ JSON.stringify( A ) }; $b = ${ JSON.stringify( B ) };
global $wpdb;
$wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\Snippets::table() );
$wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\History::table() );
$tax = array( 'public' => true, 'show_ui' => true, 'label' => $b );
file_put_contents( WP_CONTENT_DIR . '/mu-plugins/perfhfc-v02-taxonomy.php', "<?php\\nadd_action( 'init', function () { register_taxonomy( 'perfhfc_v02_tax', 'post', " . var_export( $tax, true ) . " ); } );\\n" );
register_taxonomy( 'perfhfc_v02_tax', 'post', $tax );
foreach ( array( 'category', 'perfhfc_v02_tax' ) as $t ) {
	foreach ( array( 'tampered-term', 'plain' ) as $slug ) { $o = get_term_by( 'slug', $slug, $t ); if ( $o ) { wp_delete_term( $o->term_id, $t ); } }
}
$old = get_page_by_path( 'perfhfc-stored-box' );
if ( $old ) { wp_delete_post( $old->ID, true ); }
// wp_insert_term() and wp_insert_post() refuse or strip tags, so the payloads are written to the rows directly (as the v0.1 tampers do).
$cat   = (int) wp_insert_term( 'Tampered term', 'category' )['term_id'];
$wpdb->update( $wpdb->terms, array( 'name' => $a ), array( 'term_id' => $cat ) );
clean_term_cache( $cat, 'category' );
$plain = (int) wp_insert_term( 'Plain', 'perfhfc_v02_tax' )['term_id'];
$page  = (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Box page', 'post_name' => 'perfhfc-stored-box', 'post_content' => 'Box page.' ) );
$wpdb->update( $wpdb->posts, array( 'post_title' => $b ), array( 'ID' => $page ) );
clean_post_cache( $page );
$add = function ( $title, $rule, $values ) {
	$r = Performant\\HeaderFooterCode\\ChangeService::commit( 'added', 0, array( 'title' => $title, 'code' => '<!-- v02-stored -->', 'spot' => 'footer', 'rule' => $rule, 'rule_values' => $values, 'audience' => 'everyone', 'priority' => 10, 'status' => 'on' ) );
	return (int) $r['id'];
};
$tampered = array();
foreach ( array( 'terms' => 'category:' . $cat, 'archives' => 'author,date', 'latest' => '2', 'urls' => '/shop' ) as $rule => $values ) {
	$id = $add( 'Tampered ' . $rule, $rule, $values );
	perfhfc_lab_tamper( 'snippets', $id, 'rule_values', $a );
	$tampered[ $rule ] = $id;
}
$terms = $add( 'Terms by name', 'terms', 'category:' . $cat . ',perfhfc_v02_tax:' . $plain );
$box   = $add( $b, 'only_ids', (string) $page );
wp_cache_flush();
echo "\\nIDS:" . wp_json_encode( array( 'tampered' => $tampered, 'terms' => $terms, 'box' => $box, 'page' => $page ) );
` );
		Object.assign( ids, JSON.parse( out.split( 'IDS:' ).pop() as string ) );
	} );

	test.afterAll( () => {
		testsCli( 'rm -f wp-content/mu-plugins/perfhfc-v02-taxonomy.php' );
		labPhp( `
global $wpdb;
register_taxonomy( 'perfhfc_v02_tax', 'post', array( 'public' => true, 'show_ui' => true ) );
foreach ( array( 'category', 'perfhfc_v02_tax' ) as $t ) {
	foreach ( array( 'tampered-term', 'plain' ) as $slug ) { $o = get_term_by( 'slug', $slug, $t ); if ( $o ) { wp_delete_term( $o->term_id, $t ); } }
}
$p = get_page_by_path( 'perfhfc-stored-box' );
if ( $p ) { wp_delete_post( $p->ID, true ); }
$wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\Snippets::table() );
$wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\History::table() );
Performant\\HeaderFooterCode\\Snippets::recount_front();
wp_cache_delete( 'on', 'perfhfc' );
` );
		testsCli( 'rm -f wp-content/mu-plugins/perfhfc-v02-taxonomy.php' );
		lab( 'off' );
	} );

	test( 'each tampered rule value runs nothing in the list or its editor', async ( { page } ) => {
		await page.goto( SCREEN );
		await expectInert( page, page.locator( '#perfhfc-diagnostics' ) );
		for ( const id of Object.values( ids.tampered ) ) {
			await page.goto( `${ SCREEN }&view=edit&id=${ id }` );
			await expect( page.locator( '#perfhfc-code' ) ).toHaveValue( '<!-- v02-stored -->' );
			await expectInert( page, page.locator( '#perfhfc-title' ) );
		}
	} );

	test( 'a term named with </script> and a taxonomy labelled with the payload show as text', async ( { page } ) => {
		await page.goto( `${ SCREEN }&view=edit&id=${ ids.terms }` );
		await expectInert( page, shown( page, A ) );
		await expectInert( page, shown( page, B ) );
	} );

	test( 'the post editor box shows a page titled with the payload as text', async ( { page } ) => {
		await page.goto( `/wp-admin/post.php?post=${ ids.page }&action=edit` );
		await expect( page.locator( '#perfhfc-post-box' ) ).toContainText( B );
		await expectInert( page, page.locator( '#perfhfc-post-box' ) );
	} );

	test( 'the import text area holds the payload as text after a refusal', async ( { page } ) => {
		await page.goto( SCREEN );
		await page.getByLabel( 'Paste an export here' ).fill( A );
		await page.getByRole( 'button', { name: 'Check and import' } ).click();
		await expect( page.locator( '[data-perfhfc-notice]', { hasText: "This isn't an export from this plugin." } ) ).toBeVisible();
		await expect( page.getByLabel( 'Paste an export here' ) ).toHaveValue( A );
		await expectInert( page, page.getByLabel( 'Paste an export here' ) );
	} );
} );
