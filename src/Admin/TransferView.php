<?php
/**
 * The "Export and import" section of the Snippets tab (SPEC §8 F11).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Admin;

use Performant\HeaderFooterCode\Permissions;
use Performant\HeaderFooterCode\Snippets;
use Performant\HeaderFooterCode\Transfer;

/**
 * One job: render the section.
 */
final class TransferView {

	/**
	 * The section.
	 *
	 * @param list<array<string, mixed>>|null $rows Every snippet, when the caller has them (saves queries).
	 * @return string HTML.
	 */
	public static function section( ?array $rows = null ): string {
		$out  = '<h2>Export and import</h2>';
		$rows = $rows ?? Snippets::list();
		if ( ! $rows ) {
			return $out . '<p>No snippets to export.</p>' . self::import_form();
		}
		$skipped = Transfer::export_payload( $rows )['skipped'];
		$out    .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="perfhfc_export">'
			. wp_nonce_field( 'perfhfc_export', '_wpnonce', true, false )
			. '<p><button type="submit" class="button">Export</button>';
		if ( $skipped > 0 ) {
			$out .= ' ' . esc_html( sprintf( '%d snippets over 32 KB were not exported.', $skipped ) );
		}
		return $out . '</p></form>' . self::import_form();
	}

	/**
	 * The import form, for someone who can edit: the trust line above the text area, nothing uploaded.
	 *
	 * @return string HTML.
	 */
	private static function import_form(): string {
		if ( ! Permissions::can_edit() ) {
			return '';
		}
		$kept = Screen::kept();
		$text = isset( $kept['perfhfc_import'] ) && is_string( $kept['perfhfc_import'] ) ? $kept['perfhfc_import'] : '';
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="perfhfc_import">'
			. wp_nonce_field( 'perfhfc_import', '_wpnonce', true, false )
			. '<p id="perfhfc-import-trust">' . esc_html( Screen::TRUST ) . '</p>'
			. '<p><label for="perfhfc-import">Paste an export here</label><br>'
			. '<textarea id="perfhfc-import" name="perfhfc_import" rows="6" class="large-text code" aria-describedby="perfhfc-import-trust">' . esc_textarea( $text ) . '</textarea></p>'
			. '<p><button type="submit" class="button">Check and import</button></p></form>';
	}
}
