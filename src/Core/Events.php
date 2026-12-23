<?php
/**
 * The event log (CORE C6): what the background jobs did, and what failed.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Core;

/**
 * One job: keep a short structured log in option `perfhfc_events` (autoload off). Entries carry counts and
 * error text only: never code, a title, a login or an email address.
 */
final class Events {

	private const OPTION = 'perfhfc_events';

	private const MAX_AGE = 30 * DAY_IN_SECONDS;

	private const MAX_ROWS = 1000;

	/**
	 * Record something that happened.
	 *
	 * @param string               $type Short name, such as "cleanup".
	 * @param array<string, mixed> $data Counts and other plain values.
	 */
	public static function record( string $type, array $data = array() ): void {
		self::write(
			array(
				'time' => time(),
				'type' => $type,
				'data' => $data,
			)
		);
	}

	/**
	 * Record a failure.
	 *
	 * @param string               $source  Which job failed.
	 * @param string               $message The error text.
	 * @param array<string, mixed> $data    Extra plain values.
	 */
	public static function failure( string $source, string $message, array $data = array() ): void {
		self::write(
			array(
				'time'   => time(),
				'type'   => 'failure',
				'source' => $source,
				'error'  => $message,
				'data'   => $data,
			)
		);
	}

	/**
	 * The newest entries first.
	 *
	 * @param int $limit How many at most.
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent( int $limit = 50 ): array {
		return array_slice( array_reverse( self::all() ), 0, max( 0, $limit ) );
	}

	/**
	 * Every stored entry, oldest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function all(): array {
		$entries = get_option( self::OPTION, array() );
		return is_array( $entries ) ? array_values( $entries ) : array();
	}

	/**
	 * Append an entry; drop what is older than 30 days and what is beyond 1,000 entries (oldest first).
	 *
	 * @param array<string, mixed> $entry The entry.
	 */
	private static function write( array $entry ): void {
		$entries   = self::all();
		$entries[] = $entry;
		$cutoff    = time() - self::MAX_AGE;
		$entries   = array_values(
			array_filter( $entries, static fn( $e ) => (int) ( $e['time'] ?? 0 ) >= $cutoff )
		);
		if ( count( $entries ) > self::MAX_ROWS ) {
			$entries = array_slice( $entries, -self::MAX_ROWS );
		}
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $entries, '', false );
		} else {
			update_option( self::OPTION, $entries, false );
		}
	}
}
