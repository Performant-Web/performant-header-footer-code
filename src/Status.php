<?php
/**
 * The status header: the first matching line of SPEC §8 F6's table, for the top of our screen.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

/**
 * One job: work out which status line applies and print it as a WordPress inline notice.
 */
final class Status {

	/**
	 * WordPress's notice classes for each level (design-guidance 12 and 16).
	 */
	const CLASSES = array(
		'red'   => 'notice notice-error inline',
		'amber' => 'notice notice-warning inline',
		'green' => 'notice notice-success inline',
		'grey'  => 'notice inline',
	);

	/**
	 * The first line that applies, in F6's order.
	 *
	 * @param string                                           $table_error The error from Lifecycle::ensure(), or '' when the tables are there.
	 * @param array{on: int, off: int, on_body_open: int}|null $counts      From Snippets::counts() when the caller has them, to save the query.
	 * @return array{level: string, text: string, actions: list<array{label: string, url: string}>}
	 */
	public static function line( string $table_error = '', ?array $counts = null ): array {
		if ( '' !== $table_error ) {
			/* translators: %s: the database error. */
			return self::make( 'red', sprintf( __( "The plugin's tables could not be created: %s", 'performant-header-footer-code' ), $table_error ) );
		}
		$counts = $counts ?? Snippets::counts();
		return self::access_line( $counts['on'] )
			?? self::theme_line( $counts['on_body_open'] )
			?? self::alert_line()
			?? self::count_line( $counts );
	}

	/**
	 * The line as a WordPress inline notice. Every string is escaped.
	 *
	 * @param string                                           $table_error The error from Lifecycle::ensure(), or ''.
	 * @param array{on: int, off: int, on_body_open: int}|null $counts      From Snippets::counts(), or null to count now.
	 * @return string HTML.
	 */
	public static function render( string $table_error = '', ?array $counts = null ): string {
		$line  = self::line( $table_error, $counts );
		$links = '';
		foreach ( $line['actions'] as $action ) {
			$links .= ' <a href="' . esc_url( $action['url'] ) . '">' . esc_html( $action['label'] ) . '</a>';
		}
		return '<div class="' . esc_attr( self::CLASSES[ $line['level'] ] ) . '" role="status"><p>'
			. esc_html( $line['text'] ) . $links . '</p></div>';
	}

	/**
	 * The amber lines about who may change code: the constant, then the view-only user.
	 *
	 * @param int $on Snippets that are on.
	 * @return array{level: string, text: string, actions: list<array{label: string, url: string}>}|null
	 */
	private static function access_line( int $on ): ?array {
		if ( defined( 'DISALLOW_UNFILTERED_HTML' ) && DISALLOW_UNFILTERED_HTML ) {
			$these = sprintf(
				/* translators: %s: number of snippets that are on. */
				_n( 'The %s snippet that is on keeps printing; you can turn it off here.', 'The %s snippets that are on keep printing; you can turn them off here.', $on, 'performant-header-footer-code' ),
				number_format_i18n( $on )
			);
			return self::make( 'amber', __( "Unfiltered HTML is turned off on this site (DISALLOW_UNFILTERED_HTML), so snippets can't be added or changed.", 'performant-header-footer-code' ) . ' ' . $these );
		}
		if ( Permissions::can_view() && ! Permissions::can_edit() ) {
			return self::make( 'amber', __( 'Only a user who may post unfiltered HTML can add or change snippets. On a multisite network, that is a super admin. You can view snippets and turn them off.', 'performant-header-footer-code' ) );
		}
		return null;
	}

	/**
	 * The amber line for body_open snippets the current theme never prints.
	 *
	 * @param int $on_body_open Snippets that are on in body_open.
	 * @return array{level: string, text: string, actions: list<array{label: string, url: string}>}|null
	 */
	private static function theme_line( int $on_body_open ): ?array {
		if ( $on_body_open < 1 || ! ThemeSupport::missing() ) {
			return null;
		}
		return self::make(
			'amber',
			sprintf(
				/* translators: %s: number of snippets. */
				_n( 'Your theme doesn\'t support "Right after <body> opens", so %s snippet there isn\'t printed. Move it to the head or the footer.', 'Your theme doesn\'t support "Right after <body> opens", so %s snippets there aren\'t printed. Move them to the head or the footer.', $on_body_open, 'performant-header-footer-code' ),
				number_format_i18n( $on_body_open )
			)
		);
	}

	/**
	 * The amber line when the last change alert could not be sent (F5).
	 *
	 * @return array{level: string, text: string, actions: list<array{label: string, url: string}>}|null
	 */
	private static function alert_line(): ?array {
		if ( ! ChangeService::settings()['alerts'] ) {
			return null; // Before the state is read: neither option is autoloaded, and each read is a query.
		}
		$state = get_option( 'perfhfc_state', array() );
		if ( ! is_array( $state ) || empty( $state['alert_error'] ) ) {
			return null;
		}
		return self::make( 'amber', __( "The last change alert could not be sent: the site's email isn't working.", 'performant-header-footer-code' ) );
	}

	/**
	 * The cap, the counts, or the empty state.
	 *
	 * @param array{on: int, off: int, on_body_open: int} $counts From Snippets::counts().
	 * @return array{level: string, text: string, actions: list<array{label: string, url: string}>}
	 */
	private static function count_line( array $counts ): array {
		if ( Snippets::at_cap( $counts ) ) {
			/* translators: %s: the maximum number of snippets. */
			return self::make( 'amber', sprintf( __( '%s snippets is the limit. Raise it with the perfhfc_max_snippets filter.', 'performant-header-footer-code' ), number_format_i18n( Snippets::max() ) ) );
		}
		if ( $counts['on'] + $counts['off'] > 0 ) {
			/* translators: 1: snippets that are on, 2: snippets that are off. */
			return self::make( 'green', sprintf( __( '%1$s on, %2$s off.', 'performant-header-footer-code' ), number_format_i18n( $counts['on'] ), number_format_i18n( $counts['off'] ) ) );
		}
		$actions = array();
		if ( Permissions::can_edit() ) {
			$actions[] = array(
				'label' => __( 'Add snippet', 'performant-header-footer-code' ),
				'url'   => add_query_arg( array( 'page' => 'performant-header-footer-code', 'view' => 'add' ), admin_url( 'options-general.php' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			);
		}
		return self::make( 'grey', __( 'No snippets yet. Add your first: an analytics tag, a site verification tag or a chat widget.', 'performant-header-footer-code' ), $actions );
	}

	/**
	 * One line's array.
	 *
	 * @param string                                  $level   red, amber, green or grey.
	 * @param string                                  $text    The text, not yet escaped.
	 * @param list<array{label: string, url: string}> $actions Links shown after the text.
	 * @return array{level: string, text: string, actions: list<array{label: string, url: string}>}
	 */
	private static function make( string $level, string $text, array $actions = array() ): array {
		return array(
			'level'   => $level,
			'text'    => $text,
			'actions' => $actions,
		);
	}

	/**
	 * The diagnostics as plain text (see Diagnostics).
	 *
	 * @param string|null $table_error The tables' error when the caller already checked, '' when fine, null to check.
	 * @return string
	 */
	public static function diagnostics( ?string $table_error = null ): string {
		return Diagnostics::text( $table_error );
	}

	/**
	 * Site Health → Info: our section.
	 *
	 * @param array<string, mixed> $info Site Health's sections.
	 * @return array<string, mixed>
	 */
	public static function site_health_info( array $info ): array {
		return Diagnostics::site_health( $info );
	}

	/**
	 * The diagnostic lines, label to value.
	 *
	 * @param string|null $table_error The tables' error, '' for none, null to check.
	 * @return array<string, string>
	 */
	public static function diagnostic_fields( ?string $table_error = null ): array {
		return Diagnostics::fields( $table_error );
	}
}
