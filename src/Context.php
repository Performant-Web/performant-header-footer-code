<?php
/**
 * Is this request a front-end page? (SPEC §6 Must never 3, §8)
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

/**
 * One answer for the printer, asked at template_redirect.
 */
final class Context {

	/**
	 * Files that render a themed page without being the front end.
	 */
	const NON_FRONT_PAGES = array( 'wp-login.php', 'wp-signup.php', 'wp-activate.php' );

	/**
	 * True only for a page a visitor sees: not the admin, the block editor, login, signup, activation,
	 * feeds, REST, AJAX, XML-RPC, cron, WP-CLI, embeds, robots.txt, the favicon, trackbacks or sitemaps.
	 * The customizer preview counts as a front-end page.
	 *
	 * @return bool
	 */
	public static function is_front_page_request() {
		return ! ( self::is_non_page_entry_point() || self::is_non_page_query() || self::is_non_front_file() );
	}

	/**
	 * Entry points known from constants and core's request helpers.
	 *
	 * @return bool
	 */
	private static function is_non_page_entry_point() {
		return is_admin()
			|| wp_doing_ajax()
			|| wp_doing_cron()
			|| ( defined( 'WP_CLI' ) && WP_CLI )
			|| ( function_exists( 'wp_is_serving_rest_request' ) && wp_is_serving_rest_request() )
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST );
	}

	/**
	 * Requests that core answers through the main query but are not pages.
	 *
	 * @return bool
	 */
	private static function is_non_page_query() {
		return is_feed()
			|| is_embed()
			|| is_robots()
			|| is_favicon()
			|| is_trackback()
			|| '' !== (string) get_query_var( 'sitemap' )
			// Core prints this preview on `init`, with wp_head(), for the widgets editor (legacy-widget.php).
			|| ! empty( $_GET['legacy-widget-preview'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only, nothing is changed.
	}

	/**
	 * Core files outside the template loader that call get_header() or wp_head().
	 *
	 * @return bool
	 */
	private static function is_non_front_file() {
		$pagenow = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
		return in_array( $pagenow, self::NON_FRONT_PAGES, true );
	}
}
