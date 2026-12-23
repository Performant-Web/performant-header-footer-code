import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN, PLUGIN } from './utils/main-flow';
import { productFixture } from './utils/lab';

// SPEC §12 visibility.spec, Pain P2 and Must never 6: the plugin is listed, and our list always shows every snippet.
test.describe( 'Visibility', () => {
	test( 'the plugin is on the Plugins screen', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'plugins.php' );
		await expect( page.locator( `tr[data-plugin="${ PLUGIN }.php"]` ) ).toBeVisible();
	} );

	test( 'every fixture snippet, the off one included, is in the list under All', async ( { page } ) => {
		const { ids } = productFixture();
		await page.goto( OUR_SCREEN as string );
		const table = page.locator( 'table.widefat' );
		for ( const title of Object.keys( ids ) ) {
			await expect( table.getByText( title, { exact: true } ) ).toBeVisible();
		}
		await expect( page.locator( '.subsubsub .current' ) ).toContainText( 'All' );
	} );
} );
