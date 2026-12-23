<?php
/**
 * The daily clean-up of the history (SPEC §8 F3).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Jobs;

use Performant\HeaderFooterCode\Core\Events;
use Performant\HeaderFooterCode\History;

/**
 * One job: apply the history's age and size limits once a day.
 */
final class CleanupJob {

	/**
	 * Run once; anything left goes at the next run.
	 *
	 * @param float $deadline Unused: the job is two bounded deletes.
	 * @return bool Always false: no follow-up run.
	 */
	public static function run( float $deadline = 0.0 ): bool {
		unset( $deadline );
		$result = History::prune( self::days(), self::max_rows() );
		if ( '' !== $result['error'] ) {
			Events::failure( 'cleanup', $result['error'] );
			return false;
		}
		$state = get_option( 'perfhfc_state', array() );
		$state = is_array( $state ) ? $state : array();

		$state['cleanup'] = array(
			'time'    => gmdate( 'Y-m-d H:i:s' ),
			'deleted' => $result['by_age'] + $result['by_cap'],
		);
		if ( false === get_option( 'perfhfc_state', false ) ) {
			add_option( 'perfhfc_state', $state, '', false );
		} else {
			update_option( 'perfhfc_state', $state, false );
		}
		Events::record(
			'cleanup',
			array(
				'by_age' => $result['by_age'],
				'by_cap' => $result['by_cap'],
			)
		);
		return false;
	}

	/**
	 * Days to keep entries: filter `perfhfc_history_days`, 30 to 3,650.
	 */
	public static function days(): int {
		return self::limit( apply_filters( 'perfhfc_history_days', 365 ), 365, 30, 3650 );
	}

	/**
	 * Most entries to keep: filter `perfhfc_history_max_rows`, 100 to 10,000.
	 */
	public static function max_rows(): int {
		return self::limit( apply_filters( 'perfhfc_history_max_rows', 1000 ), 1000, 100, 10000 );
	}

	/**
	 * Clamp a filtered value; a non-numeric one falls back to the default.
	 *
	 * @param mixed $value   The filtered value.
	 * @param int   $fallback The default.
	 * @param int   $min     Lowest allowed.
	 * @param int   $max     Highest allowed.
	 */
	private static function limit( $value, int $fallback, int $min, int $max ): int {
		if ( ! is_numeric( $value ) ) {
			return $fallback;
		}
		return max( $min, min( $max, (int) $value ) );
	}
}
