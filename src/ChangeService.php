<?php
/**
 * The one path for every snippet change: permission, transaction, the locked-row revision test, history
 * (SPEC §8 F1 "Commit", F3; Must never 7).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

// Transaction control has no $wpdb method; the statements are fixed strings.
// phpcs:disable WordPress.DB.DirectDatabaseQuery

/**
 * One job: make a change and its history entry in one database transaction.
 */
final class ChangeService {

	const ACTIONS = array( 'added', 'edited', 'on', 'off', 'deleted' );

	/**
	 * Make one change.
	 *
	 * @param string               $action   added, edited, on, off or deleted.
	 * @param int                  $id       Snippet ID (ignored for `added`).
	 * @param array<string, mixed> $values   CodeCheck's normalised values (added, edited).
	 * @param int|null             $revision The form's revision for `edited`; null skips the test.
	 * @param string               $source   screen or cli.
	 * @return array<string, mixed> status, id, revision, history_id, error, by, at.
	 */
	public static function commit( string $action, int $id, array $values = array(), ?int $revision = null, string $source = 'screen' ): array {
		$result = array(
			'status'     => 'denied',
			'id'         => $id,
			'revision'   => 0,
			'history_id' => 0,
			'error'      => '',
			'by'         => '',
			'at'         => '',
		);
		if ( ! in_array( $action, self::ACTIONS, true ) || ! self::allowed( $action ) ) {
			return $result;
		}

		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$result = self::run( $action, $id, $values, $revision, $source, $result );
		if ( 'saved' === $result['status'] ) {
			$wpdb->query( 'COMMIT' );
			self::after_commit( $action, $result );
			return $result;
		}
		$wpdb->query( 'ROLLBACK' );
		if ( 'conflict' === $result['status'] ) {
			$result = array_merge( $result, self::newest_entry( $id ) );
		}
		return $result;
	}

	/**
	 * Whether the current user may make this action.
	 *
	 * @param string $action Action name.
	 * @return bool
	 */
	private static function allowed( string $action ): bool {
		return 'off' === $action ? Permissions::can_view() : Permissions::can_edit();
	}

	/**
	 * The locked read, the revision test, the write and the history entry. The caller commits or rolls back.
	 *
	 * @param string               $action   Action.
	 * @param int                  $id       Snippet ID.
	 * @param array<string, mixed> $values   Values.
	 * @param int|null             $revision Form revision.
	 * @param string               $source   Source.
	 * @param array<string, mixed> $result   Result so far.
	 * @return array<string, mixed> The result; status `saved` only when everything was written.
	 */
	private static function run( string $action, int $id, array $values, ?int $revision, string $source, array $result ): array {
		global $wpdb;
		$row = null;
		if ( 'added' !== $action ) {
			$row = Snippets::lock( $id );
			if ( null === $row ) {
				$result['status'] = 'gone';
				return $result;
			}
			if ( null !== $revision && $revision !== $row['revision'] ) {
				$result['status'] = 'conflict';
				return $result;
			}
			if ( in_array( $action, array( 'on', 'off' ), true ) && $row['status'] === $action ) {
				$result['status'] = 'already';
				return $result;
			}
		}

		$plan = self::plan( $action, $row, $values );
		if ( null === $plan ) {
			$result['status'] = 'unchanged';
			return $result;
		}

		$ok = self::write( $action, $id, $row, $plan, $result );
		if ( ! $ok ) {
			return self::failed( $result, $wpdb->last_error );
		}
		$history_id = History::insert( self::entry( $action, $result['id'], $plan, $source ) );
		if ( ! $history_id ) {
			return self::failed( $result, $wpdb->last_error );
		}
		$result['status']     = 'saved';
		$result['history_id'] = $history_id;
		return $result;
	}

	/**
	 * Work out what changes: the written columns, the changed field names, and the before and after values.
	 *
	 * @param string                    $action Action.
	 * @param array<string, mixed>|null $row    The locked row.
	 * @param array<string, mixed>      $values Submitted values.
	 * @return array<string, mixed>|null Null when nothing changed.
	 */
	private static function plan( string $action, ?array $row, array $values ): ?array {
		$columns = array_keys( Snippets::WRITABLE );
		if ( 'added' === $action ) {
			$new = array_merge( array( 'status' => 'on' ), array_intersect_key( $values, Snippets::WRITABLE ) );
			return array(
				'changed' => $new,
				'fields'  => array_keys( $new ),
				'before'  => null,
				'after'   => $new + array( 'revision' => 1 ),
			);
		}
		if ( null === $row ) {
			return null;
		}
		$old = array_intersect_key( $row, array_flip( $columns ) ) + array( 'revision' => $row['revision'] );
		if ( 'deleted' === $action ) {
			return array(
				'changed' => array(),
				'fields'  => array(),
				'before'  => $old,
				'after'   => null,
			);
		}
		$wanted = 'edited' === $action ? array_intersect_key( $values, Snippets::WRITABLE ) : array( 'status' => $action );
		$diff   = array();
		foreach ( $wanted as $column => $value ) {
			if ( (string) $value !== (string) $row[ $column ] ) {
				$diff[ $column ] = $value;
			}
		}
		if ( ! $diff ) {
			return null;
		}
		$after = array_merge( $old, $diff, array( 'revision' => $row['revision'] + 1 ) );
		return array(
			'changed' => $diff,
			'fields'  => array_keys( $diff ),
			'before'  => 'edited' === $action ? array_intersect_key( $old, $diff ) : array( 'status' => $old['status'] ),
			'after'   => $after,
		);
	}

	/**
	 * Do the snippet write and set the id and revision in the result.
	 *
	 * @param string                    $action Action.
	 * @param int                       $id     Snippet ID.
	 * @param array<string, mixed>|null $row    The locked row.
	 * @param array<string, mixed>      $plan   From plan().
	 * @param array<string, mixed>      $result Result, updated by reference.
	 * @return bool
	 */
	private static function write( string $action, int $id, ?array $row, array $plan, array &$result ): bool {
		if ( 'added' === $action ) {
			$new_id = Snippets::insert( $plan['changed'] );
			if ( ! $new_id ) {
				return false;
			}
			$result['id']       = $new_id;
			$result['revision'] = 1;
			return true;
		}
		if ( 'deleted' === $action ) {
			return Snippets::delete( $id );
		}
		if ( null === $row ) {
			return false;
		}
		$result['revision'] = (int) $row['revision'] + 1;
		return Snippets::update( $id, $plan['changed'], $result['revision'] );
	}

	/**
	 * The history row for this change.
	 *
	 * @param string               $action     Action.
	 * @param int                  $snippet_id Snippet ID.
	 * @param array<string, mixed> $plan       From plan().
	 * @param string               $source     Source.
	 * @return array<string, mixed>
	 */
	private static function entry( string $action, int $snippet_id, array $plan, string $source ): array {
		$user = wp_get_current_user();
		return array(
			'snippet_id' => $snippet_id,
			'action'     => $action,
			'user_id'    => (int) $user->ID,
			'user_login' => $user->ID ? $user->user_login : '',
			'source'     => 'cli' === $source ? 'cli' : 'screen',
			'fields'     => substr( implode( ',', $plan['fields'] ), 0, 255 ),
			'before'     => null === $plan['before'] ? null : wp_json_encode( $plan['before'] ),
			'after'      => null === $plan['after'] ? null : wp_json_encode( $plan['after'] ),
			'created_at' => current_time( 'mysql', true ),
		);
	}

	/**
	 * A db_error result.
	 *
	 * @param array<string, mixed> $result Result.
	 * @param string               $error  The database's message.
	 * @return array<string, mixed>
	 */
	private static function failed( array $result, string $error ): array {
		$result['status']     = 'db_error';
		$result['error']      = $error;
		$result['revision']   = 0;
		$result['history_id'] = 0;
		return $result;
	}

	/**
	 * Who and when of the snippet's newest history entry, for the conflict message.
	 *
	 * @param int $id Snippet ID.
	 * @return array{by?: string, at?: string}
	 */
	private static function newest_entry( int $id ): array {
		$latest = History::latest_for( array( $id ) );
		if ( empty( $latest[ $id ] ) ) {
			return array();
		}
		return array(
			'by' => $latest[ $id ]['user_login'],
			'at' => get_date_from_gmt( $latest[ $id ]['created_at'], 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * Recount, clear the cache, announce the change.
	 *
	 * @param string               $action Action.
	 * @param array<string, mixed> $result Result.
	 */
	private static function after_commit( string $action, array $result ): void {
		Snippets::recount_front();
		wp_cache_delete( 'on', 'perfhfc' );
		do_action( 'perfhfc_changed', $action, $result['id'], $result['history_id'] );
	}
}
