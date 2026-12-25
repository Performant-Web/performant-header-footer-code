<?php
/**
 * Plugin entry point.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

use Performant\HeaderFooterCode\Core\Jobs;
use Performant\HeaderFooterCode\Jobs\CleanupJob;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Lifecycle::register();
		Printer::register();
		Privacy::register();
		if ( is_admin() ) {
			Admin\Screen::register();
			Admin\Actions::register();
			Admin\PostBox::register();
			add_filter( 'debug_information', array( Status::class, 'site_health_info' ) );
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Cli::register();
		}
		Jobs::register(
			'cleanup',
			array(
				'callback'   => array( CleanupJob::class, 'run' ),
				'time_limit' => 20,
			)
		);

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfhfc_loaded' );
	}
}
