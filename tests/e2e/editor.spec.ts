import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';
import { testsCli } from './utils/debug-log';
import { lab, blockOutsideHosts } from './utils/lab';

// SPEC §12 editor.spec, F1: the screen's main flow, add, edit, refuse, conflict, database error, delete.
const GA = '<script async src="https://www.googletagmanager.com/gtag/js?id=G-TEST1"></script>';
const SCREEN = OUR_SCREEN as string;
const TRUST = "Only add code from a source you trust. It runs in every visitor's browser on the pages you choose.";

function clearSnippets(): void {
	testsCli(
		`wp eval 'global $wpdb; $wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\Snippets::table() ); $wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\History::table() ); Performant\\HeaderFooterCode\\Snippets::recount_front(); wp_cache_delete( "on", "perfhfc" );'`
	);
}

test.describe( 'The editor (F1)', () => {
	test.beforeAll( () => {
		lab( 'on' );
		clearSnippets();
	} );

	test.afterAll( () => {
		clearSnippets();
		lab( 'off' );
	} );

	test( 'add, trust line, hosts, refusal, conflict, database error and delete', async ( { page, browser } ) => {
		await blockOutsideHosts( page );
		await page.goto( SCREEN );
		await page.getByRole( 'link', { name: 'Add snippet' } ).first().click();
		await expect( page.locator( '#perfhfc-trust + .CodeMirror, #perfhfc-trust + textarea' ).first() ).toBeVisible();
		await expect( page.locator( '#perfhfc-trust' ) ).toHaveText( TRUST );
		// The reviewer compares these with the issue's layout (#43).
		await test.info().attach( 'editor-add-view', { body: await page.screenshot( { fullPage: true } ), contentType: 'image/png' } );
		await page.locator( '#perfhfc-title' ).fill( 'Analytics' );
		await page.evaluate( ( code ) => {
			const cm = ( document.querySelector( '.CodeMirror' ) as any )?.CodeMirror;
			if ( cm ) {
				cm.setValue( code );
				cm.save();
			} else {
				( document.querySelector( '#perfhfc-code' ) as HTMLTextAreaElement ).value = code;
			}
		}, GA );
		await page.getByRole( 'button', { name: 'Save snippet' } ).click();
		// The list also carries the alert offer (#52), a notice of ours too: pick the result notice by its text.
		const notice = page.locator( '[data-perfhfc-notice]', { hasText: 'Snippet saved.' } );
		await expect( notice ).toContainText( 'Snippet saved.' );
		await expect( notice ).toContainText( 'Hosts named in the code (may be incomplete): www.googletagmanager.com' );
		await expect( page.locator( 'table.widefat tbody tr' ).first() ).toContainText( 'www.googletagmanager.com' );
		await test.info().attach( 'snippets-list', { body: await page.screenshot( { fullPage: true } ), contentType: 'image/png' } );

		// PHP is refused and the code stays in the field.
		await page.getByRole( 'link', { name: 'Add snippet' } ).first().click();
		await page.locator( '#perfhfc-code' ).evaluate( ( el: HTMLTextAreaElement ) => {
			const cm = ( document.querySelector( '.CodeMirror' ) as any )?.CodeMirror;
			cm ? ( cm.setValue( '<?PHP phpinfo(); ?>' ), cm.save() ) : ( el.value = '<?PHP phpinfo(); ?>' );
		} );
		await page.getByRole( 'button', { name: 'Save snippet' } ).click();
		await expect( page.locator( '[data-perfhfc-notice]' ) ).toContainText( 'PHP' );
		await expect( page.locator( '#perfhfc-code' ) ).toHaveValue( '<?PHP phpinfo(); ?>' );

		// Two contexts open the same snippet; the second save is a conflict.
		await page.goto( SCREEN );
		const editHref = ( await page.getByRole( 'link', { name: 'Analytics' } ).first().getAttribute( 'href' ) ) as string;
		const other = await browser.newContext( { storageState: process.env.STORAGE_STATE_PATH } );
		const second = await other.newPage();
		await page.goto( editHref );
		await second.goto( editHref );
		await page.locator( '#perfhfc-title' ).fill( 'First' );
		await page.getByRole( 'button', { name: 'Save snippet' } ).click();
		await expect( page.locator( '[data-perfhfc-notice]', { hasText: 'Snippet saved.' } ) ).toBeVisible();
		await second.locator( '#perfhfc-title' ).fill( 'Second' );
		await second.getByRole( 'button', { name: 'Save snippet' } ).click();
		await expect( second.locator( '[data-perfhfc-notice]' ) ).toContainText( 'Someone else changed this snippet' );
		await other.close();

		// A database error keeps the snippet unchanged.
		await page.goto( editHref );
		await page.locator( '#perfhfc-title' ).fill( 'Broken' );
		testsCli( `wp eval 'perfhfc_lab_fail_next_insert( "history" );'` );
		await page.getByRole( 'button', { name: 'Save snippet' } ).click();
		await expect( page.locator( '[data-perfhfc-notice]' ) ).toContainText( 'The change could not be saved:' );
		// The lab clears its switch inside the rolled-back transaction, so clear it here.
		testsCli( 'wp option delete perfhfc_lab_fail_insert' );
		await page.goto( SCREEN );
		await expect( page.locator( 'table.widefat' ) ).toContainText( 'First' );
		await expect( page.locator( 'table.widefat' ) ).not.toContainText( 'Broken' );

		// Delete, with its confirmation.
		const deleteHref = editHref.replace( 'view=edit', 'view=delete' );
		await page.goto( deleteHref );
		await page.getByRole( 'button', { name: 'Delete' } ).click();
		await expect( page.locator( '[data-perfhfc-notice]', { hasText: 'Snippet deleted.' } ) ).toBeVisible();
	} );

	test( 'the trust line is above the code box with JavaScript off', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: process.env.STORAGE_STATE_PATH, javaScriptEnabled: false } );
		const page = await context.newPage();
		await page.goto( `${ SCREEN }&view=add` );
		await expect( page.locator( '#perfhfc-trust' ) ).toHaveText( TRUST );
		const trust = ( await page.locator( '#perfhfc-trust' ).boundingBox() )!;
		const code = ( await page.locator( '#perfhfc-code' ).boundingBox() )!;
		expect( trust.y + trust.height ).toBeLessThanOrEqual( code.y );
		await context.close();
	} );
} );
