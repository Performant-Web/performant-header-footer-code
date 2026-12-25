<?php
/**
 * The "Export and import" section of the Snippets tab (SPEC §8 F11). The import half comes later.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Admin;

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
			return $out . '<p>No snippets to export.</p>';
		}
		$skipped = Transfer::export_payload( $rows )['skipped'];
		$out    .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="perfhfc_export">'
			. wp_nonce_field( 'perfhfc_export', '_wpnonce', true, false )
			. '<p><button type="submit" class="button">Export</button>';
		if ( $skipped > 0 ) {
			$out .= ' ' . esc_html( sprintf( '%d snippets over 32 KB were not exported.', $skipped ) );
		}
		return $out . '</p></form>';
	}
}
