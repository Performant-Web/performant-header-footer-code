<?php
/**
 * Admin\Screen's Snippets list (SPEC §8 F1, F6).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Admin;

use Performant\HeaderFooterCode\CodeCheck;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Permissions;
use Performant\HeaderFooterCode\Snippets;

/**
 * One job: the list table, its filters, row buttons and empty state. At most a handful of queries for any
 * number of rows (SPEC §10): counts, the list, the newest history entries, the posts the ID rules name.
 */
final class ListView {

	/**
	 * Render the list.
	 *
	 * @param string|null $status 'on', 'off' or null for All.
	 */
	public static function render( ?string $status ): void {
		$can_edit = Permissions::can_edit();
		if ( $can_edit ) {
			echo ' <a href="' . esc_url( Screen::url( array( 'view' => 'add' ) ) ) . '" class="page-title-action">Add snippet</a>';
		}
		echo '<hr class="wp-header-end">';
		echo Screen::tabs( 'snippets' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped there.
		echo Screen::message_notice(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		$counts = Snippets::counts();
		if ( 0 === $counts['on'] + $counts['off'] ) {
			echo '<p>' . esc_html( 'No snippets yet. Add your first: an analytics tag, a site verification tag or a chat widget.' ) . '</p>';
			if ( $can_edit ) {
				echo '<p><a href="' . esc_url( Screen::url( array( 'view' => 'add' ) ) ) . '" class="button button-primary">Add snippet</a></p>';
			}
			return;
		}
		self::filters( $status, $counts );
		$rows   = Snippets::list( $status );
		$latest = History::latest_for( array_column( $rows, 'id' ) );
		$live   = self::live_ids( $rows );
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( 'Title', 'Where', 'Pages', 'Visitors', 'Order', 'Status', 'Hosts', 'Last changed' ) as $column ) {
			echo '<th scope="col">' . esc_html( $column ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			self::row( $row, $latest[ $row['id'] ] ?? null, $live, $can_edit );
		}
		echo '</tbody></table>';
	}

	/**
	 * All (n) | On (n) | Off (n).
	 *
	 * @param string|null        $status Current filter.
	 * @param array<string, int> $counts From Snippets::counts().
	 */
	private static function filters( ?string $status, array $counts ): void {
		$links = array(
			''    => array( 'All', $counts['on'] + $counts['off'] ),
			'on'  => array( 'On', $counts['on'] ),
			'off' => array( 'Off', $counts['off'] ),
		);
		$items = array();
		foreach ( $links as $key => $link ) {
			$url     = Screen::url( '' === $key ? array() : array( 'status' => $key ) );
			$current = (string) $status === $key ? ' class="current" aria-current="page"' : '';
			$items[] = '<li><a href="' . esc_url( $url ) . '"' . $current . '>' . esc_html( $link[0] ) . ' <span class="count">(' . esc_html( (string) $link[1] ) . ')</span></a>';
		}
		echo '<ul class="subsubsub">' . implode( ' | </li>', $items ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/**
	 * One table row.
	 *
	 * @param array<string, mixed>                               $row      Snippet.
	 * @param array{user_login: string, created_at: string}|null $latest   Newest history entry.
	 * @param array<int, true>                                   $live     IDs of posts that exist and are not trashed.
	 * @param bool                                               $can_edit Whether the user can edit.
	 */
	private static function row( array $row, ?array $latest, array $live, bool $can_edit ): void {
		$code  = (string) $row['code'];
		$hosts = CodeCheck::hosts_line( CodeCheck::hosts( $code ) );
		echo '<tr><td>' . self::title_cell( $row, $can_edit ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped there.
		echo '<td>' . wp_kses( Screen::SPOTS[ $row['spot'] ] ?? '', array( 'code' => array() ) ) . '</td>';
		echo '<td>' . esc_html( self::pages( $row, $live ) ) . '</td>';
		echo '<td>' . esc_html( 'logged_out' === $row['audience'] ? 'Logged-out visitors' : 'Everyone' ) . '</td>';
		echo '<td>' . esc_html( (string) $row['priority'] ) . '</td>';
		echo '<td>' . esc_html( 'on' === $row['status'] ? 'On' : 'Off' ) . '</td>';
		echo '<td>' . esc_html( '' === $hosts ? 'None' : $hosts ) . '</td>';
		echo '<td>' . esc_html( self::last_changed( $latest ) ) . '</td></tr>';
	}

	/**
	 * The title, its warnings and its buttons.
	 *
	 * @param array<string, mixed> $row      Snippet.
	 * @param bool                 $can_edit Whether the user can edit.
	 * @return string HTML.
	 */
	private static function title_cell( array $row, bool $can_edit ): string {
		$id    = (int) $row['id'];
		$title = esc_html( (string) $row['title'] );
		$out   = $can_edit && ! $row['too_big']
			? '<strong><a href="' . esc_url( Screen::url( self::view_args( 'edit', $id ) ) ) . '">' . $title . '</a></strong>'
			: '<strong>' . $title . '</strong>';
		if ( $row['too_big'] ) {
			$kb   = (int) ceil( $row['code_bytes'] / 1024 );
			$out .= '<p>' . esc_html( sprintf( "This code is %d KB, over the 32 KB limit, and can't be edited here. Turn it off or delete it.", $kb ) ) . '</p>';
		} else {
			foreach ( CodeCheck::warnings( (string) $row['code'] ) as $warning ) {
				$out .= '<p class="description">' . esc_html( $warning ) . '</p>';
			}
		}
		$buttons = array();
		if ( 'on' === $row['status'] ) {
			$buttons[] = Screen::button_form( 'off', $id, 'Turn off' );
		} elseif ( $can_edit ) {
			$buttons[] = Screen::button_form( 'on', $id, 'Turn on' );
		}
		if ( $can_edit ) {
			$buttons[] = '<a class="button button-small" href="' . esc_url( Screen::url( self::view_args( 'delete', $id ) ) ) . '">Delete</a>';
		}
		return $out . '<div>' . implode( ' ', $buttons ) . '</div>';
	}

	/**
	 * Query args for a snippet's view.
	 *
	 * @param string $view edit or delete.
	 * @param int    $id   Snippet ID.
	 * @return array<string, string|int>
	 */
	private static function view_args( string $view, int $id ): array {
		return array(
			'view' => $view,
			'id'   => $id,
		);
	}

	/**
	 * The Pages column in words.
	 *
	 * @param array<string, mixed> $row  Snippet.
	 * @param array<int, true>     $live Live post IDs.
	 * @return string
	 */
	private static function pages( array $row, array $live ): string {
		$values = self::values( $row );
		switch ( $row['rule'] ) {
			case 'front_page':
				return 'Home page';
			case 'only_ids':
				return sprintf( 'Only %d pages', count( array_intersect_key( array_flip( array_map( 'intval', $values ) ), $live ) ) );
			case 'except_ids':
				return sprintf( 'All but %d pages', count( array_intersect_key( array_flip( array_map( 'intval', $values ) ), $live ) ) );
			case 'post_types':
				return self::join( array_map( array( self::class, 'type_label' ), $values ) );
			default:
				return 'Everywhere';
		}
	}

	/**
	 * A post type's plural label, or its name when it is not registered.
	 *
	 * @param string $type Post type.
	 * @return string
	 */
	private static function type_label( string $type ): string {
		$object = get_post_type_object( $type );
		return $object ? (string) $object->labels->name : $type;
	}

	/**
	 * "A", "A and B", "A, B and C".
	 *
	 * @param string[] $items Items.
	 * @return string
	 */
	private static function join( array $items ): string {
		$last = array_pop( $items );
		return $items ? implode( ', ', $items ) . ' and ' . $last : (string) $last;
	}

	/**
	 * The IDs the ID rules name that are still posts not in the trash, in one query for all rows.
	 *
	 * @param list<array<string, mixed>> $rows Snippets.
	 * @return array<int, true>
	 */
	private static function live_ids( array $rows ): array {
		$ids = array();
		foreach ( $rows as $row ) {
			if ( in_array( $row['rule'], array( 'only_ids', 'except_ids' ), true ) ) {
				$ids = array_merge( $ids, array_map( 'intval', self::values( $row ) ) );
			}
		}
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$found = get_posts(
			array(
				'post__in'               => $ids,
				'post_type'              => 'any',
				'post_status'            => 'any',
				'fields'                 => 'ids',
				'posts_per_page'         => count( $ids ),
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		return array_fill_keys( array_map( 'intval', $found ), true );
	}

	/**
	 * The rule's values as a list.
	 *
	 * @param array<string, mixed> $row Snippet.
	 * @return string[]
	 */
	private static function values( array $row ): array {
		$values = (string) $row['rule_values'];
		return '' === $values ? array() : explode( ',', $values );
	}

	/**
	 * "<time> by <login>", or "—".
	 *
	 * @param array{user_login: string, created_at: string}|null $latest Newest history entry.
	 * @return string
	 */
	private static function last_changed( ?array $latest ): string {
		if ( ! $latest ) {
			return '—';
		}
		$time = (int) strtotime( $latest['created_at'] . ' UTC' );
		$when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
		return $when . ' by ' . $latest['user_login'];
	}
}
