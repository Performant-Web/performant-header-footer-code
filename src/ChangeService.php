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

	const SETTING_ACTIONS = array( 'alerts_on', 'alerts_off', 'alerts_to', 'keep_data' );

	/**
	 * Make one change.
	 *
	 * @param string               $action   added, edited, on, off or deleted.
	 * @param int                  $id       Snippet ID (ignored for `added`).
	 * @param array<string, mixed> $values   CodeCheck's normalised values (added, edited).
	 * @param int|null             $revision The form's revision for `edited`; null skips the test.
	 * @param string               $source   screen, cli or import.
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
		$changed = array();
		$result  = self::run( $action, $id, $values, $revision, $source, $result, $changed );
		if ( 'saved' === $result['status'] ) {
			$wpdb->query( 'COMMIT' );
			self::after_commit( $action, $result, $changed );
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
	 * @param array<mixed>         $changed  Set to the entry's after (before for `deleted`), for the alert.
	 * @return array<string, mixed> The result; status `saved` only when everything was written.
	 */
	private static function run( string $action, int $id, array $values, ?int $revision, string $source, array $result, array &$changed ): array {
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
		$changed              = (array) ( 'deleted' === $action ? $plan['before'] : $plan['after'] );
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
			'source'     => in_array( $source, array( 'cli', 'import' ), true ) ? $source : 'screen',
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
	 * Recount, clear the cache, announce the change, send the alert.
	 *
	 * @param string               $action  Action.
	 * @param array<string, mixed> $result  Result.
	 * @param array<mixed>         $changed The snippet's values for the alert.
	 */
	private static function after_commit( string $action, array $result, array $changed ): void {
		Snippets::recount_front();
		wp_cache_delete( 'on', 'perfhfc' );
		do_action( 'perfhfc_changed', $action, $result['id'], $result['history_id'] );
		$settings = self::settings();
		Alerts::after_change( $action, $changed, $settings, $settings, $result['history_id'] );
	}

	/**
	 * The plugin's settings over their defaults (F5, "Keep data"), in one option read.
	 *
	 * @return array{alerts: bool, alerts_to: string, offer_dismissed: bool, keep_data: bool}
	 */
	public static function settings(): array {
		$stored   = get_option( 'perfhfc_settings', array() );
		$settings = array_merge(
			array(
				'alerts'          => false,
				'alerts_to'       => (string) get_option( 'admin_email' ),
				'offer_dismissed' => false,
				'keep_data'       => false,
			),
			is_array( $stored ) ? $stored : array()
		);
		return array(
			'alerts'          => (bool) $settings['alerts'],
			'alerts_to'       => (string) $settings['alerts_to'],
			'offer_dismissed' => (bool) $settings['offer_dismissed'],
			'keep_data'       => (bool) $settings['keep_data'],
		);
	}

	/**
	 * Change the alert settings or "Keep data", with one history entry, in one transaction (F1 "Commit", F5).
	 *
	 * @param string               $action    alerts_on, alerts_off, alerts_to or keep_data.
	 * @param array<string, mixed> $submitted `alerts` and `alerts_to`, or `keep_data`.
	 * @param string               $source    screen or cli.
	 * @return array<string, mixed> status (saved, unchanged, invalid, denied, db_error), id, history_id, error.
	 */
	public static function commit_setting( string $action, array $submitted, string $source = 'screen' ): array {
		$result = array(
			'status'     => 'denied',
			'id'         => 0,
			'history_id' => 0,
			'error'      => '',
		);
		if ( ! in_array( $action, self::SETTING_ACTIONS, true ) || ! Permissions::can_edit() ) {
			return $result;
		}
		$old  = self::settings();
		$diff = self::setting_diff( $action, $submitted, $old );
		if ( null === $diff ) {
			$result['status'] = 'invalid';
			return $result;
		}
		if ( ! $diff ) {
			$result['status'] = 'unchanged';
			return $result;
		}
		$merged = array_merge( $old, $diff );
		$keys   = array_flip( 'keep_data' === $action ? array( 'keep_data' ) : array( 'alerts', 'alerts_to' ) );
		$plan   = array(
			'fields' => array_keys( $diff ),
			'before' => array_intersect_key( $old, $keys ),
			'after'  => array_intersect_key( $merged, $keys ),
		);

		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$history_id = update_option( 'perfhfc_settings', $merged, false ) ? History::insert( self::entry( $action, 0, $plan, $source ) ) : 0;
		if ( ! $history_id ) {
			$error = $wpdb->last_error;
			$wpdb->query( 'ROLLBACK' );
			wp_cache_delete( 'perfhfc_settings', 'options' );
			return self::failed( $result, $error );
		}
		$wpdb->query( 'COMMIT' );
		$result['status']     = 'saved';
		$result['history_id'] = $history_id;
		do_action( 'perfhfc_changed', $action, 0, $history_id );
		Alerts::after_change( $action, array(), $old, $merged, $history_id );
		return $result;
	}

	/**
	 * The settings this action changes, cast; null for an address that is not an email address.
	 *
	 * @param string               $action    Setting action.
	 * @param array<string, mixed> $submitted Submitted values.
	 * @param array<string, mixed> $old       Current settings.
	 * @return array<string, mixed>|null
	 */
	private static function setting_diff( string $action, array $submitted, array $old ): ?array {
		$wanted = array();
		if ( 'keep_data' === $action ) {
			$wanted['keep_data'] = (bool) ( $submitted['keep_data'] ?? $old['keep_data'] );
		} else {
			$wanted['alerts'] = (bool) ( $submitted['alerts'] ?? $old['alerts'] );
			if ( array_key_exists( 'alerts_to', $submitted ) ) {
				$to = trim( (string) $submitted['alerts_to'] );
				if ( ! is_email( $to ) ) {
					return null;
				}
				$wanted['alerts_to'] = $to;
			}
		}
		return array_filter( $wanted, static fn( $value, $key ) => $value !== $old[ $key ], ARRAY_FILTER_USE_BOTH );
	}
}
