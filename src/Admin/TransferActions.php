<?php
/**
 * The export handler on admin-post.php (SPEC §8 F11; §9 form actions).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Admin;

use Performant\HeaderFooterCode\Permissions;
use Performant\HeaderFooterCode\Transfer;

/**
 * One job: nonce, permission, send the export as a download. Writes nothing. Logged-in only (no nopriv hook).
 */
final class TransferActions {

	/**
	 * Export: a download of every snippet's seven values.
	 */
	public static function export(): void {
		check_admin_referer( 'perfhfc_export' );
		if ( ! Permissions::can_view() ) {
			wp_die( esc_html( "You can't view snippets on this site." ), '', array( 'response' => 403 ) );
		}
		$payload = Transfer::export_payload();
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="performant-hfc-snippets-' . wp_date( 'Y-m-d' ) . '.json"' );
		echo $payload['json']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a JSON download, not HTML.
		exit;
	}
}
