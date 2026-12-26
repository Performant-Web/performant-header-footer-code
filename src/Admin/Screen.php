<?php
/**
 * Settings → Header & Footer Code: the Snippets and History tabs, the editor and the delete confirmation (SPEC §8 F1, F3, F6).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Admin;

use Performant\HeaderFooterCode\CodeCheck;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Permissions;
use Performant\HeaderFooterCode\Snippets;
use Performant\HeaderFooterCode\Status;

// The screen reads its view from the URL; every write is a nonce-checked form posted to admin-post.php (Admin\Actions).
// phpcs:disable WordPress.Security.NonceVerification.Recommended

/**
 * One job: render our screen. It writes nothing; the forms post to Admin\Actions.
 */
final class Screen {

	const SLUG = 'performant-header-footer-code';

	const SPOTS = array(
		'head'      => 'In <code>&lt;head&gt;</code>',
		'body_open' => 'Right after <code>&lt;body&gt;</code> opens',
		'footer'    => 'Before <code>&lt;/body&gt;</code>',
	);

	/*
	 * Starts the code editor. In it, Tab indents; Escape then Tab (or Shift+Tab) leaves it, but only through
	 * onTabNext and onTabPrevious, which wp.codeEditor leaves empty: without them the field is a keyboard trap
	 * (WCAG 2.1.2, #100). They move the focus to the form control after or before the editor. The editable
	 * area is also given the field's name and the trust line, which it doesn't get from the label (#100).
	 */
	const EDITOR_JS = 'jQuery( function () {
	var settings = %s;
	function leave( cm, next ) {
		var wrap = cm.getWrapperElement(), form = wrap.closest( "form" ), found = null;
		Array.prototype.forEach.call( form.querySelectorAll( "a[href], button, input, select, textarea" ), function ( el ) {
			var after = wrap.compareDocumentPosition( el ) & Node.DOCUMENT_POSITION_FOLLOWING;
			if ( el.disabled || el.type === "hidden" || el.tabIndex < 0 || el.offsetParent === null || wrap.contains( el ) ) {
				return;
			}
			if ( next ? ( after && ! found ) : ! after ) {
				found = el;
			}
		} );
		if ( found ) {
			found.focus();
		}
	}
	settings.onTabNext = function ( cm ) { leave( cm, true ); };
	settings.onTabPrevious = function ( cm ) { leave( cm, false ); };
	var area = wp.codeEditor.initialize( "perfhfc-code", settings ).codemirror.getInputField();
	area.setAttribute( "role", "textbox" );
	area.setAttribute( "aria-multiline", "true" );
	area.setAttribute( "aria-label", "Code" );
	area.setAttribute( "aria-describedby", "perfhfc-trust" );
} );';

	const MESSAGES = array(
		'saved'        => 'Snippet saved.',
		'unchanged'    => 'No changes to save.',
		'on'           => 'Snippet turned on.',
		'off'          => 'Snippet turned off.',
		'already_on'   => 'This snippet is already on.',
		'already_off'  => 'This snippet is already off.',
		'deleted'      => 'Snippet deleted.',
		'gone'         => 'This snippet no longer exists.',
		'alerts_on'    => 'Change alerts are on.',
		'alerts_off'   => 'Change alerts are off.',
		'alerts_to'    => 'Alert address saved.',
		'keep_data'    => 'Saved.',
		'no_post'      => 'This post no longer exists.',
		'not_viewable' => "This post type isn't shown on the site, so snippets can't be added for it.",
	);

	const TRUST = "Only add code from a source you trust. It runs in every visitor's browser on the pages you choose.";

	/**
	 * The tables' error from the last load, or ''.
	 *
	 * @var string
	 */
	private static string $table_error = '';

	/**
	 * The fields a refused form submitted, for the form to show again.
	 *
	 * @var array<string, mixed>
	 */
	private static array $kept = array();

	/**
	 * What a refused form submitted (read once, with the message).
	 *
	 * @return array<string, mixed>
	 */
	public static function kept(): array {
		return self::$kept;
	}

	/**
	 * Hook the menu entry (admin only).
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
	}

	/**
	 * The one Settings submenu (STANDARDS N2).
	 */
	public static function add_menu(): void {
		$hook = add_options_page( 'Header & Footer Code', 'Header & Footer Code', Permissions::screen_capability(), self::SLUG, array( self::class, 'render' ) );
		if ( $hook ) {
			add_action( 'load-' . $hook, array( self::class, 'load' ) );
		}
	}

	/**
	 * Before output: make sure the tables are there, and load the code editor on the editor view only.
	 */
	public static function load(): void {
		if ( ! Permissions::can_open_screen() ) {
			return;
		}
		Lifecycle::ensure_site();
		self::$table_error = Lifecycle::verify();
		if ( '' !== self::$table_error ) {
			self::$table_error = Lifecycle::ensure();
		}
		if ( in_array( self::view(), array( 'add', 'edit' ), true ) && Permissions::can_edit() ) {
			$settings = wp_enqueue_code_editor( array( 'type' => 'text/html' ) );
			if ( false !== $settings ) {
				wp_add_inline_script( 'code-editor', sprintf( self::EDITOR_JS, wp_json_encode( $settings ) ) );
			}
		}
	}

	/**
	 * The page callback.
	 */
	public static function render(): void {
		if ( ! Permissions::can_open_screen() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.' ), 403 ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own text.
		}
		echo '<div class="wrap"><h1 class="wp-heading-inline">Header &amp; Footer Code</h1>';
		if ( '' !== self::$table_error ) {
			echo Status::render( self::$table_error ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Status::render() escapes.
			return;
		}
		$view = self::view();
		if ( in_array( $view, array( 'add', 'edit', 'delete' ), true ) && ! Permissions::can_edit() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.' ), 403 ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
		}
		if ( 'add' === $view || 'edit' === $view ) {
			echo '<hr class="wp-header-end">';
			Editor::render( 'edit' === $view ? self::id() : 0 );
		} elseif ( 'delete' === $view ) {
			echo '<hr class="wp-header-end">';
			self::render_delete( self::id() );
		} elseif ( 'history' === self::tab() ) {
			HistoryView::render();
		} else {
			ListView::render( self::status_filter() );
		}
		echo '</div>';
	}

	/**
	 * The top of both tabs: the status header (F6), the tabs, then the message an action redirected back with.
	 *
	 * @param string                                           $current snippets or history.
	 * @param array{on: int, off: int, on_body_open: int}|null $counts  Snippets::counts() when the caller has them.
	 * @return string HTML.
	 */
	public static function header( string $current, ?array $counts = null ): string {
		return '<hr class="wp-header-end">' . Status::render( '', $counts ) . self::tabs( $current ) . self::message_notice();
	}

	/**
	 * The two tabs, Snippets and History (F6).
	 *
	 * @param string $current snippets or history.
	 * @return string HTML.
	 */
	public static function tabs( string $current ): string {
		$out  = '<nav class="nav-tab-wrapper" aria-label="' . esc_attr( 'Header & Footer Code' ) . '">';
		$tabs = array(
			'snippets' => 'Snippets',
			'history'  => 'History',
		);
		foreach ( $tabs as $tab => $label ) {
			$url   = self::url( 'history' === $tab ? array( 'tab' => 'history' ) : array() );
			$attrs = $current === $tab ? ' nav-tab-active" aria-current="page' : '';
			$out  .= '<a href="' . esc_url( $url ) . '" class="nav-tab' . $attrs . '">' . esc_html( $label ) . '</a>';
		}
		return $out . '</nav>';
	}

	/**
	 * The screen's URL with extra query args.
	 *
	 * @param array<string, string|int> $args Query args.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'options-general.php?page=' . self::SLUG ) );
	}

	/**
	 * A one-button POST form to admin-post.php.
	 *
	 * @param string $action  Action name without the prefix, e.g. 'on'.
	 * @param int    $id      Snippet ID.
	 * @param string $label   Button text.
	 * @param string $classes Button classes.
	 * @return string HTML.
	 */
	public static function button_form( string $action, int $id, string $label, string $classes = 'button button-small' ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">'
			. '<input type="hidden" name="action" value="' . esc_attr( 'perfhfc_' . $action ) . '">'
			. '<input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">'
			. wp_nonce_field( 'perfhfc_' . $action . '_' . $id, '_wpnonce', true, false )
			. '<button type="submit" class="' . esc_attr( $classes ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * A notice on our screen only (CORE C3).
	 *
	 * @param string $type  success, error, warning or info.
	 * @param string $inner Escaped HTML.
	 * @return string HTML.
	 */
	public static function notice( string $type, string $inner ): string {
		return '<div class="notice notice-' . esc_attr( $type ) . '" data-perfhfc-notice>' . $inner . '</div>';
	}

	/**
	 * The success notice our actions redirect back with, or ''.
	 *
	 * @return string HTML.
	 */
	public static function message_notice(): string {
		$failed = get_transient( 'perfhfc_form_' . get_current_user_id() );
		if ( is_array( $failed ) && isset( $failed['message'] ) ) {
			delete_transient( 'perfhfc_form_' . get_current_user_id() );
			self::$kept = is_array( $failed['values'] ?? null ) ? $failed['values'] : array();
			return self::notice( 'error', '<p>' . esc_html( (string) $failed['message'] ) . '</p>' );
		}
		$key = isset( $_GET['perfhfc_msg'] ) ? sanitize_key( wp_unslash( $_GET['perfhfc_msg'] ) ) : '';
		if ( 'imported' === $key && isset( $_GET['perfhfc_n'] ) ) {
			return self::notice( 'success', '<p>' . esc_html( sprintf( 'Imported %d snippets. They are all off: check each one, then turn it on.', absint( $_GET['perfhfc_n'] ) ) ) . '</p>' );
		}
		if ( ! isset( self::MESSAGES[ $key ] ) ) {
			return '';
		}
		$inner = '<p>' . esc_html( self::MESSAGES[ $key ] ) . '</p>';
		if ( 'saved' === $key ) {
			$inner .= self::saved_details();
		}
		return self::notice( 'gone' === $key ? 'warning' : 'success', $inner );
	}

	/**
	 * After a save: the snippet's warnings, its hosts line and what was ignored.
	 *
	 * @return string HTML.
	 */
	private static function saved_details(): string {
		$out     = '';
		$snippet = isset( $_GET['perfhfc_id'] ) ? Snippets::get( absint( $_GET['perfhfc_id'] ) ) : null;
		if ( $snippet ) {
			foreach ( CodeCheck::warnings( (string) $snippet['code'] ) as $warning ) {
				$out .= '<p>' . esc_html( $warning ) . '</p>';
			}
			$hosts = CodeCheck::hosts_line( CodeCheck::hosts( (string) $snippet['code'] ) );
			$out  .= '' === $hosts ? '' : '<p>' . esc_html( $hosts ) . '</p>';
		}
		$ignored = isset( $_GET['perfhfc_ignored'] ) ? (string) preg_replace( '/[^A-Za-z0-9,]/', '', (string) wp_unslash( $_GET['perfhfc_ignored'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by the pattern.
		$ignored = substr( $ignored, 0, 200 );
		return $out . ( '' === $ignored ? '' : '<p>' . esc_html( 'Ignored: ' . str_replace( ',', ', ', $ignored ) ) . '</p>' );
	}

	/**
	 * The delete confirmation, server-rendered so it works without JavaScript.
	 *
	 * @param int $id Snippet ID.
	 */
	private static function render_delete( int $id ): void {
		$snippet = Snippets::get( $id );
		if ( ! $snippet ) {
			echo self::notice( 'warning', '<p>' . esc_html( self::MESSAGES['gone'] ) . '</p>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		echo '<h2>' . esc_html( (string) $snippet['title'] ) . '</h2>';
		echo '<p>' . esc_html( 'Delete this snippet? It stops printing now. Its last version stays in the History tab for up to 365 days (the newest 1,000 changes are kept).' ) . '</p><p>';
		echo self::button_form( 'delete', $id, 'Delete', 'button button-primary' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo ' <a class="button" href="' . esc_url( self::url() ) . '">Cancel</a></p>';
	}

	/**
	 * The view query arg.
	 *
	 * @return string
	 */
	private static function view(): string {
		return isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
	}

	/**
	 * The tab query arg.
	 *
	 * @return string
	 */
	private static function tab(): string {
		return isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
	}

	/**
	 * The id query arg.
	 *
	 * @return int
	 */
	private static function id(): int {
		return isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	}

	/**
	 * The status filter, or null for All.
	 *
	 * @return string|null
	 */
	private static function status_filter(): ?string {
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		return in_array( $status, array( 'on', 'off' ), true ) ? $status : null;
	}
}
