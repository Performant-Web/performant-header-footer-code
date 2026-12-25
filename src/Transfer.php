<?php
/**
 * Export and import of snippets (SPEC §8 F11): building the export, checking and adding an import.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

/**
 * One job: turn the snippets into the export file's text, and an exported text back into snippets (always off).
 * Only import() writes, and only through ChangeService.
 */
final class Transfer {

	const FORMAT = 1;
	const KEYS   = array( 'title', 'code', 'spot', 'rule', 'rule_values', 'audience', 'priority' );

	const MAX_BYTES    = 1000000;
	const MAX_SNIPPETS = 20;

	/** The F1 label of each field, for "<Field> has a value this plugin doesn't accept." */
	const FIELDS = array(
		'title'       => 'Title',
		'code'        => 'Code',
		'spot'        => 'Where',
		'rule'        => 'Pages',
		'rule_values' => 'Pages',
		'audience'    => 'Visitors',
		'priority'    => 'Order',
	);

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

	/**
	 * Check a pasted export, in F11's order, stopping at the first failure. Stores nothing.
	 *
	 * @param string $text The pasted text, unslashed.
	 * @return array{ok: bool, error: string, snippets: list<array<string, mixed>>} CodeCheck's values for each snippet.
	 */
	public static function check_import( string $text ): array {
		$fail = static fn( string $error ): array => array(
			'ok'       => false,
			'error'    => $error,
			'snippets' => array(),
		);
		if ( '' === trim( $text ) ) {
			return $fail( 'Paste the exported text first.' );
		}
		if ( strlen( $text ) > self::MAX_BYTES ) {
			return $fail( 'This text is over 1 MB. An export of 20 snippets is smaller.' );
		}
		$data = json_decode( $text, true );
		if ( ! is_array( $data ) || ! isset( $data['plugin'], $data['format'] ) || 'performant-header-footer-code' !== $data['plugin'] || 1 !== $data['format'] ) {
			return $fail( "This isn't an export from this plugin." );
		}
		$list = $data['snippets'] ?? null;
		if ( ! is_array( $list ) || array_values( $list ) !== $list || count( $list ) < 1 || count( $list ) > self::MAX_SNIPPETS || array_filter( $list, static fn( $s ) => ! is_array( $s ) ) ) {
			return $fail( 'An import takes 1 to 20 snippets.' );
		}
		if ( Snippets::count() + count( $list ) > Snippets::max() ) {
			return $fail( sprintf( '%d snippets is the limit. Delete a snippet, or raise it with the perfhfc_max_snippets filter.', Snippets::max() ) );
		}
		$values = array();
		foreach ( $list as $i => $snippet ) {
			$one = self::check_one( $snippet );
			if ( '' !== $one['error'] ) {
				return $fail( sprintf( 'Snippet %d: %s', $i + 1, $one['error'] ) );
			}
			$values[] = $one['values'];
		}
		return array(
			'ok'       => true,
			'error'    => '',
			'snippets' => $values,
		);
	}

	/**
	 * Add each checked snippet, off, in file order, each in its own transaction with its own history entry.
	 *
	 * @param list<array<string, mixed>> $snippets From check_import().
	 * @return array{ok: bool, count: int, message: string}
	 */
	public static function import( array $snippets ): array {
		$done = 0;
		foreach ( $snippets as $values ) {
			$result = ChangeService::commit( 'added', 0, array_merge( $values, array( 'status' => 'off' ) ), null, 'import' );
			if ( 'saved' !== $result['status'] ) {
				$why = 'db_error' === $result['status'] ? $result['error'] : "You can't change snippets on this site.";
				return array(
					'ok'      => false,
					'count'   => $done,
					'message' => sprintf( 'Imported %d of %d snippets, then: %s', $done, count( $snippets ), $why ),
				);
			}
			++$done;
		}
		return array(
			'ok'      => true,
			'count'   => $done,
			'message' => sprintf( 'Imported %d snippets. They are all off: check each one, then turn it on.', $done ),
		);
	}

	/**
	 * One snippet through CodeCheck, exactly as a save would be checked.
	 *
	 * @param array<string, mixed> $snippet One entry of the file.
	 * @return array{error: string, values: array<string, mixed>}
	 */
	private static function check_one( array $snippet ): array {
		$input = self::input( $snippet );
		if ( is_string( $input ) ) {
			return array(
				'error'  => $input,
				'values' => array(),
			);
		}
		$check = CodeCheck::check( $input );
		if ( ! $check['ok'] ) {
			return array(
				'error'  => $check['error'],
				'values' => array(),
			);
		}
		if ( $check['ignored'] ) {
			$message = 'terms' === $input['rule'] ? 'Tick at least one term.' : 'Enter at least one ID of an existing post or page.';
			return array(
				'error'  => $message,
				'values' => array(),
			);
		}
		return array(
			'error'  => '',
			'values' => $check['values'],
		);
	}

	/**
	 * Map one file entry to CodeCheck's input keys (the inverse of Editor::from_row()), or an error message.
	 *
	 * @param array<string, mixed> $snippet One entry of the file.
	 * @return array<string, mixed>|string
	 */
	private static function input( array $snippet ) {
		$input = array();
		foreach ( self::FIELDS as $key => $label ) {
			if ( ! array_key_exists( $key, $snippet ) ) {
				continue;
			}
			$value = $snippet[ $key ];
			$ok    = 'priority' === $key ? is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) : is_string( $value );
			if ( ! $ok ) {
				return $label . " has a value this plugin doesn't accept.";
			}
			$input[ $key ] = (string) $value;
		}
		$rule_values = $input['rule_values'] ?? '';
		unset( $input['rule_values'] );
		$rule = $input['rule'] ?? 'everywhere';
		switch ( $rule ) {
			case 'only_ids':
			case 'except_ids':
				$input['ids'] = $rule_values;
				break;
			case 'post_types':
			case 'terms':
			case 'archives':
				$input[ $rule ] = '' === $rule_values ? array() : explode( ',', $rule_values );
				break;
			case 'urls':
			case 'latest':
				$input[ $rule ] = $rule_values;
				break;
		}
		return $input;
	}
}
