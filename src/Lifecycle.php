<?php
/**
 * Tables, options, activation, deactivation and uninstall.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

use Performant\HeaderFooterCode\Core\Jobs;

// The schema and its checks are direct queries by nature; table names come from $wpdb->prefix.
// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * SPEC §14: creates and checks the two tables, sets the options, and removes it all again.
 */
final class Lifecycle {

	/**
	 * The schema version (CORE C12). v0.1 has no migration.
	 */
	public const DB_VERSION = 1;

	/**
	 * Sites handled per get_sites() call (SPEC §14).
	 */
	private const SITES_PER_PAGE = 100;

	/**
	 * Register the multisite hooks. Called from Plugin::boot().
	 */
	public static function register(): void {
		self::maybe_upgrade(); // Called from plugins_loaded already.
		add_action( 'wp_initialize_site', array( self::class, 'on_new_site' ), 20 );
		add_action( 'wp_uninitialize_site', array( self::class, 'on_deleted_site' ), 20 );
	}

	/**
	 * Activation. A network activation creates nothing per site; each site gets its tables from ensure_site().
	 *
	 * @param bool $network_wide Whether the plugin is activated for the whole network.
	 */
	public static function activate( $network_wide = false ): void {
		if ( $network_wide ) {
			return;
		}
		self::ensure();
	}

	/**
	 * Deactivation: only the scheduled clean-up goes. On a network, on every site.
	 *
	 * @param bool $network_wide Whether the plugin is deactivated for the whole network.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( $network_wide ) {
			self::for_each_site( array( self::class, 'clear_cron' ) );
			return;
		}
		self::clear_cron();
	}

	/**
	 * Create what is missing on this site and return the verify() result. Tried again on each visit of our screen.
	 *
	 * @return string An empty string, or the error.
	 */
	public static function ensure(): string {
		self::create_tables();
		self::set_options();
		Jobs::daily( 'cleanup' );
		return self::verify();
	}

	/**
	 * Create this site's tables and options when it has never had them (a site that existed before network activation).
	 */
	public static function ensure_site(): void {
		if ( false === get_option( 'perfhfc_db_version', false ) ) {
			self::ensure();
		}
	}

	/**
	 * Check that both tables exist and are InnoDB.
	 *
	 * @return string An empty string when fine, otherwise the error.
	 */
	public static function verify(): string {
		global $wpdb;
		foreach ( self::tables() as $table ) {
			$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ), ARRAY_A );
			if ( ! $status ) {
				return '' !== $wpdb->last_error ? $wpdb->last_error : sprintf( 'Table %s does not exist.', $table );
			}
			if ( 'innodb' !== strtolower( (string) ( $status['Engine'] ?? '' ) ) ) {
				return sprintf( 'Table %s is not InnoDB.', $table );
			}
		}
		return '';
	}

	/**
	 * On plugins_loaded: a version compare only, no query on a normal page (the option is autoloaded).
	 */
	public static function maybe_upgrade(): void {
		$stored = get_option( 'perfhfc_db_version', false );
		if ( false !== $stored && (int) $stored < self::DB_VERSION ) {
			self::ensure();
		}
	}

	/**
	 * A site was created: when the plugin is network-active, give it its tables.
	 *
	 * @param \WP_Site $site The new site.
	 */
	public static function on_new_site( $site ): void {
		if ( ! self::is_network_active() ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::ensure();
		restore_current_blog();
	}

	/**
	 * A site is being deleted: drop its tables.
	 *
	 * @param \WP_Site $site The site.
	 */
	public static function on_deleted_site( $site ): void {
		switch_to_blog( (int) $site->blog_id );
		self::drop_tables();
		restore_current_blog();
	}

	/**
	 * Uninstall, on this site or on every site of a network (SPEC §14).
	 */
	public static function uninstall(): void {
		if ( is_multisite() ) {
			self::for_each_site( array( self::class, 'uninstall_site' ) );
			return;
		}
		self::uninstall_site();
	}

	/**
	 * Uninstall the current site, honouring "Keep data".
	 */
	private static function uninstall_site(): void {
		global $wpdb;
		$settings = get_option( 'perfhfc_settings', array() );
		$keep     = is_array( $settings ) && ! empty( $settings['keep_data'] );

		Jobs::remove_all();
		self::delete_form_transients();
		if ( $keep ) {
			delete_option( 'perfhfc_front' );
			delete_option( 'perfhfc_db_version' );
			delete_option( 'perfhfc_events' );
			delete_option( 'perfhfc_jobs' );
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'perfhfc_joblock_' ) . '%' ) ) as $name ) {
				delete_option( $name );
			}
		} else {
			self::drop_tables();
			$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'perfhfc_' ) . '%' ) );
			foreach ( $names as $name ) {
				delete_option( $name );
			}
		}

		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'perfhfc' );
		} else {
			wp_cache_delete( 'on', 'perfhfc' );
		}
	}

	/**
	 * Delete the per-user form transients (a refused save's message and fields) and their timeouts.
	 */
	private static function delete_form_transients(): void {
		global $wpdb;
		$like = $wpdb->esc_like( '_transient_perfhfc_form_' ) . '%';
		$time = $wpdb->esc_like( '_transient_timeout_perfhfc_form_' ) . '%';
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like, $time ) ) as $name ) {
			delete_option( $name );
		}
	}

	/**
	 * The two table names of the current site.
	 *
	 * @return string[]
	 */
	private static function tables(): array {
		global $wpdb;
		return array( $wpdb->prefix . 'perfhfc_snippets', $wpdb->prefix . 'perfhfc_history' );
	}

	/**
	 * Create or update the tables with dbDelta(). A failure is not fatal; verify() reports it.
	 */
	private static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		list( $snippets, $history ) = self::tables();
		$charset                    = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$snippets} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(100) NOT NULL DEFAULT '',
  code MEDIUMTEXT NOT NULL,
  spot VARCHAR(10) NOT NULL DEFAULT 'head',
  rule VARCHAR(12) NOT NULL DEFAULT 'everywhere',
  rule_values TEXT NOT NULL,
  audience VARCHAR(10) NOT NULL DEFAULT 'everyone',
  priority SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  status VARCHAR(3) NOT NULL DEFAULT 'off',
  revision INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  KEY status_spot (status,spot,priority,id)
) ENGINE=InnoDB {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$history} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  snippet_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  action VARCHAR(12) NOT NULL DEFAULT '',
  user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  user_login VARCHAR(60) NOT NULL DEFAULT '',
  source VARCHAR(6) NOT NULL DEFAULT 'screen',
  fields VARCHAR(255) NOT NULL DEFAULT '',
  `before` MEDIUMTEXT NULL,
  `after` MEDIUMTEXT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY snippet (snippet_id,id),
  KEY created (created_at),
  KEY user (user_id)
) ENGINE=InnoDB {$charset};"
		);
	}

	/**
	 * Add the options with their defaults, recount the `on` snippets and clear the printed-set cache.
	 */
	private static function set_options(): void {
		update_option( 'perfhfc_db_version', self::DB_VERSION, true );

		add_option(
			'perfhfc_settings',
			array(
				'alerts'          => false,
				'alerts_to'       => get_option( 'admin_email' ),
				'offer_dismissed' => false,
				'keep_data'       => false,
			),
			'',
			false
		);

		// A missing table counts 0 there; verify() reports why.
		Snippets::recount_front();

		wp_cache_delete( 'on', 'perfhfc' );
	}

	/**
	 * Drop both tables of the current site.
	 */
	private static function drop_tables(): void {
		global $wpdb;
		foreach ( self::tables() as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		}
	}

	/**
	 * Remove the scheduled clean-up of the current site (harmless when nothing is scheduled).
	 */
	private static function clear_cron(): void {
		Jobs::unschedule_all();
	}

	/**
	 * Whether the plugin is active for the whole network.
	 */
	private static function is_network_active(): bool {
		if ( ! is_multisite() ) {
			return false;
		}
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active_for_network( plugin_basename( PERFHFC_FILE ) );
	}

	/**
	 * Run a callback on every site, 100 at a time.
	 *
	 * @param callable $callback Called with no arguments, inside switch_to_blog().
	 */
	private static function for_each_site( callable $callback ): void {
		$offset = 0;
		$count  = 0;
		do {
			$ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => self::SITES_PER_PAGE,
					'offset' => $offset,
				)
			);
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				$callback();
				restore_current_blog();
			}
			$offset += self::SITES_PER_PAGE;
			$count   = count( $ids );
		} while ( self::SITES_PER_PAGE === $count );
	}
}
