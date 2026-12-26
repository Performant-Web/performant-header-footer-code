import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from '../utils/main-flow';
import { testsCli } from '../utils/debug-log';
import { productFixture } from '../utils/lab';

// Org pain suite, accessibility (QUALITY §3, SPEC F6 and §12, #100): axe-core on each of our screens,
// failing on any violation of impact serious or critical. Moderate and minor ones are attached to the
// test's report, not failed on. Copied from the pilot performant-activity-log and adapted.
//
// axe-core is injected from node_modules (it comes with @wordpress/scripts; the dev image and CI's
// dev-check have it), not through @axe-core/playwright: calling axe.run() ourselves is all the wrapper
// would do here, and it would be a new dependency.
//
// Only our part of the page is checked: #wpbody-content, without WordPress core's chrome around it
// (admin bar, admin menu, footer), which isn't ours to fix. The post editor check narrows the include
// to our box, #perfhfc-post-box (PostBox::ID), so the block editor around it is not what it checks.
// One core style is excluded: CodeMirror's matching-tag highlight (.CodeMirror-matchingtag, from
// wp-includes/js/codemirror/codemirror.min.css), which WordPress's code editor draws around the tag at
// the cursor; it is core's colour on core's editor, the same on every code field in wp-admin.
const PLUGIN = 'performant-header-footer-code/performant-header-footer-code';
const SCREEN = OUR_SCREEN as string;
const AXE = require.resolve( 'axe-core/axe.min.js' );
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];
const FAIL_ON = [ 'serious', 'critical' ];
const WRAPPER = [ '#wpbody-content' ];
const EXCLUDE = [ '.CodeMirror-matchingtag' ];
// The walk's bound: more presses than the editor has focusable elements, so a trap fails instead of looping.
const MAX_TABS = 300;

type Violation = { id: string; impact: string | null; help: string; nodes: string[] };

function clearSnippets(): void {
	testsCli(
		`wp eval 'global $wpdb; $wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\Snippets::table() ); $wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\History::table() ); Performant\\HeaderFooterCode\\Snippets::recount_front(); wp_cache_delete( "on", "perfhfc" );'`
	);
}

async function axeViolations( page: Page, include: string[] ): Promise< Violation[] > {
	await page.addScriptTag( { path: AXE } );
	return page.evaluate( async ( { tags, selectors, exclude } ) => {
		const context = { include: selectors.map( ( s: string ) => [ s ] ), exclude: exclude.map( ( s: string ) => [ s ] ) };
		// @ts-expect-error axe is the global the injected script defines.
		const results = await window.axe.run( context, { runOnly: { type: 'tag', values: tags } } );
		return results.violations.map( ( v: { id: string; impact: string | null; help: string; nodes: { target: string[] }[] } ) => ( {
			id: v.id,
			impact: v.impact,
			help: v.help,
			nodes: v.nodes.map( ( node ) => node.target.join( ' ' ) ),
		} ) );
	}, { tags: TAGS, selectors: include, exclude: EXCLUDE } );
}

async function expectAccessible( page: Page, name: string, include: string[] = WRAPPER ): Promise< void > {
	const violations = await axeViolations( page, include );
	await test.info().attach( `axe-${ name }`, { body: JSON.stringify( violations, null, '\t' ), contentType: 'application/json' } );
	const blocking = violations.filter( ( v ) => FAIL_ON.includes( v.impact ?? '' ) );
	expect( blocking, `serious or critical axe violations on ${ name }` ).toEqual( [] );
}

/** The focused element: a short description and the name a person or a screen reader gets for it. */
async function focused( page: Page ): Promise< { tag: string; id: string; name: string; type: string } > {
	return page.evaluate( () => {
		const el = document.activeElement as HTMLElement | null;
		if ( ! el || el === document.body ) {
			return { tag: 'body', id: '', name: 'body', type: '' };
		}
		const text = ( node: Element | null ) => ( node ? ( node as HTMLElement ).innerText || node.textContent || '' : '' );
		const byIds = ( ids: string | null ) => ( ids ?? '' ).split( /\s+/ ).map( ( id ) => text( document.getElementById( id ) ) ).join( ' ' );
		const input = el as HTMLInputElement;
		const labels = input.labels ? Array.from( input.labels ).map( text ).join( ' ' ) : '';
		const name = [
			el.getAttribute( 'aria-label' ) ?? '',
			byIds( el.getAttribute( 'aria-labelledby' ) ),
			labels,
			[ 'INPUT', 'TEXTAREA', 'SELECT' ].includes( el.tagName ) || el.isContentEditable ? '' : text( el ),
			[ 'submit', 'button' ].includes( input.type ) ? input.value : '',
			el.getAttribute( 'title' ) ?? '',
			( el.querySelector( 'img[alt]' ) as HTMLImageElement | null )?.alt ?? '',
		].join( ' ' ).replace( /[\s\u200b]+/g, ' ' ).trim();
		return { tag: el.tagName.toLowerCase(), id: el.id, name, type: input.type ?? '' };
	} );
}

/** Press a key and check the element that gets focus has a name. */
async function press( page: Page, key: string ): Promise< { tag: string; id: string; name: string; type: string } > {
	await page.keyboard.press( key );
	const now = await focused( page );
	expect( now.name, `focus after ${ key } on <${ now.tag } id="${ now.id }"> has a name` ).not.toBe( '' );
	return now;
}

/** Tab (or Shift+Tab) until the focus matches, checking each stop; fails after MAX_TABS. */
async function tabTo( page: Page, matches: ( el: { tag: string; id: string; name: string; type: string } ) => boolean, key = 'Tab' ): Promise< void > {
	for ( let i = 0; i < MAX_TABS; i++ ) {
		if ( matches( await press( page, key ) ) ) {
			return;
		}
	}
	throw new Error( `focus never reached the element after ${ MAX_TABS } presses of ${ key }` );
}

/** From the top of the page: Tab to WordPress's "Skip to main content" link and follow it with Enter. */
async function skipToMain( page: Page ): Promise< void > {
	await tabTo( page, ( el ) => el.tag === 'a' && el.name.trim() === 'Skip to main content' );
	await page.keyboard.press( 'Enter' );
}

test.describe( 'Org pain suite: accessibility', () => {
	let ids: Record< string, number > = {};
	let about = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'PUT', path: `/wp/v2/plugins/${ PLUGIN }`, data: { status: 'active' } } );
	} );

	test.beforeEach( () => {
		( { ids, about } = productFixture() );
	} );

	test.afterAll( () => clearSnippets() );

	test( 'the Snippets tab, with the fixture', async ( { page } ) => {
		await page.goto( SCREEN );
		await expect( page.locator( 'table.widefat tbody tr' ) ).toHaveCount( 7 );
		await expectAccessible( page, 'snippets' );
	} );

	test( 'the Snippets tab, empty', async ( { page } ) => {
		clearSnippets();
		await page.goto( SCREEN );
		await expect( page.locator( '.wrap [role="status"]' ) ).toContainText( 'No snippets yet.' );
		await expectAccessible( page, 'snippets-empty' );
	} );

	test( 'the History tab', async ( { page } ) => {
		await page.goto( `${ SCREEN }&tab=history` );
		await expect( page.locator( 'table.widefat tbody tr' ).first() ).toBeVisible();
		await expectAccessible( page, 'history' );
	} );

	test( 'Show the code for one entry', async ( { page } ) => {
		await page.goto( `${ SCREEN }&tab=history` );
		await page.getByRole( 'link', { name: 'Show the code' } ).first().click();
		await expect( page.getByRole( 'link', { name: 'Show the code' } ) ).toHaveCount( 0 );
		await expectAccessible( page, 'show-the-code' );
	} );

	test( 'the editor, Add snippet', async ( { page } ) => {
		await page.goto( `${ SCREEN }&view=add` );
		await expect( page.locator( '#perfhfc-trust' ) ).toBeVisible();
		await expect( page.locator( '.CodeMirror' ) ).toBeVisible();
		await expectAccessible( page, 'editor-add' );
	} );

	test( 'the editor of a fixture snippet', async ( { page } ) => {
		await page.goto( `${ SCREEN }&view=edit&id=${ ids[ 'Fixture GA tag' ] }` );
		await expect( page.locator( '#perfhfc-title' ) ).toHaveValue( 'Fixture GA tag' );
		await expect( page.locator( '.CodeMirror' ) ).toBeVisible();
		await expectAccessible( page, 'editor-edit' );
	} );

	test( 'the delete confirmation', async ( { page } ) => {
		await page.goto( `${ SCREEN }&view=delete&id=${ ids[ 'Fixture GA tag' ] }` );
		await expect( page.getByRole( 'button', { name: 'Delete', exact: true } ) ).toBeVisible();
		await expectAccessible( page, 'delete-confirmation' );
	} );

	test( 'the post editor box', async ( { page, admin, editor } ) => {
		await admin.visitAdminPage( 'post.php', `post=${ about }&action=edit` );
		await editor.setPreferences( 'core/edit-post', { welcomeGuide: false, fullscreenMode: false } );
		await page.reload();
		await editor.openDocumentSettingsSidebar();
		const box = page.locator( '#perfhfc-post-box' );
		await expect( box.getByRole( 'link', { name: 'Add a snippet for this page' } ) ).toBeVisible();
		await expectAccessible( page, 'post-box', [ '#perfhfc-post-box' ] );
	} );

	// SPEC F6: keyboard-only use of F1's main flow. Text is typed; every other step is Tab, Shift+Tab,
	// Enter or Space, except leaving the code field: WordPress's code editor keeps Tab for indenting, and
	// Escape then Tab is its own documented way out (core's code-editor.js, configureTabbing).
	test( 'keyboard only: add a snippet and save it', async ( { page } ) => {
		clearSnippets();
		await page.goto( SCREEN );
		// WordPress's skip link, the first Tab stop, passes the admin bar and menu, as a keyboard user would.
		await skipToMain( page );
		await tabTo( page, ( el ) => el.tag === 'a' && el.name.trim() === 'Add snippet' );
		await page.keyboard.press( 'Enter' );
		await expect( page.locator( '#perfhfc-title' ) ).toBeVisible();
		await expect( page.locator( '.CodeMirror' ) ).toBeVisible();

		await skipToMain( page );
		await tabTo( page, ( el ) => el.id === 'perfhfc-title' );
		await page.keyboard.type( 'Keyboard snippet' );
		await press( page, 'Tab' );
		await expect( page.locator( '.CodeMirror' ) ).toHaveClass( /CodeMirror-focused/ );
		await page.keyboard.type( '<!-- typed with the keyboard -->' );
		await page.keyboard.press( 'Escape' );
		await tabTo( page, ( el ) => el.type === 'radio' );
		await page.keyboard.press( 'Space' );
		await expect( page.locator( 'input[name="spot"]:focus' ) ).toBeChecked();

		await tabTo( page, ( el ) => el.tag === 'input' && el.type === 'submit' && el.name.includes( 'Save snippet' ) );
		await page.keyboard.press( 'Enter' );
		await expect( page.locator( '[data-perfhfc-notice]', { hasText: 'Snippet saved.' } ) ).toBeVisible();
		await expect( page.getByRole( 'link', { name: 'Keyboard snippet' } ) ).toBeVisible();
	} );
} );
