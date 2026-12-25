import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { lab, productFixture, addOnlyIdsSnippet } from './utils/lab';

// SPEC §12 postbox.spec, F10: the box in the editor, and the button that opens the filled editor.
test.describe( 'The post editor box (F10)', () => {
	let about = 0;

	test.beforeAll( () => {
		lab( 'on' );
		about = productFixture().about;
		addOnlyIdsSnippet( about, 'About only snippet' );
	} );

	test.afterAll( () => {
		testsCli( `wp eval 'global $wpdb; $wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\Snippets::table() ); $wpdb->query( "DELETE FROM " . Performant\\HeaderFooterCode\\History::table() ); Performant\\HeaderFooterCode\\Snippets::recount_front(); wp_cache_delete( "on", "perfhfc" );'` );
		lab( 'off' );
	} );

	test( 'lists the snippet and opens the editor filled for the page', async ( { page, admin, editor } ) => {
		const count = () => testsCli( `wp eval 'echo Performant\\HeaderFooterCode\\Snippets::count();'` ).trim();
		const before = count();
		await admin.visitAdminPage( 'post.php', `post=${ about }&action=edit` );
		await editor.setPreferences( 'core/edit-post', { welcomeGuide: false, fullscreenMode: false } );
		await page.reload();
		await editor.openDocumentSettingsSidebar();
		const box = page.locator( '#perfhfc-post-box' );
		await expect( box ).toContainText( 'About only snippet' );
		await box.getByRole( 'link', { name: 'Add a snippet for this page' } ).click();
		await expect( page.locator( '#perfhfc-trust' ) ).toBeVisible();
		await expect( page.locator( 'input[name="rule"][value="only_ids"]' ) ).toBeChecked();
		await expect( page.locator( '#perfhfc-ids' ) ).toHaveValue( String( about ) );
		expect( count() ).toBe( before );
	} );
} );
