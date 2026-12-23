import { request as playwrightRequest } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { lab } from './utils/lab';

// SPEC Must never 1, §12 no-php.spec: stored code is only ever echoed. A snippet written around the
// plugin with PHP in it puts those exact characters in the page and never their result.
const PHP = "<?php echo 'PWNED-' . ( 6 * 7 ); ?>";

test.describe( 'Stored code is never run (Must never 1)', () => {
	let id = 0;

	test.beforeAll( () => {
		lab( 'on' );
		const code = Buffer.from( PHP ).toString( 'base64' );
		const out = testsCli(
			`wp eval 'echo perfhfc_lab_insert_raw( "snippets", array( "title" => "No PHP", "code" => base64_decode( "${ code }" ), "spot" => "head", "rule" => "everywhere", "rule_values" => "", "audience" => "everyone", "priority" => 10, "status" => "on" ) ); Performant\\HeaderFooterCode\\Snippets::recount_front(); wp_cache_delete( "on", "perfhfc" );'`
		);
		id = parseInt( out.trim().split( '\n' ).pop() as string, 10 );
	} );

	test.afterAll( () => {
		testsCli(
			`wp eval 'global $wpdb; $wpdb->delete( Performant\\HeaderFooterCode\\Snippets::table(), array( "id" => ${ id } ) ); Performant\\HeaderFooterCode\\Snippets::recount_front(); wp_cache_delete( "on", "perfhfc" );'`
		);
		lab( 'off' );
	} );

	test( 'PHP in a snippet is printed as typed, never run', async ( { baseURL } ) => {
		expect( id, 'the lab inserted the snippet' ).toBeGreaterThan( 0 );
		const visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const home = await ( await visitor.get( '/' ) ).text();
		await visitor.dispose();
		expect( home ).toContain( `${ PHP }\n` );
		expect( home ).not.toContain( 'PWNED-42' );
	} );
} );
