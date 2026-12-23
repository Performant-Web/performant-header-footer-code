<?php
/**
 * The history table: the write ChangeService makes inside its transaction, and the reads for the list's
 * "last changed" column, the conflict message and the History tab (SPEC §8 F3, §9).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

// The table name comes from $wpdb->prefix and every value goes through $wpdb->prepare() or the write method's formats.
// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * One job: read and write `{prefix}perfhfc_history`.
 */
final class History {

	/**
	 * Entries per page for the privacy exporter and eraser.
	 */
	const PAGE = 100;

	/**
	 * The table name for the current site.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfhfc_history';
	}

	/**
	 * Insert one entry.
	 *
	 * @param array<string, mixed> $entry snippet_id, action, user_id, user_login, source, fields, before, after
	 *                                    (JSON strings or null) and created_at.
	 * @return int The new ID, or 0 on a database error (see $wpdb->last_error).
	 */
	public static function insert( array $entry ): int {
		global $wpdb;
		$columns = array(
			'snippet_id' => '%d',
			'action'     => '%s',
			'user_id'    => '%d',
			'user_login' => '%s',
			'source'     => '%s',
			'fields'     => '%s',
			'before'     => '%s',
			'after'      => '%s',
			'created_at' => '%s',
		);
		$row     = array_intersect_key( $entry, $columns );
		$formats = array_map( static fn( $column ) => $columns[ $column ], array_keys( $row ) );
		$ok      = $wpdb->insert( self::table(), $row, $formats );
		return false === $ok ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * The newest entry (by id) of each given snippet, in one query.
	 *
	 * @param array<int> $snippet_ids Snippet IDs.
	 * @return array<int, array{user_login: string, created_at: string}> Keyed by snippet ID; snippets
	 *                                                                    without entries are absent.
	 */
	public static function latest_for( array $snippet_ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $snippet_ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		// The table name and the placeholder list are built above.
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$table        = self::table();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$suppress     = $wpdb->suppress_errors( true );
		$rows         = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT h.snippet_id, h.user_login, h.created_at FROM {$table} h
				JOIN ( SELECT MAX(id) AS id FROM {$table} WHERE snippet_id IN ({$placeholders}) GROUP BY snippet_id ) newest ON newest.id = h.id",
				$ids
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$wpdb->suppress_errors( $suppress );
		$latest = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$latest[ (int) $row['snippet_id'] ] = array(
				'user_login' => (string) $row['user_login'],
				'created_at' => (string) $row['created_at'],
			);
		}
		return $latest;
	}

	/**
	 * One page of entries, newest first by id. `before` and `after` come back only when 70,000 bytes or less,
	 * else null, so a tampered entry is never loaded in full here (Must never 8).
	 *
	 * @param int|null $snippet_id Only this snippet's entries, or null for all.
	 * @param int      $page       1-based page.
	 * @param int      $per_page   Entries per page.
	 * @return list<array<string, string|null>>
	 */
	public static function list( ?int $snippet_id, int $page, int $per_page ): array {
		global $wpdb;
		$table = self::table();
		$where = null === $snippet_id ? '' : $wpdb->prepare( 'WHERE snippet_id = %d', $snippet_id );
		$limit = $wpdb->prepare( 'LIMIT %d OFFSET %d', $per_page, max( 0, $page - 1 ) * $per_page );
		$quiet = $wpdb->suppress_errors( true );
		$rows  = $wpdb->get_results(
			'SELECT id, snippet_id, action, user_login, source, fields, ' . self::guarded( 'before' ) . ', ' . self::guarded( 'after' ) . ", created_at
			FROM {$table} {$where} ORDER BY id DESC {$limit}",
			ARRAY_A
		);
		$wpdb->suppress_errors( $quiet );
		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * How many entries there are, for one snippet or all.
	 *
	 * @param int|null $snippet_id Snippet ID, or null for all.
	 * @return int
	 */
	public static function count( ?int $snippet_id ): int {
		global $wpdb;
		$table = self::table();
		$quiet = $wpdb->suppress_errors( true );
		$count = null === $snippet_id
			? $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" )
			: $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE snippet_id = %d", $snippet_id ) );
		$wpdb->suppress_errors( $quiet );
		return (int) $count;
	}

	/**
	 * One entry in full, for "Show the code"; null when it no longer exists.
	 *
	 * @param int $id Entry ID.
	 * @return array<string, string|null>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = self::table();
		$quiet = $wpdb->suppress_errors( true );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		$wpdb->suppress_errors( $quiet );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * What "Open in the editor" needs from one entry (SPEC §8 F3): the snippet's values at that change,
	 * or why they can't be opened. Reads the entry once, guarded like list(), so a tampered one is never
	 * loaded in full. Writes nothing.
	 *
	 * @param int $history_id Entry ID.
	 * @return array<string, mixed> `ok` true with `snippet_id`, `values` and the entry's `action`,
	 *                              `user_login` and `created_at`; or `ok` false with `reason`:
	 *                              missing, incomplete or too_big.
	 */
	public static function open_values( int $history_id ): array {
		global $wpdb;
		$table = self::table();
		$quiet = $wpdb->suppress_errors( true );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, snippet_id, action, user_login, created_at, LENGTH(`before`) AS before_len, LENGTH(`after`) AS after_len, '
				. self::guarded( 'before' ) . ', ' . self::guarded( 'after' ) . " FROM {$table} WHERE id = %d",
				$history_id
			),
			ARRAY_A
		);
		$wpdb->suppress_errors( $quiet );
		if ( ! is_array( $row ) ) {
			return array(
				'ok'     => false,
				'reason' => 'missing',
			);
		}
		$side = 'deleted' === $row['action'] ? 'before' : 'after';
		if ( ! in_array( $row['action'], array( 'added', 'edited', 'on', 'off', 'deleted' ), true ) ) {
			return self::refusal( 'incomplete' );
		}
		if ( (int) $row[ $side . '_len' ] > 70000 ) {
			return self::refusal( 'too_big' );
		}
		$decoded = self::side( $row[ $side ] );
		if ( null === $decoded || ! isset( $decoded['code'] ) || ! is_string( $decoded['code'] ) ) {
			return self::refusal( 'incomplete' );
		}
		if ( strlen( $decoded['code'] ) > 32768 ) {
			return self::refusal( 'too_big' );
		}
		$keys   = array( 'title', 'code', 'spot', 'rule', 'rule_values', 'audience', 'priority', 'status' );
		$values = array_filter( array_intersect_key( $decoded, array_flip( $keys ) ), 'is_scalar' );
		return array(
			'ok'         => true,
			'snippet_id' => (int) $row['snippet_id'],
			'values'     => $values,
			'action'     => (string) $row['action'],
			'user_login' => (string) $row['user_login'],
			'created_at' => (string) $row['created_at'],
		);
	}

	/**
	 * A refused open_values() result.
	 *
	 * @param string $reason incomplete or too_big.
	 * @return array{ok: false, reason: string}
	 */
	private static function refusal( string $reason ): array {
		return array(
			'ok'     => false,
			'reason' => $reason,
		);
	}

	/**
	 * The deleted snippets that still have entries, for the History filter: "Deleted: <title>", the title from
	 * each one's newest `deleted` entry. One query.
	 *
	 * @return array<int, string> Keyed by snippet ID, newest ID first.
	 */
	public static function snippet_choices(): array {
		global $wpdb;
		$table    = self::table();
		$snippets = Snippets::table();
		$quiet    = $wpdb->suppress_errors( true );
		$rows     = $wpdb->get_results(
			'SELECT h.snippet_id, ' . self::guarded( 'before', 'h.' ) . " FROM {$table} h
			JOIN ( SELECT MAX(id) AS id FROM {$table} WHERE action = 'deleted' GROUP BY snippet_id ) d ON d.id = h.id
			LEFT JOIN {$snippets} s ON s.id = h.snippet_id
			WHERE s.id IS NULL AND h.snippet_id > 0 ORDER BY h.snippet_id DESC",
			ARRAY_A
		);
		$wpdb->suppress_errors( $quiet );
		$choices = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$title          = self::decoded_title( $row['before'] );
			$id             = (int) $row['snippet_id'];
			$choices[ $id ] = null === $title ? 'Deleted: snippet #' . $id : 'Deleted: ' . $title;
		}
		return $choices;
	}

	/**
	 * The snippet's title at the time of the change: from `after`, or `before` for `deleted`. "Settings" for
	 * settings entries, "Snippet #<id>" when the JSON can't be read.
	 *
	 * @param array<string, string|null> $entry A row from list() or get().
	 * @return string
	 */
	public static function title( array $entry ): string {
		$snippet_id = (int) $entry['snippet_id'];
		if ( 0 === $snippet_id ) {
			return 'Settings';
		}
		$title = self::decoded_title( 'deleted' === $entry['action'] ? $entry['before'] : $entry['after'] );
		return $title ?? 'Snippet #' . $snippet_id;
	}

	/**
	 * One side's values as an array, or null when it is empty or not a JSON object.
	 *
	 * @param string|null $json Stored JSON.
	 * @return array<string, mixed>|null
	 */
	public static function side( ?string $json ): ?array {
		$values = null === $json ? null : json_decode( $json, true );
		return is_array( $values ) ? $values : null;
	}

	/**
	 * The `title` in a stored side, or null.
	 *
	 * @param string|null $json Stored JSON.
	 * @return string|null
	 */
	private static function decoded_title( ?string $json ): ?string {
		$values = self::side( $json );
		return isset( $values['title'] ) && is_scalar( $values['title'] ) ? (string) $values['title'] : null;
	}

	/**
	 * A select expression that reads a JSON column only when it is 70,000 bytes or less.
	 *
	 * @param string $column before or after.
	 * @param string $alias  Table alias with its dot, or ''.
	 * @return string
	 */
	private static function guarded( string $column, string $alias = '' ): string {
		return "IF( LENGTH({$alias}`{$column}`) <= 70000, {$alias}`{$column}`, NULL ) AS `{$column}`";
	}

	/**
	 * One page of a user's entries, oldest first, for the personal-data exporter (SPEC §13).
	 *
	 * @param int $user_id User ID.
	 * @param int $page    1-based page of PAGE entries.
	 * @return list<array<string, string|null>>
	 */
	public static function by_user( int $user_id, int $page ): array {
		global $wpdb;
		return self::rows(
			$wpdb->prepare( 'WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d', $user_id, self::PAGE, max( 0, $page - 1 ) * self::PAGE )
		);
	}

	/**
	 * One page of the alert entries whose `before` or `after` holds this address as `alerts_to`, oldest first
	 * (SPEC §13). SQL narrows on the stored JSON; PHP confirms, case-insensitively.
	 *
	 * @param string $email Address.
	 * @param int    $page  1-based page of PAGE entries.
	 * @return array{rows: list<array<string, string|null>>, full: bool} `full` when SQL found a whole page.
	 */
	public static function with_address( string $email, int $page ): array {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( '"alerts_to":' . wp_json_encode( $email ) ) . '%';
		$rows = self::rows(
			$wpdb->prepare(
				"WHERE action IN ('alerts_on','alerts_off','alerts_to') AND ( `before` LIKE %s OR `after` LIKE %s ) ORDER BY id ASC LIMIT %d OFFSET %d",
				$like,
				$like,
				self::PAGE,
				max( 0, $page - 1 ) * self::PAGE
			)
		);
		$held = static fn( $row ) => self::holds( $row['before'], $email ) || self::holds( $row['after'], $email );
		return array(
			'rows' => array_values( array_filter( $rows, $held ) ),
			'full' => count( $rows ) >= self::PAGE,
		);
	}

	/**
	 * Whether a stored side has this `alerts_to`, case-insensitively.
	 *
	 * @param string|null $json  Stored JSON.
	 * @param string      $email Address.
	 * @return bool
	 */
	public static function holds( ?string $json, string $email ): bool {
		$values = self::side( $json );
		return isset( $values['alerts_to'] ) && is_string( $values['alerts_to'] ) && 0 === strcasecmp( $values['alerts_to'], $email );
	}

	/**
	 * Blank who made a user's entries, in one statement (the personal-data eraser, SPEC §13).
	 *
	 * @param int $user_id User ID.
	 * @return int Rows changed.
	 */
	public static function erase_user( int $user_id ): int {
		global $wpdb;
		$table = self::table();
		$quiet = $wpdb->suppress_errors( true );
		$done  = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET user_id = 0, user_login = '(erased)' WHERE user_id = %d", $user_id ) );
		$wpdb->suppress_errors( $quiet );
		return (int) $done;
	}

	/**
	 * Replace one entry's `before` and `after` (the eraser's address replacement, SPEC §13). A null side is
	 * left as it is.
	 *
	 * @param int         $id     Entry ID.
	 * @param string|null $before New `before` JSON, or null to keep it.
	 * @param string|null $after  New `after` JSON, or null to keep it.
	 * @return bool Whether the row changed.
	 */
	public static function erase_address( int $id, ?string $before, ?string $after ): bool {
		global $wpdb;
		$sides = array_filter(
			array(
				'before' => $before,
				'after'  => $after,
			),
			'is_string'
		);
		if ( ! $sides ) {
			return false;
		}
		$quiet = $wpdb->suppress_errors( true );
		$done  = $wpdb->update( self::table(), $sides, array( 'id' => $id ), array_fill( 0, count( $sides ), '%s' ), array( '%d' ) );
		$wpdb->suppress_errors( $quiet );
		return (bool) $done;
	}

	/**
	 * Rows for a prepared WHERE … LIMIT clause, `before` and `after` guarded like list(); none when the table
	 * is missing.
	 *
	 * @param string $clause Prepared clause.
	 * @return list<array<string, string|null>>
	 */
	private static function rows( string $clause ): array {
		global $wpdb;
		$table = self::table();
		$quiet = $wpdb->suppress_errors( true );
		$rows  = $wpdb->get_results(
			'SELECT id, snippet_id, action, user_id, user_login, source, ' . self::guarded( 'before' ) . ', ' . self::guarded( 'after' ) . ", created_at FROM {$table} {$clause}",
			ARRAY_A
		);
		$wpdb->suppress_errors( $quiet );
		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Retention (SPEC §8 F3): delete entries older than $days, then the oldest above $max_rows. At most two
	 * DELETE statements, each LIMIT 5000; what is left goes at the next run.
	 *
	 * @param int $days     Age limit in days.
	 * @param int $max_rows Size limit.
	 * @return array{by_age: int, by_cap: int, error: string}
	 */
	public static function prune( int $days, int $max_rows ): array {
		global $wpdb;
		$table  = self::table();
		$result = array(
			'by_age' => 0,
			'by_cap' => 0,
			'error'  => '',
		);
		$quiet  = $wpdb->suppress_errors( true );

		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$done   = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s ORDER BY id LIMIT 5000", $cutoff ) );
		if ( false === $done ) {
			$result['error'] = (string) $wpdb->last_error;
		} else {
			$result['by_age'] = (int) $done;
			// MySQL refuses LIMIT in a subquery of a DELETE on the same table, so the threshold id comes first.
			$threshold = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET %d", $max_rows ) );
			if ( '' !== (string) $wpdb->last_error ) {
				$result['error'] = (string) $wpdb->last_error;
			} elseif ( null !== $threshold ) {
				$done = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d ORDER BY id LIMIT 5000", (int) $threshold ) );
				if ( false === $done ) {
					$result['error'] = (string) $wpdb->last_error;
				} else {
					$result['by_cap'] = (int) $done;
				}
			}
		}
		$wpdb->suppress_errors( $quiet );
		return $result;
	}
}
