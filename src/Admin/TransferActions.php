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

	/**
	 * Import: check the pasted text, then add every snippet off. Nothing is stored unless every check passes.
	 */
	public static function import(): void {
		check_admin_referer( 'perfhfc_import' );
		if ( ! Permissions::can_edit() ) {
			wp_die( esc_html( "You can't change snippets on this site." ), '', array( 'response' => 403 ) );
		}
		$text  = isset( $_POST['perfhfc_import'] ) && is_string( $_POST['perfhfc_import'] ) ? wp_unslash( $_POST['perfhfc_import'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; the text is parsed as JSON, never printed unescaped.
		$check = Transfer::check_import( $text );
		if ( ! $check['ok'] ) {
			Actions::stash( $check['error'], array( 'perfhfc_import' => $text ) );
			Actions::redirect( array() );
			return;
		}
		$result = Transfer::import( $check['snippets'] );
		if ( ! $result['ok'] ) {
			Actions::stash( $result['message'], array() );
			Actions::redirect( array() );
			return;
		}
		Actions::redirect( array( 'perfhfc_msg' => 'imported', 'perfhfc_n' => $result['count'] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}
}
