<?php
/**
 * The snippet handlers on admin-post.php (SPEC §8 F1, F4; §9 form actions).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Admin;

use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\CodeCheck;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Permissions;
use Performant\HeaderFooterCode\Snippets;

// The nonce is checked first in every handler, by check_admin_referer() in nonce().
// phpcs:disable WordPress.Security.NonceVerification

/**
 * One job: nonce, permission, checks, ChangeService, redirect. Logged-in handlers only (no nopriv hooks).
 */
final class Actions {

	const ACTIONS = array( 'save', 'on', 'off', 'delete' );

	/**
	 * Hook the four handlers.
	 */
	public static function register(): void {
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_perfhfc_' . $action, array( self::class, $action ) );
		}
		add_action( 'admin_post_perfhfc_open', array( self::class, 'open' ) );
		add_action( 'admin_post_perfhfc_alerts', array( self::class, 'alerts' ) );
		add_action( 'admin_post_perfhfc_keep_data', array( self::class, 'keep_data' ) );
	}

	/**
	 * Save: add (id 0) or edit.
	 */
	public static function save(): void {
		$id = self::id();
		self::guard( 'save', $id, false );
		$input = self::submitted();
		if ( 0 === $id && Snippets::at_cap() ) {
			self::refuse( sprintf( '%d snippets is the limit. Delete a snippet, or raise it with the perfhfc_max_snippets filter.', Snippets::max() ), $input, 0 );
		}
		$check = CodeCheck::check( $input );
		if ( ! $check['ok'] ) {
			self::refuse( $check['error'], $input, $id );
		}
		$result = 0 === $id
			? ChangeService::commit( 'added', 0, $check['values'] )
			: ChangeService::commit( 'edited', $id, $check['values'], isset( $_POST['revision'] ) ? absint( $_POST['revision'] ) : 0 );
		switch ( $result['status'] ) {
			case 'saved':
				$args = array(
					'perfhfc_msg' => 'saved',
					'perfhfc_id'  => $result['id'],
				);
				if ( $check['ignored'] ) {
					$args['perfhfc_ignored'] = implode( ',', $check['ignored'] );
				}
				self::redirect( $args );
				break;
			case 'unchanged':
				self::redirect( array( 'perfhfc_msg' => 'unchanged' ) );
				break;
			default:
				self::refuse( self::failure( $result ), $input, 'gone' === $result['status'] ? 0 : $id );
		}
	}

	/**
	 * The alert switch and address, and the offer's "No thanks" (F5).
	 */
	public static function alerts(): void {
		self::guard_setting( 'alerts' );
		if ( isset( $_POST['dismiss'] ) ) {
			self::dismiss_offer();
			self::redirect( array() );
		}
		$old = ChangeService::settings();
		$to  = isset( $_POST['alerts_to'] ) ? sanitize_email( wp_unslash( $_POST['alerts_to'] ) ) : '';
		$on  = ! empty( $_POST['alerts'] );
		if ( ! is_email( $to ) ) {
			$typed = isset( $_POST['alerts_to'] ) ? sanitize_text_field( wp_unslash( $_POST['alerts_to'] ) ) : '';
			self::stash( 'Enter a valid email address.', array( 'alerts_to' => $typed ) );
			self::redirect( array() );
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
		self::guard( $action, 0, false );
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
			self::stash( self::failure( $result ), array() );
			self::redirect( array() );
		}
		if ( ! empty( $_POST['offer'] ) ) {
			self::dismiss_offer();
		}
		if ( 'saved' === $result['status'] ) {
			self::redirect( array( 'perfhfc_msg' => $action ) );
		}
		self::redirect( array( 'perfhfc_msg' => 'unchanged' ) );
	}

	/**
	 * The offer has been answered: not a change, so no history entry and no email.
	 */
	private static function dismiss_offer(): void {
		$settings                    = ChangeService::settings();
		$settings['offer_dismissed'] = true;
		update_option( 'perfhfc_settings', $settings, false );
	}

	/**
	 * Open in the editor (a GET): fill the editor from a history entry. Writes nothing; Save does the rest.
	 */
	public static function open(): void {
		$entry = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		check_admin_referer( 'perfhfc_open_' . $entry );
		if ( ! Permissions::can_edit() ) {
			wp_die( esc_html( "You can't change snippets on this site." ), '', array( 'response' => 403 ) );
		}
		$open = History::open_values( $entry );
		if ( ! $open['ok'] ) {
			$messages = array(
				'incomplete' => "This version can't be opened: its record is incomplete.",
				'too_big'    => "This version can't be opened: its code is over the 32 KB limit.",
				'missing'    => 'This change is no longer in the history.',
			);
			self::stash( $messages[ $open['reason'] ] ?? $messages['incomplete'], array() );
			wp_safe_redirect( Screen::url( array( 'tab' => 'history' ) ) );
			exit;
		}
		$snippet = Snippets::get( (int) $open['snippet_id'] );
		$values  = $open['values'];
		$notice  = sprintf(
			'This is the version from %s (%s by %s). Nothing changes until you save.',
			HistoryView::when( $open['created_at'] ),
			strtolower( HistoryView::LABELS[ $open['action'] ] ?? $open['action'] ),
			$open['user_login']
		);
		if ( $snippet ) {
			$values += array(
				'id'       => (int) $snippet['id'],
				'revision' => (int) $snippet['revision'],
			);
			$args    = array(
				'view' => 'edit',
				'id'   => (int) $snippet['id'],
			);
		} else {
			$values = array(
				'id'       => 0,
				'revision' => 0,
				'status'   => 'off',
			) + $values;
			$args   = array( 'view' => 'add' );
		}
		set_transient(
			'perfhfc_form_' . get_current_user_id(),
			array(
				'values' => $values,
				'notice' => $notice,
			),
			60
		);
		self::redirect( $args );
	}

	/**
	 * Turn on.
	 */
	public static function on(): void {
		self::change( 'on', false );
	}

	/**
	 * Turn off (view permission is enough).
	 */
	public static function off(): void {
		self::change( 'off', true );
	}

	/**
	 * Delete.
	 */
	public static function delete(): void {
		self::change( 'deleted', false );
	}

	/**
	 * Shared on, off and delete.
	 *
	 * @param string $action     ChangeService action.
	 * @param bool   $view_only  Whether view permission is enough.
	 */
	private static function change( string $action, bool $view_only ): void {
		$id = self::id();
		self::guard( 'deleted' === $action ? 'delete' : $action, $id, $view_only );
		$result = ChangeService::commit( $action, $id );
		switch ( $result['status'] ) {
			case 'saved':
				self::redirect( array( 'perfhfc_msg' => $action ) );
				break;
			case 'already':
				self::redirect( array( 'perfhfc_msg' => 'already_' . $action ) );
				break;
			case 'gone':
				self::redirect( array( 'perfhfc_msg' => 'gone' ) );
				break;
			default:
				self::stash( self::failure( $result ), array() );
				self::redirect( array() );
		}
	}

	/**
	 * Nonce first, then permission (F4).
	 *
	 * @param string $action    Action without the prefix.
	 * @param int    $id        Snippet ID.
	 * @param bool   $view_only Whether view permission is enough.
	 */
	private static function guard( string $action, int $id, bool $view_only ): void {
		check_admin_referer( 'perfhfc_' . $action . '_' . $id );
		if ( ! ( $view_only ? Permissions::can_view() : Permissions::can_edit() ) ) {
			wp_die( esc_html( "You can't change snippets on this site." ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * The snippet ID from the request.
	 *
	 * @return int
	 */
	private static function id(): int {
		return isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	}

	/**
	 * The submitted fields, unslashed and otherwise as typed.
	 *
	 * @return array<string, mixed>
	 */
	private static function submitted(): array {
		$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the code is printed as typed; CodeCheck validates it.
		$input = array();
		foreach ( array( 'title', 'code', 'spot', 'rule', 'ids', 'audience', 'priority', 'status', 'post_types' ) as $key ) {
			if ( isset( $post[ $key ] ) ) {
				$input[ $key ] = $post[ $key ];
			}
		}
		return $input;
	}

	/**
	 * The message for a result that was not a success.
	 *
	 * @param array<string, mixed> $result From ChangeService.
	 * @return string
	 */
	private static function failure( array $result ): string {
		switch ( $result['status'] ) {
			case 'conflict':
				return sprintf( 'Someone else changed this snippet since you opened it (%s, %s). Your version is below: copy it, reload, and apply your change again.', $result['by'], $result['at'] );
			case 'gone':
				return 'This snippet was deleted since you opened it. Your version is below: copy it and add it as a new snippet.';
			case 'db_error':
				return 'The change could not be saved: ' . $result['error'];
			default:
				return "You can't change snippets on this site.";
		}
	}

	/**
	 * Keep the message and the submitted fields for the editor, and go back to it.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $input   Submitted fields.
	 * @param int                  $id      Snippet ID, 0 for the add view.
	 */
	private static function refuse( string $message, array $input, int $id ): void {
		self::stash( $message, $input );
		$args = array( 'view' => 'add' );
		if ( $id ) {
			$args = array(
				'view' => 'edit',
				'id'   => $id,
			);
		}
		self::redirect( $args );
	}

	/**
	 * Store the per-user message for the next screen load.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $values  Submitted fields.
	 */
	private static function stash( string $message, array $values ): void {
		set_transient(
			'perfhfc_form_' . get_current_user_id(),
			array(
				'values'  => $values,
				'message' => $message,
			),
			60
		);
	}

	/**
	 * Redirect to the screen and stop.
	 *
	 * @param array<string, string|int> $args Query args.
	 */
	private static function redirect( array $args ): void {
		wp_safe_redirect( Screen::url( $args ) );
		exit;
	}
}
