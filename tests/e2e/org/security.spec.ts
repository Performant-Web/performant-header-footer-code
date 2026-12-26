import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { securityProbe } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';
import { submitLoginForm } from '../utils/login';
import { testsCli } from '../utils/debug-log';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [ 'admin_post_perfhfc_alerts', 'admin_post_perfhfc_delete', 'admin_post_perfhfc_export', 'admin_post_perfhfc_import', 'admin_post_perfhfc_keep_data', 'admin_post_perfhfc_new', 'admin_post_perfhfc_off', 'admin_post_perfhfc_on', 'admin_post_perfhfc_open', 'admin_post_perfhfc_save' ];
// Each action with the nonce action it checks: snippet actions end in the snippet ID (1; 0 for the settings
// forms), export and import have none, and Open and New end in the history entry or post ID (0 when none is sent).
const ACTIONS: Record<string, string> = {
	save: 'perfhfc_save_1',
	on: 'perfhfc_on_1',
	off: 'perfhfc_off_1',
	delete: 'perfhfc_delete_1',
	alerts: 'perfhfc_alerts_0',
	keep_data: 'perfhfc_keep_data_0',
	export: 'perfhfc_export',
	import: 'perfhfc_import',
	open: 'perfhfc_open_0',
	new: 'perfhfc_new_0',
};

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'admin-post actions refuse anonymous users, subscribers and bad nonces, and change nothing', async ( { page, browser, requestUtils } ) => {
		const snapshot = () => testsCli( `wp eval 'global $wpdb; echo $wpdb->get_var( "SELECT COUNT(*) FROM " . Performant\\HeaderFooterCode\\Snippets::table() ) . "/" . $wpdb->get_var( "SELECT COUNT(*) FROM " . Performant\\HeaderFooterCode\\History::table() );'` ).trim().split( '\n' ).pop();
		const before = snapshot();
		const form = ( action: string, nonce?: string ) => ( {
			form: { action: `perfhfc_${ action }`, id: '1', code: '<b>x</b>', title: 'x', ...( nonce === undefined ? {} : { _wpnonce: nonce } ) },
			maxRedirects: 0,
		} );

		const anonymous = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		for ( const action of Object.keys( ACTIONS ) ) {
			const response = await anonymous.request.post( '/wp-admin/admin-post.php', form( action ) );
			expect( response.status(), `anonymous ${ action }` ).toBe( 400 );
		}
		await anonymous.close();

		const login = `sub${ Date.now() }`;
		await requestUtils.createUser( { username: login, email: `${ login }@example.test`, password: 'subscriber-pass', roles: [ 'subscriber' ] } );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await submitLoginForm( await context.newPage(), login, 'subscriber-pass' );
		for ( const action of Object.keys( ACTIONS ) ) {
			const probe = await context.request.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ ACTIONS[ action ] }` );
			const { nonce } = ( await probe.json() ) as Probe;
			const response = await context.request.post( '/wp-admin/admin-post.php', form( action, nonce ) );
			expect( response.status(), `subscriber ${ action }` ).toBe( 403 );
		}
		await context.close();
		testsCli( `wp user delete ${ login } --yes` );

		for ( const action of Object.keys( ACTIONS ) ) {
			for ( const nonce of [ undefined, 'wrong' ] ) {
				const response = await page.request.post( '/wp-admin/admin-post.php', form( action, nonce ) );
				expect( response.status(), `administrator ${ action } with nonce ${ nonce }` ).toBe( 403 );
			}
		}
		expect( snapshot(), 'nothing changed' ).toBe( before );
	} );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );
} );
