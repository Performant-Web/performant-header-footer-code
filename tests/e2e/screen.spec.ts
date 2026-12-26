import { test, expect, type Page } from '@playwright/test';
import { OUR_SCREEN } from './utils/main-flow';
import { testsCli } from './utils/debug-log';
import { productFixture } from './utils/lab';

// SPEC §8 F6 and §12 screen.spec: the status line sits under the heading on both tabs and nowhere in the
// editor or the delete confirmation, the list's filters work, and the empty state replaces the list's table.
const SCREEN = OUR_SCREEN as string;

// Each fixture snippet's spot, as productFixture() makes them (SPEC §12: six on, one off).
const SPOT: Record< string, string > = {
	'Fixture GA tag': 'head',
	'Fixture GTM noscript': 'body_open',
	'Fixture verification': 'head',
	'Fixture chat widget': 'footer',
	'Fixture style': 'head',
	'Fixture off': 'footer',
	'Fixture logged out': 'footer',
};
const SPOT_RANK: Record< string, number > = { head: 0, body_open: 1, footer: 2 };
const OFF_TITLES = [ 'Fixture off' ];

function clearSnippets(): void {
	testsCli(
		`wp eval 'global $wpdb; $wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\Snippets::table() ); $wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\History::table() ); Performant\\HeaderFooterCode\\Snippets::recount_front(); wp_cache_delete( "on", "perfhfc" );'`
	);
}

/** The status header's lines inside our screen (not WordPress's own live regions, which sit outside .wrap). */
function statusLines( page: Page ) {
	return page.locator( '.wrap [role="status"]' );
}

/** Titles of the rows in the list's table, in the order shown. */
async function rowTitles( page: Page ): Promise< string[] > {
	return page.locator( 'table.widefat tbody tr td:first-child strong a' ).allInnerTexts();
}

test.describe( 'The screen (F6)', () => {
	test.beforeEach( () => {
		productFixture();
	} );

	test.afterAll( () => clearSnippets() );

	test( 'the status line shows once, above the tabs, on the Snippets and the History tab', async ( { page } ) => {
		await page.goto( SCREEN );
		await expect( statusLines( page ) ).toHaveCount( 1 );
		await expect( statusLines( page ) ).toContainText( '6 on, 1 off.' );
		const lineBox = await statusLines( page ).boundingBox();
		const tabsBox = await page.locator( 'nav.nav-tab-wrapper' ).boundingBox();
		expect( lineBox && tabsBox && lineBox.y < tabsBox.y, 'the line is above the tabs' ).toBe( true );

		await page.goto( `${ SCREEN }&tab=history` );
		await expect( statusLines( page ) ).toHaveCount( 1 );
		await expect( statusLines( page ) ).toContainText( '6 on, 1 off.' );
		const historyLine = await statusLines( page ).boundingBox();
		const historyTabs = await page.locator( 'nav.nav-tab-wrapper' ).boundingBox();
		expect( historyLine && historyTabs && historyLine.y < historyTabs.y, 'the line is above the tabs on History' ).toBe( true );
	} );

	test( 'no status line in the editor (add and edit) or on the delete confirmation', async ( { page } ) => {
		const { ids } = productFixture();

		await page.goto( `${ SCREEN }&view=add` );
		await expect( page.locator( '#perfhfc-title' ) ).toBeVisible();
		await expect( statusLines( page ) ).toHaveCount( 0 );

		await page.goto( `${ SCREEN }&view=edit&id=${ ids[ 'Fixture GA tag' ] }` );
		await expect( page.locator( '#perfhfc-title' ) ).toHaveValue( 'Fixture GA tag' );
		await expect( statusLines( page ) ).toHaveCount( 0 );

		await page.goto( `${ SCREEN }&view=delete&id=${ ids[ 'Fixture GA tag' ] }` );
		await expect( page.getByRole( 'button', { name: 'Delete', exact: true } ) ).toBeVisible();
		await expect( statusLines( page ) ).toHaveCount( 0 );
	} );

	test( 'the filters: All lists 7 rows, On lists 6, Off lists the off snippet, each in the list order', async ( { page } ) => {
		const { ids } = productFixture();
		const expectedAll = Object.keys( SPOT ).sort(
			( a, b ) => SPOT_RANK[ SPOT[ a ] ] - SPOT_RANK[ SPOT[ b ] ] || ids[ a ] - ids[ b ]
		);
		const expectedOn = expectedAll.filter( ( title ) => ! OFF_TITLES.includes( title ) );

		await page.goto( SCREEN );
		await expect( page.locator( '.subsubsub .current' ) ).toContainText( 'All' );
		expect( await rowTitles( page ), 'All, in list order' ).toEqual( expectedAll );

		await page.getByRole( 'link', { name: /^On / } ).click();
		await expect( page.locator( '.subsubsub .current' ) ).toContainText( 'On' );
		expect( await rowTitles( page ), 'On, in list order' ).toEqual( expectedOn );
		expect( expectedOn ).toHaveLength( 6 );

		await page.getByRole( 'link', { name: /^Off / } ).click();
		await expect( page.locator( '.subsubsub .current' ) ).toContainText( 'Off' );
		expect( await rowTitles( page ), 'Off' ).toEqual( OFF_TITLES );
	} );

	test( 'with every snippet deleted, the grey empty state shows and the list prints no table', async ( { page } ) => {
		clearSnippets();
		await page.goto( SCREEN );
		await expect( statusLines( page ) ).toHaveCount( 1 );
		await expect( statusLines( page ) ).toContainText( 'No snippets yet.' );
		await expect( page.locator( 'table.widefat' ) ).toHaveCount( 0 );
		await expect( page.locator( '.subsubsub' ) ).toHaveCount( 0 );
	} );
} );
