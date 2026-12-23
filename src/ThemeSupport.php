<?php
/**
 * Records whether the current theme fires wp_body_open, on pages that have a body_open snippet (SPEC §8 F2, §9).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

/**
 * Writes perfhfc_front['body_open'] only when the recorded support differs from what this theme does.
 */
final class ThemeSupport {

	/**
	 * The autoloaded option that holds the counts and the body_open record.
	 */
	const OPTION = 'perfhfc_front';

	/**
	 * Watch for wp_body_open on this request. Called once by Printer::prepare() when a body_open snippet applies.
	 */
	public static function watch(): void {
		// The last priority, so a theme or plugin that fires wp_body_open late in wp_footer is still seen.
		add_action( 'wp_footer', array( self::class, 'record' ), PHP_INT_MAX );
	}

	/**
	 * Record whether wp_body_open fired for the current theme. Writes only when that differs from what is stored.
	 */
	public static function record(): void {
		$wanted = array(
			'theme' => get_stylesheet(),
			'fires' => did_action( 'wp_body_open' ) > 0,
		);
		$front  = self::front();
		if ( isset( $front['body_open'] ) && $front['body_open'] === $wanted ) {
			return;
		}
		$front['body_open'] = $wanted;
		update_option( self::OPTION, $front, true );
	}

	/**
	 * Is the current theme known not to fire wp_body_open? Only when its own record says so.
	 */
	public static function missing(): bool {
		$front = self::front();
		$seen  = $front['body_open'] ?? null;
		if ( ! is_array( $seen ) ) {
			return false;
		}
		return get_stylesheet() === ( $seen['theme'] ?? null ) && false === ( $seen['fires'] ?? null );
	}

	/**
	 * The stored option as an array, or an empty one.
	 *
	 * @return array<string, mixed>
	 */
	private static function front(): array {
		$front = get_option( self::OPTION, array() );
		return is_array( $front ) ? $front : array();
	}
}
