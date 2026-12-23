<?php
/**
 * The snippet handlers on admin-post.php (SPEC §8 F1, F4; §9 form actions).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Admin;

use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\CodeCheck;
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
