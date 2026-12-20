<?php
/**
 * F4: who may view the screen and who may change code (SPEC §8).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

/**
 * The two permission tests. Every action, the screen and the CLI call these.
 */
final class Permissions {

	const DEFAULT_VIEW_CAPABILITY = 'manage_options';

	/**
	 * Whether the user may view the screen and the History tab, turn snippets off and copy diagnostics.
	 *
	 * @param int|null $user_id User ID; null means the current user.
	 * @return bool
	 */
	public static function can_view( $user_id = null ) {
		return self::user_has( $user_id, self::view_capability() );
	}

	/**
	 * Whether the user may add, change, turn on or delete code. Only WordPress's own capabilities count:
	 * the perfhfc_capability filter does not change this (F4).
	 *
	 * @param int|null $user_id User ID; null means the current user.
	 * @return bool
	 */
	public static function can_edit( $user_id = null ) {
		if ( defined( 'DISALLOW_UNFILTERED_HTML' ) && DISALLOW_UNFILTERED_HTML ) {
			return false;
		}
		return self::user_has( $user_id, 'manage_options' ) && self::user_has( $user_id, 'unfiltered_html' );
	}

	/**
	 * Whether the user may open the screen at all. A user who can edit always can open it, so narrowing the
	 * view filter never locks out an editor.
	 *
	 * @param int|null $user_id User ID; null means the current user.
	 * @return bool
	 */
	public static function can_open_screen( $user_id = null ) {
		return self::can_view( $user_id ) || self::can_edit( $user_id );
	}

	/**
	 * The capability the Settings submenu is registered with: the view capability when the current user has
	 * it, otherwise manage_options (every user who can edit has that).
	 *
	 * @return string
	 */
	public static function screen_capability() {
		$view = self::view_capability();
		return self::user_has( null, $view ) ? $view : self::DEFAULT_VIEW_CAPABILITY;
	}

	/**
	 * The capability needed to view. A filtered value that is not a non-empty string falls back to manage_options.
	 *
	 * @return string
	 */
	public static function view_capability() {
		$capability = apply_filters( 'perfhfc_capability', self::DEFAULT_VIEW_CAPABILITY );
		if ( is_string( $capability ) && '' !== $capability ) {
			return $capability;
		}
		return self::DEFAULT_VIEW_CAPABILITY;
	}

	/**
	 * Whether a user (or the current user, for null) has a capability. User 0 never has one.
	 *
	 * @param int|null $user_id    User ID; null means the current user.
	 * @param string   $capability Capability name.
	 * @return bool
	 */
	private static function user_has( $user_id, $capability ) {
		$id = null === $user_id ? get_current_user_id() : (int) $user_id;
		if ( $id < 1 ) {
			return false;
		}
		return user_can( $id, $capability );
	}
}
