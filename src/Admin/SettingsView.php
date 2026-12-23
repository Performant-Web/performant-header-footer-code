<?php
/**
 * The alert offer, the Alerts section and the "Keep data" section of the Snippets tab (SPEC §8 F5, F6).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Admin;

use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\Permissions;
use Performant\HeaderFooterCode\Status;

/**
 * One job: render these forms. They post to Admin\Actions.
 */
final class SettingsView {

	const OFFER = 'Email me when a snippet changes, so I know if someone else adds a script.';

	/**
	 * The one-time offer, for a user who can edit while alerts are off and it has not been answered.
	 *
	 * @return string HTML.
	 */
	public static function offer(): string {
		$settings = ChangeService::settings();
		if ( ! Permissions::can_edit() || $settings['alerts'] || $settings['offer_dismissed'] ) {
			return '';
		}
		return '<div class="notice notice-info inline" data-perfhfc-notice>' . self::form_open( 'alerts' )
			. '<input type="hidden" name="offer" value="1">'
			. '<p><label><input type="checkbox" name="alerts" value="1"> ' . esc_html( self::OFFER ) . '</label></p>'
			. self::address_field( $settings, 'perfhfc-offer-to' )
			. '<p><button type="submit" class="button button-primary">Save</button> '
			. '<button type="submit" name="dismiss" value="1" class="button">No thanks</button></p></form></div>';
	}

	/**
	 * The foot of the Snippets tab: Alerts, then Keep data.
	 *
	 * @return string HTML.
	 */
	public static function foot(): string {
		$settings = ChangeService::settings();
		$can_edit = Permissions::can_edit();
		return '<h2>Alerts</h2>' . self::alerts( $settings, $can_edit )
			. '<h2>Keep data</h2>' . self::keep_data( $settings, $can_edit )
			. self::diagnostics();
	}

	/**
	 * The Copy diagnostics block: a read-only textarea to select, and a button WordPress's clipboard script drives.
	 *
	 * @return string HTML.
	 */
	private static function diagnostics(): string {
		wp_enqueue_script( 'clipboard' );
		wp_add_inline_script( 'clipboard', 'document.addEventListener( "DOMContentLoaded", function () { var b = document.getElementById( "perfhfc-copy" ); if ( ! b || ! window.ClipboardJS ) { return; } new ClipboardJS( b ).on( "success", function () { wp.a11y.speak( "Copied." ); } ); } );' );
		wp_enqueue_script( 'wp-a11y' );
		return '<h2>Copy diagnostics</h2>'
			. '<p>' . esc_html( 'Paste this when you ask for help. It holds no code, titles, user names or email addresses.' ) . '</p>'
			. '<p><label for="perfhfc-diagnostics" class="screen-reader-text">Diagnostics</label>'
			. '<textarea id="perfhfc-diagnostics" class="large-text code" rows="12" readonly>' . esc_textarea( Status::diagnostics( '' ) ) . '</textarea></p>'
			. '<p><button type="button" id="perfhfc-copy" class="button" data-clipboard-target="#perfhfc-diagnostics">Copy diagnostics</button></p>';
	}

	/**
	 * The Alerts section.
	 *
	 * @param array<string, mixed> $settings From ChangeService::settings().
	 * @param bool                 $can_edit Whether the user may change it.
	 * @return string HTML.
	 */
	private static function alerts( array $settings, bool $can_edit ): string {
		if ( ! $can_edit ) {
			return '<p>' . esc_html( $settings['alerts'] ? 'Change alerts are on, sent to ' . $settings['alerts_to'] . '.' : 'Change alerts are off.' ) . '</p>';
		}
		return self::form_open( 'alerts' )
			. '<p><label><input type="checkbox" name="alerts" value="1"' . checked( $settings['alerts'], true, false ) . '> Email me when a snippet changes</label></p>'
			. self::address_field( $settings, 'perfhfc-alerts-to' )
			. '<p><button type="submit" class="button">Save</button></p></form>';
	}

	/**
	 * The Keep data section.
	 *
	 * @param array<string, mixed> $settings From ChangeService::settings().
	 * @param bool                 $can_edit Whether the user may change it.
	 * @return string HTML.
	 */
	private static function keep_data( array $settings, bool $can_edit ): string {
		$box = '<p><label><input type="checkbox" name="keep_data" value="1" aria-describedby="perfhfc-keep-data-help"'
			. checked( $settings['keep_data'], true, false ) . ( $can_edit ? '' : ' disabled' )
			. '> Keep snippets and history when the plugin is deleted</label></p>'
			. '<p class="description" id="perfhfc-keep-data-help">When this is off, deleting the plugin deletes every snippet and its history.</p>';
		return $can_edit
			? self::form_open( 'keep_data' ) . $box . '<p><button type="submit" class="button">Save</button></p></form>'
			: $box;
	}

	/**
	 * The address field, showing what a refused form submitted.
	 *
	 * @param array<string, mixed> $settings From ChangeService::settings().
	 * @param string               $id       Field ID.
	 * @return string HTML.
	 */
	private static function address_field( array $settings, string $id ): string {
		$kept  = Screen::kept();
		$value = isset( $kept['alerts_to'] ) ? (string) $kept['alerts_to'] : (string) $settings['alerts_to'];
		return '<p><label for="' . esc_attr( $id ) . '">Send alerts to</label> '
			. '<input type="email" id="' . esc_attr( $id ) . '" name="alerts_to" class="regular-text" value="' . esc_attr( $value ) . '"></p>';
	}

	/**
	 * The opening of a POST form to admin-post.php, with its action and nonce.
	 *
	 * @param string $action Action without the prefix.
	 * @return string HTML.
	 */
	private static function form_open( string $action ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( 'perfhfc_' . $action ) . '">'
			. wp_nonce_field( 'perfhfc_' . $action . '_0', '_wpnonce', true, false );
	}
}
