import { request as playwrightRequest, type APIRequestContext } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN, setPluginStatus } from './utils/main-flow';
import { testsCli } from './utils/debug-log';
import { rulesFixture } from './utils/lab';

// SPEC §8 F7, F8, F9 and §12 rules.spec: the Pages field saves the new rules, and each prints where it applies
// and nowhere else, on a real request as a logged-out visitor.
const SCREEN = OUR_SCREEN as string;
const mark = ( rule: string ) => `<!-- perfhfc-v02-${ rule } -->`;

function clearSnippets(): void {
	testsCli(
		`wp eval 'global $wpdb; $wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\Snippets::table() ); $wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\History::table() ); Performant\\HeaderFooterCode\\Snippets::recount_front(); wp_cache_delete( "on", "perfhfc" );'`
	);
}

test.describe( 'The v0.2 page rules (F7, F8, F9)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
	} );

	test.afterAll( () => clearSnippets() );

	test( 'the Pages field saves "Only these addresses"', async ( { page } ) => {
		clearSnippets();
		await page.goto( `${ SCREEN }&view=add` );
		await page.locator( '#perfhfc-title' ).fill( 'Pricing only' );
		await page.locator( '#perfhfc-code' ).evaluate( ( el: HTMLTextAreaElement ) => {
			const cm = ( document.querySelector( '.CodeMirror' ) as any )?.CodeMirror;
			const code = '<!-- perfhfc-v02-editor -->';
			cm ? ( cm.setValue( code ), cm.save() ) : ( el.value = code );
		} );
		await page.getByLabel( 'Only these addresses' ).check();
		await page.locator( '#perfhfc-urls' ).fill( '/pricing' );
		await page.getByRole( 'button', { name: 'Save snippet' } ).click();
		await expect( page.locator( '[data-perfhfc-notice]', { hasText: 'Snippet saved.' } ) ).toBeVisible();
		await expect( page.locator( 'table.widefat tbody tr' ).first() ).toContainText( 'Only 1 addresses' );
		await test.info().attach( 'rules-list', { body: await page.screenshot( { fullPage: true } ), contentType: 'image/png' } );
	} );

	test( 'each rule prints on its pages and nowhere else', async ( { baseURL } ) => {
		const fixture = rulesFixture();
		const visitor: APIRequestContext = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const get = async ( path: string ): Promise< string > => {
			const response = await visitor.get( path );
			expect( response.status(), path ).toBe( 200 );
			return response.text();
		};
		const post = ( day: string, slug: string ) => `/${ day }/perfhfc-v02-${ slug }/`;
		const NEWS = post( '2026/03/10', 'news' );
		const EUROPE = post( '2026/04/05', 'europe' );
		const SALE = post( '2026/04/12', 'sale' );
		const PLAIN_1 = post( '2026/04/20', 'plain-1' );
		const PLAIN_2 = post( '2026/04/25', 'plain-2' );

		const printed: Record< string, string[] > = {
			terms: [ NEWS, `/?cat=${ fixture.terms.news }`, SALE ],
			archives: [ '/author/perfhfc-author2/', '/2026/03/' ],
			latest: [ PLAIN_2, PLAIN_1 ],
			urls: [ '/shop/boots/', '/pricing/?utm_source=x' ],
		};
		const absent: Record< string, string[] > = {
			terms: [ EUROPE, `/?cat=${ fixture.terms.world }` ],
			archives: [ '/' ],
			latest: [ SALE ],
			urls: [ '/shop/' ],
		};
		for ( const rule of Object.keys( printed ) ) {
			for ( const path of printed[ rule ] ) {
				expect( ( await get( path ) ).split( mark( rule ) ).length - 1, `${ rule } prints once on ${ path }` ).toBe( 1 );
			}
			for ( const path of absent[ rule ] ) {
				expect( await get( path ), `${ rule } absent on ${ path }` ).not.toContain( mark( rule ) );
			}
		}
		await visitor.dispose();
	} );
} );
