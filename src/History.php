<?php
/**
 * The history table: the write ChangeService makes inside its transaction, and the reads for the list's
 * "last changed" column and the conflict message (SPEC §8 F3, §9).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

// The table name comes from $wpdb->prefix and every value goes through $wpdb->prepare() or the write method's formats.
// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * One job: read and write `{prefix}perfhfc_history`. Retention and the History tab come later.
 */
final class History {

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
