<?php
/**
 * The change-alert emails (SPEC §8 F5; Must never 4 and 7).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

use Performant\HeaderFooterCode\Admin\HistoryView;
use Performant\HeaderFooterCode\Core\Events;

/**
 * One job: after a committed change, send at most one plain-text email through the site's own wp_mail(), and
 * record that it was sent or failed. Never the code, and never an address, a title or a login in the records.
 */
final class Alerts {

	const WHERE = array(
		'head'      => 'In <head>',
		'body_open' => 'Right after <body> opens',
		'footer'    => 'Before </body>',
	);

	const HOSTS_LIMIT = 32768;

	/**
	 * Send the alert for one committed change, when one is due. Called only by ChangeService, after the commit.
	 *
	 * @param string               $action       The history action.
	 * @param array<mixed>         $values       The snippet's values (after, or before for `deleted`); empty for settings.
	 * @param array<string, mixed> $old_settings Settings before the change.
	 * @param array<string, mixed> $new_settings Settings after the change.
	 * @param int                  $history_id   The history entry.
	 */
	public static function after_change( string $action, array $values, array $old_settings, array $new_settings, int $history_id ): void {
		unset( $history_id );
		$mail = self::mail_for( $action, $values, $old_settings, $new_settings );
		if ( null === $mail ) {
			return;
		}
		$sent = (bool) wp_mail( $mail['to'], $mail['subject'], $mail['body'] );
		self::record( $action, $sent, ! empty( $new_settings['alerts'] ) );
	}

	/**
	 * The email due for this change, or null.
	 *
	 * @param string               $action Action.
	 * @param array<mixed>         $values Snippet values.
	 * @param array<string, mixed> $old    Old settings.
	 * @param array<string, mixed> $next   New settings.
	 * @return array{to: string, subject: string, body: string}|null
	 */
	private static function mail_for( string $action, array $values, array $old, array $next ): ?array {
		$login = self::login();
		switch ( $action ) {
			case 'alerts_on':
				if ( empty( $next['alerts'] ) ) {
					return null;
				}
				return self::mail( $next['alerts_to'], 'Alerts turned on', 'Change alerts are on for ' . self::site() . '; switched on by ' . $login . '.' );
			case 'alerts_off':
				if ( empty( $old['alerts'] ) ) {
					return null;
				}
				return self::mail( $old['alerts_to'], 'Alerts turned off', 'Change alerts were turned off by ' . $login . '.' );
			case 'alerts_to':
				if ( empty( $old['alerts'] ) || empty( $next['alerts'] ) ) {
					return null;
				}
				return self::mail( $old['alerts_to'], 'Alert address changed', 'Change alerts were moved to ' . $next['alerts_to'] . ' by ' . $login . '.' );
		}
		if ( empty( $next['alerts'] ) ) {
			return null;
		}
		if ( 'keep_data' === $action ) {
			return self::mail( $next['alerts_to'], '"Keep data" changed', self::keep_data_body( ! empty( $next['keep_data'] ) ) );
		}
		if ( ! in_array( $action, ChangeService::ACTIONS, true ) ) {
			return null;
		}
		$label = HistoryView::LABELS[ $action ];
		$title = (string) ( $values['title'] ?? '' );
		return self::mail( $next['alerts_to'], $label . ' "' . $title . '"', self::snippet_body( $label, $values ) );
	}

	/**
	 * One email to one address, with the site's name in the subject.
	 *
	 * @param string $to      Address.
	 * @param string $subject What changed.
	 * @param string $body    Plain text.
	 * @return array{to: string, subject: string, body: string}
	 */
	private static function mail( string $to, string $subject, string $body ): array {
		return array(
			'to'      => $to,
			'subject' => '[' . self::site() . '] Header and footer code: ' . $subject,
			'body'    => $body,
		);
	}

	/**
	 * The body of a snippet change: who, when, what, where, status, hosts, the history link. Never the code.
	 *
	 * @param string       $label  The action's label.
	 * @param array<mixed> $values Snippet values.
	 */
	private static function snippet_body( string $label, array $values ): string {
		$hosts = CodeCheck::hosts( substr( (string) ( $values['code'] ?? '' ), 0, self::HOSTS_LIMIT ) );
		$lines = array(
			'Who: ' . self::login(),
			'When: ' . self::now(),
			'Change: ' . $label,
			'Snippet: ' . (string) ( $values['title'] ?? '' ),
			'Where: ' . ( self::WHERE[ (string) ( $values['spot'] ?? '' ) ] ?? '' ),
			'Status: ' . ( 'on' === ( $values['status'] ?? '' ) ? 'On' : 'Off' ),
			$hosts ? CodeCheck::hosts_line( $hosts ) : 'Hosts named in the code: none',
			'See the history: ' . admin_url( 'options-general.php?page=performant-header-footer-code&tab=history' ),
		);
		return implode( "\n", $lines );
	}

	/**
	 * The body of a "Keep data" change.
	 *
	 * @param bool $on The new value.
	 */
	private static function keep_data_body( bool $on ): string {
		return implode(
			"\n",
			array(
				'Who: ' . self::login(),
				'When: ' . self::now(),
				'Keep snippets and history when the plugin is deleted: ' . ( $on ? 'on' : 'off' ),
			)
		);
	}

	/**
	 * Record sent or failed: one event, and the alert error in perfhfc_state while alerts are on.
	 *
	 * @param string $action    Action name only.
	 * @param bool   $sent      What wp_mail() returned.
	 * @param bool   $alerts_on Whether alerts are on after the change.
	 */
	private static function record( string $action, bool $sent, bool $alerts_on ): void {
		Events::record(
			'alert',
			array(
				'result' => $sent ? 'sent' : 'failed',
				'action' => $action,
			)
		);
		$state = get_option( 'perfhfc_state', array() );
		$state = is_array( $state ) ? $state : array();
		if ( ! $sent && $alerts_on ) {
			// The fixed reason: wp_mail_failed's message can contain the address (F5).
			$state['alert_error'] = array(
				'time'   => gmdate( 'Y-m-d H:i:s' ),
				'reason' => 'wp_mail() returned false',
			);
		} elseif ( isset( $state['alert_error'] ) ) {
			unset( $state['alert_error'] );
		} else {
			return;
		}
		if ( false === get_option( 'perfhfc_state', false ) ) {
			add_option( 'perfhfc_state', $state, '', false );
		} else {
			update_option( 'perfhfc_state', $state, false );
		}
	}

	/**
	 * The site's name as plain text.
	 */
	private static function site(): string {
		return wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
	}

	/**
	 * Who made the change.
	 */
	private static function login(): string {
		$user = wp_get_current_user();
		return $user->ID ? $user->user_login : 'WP-CLI';
	}

	/**
	 * Now, in the site's time zone and formats.
	 */
	private static function now(): string {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
	}
}
