import { readFileSync } from 'fs';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';
import { testsCli } from './utils/debug-log';
import { productFixture } from './utils/lab';

// SPEC §8 F11, §12 transfer.spec: export, delete everything, paste the file back, and every snippet arrives off.
const SCREEN = OUR_SCREEN as string;

function clearSnippets(): void {
	testsCli(
		`wp eval 'global $wpdb; $wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\Snippets::table() ); Performant\\HeaderFooterCode\\Snippets::recount_front(); wp_cache_delete( "on", "perfhfc" );'`
	);
}

test.describe( 'Export and import (F11)', () => {
	test.beforeAll( () => {
		productFixture();
	} );

	test.afterAll( () => clearSnippets() );

	test( 'an export pasted back imports every snippet, off', async ( { page } ) => {
		await page.goto( SCREEN );
		const rows = await page.locator( 'table.widefat tbody tr' ).count();
		const [ download ] = await Promise.all( [ page.waitForEvent( 'download' ), page.getByRole( 'button', { name: 'Export', exact: true } ).click() ] );
		const text = readFileSync( ( await download.path() ) as string, 'utf8' );
		expect( download.suggestedFilename() ).toMatch( /^performant-hfc-snippets-\d{4}-\d{2}-\d{2}\.json$/ );
		expect( JSON.parse( text ).plugin ).toBe( 'performant-header-footer-code' );
		expect( JSON.parse( text ).format ).toBe( 1 );
		expect( JSON.parse( text ).snippets ).toHaveLength( rows );

		clearSnippets();
		await page.goto( SCREEN );
		const area = page.getByLabel( 'Paste an export here' );
		await expect( page.getByText( 'Only add code from a source you trust.' ).last() ).toBeVisible();
		await area.fill( text );
		await page.getByRole( 'button', { name: 'Check and import' } ).click();

		await expect( page.locator( '[data-perfhfc-notice]', { hasText: `Imported ${ rows } snippets. They are all off` } ) ).toBeVisible();
		const list = page.locator( 'table.widefat tbody tr' );
		await expect( list ).toHaveCount( rows );
		for ( const row of await list.all() ) {
			await expect( row ).toContainText( /Off/ );
		}
		await test.info().attach( 'import-done', { body: await page.screenshot( { fullPage: true } ), contentType: 'image/png' } );
	} );
} );
