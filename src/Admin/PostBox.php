<?php
/**
 * The "Header and footer code" box in the post editor (SPEC §8 F10).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Admin;

use Performant\HeaderFooterCode\Permissions;
use Performant\HeaderFooterCode\Snippets;

/**
 * One job: a server-rendered meta box. No script, no style, no write; its one query runs only when the box renders.
 */
final class PostBox {

	const ID = 'perfhfc-post-box';

	/**
	 * Hook the box.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add' ), 10, 2 );
	}

	/**
	 * Add the box for a viewable type, a live post and a user who can view and edit it.
	 *
	 * @param string          $post_type Post type.
	 * @param \WP_Post|string $post      The post.
	 */
	public static function add( $post_type, $post ): void {
		if ( ! $post instanceof \WP_Post || ! is_post_type_viewable( $post_type ) || 'trash' === $post->post_status ) {
			return;
		}
		if ( ! Permissions::can_view() || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		add_meta_box( self::ID, 'Header and footer code', array( self::class, 'render' ), $post_type, 'side' );
	}

	/**
	 * Render the box.
	 *
	 * @param \WP_Post $post The post.
	 */
	public static function render( $post ): void {
		$can_edit = Permissions::can_edit();
		$total    = 0;
		$rows     = Snippets::for_post( (int) $post->ID, $total );
		if ( ! $rows ) {
			echo '<p>' . esc_html( 'No snippet is set for this page only.' ) . '</p>';
		} else {
			echo '<ul>';
			foreach ( $rows as $row ) {
				$title = esc_html( $row['title'] );
				if ( $can_edit ) {
					$title = '<a href="' . esc_url( Screen::url( array( 'view' => 'edit', 'id' => $row['id'] ) ) ) . '">' . $title . '</a>'; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				}
				echo '<li><strong>' . $title . '</strong><br>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
					. wp_kses( Screen::SPOTS[ $row['spot'] ] ?? '', array( 'code' => array() ) )
					. ' · ' . esc_html( 'on' === $row['status'] ? 'On' : 'Off' ) . '</li>';
			}
			echo '</ul>';
		}
		self::foot( $post, $can_edit, $total );
	}

	/**
	 * The link to the screen, and the button or the reason there is none.
	 *
	 * @param \WP_Post $post     The post.
	 * @param bool     $can_edit Whether the user can edit snippets.
	 * @param int      $total    Snippets in the table.
	 */
	private static function foot( $post, bool $can_edit, int $total ): void {
		echo '<p><a href="' . esc_url( Screen::url() ) . '">'
			. esc_html( 'Snippets for every page or chosen by other rules are on Settings → Header & Footer Code.' ) . '</a></p>';
		if ( ! $can_edit ) {
			echo '<p>' . esc_html( 'Only a user who may post unfiltered HTML can add or change snippets.' ) . '</p>';
		} elseif ( 'auto-draft' === $post->post_status ) {
			echo '<p>' . esc_html( 'Save this page first, then add a snippet for it.' ) . '</p>';
		} elseif ( Snippets::at_cap( array( 'on' => $total, 'off' => 0 ) ) ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			echo '<p>' . esc_html( sprintf( '%d snippets is the limit.', Snippets::max() ) ) . ' Raise it with the <code>perfhfc_max_snippets</code> filter.</p>';
		} else {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=perfhfc_new&post=' . (int) $post->ID ), 'perfhfc_new_' . (int) $post->ID );
			echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html( 'Add a snippet for this page' ) . '</a></p>';
		}
	}
}
