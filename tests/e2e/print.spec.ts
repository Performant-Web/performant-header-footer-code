import { request as playwrightRequest, type APIRequestContext } from '@playwright/test';
import { test, expect, type RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { blockOutsideHosts, productFixture } from './utils/lab';

// SPEC §8 F2, Must never 2 and 3, §12 print.spec: the fixture's snippets print where they apply and
// nowhere else; with none on, the front end is byte-for-byte the inactive plugin's.
const PLUGIN = 'performant-header-footer-code/performant-header-footer-code';

const GA = '<script async src="https://www.googletagmanager.com/gtag/js?id=G-TEST123"></script>';
const GTM =
	'<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-TEST123" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
const VERIFY = '<meta name="google-site-verification" content="perfhfc-test-verification" />';
const CHAT = '<script src="https://chat.example.test/widget.js" async></script>';
const STYLE = '<style>.perfhfc-fixture{color:#123456}</style>';
const OFF = '<!-- perfhfc-fixture-off -->';
const LOGGED_OUT = '<!-- perfhfc-fixture-logged-out -->';
const ALL = [ GA, GTM, VERIFY, CHAT, STYLE, OFF, LOGGED_OUT ];

async function setActive( requestUtils: RequestUtils, active: boolean ): Promise< void > {
	await requestUtils.rest( { method: 'PUT', path: `/wp/v2/plugins/${ PLUGIN }`, data: { status: active ? 'active' : 'inactive' } } );
}

async function html( client: APIRequestContext, path: string ): Promise< string > {
	// Redirects are followed: `/?p=<id>` redirects to the post's permalink.
	return ( await client.get( path ) ).text();
}

/** Remove `piece` from `page`, asserting it is there exactly once. */
function without( page: string, piece: string ): string {
	expect( page.split( piece ).length - 1, `printed once: ${ piece }` ).toBe( 1 );
	return page.replace( piece, '' );
}

function turnAllOff(): void {
	testsCli(
		`wp eval 'foreach ( Performant\\HeaderFooterCode\\Snippets::list( "on" ) as $r ) { Performant\\HeaderFooterCode\\ChangeService::commit( "off", (int) $r["id"] ); }' --user=admin`
	);
}

test.describe( 'Printing on the front end (F2)', () => {
	let visitor: APIRequestContext;
	let admin: APIRequestContext;
	let about = 0;
	let postPath = '';
	let postId = 0;
	let pages: string[] = [];

	test.beforeAll( async ( { requestUtils, baseURL } ) => {
		await setActive( requestUtils, true );
		about = productFixture().about;
		const post = await requestUtils.createPost( { title: 'Print spec post', content: 'Printed.', status: 'publish' } );
		postId = post.id;
		postPath = `/?p=${ post.id }`;
		pages = [ '/', postPath, `/?page_id=${ about }`, '/?cat=1', '/?p=999999999' ];
		visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		admin = await playwrightRequest.newContext( { baseURL, storageState: process.env.STORAGE_STATE_PATH } );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await visitor.dispose();
		await admin.dispose();
		await setActive( requestUtils, true );
		productFixture();
		turnAllOff();
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ postId }`, params: { force: true } } );
	} );

	test( 'logged out: exactly the snippets that apply, each followed by a line break, in their places', async ( { page, requestUtils } ) => {
		await blockOutsideHosts( page );
		productFixture();
		await setActive( requestUtils, false );
		const inactive: Record< string, string > = {};
		for ( const path of [ '/', postPath, `/?page_id=${ about }` ] ) {
			inactive[ path ] = await html( visitor, path );
		}
		await setActive( requestUtils, true );

		const home = await html( visitor, '/' );
		const head = home.slice( 0, home.indexOf( '</head>' ) );
		expect( head ).toContain( `${ GA }\n` );
		expect( head ).toContain( `${ VERIFY }\n` );
		expect( home, 'the GTM noscript right after <body>' ).toMatch( new RegExp( `<body[^>]*>\\s*${ GTM.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) }\n` ) );
		const foot = home.slice( home.lastIndexOf( '</footer>' ) );
		expect( foot ).toContain( `${ CHAT }\n` );
		expect( foot ).toContain( `${ LOGGED_OUT }\n` );
		let rest = home;
		for ( const code of [ GA, VERIFY, GTM, CHAT, LOGGED_OUT ] ) {
			rest = without( rest, `${ code }\n` );
		}
		expect( rest, 'the home page is the inactive page plus exactly those snippets' ).toBe( inactive[ '/' ] );

		const post = await html( visitor, postPath );
		expect( post ).not.toContain( VERIFY );
		expect( post.slice( 0, post.indexOf( '</head>' ) ) ).toContain( `${ STYLE }\n` );
		expect( await html( visitor, `/?page_id=${ about }` ) ).not.toContain( CHAT );
		expect( home ).not.toContain( OFF );

		// Visit the home page in a browser too: nothing outside is ever fetched for us.
		await page.goto( '/' );
	} );

	test( 'as an administrator the logged-out marker is absent', async () => {
		productFixture();
		const home = await html( admin, '/' );
		expect( home ).toContain( GA );
		expect( home ).not.toContain( LOGGED_OUT );
	} );

	test( 'never in the wrong place (Must never 3)', async () => {
		productFixture();
		const places = [
			'/wp-admin/index.php',
			'/wp-admin/post-new.php',
			'/wp-login.php',
			'/?feed=rss2',
			'/?rest_route=/wp/v2/posts',
			'/wp-admin/admin-ajax.php',
			'/xmlrpc.php',
			`${ postPath }&embed=true`,
			'/?robots=1',
			'/?sitemap=index',
		];
		if ( testsCli( `wp eval 'echo is_multisite() ? 1 : 0;'` ).trim() === '1' ) {
			places.push( '/wp-signup.php', '/wp-activate.php' );
		}
		for ( const path of places ) {
			const body = await html( path.startsWith( '/wp-admin/' ) && ! path.includes( 'ajax' ) ? admin : visitor, path );
			for ( const code of ALL ) {
				expect( body, `${ path } has no snippet` ).not.toContain( code );
			}
		}
	} );

	test( 'with no snippet on, five pages are byte-for-byte the inactive pages', async ( { requestUtils } ) => {
		productFixture();
		turnAllOff();
		await setActive( requestUtils, false );
		const inactive = [];
		for ( const path of pages ) {
			inactive.push( await html( visitor, path ) );
		}
		await setActive( requestUtils, true );
		for ( const [ i, path ] of pages.entries() ) {
			expect( await html( visitor, path ), path ).toBe( inactive[ i ] );
		}
	} );
} );
