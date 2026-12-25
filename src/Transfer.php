<?php
/**
 * Export and import of snippets (SPEC §8 F11). This file: building the export.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

/**
 * One job: turn the snippets into the export file's text. Reads only; writes nothing.
 */
final class Transfer {

	const FORMAT = 1;
	const KEYS   = array( 'title', 'code', 'spot', 'rule', 'rule_values', 'audience', 'priority' );

	/**
	 * The export file, in the list's order, leaving out snippets whose code is over 32 KB.
	 *
	 * @param list<array<string, mixed>>|null $rows Every snippet from Snippets::list(), when the caller has them.
	 * @return array{json: string, skipped: int, count: int}
	 */
	public static function export_payload( ?array $rows = null ): array {
		$snippets = array();
		$skipped  = 0;
		foreach ( $rows ?? Snippets::list() as $row ) {
			if ( $row['too_big'] ) {
				++$skipped;
				continue;
			}
			$snippet = array();
			foreach ( self::KEYS as $key ) {
				$snippet[ $key ] = 'priority' === $key ? (int) $row[ $key ] : (string) $row[ $key ];
			}
			$snippets[] = $snippet;
		}
		$json = wp_json_encode(
			array(
				'plugin'   => 'performant-header-footer-code',
				'format'   => self::FORMAT,
				'snippets' => $snippets,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		return array(
			'json'    => (string) $json,
			'skipped' => $skipped,
			'count'   => count( $snippets ),
		);
	}
}
