<?php
/**
 * The two settings forms on admin-post.php: the alert offer and its Alerts switch, and "Keep data" (SPEC §8 F5, F6).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Admin;

use Performant\HeaderFooterCode\ChangeService;

// The nonce is checked first in every handler, by Actions::guard(). Logged-in handlers only (no nopriv hooks).
// phpcs:disable WordPress.Security.NonceVerification

/**
 * One job: the two settings handlers. Nonce, permission, the change, redirect; the shared steps are Actions'.
 */
final class SettingsActions {

	/**
	 * The alert switch and address, and the offer's "No thanks" (F5).
	 */
	public static function alerts(): void {
		self::guard_setting( 'alerts' );
		if ( isset( $_POST['dismiss'] ) ) {
			self::dismiss_offer();
			Actions::redirect( array() );
		}
		$old = ChangeService::settings();
		$to  = isset( $_POST['alerts_to'] ) ? sanitize_email( wp_unslash( $_POST['alerts_to'] ) ) : '';
		$on  = ! empty( $_POST['alerts'] );
		if ( ! is_email( $to ) ) {
			$typed = isset( $_POST['alerts_to'] ) ? sanitize_text_field( wp_unslash( $_POST['alerts_to'] ) ) : '';
			Actions::stash( 'Enter a valid email address.', array( 'alerts_to' => $typed ) );
			Actions::redirect( array() );
		}
		$action = $on !== $old['alerts'] ? ( $on ? 'alerts_on' : 'alerts_off' ) : 'alerts_to';
		self::finish_setting( $action, array( 'alerts' => $on, 'alerts_to' => $to ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	/**
	 * "Keep snippets and history when the plugin is deleted" (F6).
	 */
	public static function keep_data(): void {
		self::guard_setting( 'keep_data' );
		self::finish_setting( 'keep_data', array( 'keep_data' => ! empty( $_POST['keep_data'] ) ) );
	}

	/**
	 * Nonce, then permission, for the two settings forms (their nonce has no snippet ID).
	 *
	 * @param string $action Action without the prefix.
	 */
	private static function guard_setting( string $action ): void {
		Actions::guard( $action, 0, false );
	}

	/**
	 * Commit a setting change and redirect with its message.
	 *
	 * @param string               $action    ChangeService setting action.
	 * @param array<string, mixed> $submitted Values.
	 */
	private static function finish_setting( string $action, array $submitted ): void {
		$result = ChangeService::commit_setting( $action, $submitted );
		if ( 'db_error' === $result['status'] ) {
			Actions::stash( Actions::failure( $result ), array() );
			Actions::redirect( array() );
		}
		if ( ! empty( $_POST['offer'] ) ) {
			self::dismiss_offer();
		}
		if ( 'saved' === $result['status'] ) {
			Actions::redirect( array( 'perfhfc_msg' => $action ) );
		}
		Actions::redirect( array( 'perfhfc_msg' => 'unchanged' ) );
	}

	/**
	 * The offer has been answered: not a change, so no history entry and no email.
	 */
	private static function dismiss_offer(): void {
		$settings                    = ChangeService::settings();
		$settings['offer_dismissed'] = true;
		update_option( 'perfhfc_settings', $settings, false );
	}
}
