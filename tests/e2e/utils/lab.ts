import type { Page } from '@playwright/test';
import { testsCli } from './debug-log';

// The header-footer lab (SPEC §12): tests/e2e/fixtures/hfc-lab.php, the no-body-open theme and the snippet fixture.
const PLUGIN = 'wp-content/plugins/performant-header-footer-code';

/** `on` copies the lab mu-plugin into the tests site with empty logs; `off` removes it, its logs and its options. */
export function lab( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? `mkdir -p wp-content/mu-plugins && cp ${ PLUGIN }/tests/e2e/fixtures/hfc-lab.php wp-content/mu-plugins/perfhfc-lab.php && rm -f wp-content/perfhfc-lab-http.jsonl wp-content/perfhfc-lab-mail.jsonl`
			: 'rm -f wp-content/mu-plugins/perfhfc-lab.php wp-content/perfhfc-lab-http.jsonl wp-content/perfhfc-lab-mail.jsonl; wp option delete perfhfc_lab_fail_insert perfhfc_lab_mail_fail || true'
	);
}

function lines< T >( file: string ): T[] {
	const text = testsCli( `cat wp-content/${ file } 2>/dev/null || true` );
	return text.split( '\n' ).filter( ( line ) => line.trim() ).map( ( line ) => JSON.parse( line ) as T );
}

/** Every outside request the lab has seen; specs assert it is empty. */
export function labRequests(): { url: string }[] {
	return lines( 'perfhfc-lab-http.jsonl' );
}

/** Every mail the lab has captured. */
export function labMail(): { to: unknown; subject: string; message: string }[] {
	return lines( 'perfhfc-lab-mail.jsonl' );
}

/** Make wp_mail() fail (or work again) while the lab is on. */
export function labMailFails( fails: boolean ): void {
	testsCli( fails ? 'wp option update perfhfc_lab_mail_fail 1' : 'wp option delete perfhfc_lab_mail_fail || true' );
}

/** The lab theme without wp_body_open: `on` copies it in and switches to it; `off` switches back and removes it. */
export function labTheme( action: 'on' | 'off' ): void {
	const themes = 'wp-content/themes';
	if ( action === 'on' ) {
		testsCli(
			`wp option get stylesheet > wp-content/perfhfc-lab-theme.txt && mkdir -p ${ themes } && rm -rf ${ themes }/no-body-open && cp -r ${ PLUGIN }/tests/fixtures/themes/no-body-open ${ themes }/no-body-open && wp theme activate no-body-open`
		);
		return;
	}
	testsCli(
		`wp theme activate "$(cat wp-content/perfhfc-lab-theme.txt)" && rm -rf ${ themes }/no-body-open wp-content/perfhfc-lab-theme.txt`
	);
}

/** Create the seven fixture snippets (and the About page); returns their IDs by title. */
export function productFixture(): { ids: Record< string, number >; about: number } {
	return JSON.parse( testsCli( `wp eval-file ${ PLUGIN }/tests/fixtures/snippets.php --user=admin` ).trim().split( '\n' ).pop() as string );
}

/** Abort every browser request to a host other than the site's (SPEC §12: nothing calls an outside host). */
export async function blockOutsideHosts( page: Page ): Promise< void > {
	const own = new URL( process.env.WP_BASE_URL ?? 'http://localhost:8888' ).host;
	await page.route( '**/*', ( route ) =>
		new URL( route.request().url() ).host === own ? route.continue() : route.abort()
	);
}

/** Add one `only_ids` snippet naming a post, through ChangeService (SPEC §12: the About page, for the box). */
export function addOnlyIdsSnippet( postId: number, title: string ): void {
	testsCli(
		`wp eval 'Performant\\HeaderFooterCode\\ChangeService::commit( "added", 0, array( "title" => "${ title }", "code" => "<!-- box -->", "spot" => "footer", "rule" => "only_ids", "rule_values" => "${ postId }", "audience" => "everyone", "priority" => 10, "status" => "on" ) );' --user=admin`
	);
}

/** Create the v0.2 rules fixture (SPEC §12): terms, dated posts, pages and one snippet per new rule; replaces the snippets. */
export function rulesFixture(): { ids: Record< string, number >; posts: Record< string, number >; terms: Record< string, number >; author: number } {
	return JSON.parse( testsCli( `wp eval-file ${ PLUGIN }/tests/fixtures/rules.php --user=admin` ).trim().split( '\n' ).pop() as string );
}

/** Run PHP in the tests site as the administrator; the code travels base64-encoded, so payloads need no shell quoting. */
export function labPhp( php: string ): string {
	return testsCli( `wp eval 'eval( base64_decode( "${ Buffer.from( php ).toString( 'base64' ) }" ) );' --user=admin` );
}
