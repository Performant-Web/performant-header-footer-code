<?php
/**
 * The job runner (CORE C5): daily jobs with a lock and a time limit, on Action Scheduler or WP-Cron.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Core;

/**
 * One job: schedule, lock and run named jobs. A job's hook is `perfhfc_<name>`.
 */
final class Jobs {

	private const GROUP = 'perfhfc';

	/**
	 * The jobs this plugin has, so uninstall (which does not boot the plugin) can clear them.
	 */
	private const KNOWN = array( 'cleanup' );

	/**
	 * Registered jobs: name => array( callback, time_limit ).
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $jobs = array();

	/**
	 * Force the WP-Cron runner even when Action Scheduler is loaded (tests).
	 *
	 * @var bool
	 */
	public static bool $force_wp_cron = false;

	/**
	 * Register a job. Adds an action and runs no query.
	 *
	 * @param string               $name Job name.
	 * @param array<string, mixed> $args callback (called with the float deadline; true asks for another run), time_limit (seconds).
	 */
	public static function register( string $name, array $args ): void {
		self::$jobs[ $name ] = $args;
		add_action( self::hook( $name ), static fn() => self::run( $name ) );
	}

	/**
	 * Schedule the job daily, first run in one hour, unless one is already pending.
	 *
	 * @param string $name Job name.
	 */
	public static function daily( string $name ): void {
		$hook = self::hook( $name );
		if ( self::use_action_scheduler() ) {
			// Action Scheduler is not a dependency, so PHPStan can't see these.
			if ( ! as_has_scheduled_action( $hook, array(), self::GROUP ) ) { // @phpstan-ignore function.notFound
				as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, $hook, array(), self::GROUP ); // @phpstan-ignore function.notFound
			}
			return;
		}
		if ( ! wp_next_scheduled( $hook ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', $hook );
		}
	}

	/**
	 * Clear every job of ours from both runners, on the current site.
	 */
	public static function unschedule_all(): void {
		foreach ( array_unique( array_merge( self::KNOWN, array_keys( self::$jobs ) ) ) as $name ) {
			$hook = self::hook( $name );
			wp_clear_scheduled_hook( $hook );
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( $hook, array(), self::GROUP );
			}
		}
	}

	/**
	 * Uninstall: unschedule every job, then delete our Action Scheduler actions, their logs and the `perfhfc`
	 * group row, which Action Scheduler keeps after cancelling (QUALITY §3.1: nothing with our prefix is left).
	 */
	public static function remove_all(): void {
		self::unschedule_all();
		if ( ! function_exists( 'as_get_scheduled_actions' ) || ! class_exists( '\ActionScheduler' ) ) {
			return;
		}
		$ids = as_get_scheduled_actions(
			array(
				'group'    => self::GROUP,
				'per_page' => -1,
			),
			'ids'
		);
		foreach ( (array) $ids as $id ) {
			\ActionScheduler::store()->delete_action( (string) $id );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Action Scheduler has no API to delete a group.
		$wpdb->delete( $wpdb->prefix . 'actionscheduler_groups', array( 'slug' => self::GROUP ) );
	}

	/**
	 * Run a job once, under its lock. A throwing callback is logged and the lock released.
	 *
	 * @param string $name Job name.
	 */
	public static function run( string $name ): void {
		$job = self::$jobs[ $name ] ?? null;
		if ( ! $job || ! is_callable( $job['callback'] ?? null ) ) {
			return;
		}
		$limit = (int) ( $job['time_limit'] ?? 20 );
		if ( ! self::lock( $name, $limit ) ) {
			return;
		}
		try {
			$again = (bool) call_user_func( $job['callback'], microtime( true ) + $limit );
			if ( $again ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::hook( $name ) );
			}
		} catch ( \Throwable $e ) {
			Events::failure( $name, $e->getMessage() );
		}
		delete_option( self::lock_name( $name ) );
	}

	/**
	 * The hook of a job.
	 *
	 * @param string $name Job name.
	 */
	private static function hook( string $name ): string {
		return 'perfhfc_' . $name;
	}

	/**
	 * The option that holds a job's lock.
	 *
	 * @param string $name Job name.
	 */
	private static function lock_name( string $name ): string {
		return 'perfhfc_joblock_' . $name;
	}

	/**
	 * Whether Action Scheduler is the runner.
	 */
	private static function use_action_scheduler(): bool {
		return ! self::$force_wp_cron && function_exists( 'as_schedule_recurring_action' ) && function_exists( 'as_has_scheduled_action' );
	}

	/**
	 * Take the lock, or take over one older than the time limit plus 60 seconds.
	 *
	 * @param string $name  Job name.
	 * @param int    $limit Time limit in seconds.
	 */
	private static function lock( string $name, int $limit ): bool {
		$key = self::lock_name( $name );
		if ( add_option( $key, time(), '', false ) ) {
			return true;
		}
		$taken = (int) get_option( $key, 0 );
		if ( time() - $taken > $limit + 60 ) {
			update_option( $key, time(), false );
			return true;
		}
		return false;
	}
}
