<?php
/**
 * The snippets table: reads for the list, the editor and the printer, the write primitives ChangeService
 * uses inside its transaction, the 100-snippet cap and the front-end count (SPEC §9).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

// The table name comes from $wpdb->prefix and every value goes through $wpdb->prepare() or the write methods' formats.
// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * One job: read and write `{prefix}perfhfc_snippets`. Validation, permissions and history live elsewhere.
 */
final class Snippets {

	const DEFAULT_MAX = 100;
	const MAX_MIN     = 1;
	const MAX_MAX     = 500;

	/**
	 * Code longer than this is never loaded whole for the list or the editor (STANDARDS N8, SPEC §8 F1).
	 */
	const SHOW_LIMIT = 32768;

	/**
	 * The columns a row is written with, and in what format. `id` and `revision` are never written here.
	 */
	const WRITABLE = array(
		'title'       => '%s',
		'code'        => '%s',
		'spot'        => '%s',
		'rule'        => '%s',
		'rule_values' => '%s',
		'audience'    => '%s',
		'priority'    => '%d',
		'status'      => '%s',
	);

	/**
	 * Where each spot prints, in order; this is also the list's order (F1 "Order").
	 */
	const SPOT_ORDER = "FIELD(spot, 'head', 'body_open', 'footer')";

	/**
	 * Full row for the editor and the list, with the code cut to SHOW_LIMIT (SPEC §8 F1).
	 */
	const SHOW_COLUMNS = 'id, title, LEFT(code, 32768) AS code, LENGTH(code) AS code_bytes, spot, rule, rule_values, audience, priority, status, revision';

	/**
	 * The table name for the current site.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfhfc_snippets';
	}

	/**
	 * One snippet with its code cut to SHOW_LIMIT, or null when it does not exist.
	 *
	 * @param int $id Snippet ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$row = self::quietly(
			static fn() => $wpdb->get_row( $wpdb->prepare( 'SELECT ' . self::SHOW_COLUMNS . ' FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A )
		);
		return is_array( $row ) ? self::normalize( $row ) : null;
	}

	/**
	 * One snippet's code in full, exactly as stored, or null when it does not exist.
	 *
	 * @param int $id Snippet ID.
	 * @return string|null
	 */
	public static function code( int $id ): ?string {
		global $wpdb;
		$code = self::quietly(
			static fn() => $wpdb->get_var( $wpdb->prepare( 'SELECT code FROM ' . self::table() . ' WHERE id = %d', $id ) )
		);
		return is_string( $code ) ? $code : null;
	}

	/**
	 * Every snippet in print order (spot, priority, id), code cut to SHOW_LIMIT.
	 *
	 * @param string|null $status 'on' or 'off' to filter; null for all.
	 * @return list<array<string, mixed>>
	 */
	public static function list( ?string $status = null ): array {
		global $wpdb;
		if ( ! self::status_ok( $status ) ) {
			return array();
		}
		$rows = self::quietly(
			static fn() => null === $status
				? $wpdb->get_results( 'SELECT ' . self::SHOW_COLUMNS . ' FROM ' . self::table() . ' ORDER BY ' . self::SPOT_ORDER . ', priority, id', ARRAY_A )
				: $wpdb->get_results( $wpdb->prepare( 'SELECT ' . self::SHOW_COLUMNS . ' FROM ' . self::table() . ' WHERE status = %s ORDER BY ' . self::SPOT_ORDER . ', priority, id', $status ), ARRAY_A )
		);
		return array_values( array_map( static fn( $row ) => self::normalize( $row ), is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * The snippets whose `only_ids` list holds this post's ID, in the list's order (F10). One query; it also
	 * reads the total snippet count so the box can test the cap without a second query.
	 *
	 * @param int $post_id Post ID.
	 * @param int $total   Set to the number of snippets in the table.
	 * @return list<array{id: int, title: string, spot: string, status: string}>
	 */
	public static function for_post( int $post_id, int &$total = 0 ): array {
		global $wpdb;
		$rows  = self::quietly(
			static fn() => $wpdb->get_results(
				$wpdb->prepare(
					'SELECT s.id, s.title, s.spot, s.status, c.total FROM (SELECT COUNT(*) AS total FROM ' . self::table() . ') c'
					. ' LEFT JOIN ' . self::table() . " s ON s.rule = 'only_ids' AND FIND_IN_SET( %d, s.rule_values )"
					// Same order as the list (SPOT_ORDER). The derived table has only `total`, so these names are unambiguous.
					. ' ORDER BY ' . self::SPOT_ORDER . ', priority, id',
					$post_id
				),
				ARRAY_A
			)
		);
		$rows  = is_array( $rows ) ? $rows : array();
		$total = $rows ? (int) $rows[0]['total'] : 0;
		$out   = array();
		foreach ( $rows as $row ) {
			if ( null === $row['id'] ) {
				continue;
			}
			$out[] = array(
				'id'     => (int) $row['id'],
				'title'  => (string) $row['title'],
				'spot'   => (string) $row['spot'],
				'status' => (string) $row['status'],
			);
		}
		return $out;
	}

	/**
	 * The snippets that print: status `on`, the fields the printer needs, in print order. Full code, as stored.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function printable(): array {
		global $wpdb;
		$rows = self::quietly(
			static fn() => $wpdb->get_results(
				'SELECT id, code, spot, rule, rule_values, audience, priority FROM ' . self::table()
				. " WHERE status = 'on' ORDER BY " . self::SPOT_ORDER . ', priority, id',
				ARRAY_A
			)
		);
		return array_values( array_map( static fn( $row ) => self::normalize_printable( $row ), is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * Number of snippets, optionally of one status.
	 *
	 * @param string|null $status 'on' or 'off' to filter; null for all.
	 * @return int
	 */
	public static function count( ?string $status = null ): int {
		global $wpdb;
		if ( ! self::status_ok( $status ) ) {
			return 0;
		}
		return (int) self::quietly(
			static fn() => null === $status
				? $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() )
				: $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE status = %s', $status ) )
		);
	}

	/**
	 * The cap: `perfhfc_max_snippets`, default 100, clamped to 1–500 (STANDARDS N8).
	 *
	 * @return int
	 */
	public static function max(): int {
		$max = (int) apply_filters( 'perfhfc_max_snippets', self::DEFAULT_MAX );
		return max( self::MAX_MIN, min( self::MAX_MAX, $max ) );
	}

	/**
	 * The `on`, `off` and `on`-in-`body_open` counts from one GROUP BY query, for the status header.
	 *
	 * @return array{on: int, off: int, on_body_open: int}
	 */
	public static function counts(): array {
		global $wpdb;
		$counts = array( 'on' => 0, 'off' => 0, 'on_body_open' => 0 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$rows   = self::quietly(
			static fn() => $wpdb->get_results( 'SELECT status, spot, COUNT(*) AS n FROM ' . self::table() . ' GROUP BY status, spot', ARRAY_A )
		);
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( isset( $counts[ $row['status'] ] ) ) {
				$counts[ $row['status'] ] += (int) $row['n'];
			}
			if ( 'on' === $row['status'] && 'body_open' === $row['spot'] ) {
				$counts['on_body_open'] += (int) $row['n'];
			}
		}
		return $counts;
	}

	/**
	 * Snippet counts by status, spot and page rule, from one GROUP BY query (for the diagnostics).
	 *
	 * @return list<array{status: string, spot: string, rule: string, n: int}>
	 */
	public static function breakdown(): array {
		global $wpdb;
		$rows = self::quietly(
			static fn() => $wpdb->get_results( 'SELECT status, spot, rule, COUNT(*) AS n FROM ' . self::table() . ' GROUP BY status, spot, rule', ARRAY_A )
		);
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'status' => (string) $row['status'],
				'spot'   => (string) $row['spot'],
				'rule'   => (string) $row['rule'],
				'n'      => (int) $row['n'],
			);
		}
		return $out;
	}

	/**
	 * The code of the snippets that are on, each cut to SHOW_LIMIT bytes (for counting hosts; never shown).
	 *
	 * @return string[]
	 */
	public static function on_codes(): array {
		global $wpdb;
		$codes = self::quietly(
			static fn() => $wpdb->get_col( 'SELECT LEFT(code, ' . self::SHOW_LIMIT . ') FROM ' . self::table() . " WHERE status = 'on'" )
		);
		return is_array( $codes ) ? array_map( 'strval', $codes ) : array();
	}

	/**
	 * Whether a new snippet would go over the cap.
	 *
	 * @param array{on: int, off: int}|null $counts Counts from counts(), to save the query; null to count now.
	 * @return bool
	 */
	public static function at_cap( ?array $counts = null ): bool {
		$total = null === $counts ? self::count() : $counts['on'] + $counts['off'];
		return $total >= self::max();
	}

	/**
	 * Lock one row for the rest of the transaction and return it (ChangeService's revision test).
	 *
	 * @param int $id Snippet ID.
	 * @return array<string, mixed>|null The row with its code cut to SHOW_LIMIT, or null when it does not exist.
	 */
	public static function lock( int $id ): ?array {
		global $wpdb;
		$row = self::quietly(
			static fn() => $wpdb->get_row( $wpdb->prepare( 'SELECT ' . self::SHOW_COLUMNS . ' FROM ' . self::table() . ' WHERE id = %d FOR UPDATE', $id ), ARRAY_A )
		);
		return is_array( $row ) ? self::normalize( $row ) : null;
	}

	/**
	 * Insert a snippet at revision 1.
	 *
	 * @param array<string, mixed> $values Snippet values; unknown keys are ignored.
	 * @return int The new ID, or 0 on a database error (see $wpdb->last_error).
	 */
	public static function insert( array $values ): int {
		global $wpdb;
		$row             = array_intersect_key( $values, self::WRITABLE );
		$row['revision'] = 1;
		$ok              = $wpdb->insert( self::table(), $row, self::formats( $row ) );
		return false === $ok ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Write only the changed columns and the new revision.
	 *
	 * @param int                  $id       Snippet ID.
	 * @param array<string, mixed> $changed  Changed values; unknown keys are ignored.
	 * @param int                  $revision The revision the row now has.
	 * @return bool False on a database error.
	 */
	public static function update( int $id, array $changed, int $revision ): bool {
		global $wpdb;
		$data             = array_intersect_key( $changed, self::WRITABLE );
		$data['revision'] = $revision;
		$ok               = $wpdb->update( self::table(), $data, array( 'id' => $id ), self::formats( $data ), array( '%d' ) );
		return false !== $ok;
	}

	/**
	 * Delete one row.
	 *
	 * @param int $id Snippet ID.
	 * @return bool False on a database error.
	 */
	public static function delete( int $id ): bool {
		global $wpdb;
		return false !== $wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Write the number of `on` snippets to `perfhfc_front['on']`, and only when it changed.
	 * Keeps the other keys (`body_open`) as they are.
	 */
	public static function recount_front(): void {
		$front = get_option( 'perfhfc_front', array() );
		$front = is_array( $front ) ? $front : array();
		$on    = self::count( 'on' );
		if ( isset( $front['on'] ) && $on === (int) $front['on'] ) {
			return;
		}
		$front['on'] = $on;
		update_option( 'perfhfc_front', $front, true );
	}

	/**
	 * Whether a status filter is absent or one of the two statuses.
	 *
	 * @param string|null $status Status, or null for no filter.
	 * @return bool
	 */
	private static function status_ok( ?string $status ): bool {
		return null === $status || in_array( $status, array( 'on', 'off' ), true );
	}

	/**
	 * Run a read with database errors kept quiet: a missing table gives an empty result, and the screen
	 * reports the table through Lifecycle::verify().
	 *
	 * @param callable $read The query.
	 * @return mixed
	 */
	private static function quietly( callable $read ) {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$result   = $read();
		$wpdb->suppress_errors( $suppress );
		return $result;
	}

	/**
	 * Cast a row's numbers and add the too-big flag.
	 *
	 * @param array<string, mixed> $row Row from the database.
	 * @return array<string, mixed>
	 */
	private static function normalize( array $row ): array {
		$row['id']         = (int) $row['id'];
		$row['priority']   = (int) $row['priority'];
		$row['revision']   = (int) $row['revision'];
		$row['code_bytes'] = (int) $row['code_bytes'];
		$row['too_big']    = $row['code_bytes'] > self::SHOW_LIMIT;
		return $row;
	}

	/**
	 * Cast a printable row's numbers.
	 *
	 * @param array<string, mixed> $row Row from the database.
	 * @return array<string, mixed>
	 */
	private static function normalize_printable( array $row ): array {
		$row['id']       = (int) $row['id'];
		$row['priority'] = (int) $row['priority'];
		return $row;
	}

	/**
	 * The wpdb format for each column in a row.
	 *
	 * @param array<string, mixed> $row Column values.
	 * @return list<string>
	 */
	private static function formats( array $row ): array {
		$known = self::WRITABLE + array( 'revision' => '%d' );
		return array_map( static fn( $column ) => $known[ $column ], array_keys( $row ) );
	}
}
