<?php
/**
 * Admin\Screen's History tab and its "Show the code" view (SPEC §8 F3, F6).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Admin;

use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Permissions;
use Performant\HeaderFooterCode\Snippets;

// The tab reads its filter, page and entry from the URL and writes nothing.
// phpcs:disable WordPress.Security.NonceVerification.Recommended

/**
 * One job: render the history. At most four queries of ours for the list (the page, the count, the deleted
 * snippets, the snippets list) and one for "Show the code" (SPEC §10).
 */
final class HistoryView {

	const PER_PAGE = 50;

	const COMPARE_LIMIT = 32768;

	const LABELS = array(
		'added'      => 'Added',
		'edited'     => 'Edited',
		'on'         => 'Turned on',
		'off'        => 'Turned off',
		'deleted'    => 'Deleted',
		'alerts_on'  => 'Alerts turned on',
		'alerts_off' => 'Alerts turned off',
		'alerts_to'  => 'Alert address changed',
		'keep_data'  => '"Keep data" changed',
	);

	const FOOT = 'History is kept for 365 days, 1,000 entries at most. It records changes made on this screen and with WP-CLI.';

	const EMPTY = 'No changes yet. Every change to a snippet will be listed here: who, when and what.';

	/**
	 * Render the tab: the list, or one entry's code when `entry` is set.
	 */
	public static function render(): void {
		echo '<hr class="wp-header-end">';
		echo Screen::tabs( 'history' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped there.
		echo Screen::message_notice(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		$entry = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		if ( $entry ) {
			self::render_code( $entry );
		} else {
			self::render_list();
		}
		echo '<p class="description">' . esc_html( self::FOOT ) . '</p>';
	}

	/**
	 * The filter, one page of lines and the page links.
	 */
	private static function render_list(): void {
		$filter = isset( $_GET['snippet'] ) && '' !== $_GET['snippet'] ? absint( $_GET['snippet'] ) : null;
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$total  = History::count( $filter );
		if ( 0 === $total && null === $filter ) {
			echo '<p>' . esc_html( self::EMPTY ) . '</p>';
			return;
		}
		self::filter_form( $filter );
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( 'When', 'Who', 'Action', 'Snippet', 'Fields changed' ) as $column ) {
			echo '<th scope="col">' . esc_html( $column ) . '</th>';
		}
		echo '<th scope="col"><span class="screen-reader-text">Code</span></th></tr></thead><tbody>';
		foreach ( History::list( $filter, $page, self::PER_PAGE ) as $entry ) {
			self::line( $entry );
		}
		echo '</tbody></table>';
		self::pages( $filter, $page, (int) ceil( $total / self::PER_PAGE ) );
	}

	/**
	 * The snippet filter: All, every snippet by title, then every deleted snippet with entries.
	 *
	 * @param int|null $current The filtered snippet, or null.
	 */
	private static function filter_form( ?int $current ): void {
		$choices = array( '' => 'All snippets' );
		foreach ( Snippets::list() as $snippet ) {
			$choices[ (int) $snippet['id'] ] = (string) $snippet['title'];
		}
		$choices += History::snippet_choices();
		echo '<form method="get" action="' . esc_url( admin_url( 'options-general.php' ) ) . '" class="tablenav top">';
		echo '<input type="hidden" name="page" value="' . esc_attr( Screen::SLUG ) . '"><input type="hidden" name="tab" value="history">';
		echo '<label for="perfhfc-snippet" class="screen-reader-text">Snippet</label><select id="perfhfc-snippet" name="snippet">';
		foreach ( $choices as $key => $label ) {
			echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( (string) $current, (string) $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <button type="submit" class="button">Filter</button></form>';
	}

	/**
	 * One line: time, who, action, title, fields and "Show the code" where offered.
	 *
	 * @param array<string, string|null> $entry From History::list().
	 */
	private static function line( array $entry ): void {
		$action = (string) $entry['action'];
		$code   = self::offers_code( $entry )
			? '<a href="' . esc_url( self::url( array( 'entry' => (int) $entry['id'] ) ) ) . '">Show the code</a>'
			: '';
		if ( Permissions::can_edit() && in_array( $action, array( 'added', 'edited', 'on', 'off', 'deleted' ), true ) ) {
			$id    = (int) $entry['id'];
			$open  = wp_nonce_url( admin_url( 'admin-post.php?action=perfhfc_open&entry=' . $id ), 'perfhfc_open_' . $id );
			$code .= ( '' === $code ? '' : ' | ' ) . '<a href="' . esc_url( $open ) . '">Open in the editor</a>';
		}
		echo '<tr><td>' . esc_html( self::when( (string) $entry['created_at'] ) ) . '</td>';
		echo '<td>' . esc_html( (string) $entry['user_login'] ) . '</td>';
		echo '<td class="perfhfc-action">' . esc_html( self::LABELS[ $action ] ?? $action ) . '</td>';
		echo '<td>' . esc_html( History::title( $entry ) ) . '</td>';
		echo '<td>' . esc_html( (string) $entry['fields'] ) . '</td>';
		echo '<td>' . $code . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/**
	 * WordPress's page links, keeping the filter.
	 *
	 * @param int|null $filter Snippet filter.
	 * @param int      $page   Current page.
	 * @param int      $pages  Number of pages.
	 */
	private static function pages( ?int $filter, int $page, int $pages ): void {
		if ( $pages < 2 ) {
			return;
		}
		$links = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%', self::url( null === $filter ? array() : array( 'snippet' => $filter ) ) ),
				'format'  => '',
				'current' => $page,
				'total'   => $pages,
			)
		);
		echo '<div class="tablenav bottom"><div class="tablenav-pages">' . wp_kses_post( (string) $links ) . '</div></div>';
	}

	/**
	 * "Show the code": the before and after code side by side, or each side's size and first 32 KB.
	 *
	 * @param int $id Entry ID.
	 */
	private static function render_code( int $id ): void {
		$back  = '<p><a href="' . esc_url( self::url() ) . '">Back to the history</a></p>';
		$entry = History::get( $id );
		if ( ! $entry ) {
			echo Screen::notice( 'warning', '<p>' . esc_html( 'This change is no longer in the history.' ) . '</p>' ) . $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
			return;
		}
		$action = (string) $entry['action'];
		echo '<h2>' . esc_html( ( self::LABELS[ $action ] ?? $action ) . ': ' . History::title( $entry ) ) . '</h2>';
		echo '<p>' . esc_html( self::when( (string) $entry['created_at'] ) . ' by ' . $entry['user_login'] ) . '</p>';
		if ( ! self::offers_code( $entry ) ) {
			echo '<p>' . esc_html( 'This change has no code to show.' ) . '</p>' . $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		$before = self::code( $entry['before'] );
		$after  = self::code( $entry['after'] );
		if ( strlen( $before ) <= self::COMPARE_LIMIT && strlen( $after ) <= self::COMPARE_LIMIT ) {
			$diff = wp_text_diff(
				$before,
				$after,
				array(
					'title_left'      => 'Before',
					'title_right'     => 'After',
					'show_split_view' => true,
				)
			);
			// wp_text_diff() escapes every line it prints.
			echo '' === $diff ? '<p>' . esc_html( 'No difference in the code.' ) . '</p>' : $diff; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			self::sizes( $before, $after );
		}
		echo $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/**
	 * Code too long to compare (Must never 8): each side's size and its first 32 KB, read-only.
	 *
	 * @param string $before Before code.
	 * @param string $after  After code.
	 */
	private static function sizes( string $before, string $after ): void {
		echo '<p>' . esc_html( 'This code is over 32 KB, so it is not compared. The first 32 KB of each side:' ) . '</p>';
		foreach ( array( array( 'Before', $before ), array( 'After', $after ) ) as list( $side, $code ) ) {
			$heading = sprintf( '%s: %s KB', $side, number_format_i18n( (int) ceil( strlen( $code ) / 1024 ) ) );
			$first   = function_exists( 'mb_strcut' ) ? mb_strcut( $code, 0, self::COMPARE_LIMIT, 'UTF-8' ) : substr( $code, 0, self::COMPARE_LIMIT );
			echo '<h3>' . esc_html( $heading ) . '</h3>';
			echo '<textarea class="large-text code" rows="12" readonly aria-label="' . esc_attr( $heading ) . '">' . esc_textarea( wp_check_invalid_utf8( $first, true ) ) . '</textarea>';
		}
	}

	/**
	 * Whether "Show the code" is offered: added, deleted, and edits that changed the code. `on` and `off`
	 * entries keep only `status` as `before`, so a comparison would show the whole code as new.
	 *
	 * @param array<string, string|null> $entry Entry.
	 * @return bool
	 */
	private static function offers_code( array $entry ): bool {
		$action = (string) $entry['action'];
		if ( 'edited' === $action ) {
			return in_array( 'code', explode( ',', (string) $entry['fields'] ), true );
		}
		return in_array( $action, array( 'added', 'deleted' ), true );
	}

	/**
	 * The `code` in a stored side; '' when the side is empty or unreadable.
	 *
	 * @param string|null $json Stored JSON.
	 * @return string
	 */
	private static function code( ?string $json ): string {
		$values = History::side( $json );
		return isset( $values['code'] ) && is_scalar( $values['code'] ) ? (string) $values['code'] : '';
	}

	/**
	 * The History tab's URL with extra query args.
	 *
	 * @param array<string, int> $extra Query args.
	 * @return string
	 */
	private static function url( array $extra = array() ): string {
		return Screen::url( array( 'tab' => 'history' ) + $extra );
	}

	/**
	 * A stored UTC time in the site's time zone and formats.
	 *
	 * @param string $created_at DATETIME in UTC.
	 * @return string
	 */
	public static function when( string $created_at ): string {
		$time = strtotime( $created_at . ' UTC' );
		return false === $time ? $created_at : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}
}
