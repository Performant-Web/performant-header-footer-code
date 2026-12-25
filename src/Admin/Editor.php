<?php
/**
 * Admin\Screen's editor view: add and edit a snippet (SPEC §8 F1).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Admin;

use Performant\HeaderFooterCode\Snippets;

/**
 * One job: the server-rendered snippet form. Every field shows without JavaScript; it posts to perfhfc_save.
 */
final class Editor {

	const RULES = array(
		'everywhere' => 'Everywhere',
		'front_page' => 'Home page',
		'only_ids'   => 'Only these pages (IDs)',
		'except_ids' => 'All but these pages (IDs)',
		'post_types' => 'These post types',
		'terms'      => 'Posts and archives of chosen categories, tags or other terms',
		'archives'   => 'Archive pages',
		'urls'       => 'Only these addresses',
		'latest'     => 'Only the newest posts',
	);

	const ARCHIVE_KINDS = array(
		'taxonomy'  => 'Category, tag and other term archives',
		'author'    => 'Author archives',
		'date'      => 'Date archives',
		'post_type' => 'Post type archives',
	);

	const MAX_TAXONOMIES = 10;
	const MAX_TERMS      = 200;

	const AUDIENCES = array(
		'everyone'   => 'Everyone',
		'logged_out' => 'Logged-out visitors',
	);

	/**
	 * Render the add (id 0) or edit view.
	 *
	 * @param int $id Snippet ID, or 0 to add.
	 */
	public static function render( int $id ): void {
		$refused = self::refused();
		if ( $refused && '' !== $refused['notice'] ) {
			echo Screen::notice( 'info', '<p>' . esc_html( $refused['notice'] ) . '</p>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( $refused && '' !== $refused['message'] ) {
			echo Screen::notice( 'error', '<p>' . esc_html( $refused['message'] ) . '</p>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		$snippet = $id ? Snippets::get( $id ) : null;
		if ( $id && ! $snippet ) {
			echo Screen::notice( 'warning', '<p>' . esc_html( Screen::MESSAGES['gone'] ) . '</p>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		if ( $snippet && $snippet['too_big'] ) {
			echo '<p>' . esc_html( sprintf( "This code is %d KB, over the 32 KB limit, and can't be edited here. Turn it off or delete it.", (int) ceil( $snippet['code_bytes'] / 1024 ) ) ) . '</p>';
			return;
		}
		if ( ! $id && Snippets::at_cap() ) {
			echo '<p>' . esc_html( sprintf( '%d snippets is the limit.', Snippets::max() ) ) . ' Raise it with the <code>perfhfc_max_snippets</code> filter.</p>';
			return;
		}
		$revision = $snippet ? (int) $snippet['revision'] : 0;
		$values   = $snippet ? self::from_row( $snippet ) : self::defaults();
		if ( $refused ) {
			$given = $refused['values'];
			if ( isset( $given['rule_values'] ) || isset( $given['revision'] ) ) {
				// Opened from the history: stored shape, at the revision the snippet has now.
				$revision = (int) ( $given['revision'] ?? $revision );
				$given    = self::from_row( $given + array( 'rule_values' => '' ) + self::defaults() );
			}
			$values = array_merge( self::defaults(), $given );
		}
		self::form( $id, $revision, $values );
	}

	/**
	 * The refused save Admin\Actions left for this user, read once.
	 *
	 * @return array{values: array<string, mixed>, message: string, notice: string}|null
	 */
	private static function refused(): ?array {
		$key  = 'perfhfc_form_' . get_current_user_id();
		$form = get_transient( $key );
		if ( ! is_array( $form ) ) {
			return null;
		}
		delete_transient( $key );
		return array(
			'values'  => is_array( $form['values'] ?? null ) ? $form['values'] : array(),
			'message' => (string) ( $form['message'] ?? '' ),
			'notice'  => (string) ( $form['notice'] ?? '' ),
		);
	}

	/**
	 * A new snippet's values.
	 *
	 * @return array<string, mixed>
	 */
	private static function defaults(): array {
		return array(
			'title'      => '',
			'code'       => '',
			'spot'       => 'head',
			'rule'       => 'everywhere',
			'ids'        => '',
			'post_types' => array(),
			'terms'      => array(),
			'archives'   => array(),
			'urls'       => '',
			'latest'     => 5,
			'audience'   => 'everyone',
			'priority'   => 10,
			'status'     => 'on',
		);
	}

	/**
	 * The form values of a stored snippet.
	 *
	 * @param array<string, mixed> $row Snippet.
	 * @return array<string, mixed>
	 */
	private static function from_row( array $row ): array {
		$values = (string) $row['rule_values'];
		return array(
			'title'      => $row['title'],
			'code'       => $row['code'],
			'spot'       => $row['spot'],
			'rule'       => $row['rule'],
			'ids'        => in_array( $row['rule'], array( 'only_ids', 'except_ids' ), true ) ? $values : '',
			'post_types' => 'post_types' === $row['rule'] && '' !== $values ? explode( ',', $values ) : array(),
			'terms'      => 'terms' === $row['rule'] && '' !== $values ? explode( ',', $values ) : array(),
			'archives'   => 'archives' === $row['rule'] && '' !== $values ? explode( ',', $values ) : array(),
			'urls'       => 'urls' === $row['rule'] ? $values : '',
			'latest'     => 'latest' === $row['rule'] ? $values : 5,
			'audience'   => $row['audience'],
			'priority'   => $row['priority'],
			'status'     => $row['status'],
		);
	}

	/**
	 * The form.
	 *
	 * @param int                  $id       Snippet ID or 0.
	 * @param int                  $revision The revision the form was loaded at.
	 * @param array<string, mixed> $v        Field values.
	 */
	private static function form( int $id, int $revision, array $v ): void {
		echo '<h2>' . esc_html( $id ? 'Edit snippet' : 'Add snippet' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="perfhfc_save"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
		echo '<input type="hidden" name="revision" value="' . esc_attr( (string) $revision ) . '">';
		wp_nonce_field( 'perfhfc_save_' . $id );
		echo '<table class="form-table" role="presentation"><tbody>';
		self::field( 'perfhfc-title', 'Title', '<input type="text" class="regular-text" id="perfhfc-title" name="title" maxlength="100" value="' . esc_attr( (string) $v['title'] ) . '">' );
		self::field(
			'perfhfc-code',
			'Code',
			'<p id="perfhfc-trust">' . esc_html( Screen::TRUST ) . '</p>'
			. '<textarea id="perfhfc-code" name="code" class="large-text code" rows="12" aria-describedby="perfhfc-trust">' . esc_textarea( (string) $v['code'] ) . '</textarea>'
		);
		self::field( '', 'Where', self::radios( 'spot', array_map( 'wp_strip_all_tags', Screen::SPOTS ), (string) $v['spot'] ) );
		self::field(
			'',
			'Pages',
			self::radios( 'rule', self::RULES, (string) $v['rule'] )
			. '<p><label for="perfhfc-ids">Page IDs, separated by commas</label><br><input type="text" class="regular-text" id="perfhfc-ids" name="ids" value="' . esc_attr( (string) $v['ids'] ) . '"></p>'
			. self::post_types( (array) $v['post_types'] )
			. self::terms( (array) $v['terms'] )
			. self::archives( (array) $v['archives'] )
			. '<p><label for="perfhfc-urls">Addresses</label><br><span id="perfhfc-urls-hint" class="description">One address per line, like /shop or /blog/*</span><br>'
			. '<textarea id="perfhfc-urls" name="urls" class="regular-text code" rows="4" aria-describedby="perfhfc-urls-hint">' . esc_textarea( (string) $v['urls'] ) . '</textarea></p>'
			. '<p><label for="perfhfc-latest">How many of the newest posts</label><br><input type="number" id="perfhfc-latest" name="latest" min="1" max="20" value="' . esc_attr( (string) $v['latest'] ) . '"></p>'
		);
		self::field( '', 'Visitors', self::radios( 'audience', self::AUDIENCES, (string) $v['audience'] ) );
		self::field( 'perfhfc-priority', 'Order', '<input type="number" id="perfhfc-priority" name="priority" min="1" max="999" value="' . esc_attr( (string) $v['priority'] ) . '">' );
		$checked = checked( 'on', $v['status'], false );
		self::field( 'perfhfc-status', 'Status', '<label><input type="checkbox" id="perfhfc-status" name="status" value="on"' . $checked . '> On</label>' );
		echo '</tbody></table>';
		submit_button( 'Save snippet' );
		echo ' <a href="' . esc_url( Screen::url() ) . '">Cancel</a></form>';
	}

	/**
	 * One form-table row. $control is escaped HTML.
	 *
	 * @param string $target  The label's target id, or '' for a group.
	 * @param string $label   Label text.
	 * @param string $control HTML.
	 */
	private static function field( string $target, string $label, string $control ): void {
		$th = '' === $target ? esc_html( $label ) : '<label for="' . esc_attr( $target ) . '">' . esc_html( $label ) . '</label>';
		echo '<tr><th scope="row">' . $th . '</th><td>' . $control . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the callers.
	}

	/**
	 * A radio group in a fieldset.
	 *
	 * @param string                $name    Field name.
	 * @param array<string, string> $choices Value => label.
	 * @param string                $current Current value.
	 * @return string HTML.
	 */
	private static function radios( string $name, array $choices, string $current ): string {
		$out = '<fieldset>';
		foreach ( $choices as $value => $label ) {
			$out .= '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $current, $value, false ) . '> ' . esc_html( $label ) . '</label><br>';
		}
		return $out . '</fieldset>';
	}

	/**
	 * Checkboxes of the public, viewable post types.
	 *
	 * @param array<mixed> $current Checked types.
	 * @return string HTML.
	 */
	private static function post_types( array $current ): string {
		$out = '<fieldset><legend>Post types</legend>';
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( ! is_post_type_viewable( $type ) ) {
				continue;
			}
			$on   = in_array( $type->name, array_map( 'strval', $current ), true ) ? ' checked="checked"' : '';
			$out .= '<label><input type="checkbox" name="post_types[]" value="' . esc_attr( $type->name ) . '"' . $on . '> ' . esc_html( (string) $type->labels->name ) . '</label><br>';
		}
		return $out . '</fieldset>';
	}

	/**
	 * A checklist per viewable taxonomy: its most-used terms, 10 taxonomies and 200 terms at most.
	 *
	 * @param array<mixed> $current Ticked "taxonomy:id" pairs.
	 * @return string HTML.
	 */
	private static function terms( array $current ): string {
		$ticked = array_map( 'strval', $current );
		$out    = '';
		$shown  = 0;
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			if ( $shown >= self::MAX_TAXONOMIES ) {
				break;
			}
			if ( ! is_taxonomy_viewable( $taxonomy ) ) {
				continue;
			}
			++$shown;
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy->name,
					'orderby'    => 'count',
					'order'      => 'DESC',
					'number'     => self::MAX_TERMS,
					'hide_empty' => false,
				)
			);
			if ( ! is_array( $terms ) || ! $terms ) {
				continue;
			}
			$out .= '<fieldset><legend>' . esc_html( (string) $taxonomy->labels->name ) . '</legend>';
			foreach ( $terms as $term ) {
				$pair = $taxonomy->name . ':' . (int) $term->term_id;
				$on   = in_array( $pair, $ticked, true ) ? ' checked="checked"' : '';
				$out .= '<label><input type="checkbox" name="terms[]" value="' . esc_attr( $pair ) . '"' . $on . '> ' . esc_html( $term->name ) . '</label><br>';
			}
			$out .= '</fieldset>';
		}
		return '' === $out ? '<p>No categories, tags or other terms exist yet.</p>' : $out;
	}

	/**
	 * The four archive kinds.
	 *
	 * @param array<mixed> $current Ticked kinds.
	 * @return string HTML.
	 */
	private static function archives( array $current ): string {
		$out = '<fieldset><legend>Archive pages</legend>';
		foreach ( self::ARCHIVE_KINDS as $kind => $label ) {
			$on   = in_array( $kind, array_map( 'strval', $current ), true ) ? ' checked="checked"' : '';
			$out .= '<label><input type="checkbox" name="archives[]" value="' . esc_attr( $kind ) . '"' . $on . '> ' . esc_html( $label ) . '</label><br>';
		}
		return $out . '</fieldset>';
	}
}
