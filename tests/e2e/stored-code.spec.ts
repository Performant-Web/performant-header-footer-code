import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { OUR_SCREEN, setPluginStatus } from './utils/main-flow';
import { lab, labPhp } from './utils/lab';

// SPEC §12 stored-code.spec: strings that would run script or break out of a field, written straight into
// every field our screens read, run nothing when each screen opens and show as text (STANDARDS §3.2).
const SCREEN = OUR_SCREEN as string;
const A = '</textarea><script>window.pwned=1</script>';
const B = '"><img src=x onerror=window.pwned=1>';
// spot, rule and audience columns hold 10, 12 and 10 characters: these are the longest payloads that fit.
const SPOT = '"><b>x</b>';
const RULE = '</textarea>';
const AUDIENCE = '"><i>x</i>';

let snippetId = 0;
let entryId = 0;

/** The payload is printed as text and ran nothing. */
async function expectInert( page: Page, text?: string ): Promise< void > {
	expect( await page.evaluate( () => ( window as any ).pwned ) ).toBeUndefined();
	if ( text ) {
		await expect( page.getByText( text ).first() ).toBeVisible();
	}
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
		await expectInert( page, '"><img src=x onerror=window.pwned=1>' );
	} );

	test( 'the editor of the tampered snippet', async ( { page } ) => {
		await page.goto( `${ SCREEN }&view=edit&id=${ snippetId }` );
		await expectInert( page );
		await expect( page.locator( '#perfhfc-title' ) ).toHaveValue( B );
		await expect( page.locator( '#perfhfc-code' ) ).toHaveValue( A );
	} );

	test( 'the History tab', async ( { page } ) => {
		await page.goto( `${ SCREEN }&tab=history` );
		await expectInert( page, '</textarea><script>window.pwned=1</script>' );
	} );

	test( 'Show the code', async ( { page } ) => {
		await page.goto( `${ SCREEN }&tab=history&entry=${ entryId }` );
		await expectInert( page, '</textarea><script>window.pwned=1</script>' );
	} );

	test( 'Open in the editor', async ( { page } ) => {
		await page.goto( `${ SCREEN }&tab=history` );
		await page.getByRole( 'link', { name: 'Open in the editor' } ).first().click();
		await expectInert( page );
		await expect( page.locator( '#perfhfc-code' ) ).toHaveValue( /pwned=1/ );
	} );

	test( 'the Alerts section', async ( { page } ) => {
		await page.goto( SCREEN );
		await expectInert( page );
		await expect( page.locator( '#perfhfc-alerts-to' ) ).toHaveValue( A );
	} );

	test( 'Copy diagnostics', async ( { page } ) => {
		await page.goto( SCREEN );
		await expectInert( page );
		await expect( page.locator( '#perfhfc-diagnostics' ) ).toContainText( 'Snippets by page rule: ' + RULE );
	} );

	test( 'Site Health → Info', async ( { page } ) => {
		await page.goto( '/wp-admin/site-health.php?tab=debug' );
		await expectInert( page );
	} );
} );
