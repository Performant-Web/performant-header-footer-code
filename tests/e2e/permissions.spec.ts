import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, BrowserContext, Page } from '@playwright/test';
import { OUR_SCREEN } from './utils/main-flow';
import { testsCli } from './utils/debug-log';
import { productFixture } from './utils/lab';
import { submitLoginForm } from './utils/login';

// SPEC §12 permissions.spec, F4 and F10: the screen and the post editor box as each role a single site has.
// The multisite site administrator (F4 criterion 2, F10 criterion 4) stays with the multisite PHPUnit run.
// tests/e2e/fixtures/permissions-switch.php turns on the perfhfc_capability filter (`read`) or
// DISALLOW_UNFILTERED_HTML (`constant`), by the option perfhfc_e2e_permissions.
const SCREEN = OUR_SCREEN as string;
const PLUGIN = 'wp-content/plugins/performant-header-footer-code';
const SWITCH = 'wp-content/mu-plugins/perfhfc-permissions-switch.php';
const PASSWORD = 'permissions-pass';
const stamp = Date.now();
const USERS = { subscriber: `perm-sub-${ stamp }`, editor: `perm-ed-${ stamp }` };

function setSwitch( value: 'read' | 'constant' | 'none' ): void {
	testsCli( value === 'none' ? 'wp option delete perfhfc_e2e_permissions || true' : `wp option update perfhfc_e2e_permissions ${ value }` );
}

function clearSnippets(): void {
	testsCli(
		`wp eval 'global $wpdb; $wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\Snippets::table() ); $wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\History::table() ); Performant\\HeaderFooterCode\\Snippets::recount_front(); wp_cache_delete( "on", "perfhfc" );'`
	);
}

async function loggedIn( browser: Browser, login: string ): Promise< { context: BrowserContext; page: Page } > {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	const page = await context.newPage();
	await submitLoginForm( page, login, PASSWORD );
	return { context, page };
}

/** The list's row for a snippet title. */
function row( page: Page, title: string ) {
	return page.locator( 'table.widefat tbody tr' ).filter( { has: page.locator( 'td:first-child strong', { hasText: title } ) } );
}

/** Turn a snippet off from its row and check the row then says Off. */
async function turnOff( page: Page, title: string ): Promise< void > {
	await Promise.all( [
		page.waitForNavigation( { waitUntil: 'domcontentloaded' } ),
		row( page, title ).getByRole( 'button', { name: 'Turn off' } ).click( { noWaitAfter: true } ),
	] );
	await expect( row( page, title ).locator( 'td' ).nth( 5 ) ).toHaveText( 'Off' );
}

/** No way to add, edit or delete code anywhere on the list. */
async function expectNoEditing( page: Page ): Promise< void > {
	await expect( page.locator( 'table.widefat tbody tr' ).first() ).toBeVisible();
	await expect( page.getByRole( 'link', { name: 'Add snippet' } ) ).toHaveCount( 0 );
	await expect( page.locator( 'table.widefat tbody td:first-child strong a' ), 'titles are plain text' ).toHaveCount( 0 );
	await expect( page.locator( 'a[href*="view=edit"], a[href*="view=add"], a[href*="view=delete"]' ) ).toHaveCount( 0 );
	await expect( page.getByRole( 'link', { name: 'Delete', exact: true } ) ).toHaveCount( 0 );
	await expect( page.getByRole( 'button', { name: 'Turn on' } ) ).toHaveCount( 0 );
}

test.describe( 'Permissions as each role (F4, F10)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		testsCli( `mkdir -p wp-content/mu-plugins && cp ${ PLUGIN }/tests/e2e/fixtures/permissions-switch.php ${ SWITCH }` );
		setSwitch( 'none' );
		for ( const [ role, login ] of Object.entries( USERS ) ) {
			await requestUtils.createUser( { username: login, email: `${ login }@example.test`, password: PASSWORD, roles: [ role ] } );
		}
	} );

	test.beforeEach( () => {
		setSwitch( 'none' );
		productFixture();
	} );

	test.afterAll( () => {
		testsCli( `rm -f ${ SWITCH }` );
		setSwitch( 'none' );
		for ( const login of Object.values( USERS ) ) {
			testsCli( `wp user delete ${ login } --yes || true` );
		}
		clearSnippets();
	} );

	test( 'a subscriber and an editor get 403 on the screen, and the editor sees no box in the post editor', async ( { browser, page, requestUtils } ) => {
		for ( const login of Object.values( USERS ) ) {
			const { context, page: theirs } = await loggedIn( browser, login );
			const response = await theirs.goto( SCREEN );
			expect( response?.status(), `${ login } on the screen` ).toBe( 403 );
			await context.close();
		}

		const post = await requestUtils.createPost( { title: 'Permissions box post', status: 'publish' } );
		const edit = `/wp-admin/post.php?post=${ post.id }&action=edit`;
		// The block editor prints every meta box in the page's HTML, so the HTML shows whether ours was added.
		const ours = await ( await page.request.get( edit ) ).text();
		expect( ours, 'the administrator gets the box (control)' ).toContain( 'id="perfhfc-post-box"' );

		const { context, page: editor } = await loggedIn( browser, USERS.editor );
		const response = await editor.request.get( edit );
		expect( response.status(), 'the editor may edit the post' ).toBe( 200 );
		const html = await response.text();
		expect( html ).toContain( 'Permissions box post' );
		expect( html, 'no "Header and footer code" box for the editor' ).not.toContain( 'perfhfc-post-box' );
		await context.close();
		testsCli( `wp post delete ${ post.id } --force` );
	} );

	test( 'with the filter returning read, a subscriber sees the list read-only and can turn a snippet off', async ( { browser } ) => {
		setSwitch( 'read' );
		const { context, page } = await loggedIn( browser, USERS.subscriber );
		const response = await page.goto( SCREEN );
		expect( response?.status() ).toBe( 200 );
		await expect( page.locator( '.wrap [role="status"]' ).filter( { hasText: 'You can view snippets and turn them off.' } ) ).toBeVisible();
		await expect( row( page, 'Fixture GA tag' ) ).toHaveCount( 1 );
		await expectNoEditing( page );

		await turnOff( page, 'Fixture GA tag' );

		await page.goto( `${ SCREEN }&tab=history` );
		await expect( page.locator( '.wrap table' ).first() ).toBeVisible();
		await expect( page.getByRole( 'link', { name: 'Open in the editor' } ) ).toHaveCount( 0 );
		await context.close();
	} );

	test( 'with DISALLOW_UNFILTERED_HTML, the administrator can only turn snippets off, and on snippets keep printing', async ( { browser, page } ) => {
		setSwitch( 'constant' );
		await page.goto( SCREEN );
		await expect( page.locator( '.wrap [role="status"]' ).filter( { hasText: "Unfiltered HTML is turned off on this site (DISALLOW_UNFILTERED_HTML), so snippets can't be added or changed." } ) ).toBeVisible();
		await expectNoEditing( page );

		await turnOff( page, 'Fixture GA tag' );

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const front = await ( await visitor.request.get( '/' ) ).text();
		expect( front, 'a snippet still on keeps printing' ).toContain( 'perfhfc-test-verification' );
		expect( front, 'the snippet turned off is gone' ).not.toContain( 'G-TEST123' );
		await visitor.close();
	} );
} );
