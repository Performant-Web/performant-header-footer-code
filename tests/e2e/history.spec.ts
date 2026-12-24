import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';
import { testsCli } from './utils/debug-log';
import { blockOutsideHosts, productFixture } from './utils/lab';

// SPEC §8 F3, §12: an edit on the Snippets tab is a line on the History tab, and "Show the code" compares it.
const SCREEN = OUR_SCREEN as string;
const NEW_GA = '<script async src="https://www.googletagmanager.com/gtag/js?id=G-HISTORY9"></script>';

function turnAllOff(): void {
	testsCli(
		`wp eval 'foreach ( Performant\\HeaderFooterCode\\Snippets::list( "on" ) as $r ) { Performant\\HeaderFooterCode\\ChangeService::commit( "off", (int) $r["id"] ); }' --user=admin`
	);
}

test.describe( 'The History tab (F3)', () => {
	test.beforeAll( () => {
		productFixture();
	} );

	test.afterAll( () => {
		turnAllOff();
	} );

	test( 'an edit shows who and what, and Show the code compares it', async ( { page } ) => {
		await blockOutsideHosts( page );
		await page.goto( SCREEN );
		await page.getByRole( 'link', { name: 'Fixture GA tag' } ).click();
		await page.locator( '#perfhfc-code' ).evaluate( ( el: HTMLTextAreaElement, code ) => {
			const cm = ( document.querySelector( '.CodeMirror' ) as any )?.CodeMirror;
			cm ? ( cm.setValue( code ), cm.save() ) : ( el.value = code );
		}, NEW_GA );
		await page.getByRole( 'button', { name: 'Save snippet' } ).click();
		await expect( page.locator( '[data-perfhfc-notice]', { hasText: 'Snippet saved.' } ) ).toBeVisible();

		await page.getByRole( 'link', { name: 'History', exact: true } ).click();
		const line = page.locator( 'table.widefat tbody tr' ).first();
		await expect( line ).toContainText( 'admin' );
		await expect( line ).toContainText( 'Edited' );
		await expect( line ).toContainText( 'Fixture GA tag' );
		await expect( line.locator( 'td' ).nth( 4 ) ).toHaveText( 'code' );

		await line.getByRole( 'link', { name: 'Show the code' } ).click();
		const diff = page.locator( 'table.diff.is-split-view' );
		await expect( diff ).toBeVisible();
		await expect( diff.locator( '.diff-deletedline' ) ).toContainText( 'G-TEST123' );
		await expect( diff.locator( '.diff-addedline' ) ).toContainText( 'G-HISTORY9' );
	} );

	test( 'Open in the editor fills the earlier code, and Save makes a new Edited line', async ( { page } ) => {
		await page.goto( `${ SCREEN }&tab=history` );
		const added = page.locator( 'table.widefat tbody tr', { hasText: 'Added' } ).filter( { hasText: 'Fixture GA tag' } ).first();
		await test.info().attach( 'history-line-with-open-link', { body: await added.screenshot(), contentType: 'image/png' } );
		await added.getByRole( 'link', { name: 'Open in the editor' } ).click();
		await expect( page.locator( '#perfhfc-trust' ) ).toBeVisible();
		await expect( page.locator( '[data-perfhfc-notice]' ) ).toContainText( 'Nothing changes until you save.' );
		await expect( page.locator( '#perfhfc-code' ) ).toHaveValue( /G-TEST123/ );
		await test.info().attach( 'editor-with-version-notice', { body: await page.screenshot(), contentType: 'image/png' } );
		await page.getByRole( 'button', { name: 'Save snippet' } ).click();
		await expect( page.locator( '[data-perfhfc-notice]', { hasText: 'Snippet saved.' } ) ).toBeVisible();
		await page.getByRole( 'link', { name: 'History', exact: true } ).click();
		const line = page.locator( 'table.widefat tbody tr' ).first();
		await expect( line ).toContainText( 'Edited' );
		await expect( line ).toContainText( 'admin' );
		await expect( line.locator( 'td' ).nth( 4 ) ).toContainText( 'code' );
	} );
} );

test.describe( 'Narrow screens', () => {
	test( 'Snippets and History tables fit a 390 px viewport', async ( { page } ) => {
		await page.setViewportSize( { width: 390, height: 800 } );
		const overflow = () => page.evaluate( () => document.documentElement.scrollWidth - window.innerWidth );
		await page.goto( SCREEN );
		expect( await overflow() ).toBeLessThanOrEqual( 0 );
		await page.getByRole( 'link', { name: 'History', exact: true } ).click();
		await expect( page.locator( 'table.widefat tbody tr' ).first() ).toBeVisible();
		expect( await overflow() ).toBeLessThanOrEqual( 0 );
	} );
} );
