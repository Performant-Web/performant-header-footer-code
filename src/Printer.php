<?php
/**
 * Loads the snippets that apply and prints them at their spots (SPEC §8 F2; Must never 1, 2, 3).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

/**
 * Prepared on template_redirect; echoes stored code exactly as stored, each followed by a line break.
 */
final class Printer {

	/**
	 * Each spot's hook and default priority.
	 */
	const SPOTS = array(
		'head'      => array( 'wp_head', 1 ),
		'body_open' => array( 'wp_body_open', 1 ),
		'footer'    => array( 'wp_footer', 100 ),
	);

	/**
	 * The object cache key and group of the `on` set.
	 */
	const CACHE_KEY   = 'on';
	const CACHE_GROUP = 'perfhfc';

	/**
	 * The rows to print, by spot, in print order.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private static array $rows = array();

	/**
	 * Hook prepare() on template_redirect, unless no snippet is on (then the front end gets no hook at all).
	 */
	public static function register(): void {
		$front = get_option( 'perfhfc_front' );
		if ( 0 === (int) ( is_array( $front ) ? ( $front['on'] ?? 0 ) : 0 ) ) {
			return;
		}
		add_action( 'template_redirect', array( self::class, 'prepare' ) );
	}

	/**
	 * Keep the snippets that apply to this front-end page and hook one printer per spot that has any.
	 */
	public static function prepare(): void {
		self::unhook();
		if ( ! Context::is_front_page_request() ) {
			return;
		}
		foreach ( self::load() as $row ) {
			if ( isset( self::SPOTS[ $row['spot'] ] ) && self::prints( $row ) ) {
				self::$rows[ $row['spot'] ][] = $row;
			}
		}
		foreach ( array_keys( self::$rows ) as $spot ) {
			add_action( self::SPOTS[ $spot ][0], self::printer( $spot ), self::priority( $spot ) );
		}
		if ( isset( self::$rows['body_open'] ) ) {
			ThemeSupport::watch();
		}
	}

	/**
	 * The wp_head printer.
	 */
	public static function print_head(): void {
		self::print_spot( 'head' );
	}

	/**
	 * The wp_body_open printer.
	 */
	public static function print_body_open(): void {
		self::print_spot( 'body_open' );
	}

	/**
	 * The wp_footer printer.
	 */
	public static function print_footer(): void {
		self::print_spot( 'footer' );
	}

	/**
	 * The `on` set: from the object cache, or one query that is then cached until the next change.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function load(): array {
		$rows = wp_cache_get( self::CACHE_KEY, self::CACHE_GROUP );
		if ( is_array( $rows ) ) {
			return array_values( array_filter( $rows, 'is_array' ) );
		}
		$rows = Snippets::printable();
		wp_cache_set( self::CACHE_KEY, $rows, self::CACHE_GROUP );
		return $rows;
	}

	/**
	 * Does the row apply here? The filter is offered only rows Rules accepted, so it can only stop one.
	 *
	 * @param array<string, mixed> $row A printable row.
	 * @return bool
	 */
	private static function prints( array $row ): bool {
		if ( ! Rules::applies( $row ) ) {
			return false;
		}
		/**
		 * Filters whether a snippet that applies is printed. May only stop it.
		 *
		 * @param bool                 $print   True.
		 * @param array<string, mixed> $snippet The snippet: id, code, spot, rule, rule_values, audience, priority.
		 */
		return true === apply_filters( 'perfhfc_print', true, $row );
	}

	/**
	 * The hook priority for a spot; a non-integer from the filter falls back to the default.
	 *
	 * @param string $spot head, body_open or footer.
	 * @return int
	 */
	private static function priority( string $spot ): int {
		$default = self::SPOTS[ $spot ][1];
		/**
		 * Filters the priority of a spot's printer.
		 *
		 * @param int    $priority The default: 1 for head and body_open, 100 for footer.
		 * @param string $spot     head, body_open or footer.
		 */
		$priority = apply_filters( 'perfhfc_hook_priority', $default, $spot );
		return is_int( $priority ) ? $priority : $default; // @phpstan-ignore function.alreadyNarrowedType (a callback may return anything)
	}

	/**
	 * Echo each row's code as stored, each followed by a line break, and nothing else (Must never 1, 2).
	 *
	 * @param string $spot head, body_open or footer.
	 */
	private static function print_spot( string $spot ): void {
		foreach ( self::$rows[ $spot ] ?? array() as $row ) {
			echo (string) $row['code'] . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the owner's code, printed exactly as stored (SPEC F2).
		}
	}

	/**
	 * The printer callback for a spot.
	 *
	 * @param string $spot head, body_open or footer.
	 * @return callable(): void
	 */
	private static function printer( string $spot ): callable {
		$printers = array(
			'head'      => array( self::class, 'print_head' ),
			'body_open' => array( self::class, 'print_body_open' ),
			'footer'    => array( self::class, 'print_footer' ),
		);
		return $printers[ $spot ];
	}

	/**
	 * Forget a previous prepare(): its rows and its printers.
	 */
	private static function unhook(): void {
		foreach ( self::SPOTS as $spot => $hook ) {
			$printer  = self::printer( $spot );
			$priority = has_action( $hook[0], $printer );
			if ( false !== $priority ) {
				remove_action( $hook[0], $printer, $priority );
			}
		}
		self::$rows = array();
	}
}
