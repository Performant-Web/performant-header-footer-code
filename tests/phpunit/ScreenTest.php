<?php
/**
 * Tests for the screen's Snippets list and editor (SPEC §8 F1, F6).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Admin\Actions;
use Performant\HeaderFooterCode\Admin\Screen;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Snippets;
use WP_UnitTestCase;
use WPDieException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.NonceVerification, WordPress.Arrays.ArrayDeclarationSpacing, WordPress.WP.EnqueuedResources

/**
 * Renders Admin\Screen with output buffering.
 */
class ScreenTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		$this->wipe_terms();
		Lifecycle::activate();
		$_GET = array();
	}

	public function tear_down() {
		$this->wipe();
		$_GET = array();
		unregister_post_type( 'product' );
		$this->wipe_terms();
		parent::tear_down();
	}

	private function wipe_terms(): void {
		// The tables are real, not temporary, so terms outlive a test.
		foreach ( get_terms( array( 'taxonomy' => array( 'category', 'post_tag' ), 'hide_empty' => false, 'exclude' => array( 1 ) ) ) as $term ) {
			wp_delete_term( $term->term_id, $term->taxonomy );
		}
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfhfc_snippets, {$wpdb->prefix}perfhfc_history" );
		foreach ( array( 'perfhfc_front', 'perfhfc_db_version', 'perfhfc_settings', 'perfhfc_state' ) as $name ) {
			delete_option( $name );
		}
	}

	private function as_admin(): int {
		$id = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $id );
		}
		wp_set_current_user( $id );
		return $id;
	}

	private function as_viewer(): void {
		add_filter( 'perfhfc_capability', static fn() => 'edit_posts' );
		wp_set_current_user( $this->factory()->user->create( array( 'role' => 'editor' ) ) );
	}

	private function row( array $values ): int {
		global $wpdb;
		$wpdb->insert(
			Snippets::table(),
			$values + array(
				'title'       => 'A snippet',
				'code'        => '<!-- x -->',
				'spot'        => 'head',
				'rule'        => 'everywhere',
				'rule_values' => '',
				'audience'    => 'everyone',
				'priority'    => 10,
				'status'      => 'on',
				'revision'    => 1,
			)
		);
		return (int) $wpdb->insert_id;
	}

	private function render( array $get = array() ): string {
		$_GET = $get;
		ob_start();
		try {
			Screen::render();
		} finally {
			$html = (string) ob_get_clean();
		}
		return $html;
	}

	private function assert_trust_line( string $html ): void {
		$this->assertSame( 1, substr_count( $html, 'Only add code from a source you trust.' ) );
		$this->assertMatchesRegularExpression( '#<p id="perfhfc-trust">[^<]+</p>\s*<textarea[^>]*\bid="perfhfc-code"[^>]*aria-describedby="perfhfc-trust"#', $html );
	}

	public function test_empty_state_shows_once_in_the_status_header() {
		$empty = 'No snippets yet. Add your first: an analytics tag, a site verification tag or a chat widget.';
		$this->as_admin();
		$html = $this->render();
		// The Copy diagnostics textarea repeats the status line; the notice itself shows once.
		$this->assertSame( 1, substr_count( (string) preg_replace( '#<textarea id="perfhfc-diagnostics".*?</textarea>#s', '', $html ), $empty ) );
		$this->assertMatchesRegularExpression( '#<div class="notice inline" role="status"><p>' . preg_quote( $empty, '#' ) . ' <a href="[^"]*view=add[^"]*">Add snippet</a></p></div>#', $html );

		// A view-only user gets F6's higher view-only line instead, so no empty state and no Add snippet.
		$this->as_viewer();
		$html = $this->render();
		$this->assertSame( 0, substr_count( $html, $empty ) );
		$this->assertStringContainsString( '<div class="notice notice-warning inline" role="status"><p>Only a user who may post unfiltered HTML can add or change snippets.', $html );
		$this->assertStringNotContainsString( 'Add snippet', $html );
	}

	public function test_status_header_on_both_tabs() {
		$this->as_admin();
		$this->row( array() );
		$this->row( array( 'status' => 'off' ) );
		foreach ( array( array(), array( 'tab' => 'history' ) ) as $get ) {
			$html = $this->render( $get );
			$this->assertSame( 1, substr_count( $html, 'role="status"' ) );
			$this->assertStringContainsString( '<div class="notice notice-success inline" role="status"><p>1 on, 1 off.</p></div>', $html );
			$this->assertLessThan( strpos( $html, 'nav-tab-wrapper' ), strpos( $html, 'role="status"' ) );
		}
	}

	public function test_status_header_not_on_the_editor() {
		$this->as_admin();
		$this->assertStringNotContainsString( 'role="status"', $this->render( array( 'view' => 'add' ) ) );
	}

	public function test_trust_line_on_add_edit_and_refused_save() {
		$user = $this->as_admin();
		$this->assert_trust_line( $this->render( array( 'view' => 'add' ) ) );
		$id = $this->row( array() );
		$this->assert_trust_line( $this->render( array( 'view' => 'edit', 'id' => (string) $id ) ) );

		set_transient(
			'perfhfc_form_' . $user,
			array(
				'values'  => array( 'title' => 'Refused one', 'code' => '<p>x</p>', 'spot' => 'footer' ),
				'message' => 'Code is required.',
			)
		);
		$html = $this->render( array( 'view' => 'add' ) );
		$this->assert_trust_line( $html );
		$this->assertStringContainsString( 'Code is required.', $html );
		$this->assertStringContainsString( 'value="Refused one"', $html );
		$this->assertFalse( get_transient( 'perfhfc_form_' . $user ) );
	}

	public function test_list_columns_in_words() {
		register_post_type( 'product', array( 'public' => true, 'label' => 'Products' ) );
		$this->as_admin();
		$posts   = self::factory()->post->create_many( 3 );
		$trashed = self::factory()->post->create();
		$ga      = $this->row( array( 'title' => 'GA', 'code' => '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>' ) );
		$this->row( array( 'title' => 'Home', 'rule' => 'front_page' ) );
		$this->row( array( 'title' => 'Three', 'rule' => 'only_ids', 'rule_values' => implode( ',', $posts ) ) );
		$this->row( array( 'title' => 'Two', 'rule' => 'except_ids', 'rule_values' => $posts[0] . ',' . $posts[1] ) );
		$this->row( array( 'title' => 'Types', 'rule' => 'post_types', 'rule_values' => 'post,product' ) );
		$this->row( array( 'title' => 'Gone', 'rule' => 'only_ids', 'rule_values' => (string) $trashed ) );
		wp_trash_post( $trashed );
		History::insert( array( 'snippet_id' => $ga, 'action' => 'added', 'user_id' => 1, 'user_login' => 'boss', 'source' => 'screen', 'created_at' => '2026-01-01 10:00:00' ) );

		$html = $this->render();
		foreach ( array( 'Everywhere', 'Home page', 'Only 3 pages', 'All but 2 pages', 'Posts and Products', 'Only 0 pages', 'Hosts named in the code (may be incomplete): www.googletagmanager.com', 'by boss' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
	}

	public function test_too_big_row_has_no_editor_link() {
		$this->as_admin();
		$id   = $this->row( array( 'title' => 'Huge', 'code' => str_repeat( 'a', 2 * 1024 * 1024 ) ) );
		$html = $this->render();
		$this->assertStringContainsString( esc_html( "This code is 2048 KB, over the 32 KB limit, and can't be edited here. Turn it off or delete it." ), $html );
		$this->assertStringNotContainsString( 'view=edit&#038;id=' . $id, $html );
		$this->assertStringContainsString( 'Turn off', $html );
		$this->assertStringContainsString( 'view=delete&#038;id=' . $id, $html );
	}

	public function test_ignored_ids_are_listed_with_a_space_after_each_comma() {
		$this->as_admin();
		$html = $this->render( array( 'perfhfc_msg' => 'saved', 'perfhfc_ignored' => '99999,abc' ) );
		$this->assertStringContainsString( 'Ignored: 99999, abc', $html ); // SPEC F1.
	}

	public function test_viewer_sees_plain_titles_and_only_turn_off() {
		$id = $this->row( array( 'title' => 'Viewed' ) );
		$this->row( array( 'title' => 'Off one', 'status' => 'off' ) );
		$this->as_viewer();
		$html = $this->render();
		$this->assertStringContainsString( 'Viewed', $html );
		$this->assertStringNotContainsString( 'view=edit', $html );
		$this->assertStringContainsString( 'value="perfhfc_off"', $html );
		$this->assertStringContainsString( 'name="id" value="' . $id . '"', $html );
		$this->assertStringNotContainsString( 'Turn on', $html );
		$this->assertStringNotContainsString( 'view=delete', $html );
		$this->assertStringNotContainsString( 'Add snippet', $html );
	}

	public function test_all_on_and_off_views_list_the_right_rows() {
		$this->as_admin();
		$this->row( array( 'title' => 'Live one', 'status' => 'on' ) );
		$this->row( array( 'title' => 'Parked one', 'status' => 'off' ) );
		$all = $this->render();
		$on  = $this->render( array( 'status' => 'on' ) );
		$off = $this->render( array( 'status' => 'off' ) );
		$this->assertSame( 2, substr_count( $all, '<tr><td>' ) );
		$this->assertSame( 1, substr_count( $on, '<tr><td>' ) );
		$this->assertStringContainsString( 'Live one', $on );
		$this->assertStringNotContainsString( 'Parked one', $on );
		$this->assertSame( 1, substr_count( $off, '<tr><td>' ) );
		$this->assertStringContainsString( 'Parked one', $off );
		$this->assertStringNotContainsString( 'Live one', $off );
	}

	public function test_subscriber_gets_403() {
		wp_set_current_user( $this->factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->expectException( WPDieException::class );
		$this->render();
	}

	public function test_add_view_at_cap_shows_message_and_no_form() {
		$this->as_admin();
		add_filter( 'perfhfc_max_snippets', static fn() => 1 );
		$this->row( array() );
		$html = $this->render( array( 'view' => 'add' ) );
		$this->assertStringContainsString( '1 snippets is the limit.', $html );
		$this->assertStringNotContainsString( '<textarea id="perfhfc-code"', $html );
	}

	public function test_stored_values_are_escaped() {
		$this->as_admin();
		$bad = '</textarea><script>window.pwned=1</script>';
		$id  = $this->row( array( 'title' => $bad, 'code' => $bad, 'rule' => 'only_ids', 'rule_values' => $bad ) );
		$this->assertStringNotContainsString( '<script>window.pwned', $this->render() );
		$this->assertStringNotContainsString( '<script>window.pwned', $this->render( array( 'view' => 'edit', 'id' => (string) $id ) ) );
	}

	public function test_list_query_budget() {
		global $wpdb;
		$this->as_admin();
		for ( $i = 0; $i < 100; $i++ ) {
			$this->row( array( 'title' => "S$i", 'code' => '<script src="https://a.example.test/x.js"></script>' ) );
		}
		$table = History::table();
		for ( $i = 0; $i < 1000; $i += 100 ) {
			$values = array();
			for ( $j = 0; $j < 100; $j++ ) {
				$values[] = $wpdb->prepare( '(%d, %s, 1, %s, %s, %s)', ( $i + $j ) % 100 + 1, 'edited', 'boss', 'screen', '2026-01-01 10:00:00' );
			}
			$wpdb->query( "INSERT INTO {$table} (snippet_id, action, user_id, user_login, source, created_at) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		$before = $wpdb->num_queries;
		$html   = $this->render();
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
		$this->assertStringContainsString( 'S99', $html );
	}

	public function test_editor_lists_term_checklists_and_archive_kinds_escaped() {
		$this->as_admin();
		$cat  = self::factory()->category->create( array( 'name' => 'News' ) );
		$tag  = self::factory()->tag->create( array( 'name' => '</script><b>x' ) );
		$html = $this->render( array( 'view' => 'add' ) );
		$this->assertStringContainsString( '<legend>Categories</legend>', $html );
		$this->assertStringContainsString( '<legend>Tags</legend>', $html );
		$this->assertStringContainsString( 'value="category:' . $cat . '"', $html );
		$this->assertStringContainsString( 'value="post_tag:' . $tag . '"', $html );
		$this->assertStringNotContainsString( '<b>x', $html );
		foreach ( array( 'Category, tag and other term archives', 'Author archives', 'Date archives', 'Post type archives' ) as $label ) {
			$this->assertStringContainsString( $label, $html );
		}
		$this->assertStringContainsString( 'value="archives"', $html );
	}

	public function test_editor_without_terms_says_so() {
		$this->as_admin();
		add_filter( 'get_terms', '__return_empty_array' );
		$html = $this->render( array( 'view' => 'add' ) );
		remove_filter( 'get_terms', '__return_empty_array' );
		$this->assertStringContainsString( 'No categories, tags or other terms exist yet.', $html );
	}

	public function test_refused_terms_save_keeps_ticks() {
		$user = $this->as_admin();
		$cat  = self::factory()->category->create( array( 'name' => 'News' ) );
		set_transient(
			'perfhfc_form_' . $user,
			array(
				'values'  => array( 'rule' => 'terms', 'terms' => array( 'category:' . $cat ), 'archives' => array( 'date' ) ),
				'message' => 'Nope.',
			)
		);
		$html = $this->render( array( 'view' => 'add' ) );
		$this->assertMatchesRegularExpression( '#value="category:' . $cat . '" checked#', $html );
		$this->assertMatchesRegularExpression( '#value="date" checked#', $html );
	}

	public function test_list_words_for_terms_and_archives() {
		$this->as_admin();
		$a = self::factory()->category->create();
		$b = self::factory()->category->create();
		$c = self::factory()->tag->create();
		$this->row( array( 'rule' => 'terms', 'rule_values' => "category:$a,category:$b,post_tag:$c" ) );
		$this->row( array( 'rule' => 'terms', 'rule_values' => "category:$a" ) );
		$this->row( array( 'rule' => 'archives', 'rule_values' => 'date' ) );
		$html = $this->render();
		$this->assertStringContainsString( 'Posts and archives of 3 terms', $html );
		$this->assertStringContainsString( 'Posts and archives of 1 term<', $html );
		$this->assertStringContainsString( 'Archive pages', $html );
		wp_delete_term( $c, 'post_tag' );
		$this->assertStringContainsString( 'of 2 terms', $this->render() );
		wp_delete_term( $a, 'category' );
		wp_delete_term( $b, 'category' );
		$this->assertStringContainsString( 'of 0 terms', $this->render() );
	}

	/**
	 * Counts the queries that read the term tables while $run executes.
	 * The object cache is flushed first, so a term fetched by an earlier render cannot change the count.
	 *
	 * @param callable $run The render to measure.
	 */
	private function term_queries_during( callable $run ): int {
		wp_cache_flush();
		$count   = 0;
		$counter = static function ( $query ) use ( &$count ) {
			if ( false !== stripos( (string) $query, 'term_taxonomy' ) ) {
				++$count;
			}
			return $query;
		};
		add_filter( 'query', $counter );
		try {
			$run();
		} finally {
			remove_filter( 'query', $counter );
		}
		return $count;
	}

	public function test_list_reads_terms_in_one_batch_not_once_per_row() {
		$this->as_admin();
		$a = self::factory()->category->create();
		$b = self::factory()->category->create();
		$c = self::factory()->tag->create();
		$this->row( array( 'rule' => 'terms', 'rule_values' => "category:$a" ) );
		$one = $this->term_queries_during( fn() => $this->render() );
		$this->row( array( 'rule' => 'terms', 'rule_values' => "category:$b,post_tag:$c" ) );
		$two = $this->term_queries_during( fn() => $this->render() );
		$this->assertGreaterThan( 0, $one );
		$this->assertSame( $one, $two, 'A second terms row must not add term queries: one batch for all rows.' );
	}

	/**
	 * Posts the editor's form to the save handler, as the browser would. Returns once the redirect happens.
	 *
	 * @param array<string,mixed> $fields Form fields.
	 */
	private function post_save( array $fields ): void {
		$_POST    = wp_slash(
			array_merge(
				array(
					'action'   => 'perfhfc_save',
					'id'       => 0,
					'_wpnonce' => wp_create_nonce( 'perfhfc_save_0' ),
				),
				$fields
			)
		);
		$_REQUEST = $_POST;

		$stop = static function () {
			throw new \RuntimeException( 'redirected' );
		};
		add_filter( 'wp_redirect', $stop );
		try {
			Actions::save();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		} finally {
			remove_filter( 'wp_redirect', $stop );
			$_POST = array();
		}
	}

	public function test_refused_terms_save_with_no_terms_says_so_and_keeps_the_code() {
		$this->as_admin();
		add_filter( 'get_terms', '__return_empty_array' );
		$this->post_save(
			array(
				'title'    => 'Ticks',
				'code'     => '<!-- keep me -->',
				'spot'     => 'head',
				'rule'     => 'terms',
				'audience' => 'everyone',
			)
		);
		$html = $this->render( array( 'view' => 'add' ) );
		remove_filter( 'get_terms', '__return_empty_array' );
		$this->assertStringContainsString( 'Tick at least one term.', $html );
		$this->assertMatchesRegularExpression( '#<textarea[^>]*\bid="perfhfc-code"[^>]*>\s*&lt;!-- keep me --&gt;#', $html );
		$this->assertSame( 0, Snippets::count() );
	}

	public function test_term_checklist_is_capped_at_200_most_used_first() {
		$this->as_admin();
		$ids = self::factory()->category->create_many( 201 );
		$top = self::factory()->category->create( array( 'name' => 'Top' ) );
		wp_set_object_terms( self::factory()->post->create(), array( $top ), 'category' );
		$html = $this->render( array( 'view' => 'add' ) );
		$this->assertSame( 200, preg_match_all( '#name="terms\[\]" value="category:#', $html ) );
		$this->assertLessThan( strpos( $html, 'value="category:' . $ids[0] . '"' ), strpos( $html, 'value="category:' . $top . '"' ) );
	}

	public function test_editor_offers_addresses_with_their_hint_and_fills_them_on_edit() {
		$this->as_admin();
		$html = $this->render( array( 'view' => 'add' ) );
		$this->assertStringContainsString( 'value="urls"> Only these addresses', $html );
		$this->assertStringContainsString( 'name="urls" class="regular-text code" rows="4" aria-describedby="perfhfc-urls-hint"', $html );
		$this->assertStringContainsString( '<span id="perfhfc-urls-hint" class="description">One address per line, like /shop or /blog/*</span>', $html );
		$id   = $this->row(
			array(
				'rule'        => 'urls',
				'rule_values' => "/shop/*\n/about",
			)
		);
		$html = $this->render(
			array(
				'view' => 'edit',
				'id'   => $id,
			)
		);
		$this->assertStringContainsString( "aria-describedby=\"perfhfc-urls-hint\">/shop/*\n/about</textarea>", $html );
	}

	public function test_list_words_for_addresses_and_an_unknown_rule() {
		$this->as_admin();
		$this->row(
			array(
				'rule'        => 'urls',
				'rule_values' => "/a\n/b/*\n/c",
			)
		);
		$this->row( array( 'rule' => 'sometimes' ) );
		$html = $this->render();
		$this->assertStringContainsString( 'Only 3 addresses', $html );
		$this->assertStringContainsString( '<td>sometimes</td>', $html );
		$this->assertStringNotContainsString( 'Everywhere', $html );
	}

	public function test_list_words_for_the_newest_posts() {
		$this->as_admin();
		$this->row(
			array(
				'rule'        => 'latest',
				'rule_values' => '5',
			)
		);
		foreach ( get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => -1 ) ) as $id ) {
			wp_delete_post( $id, true );
		}
		$this->assertStringContainsString( '<td>No published posts yet.</td>', $this->render() );
		self::factory()->post->create();
		$this->assertStringContainsString( '<td>Newest 5 posts</td>', $this->render() );
	}

	public function test_editor_offers_the_newest_posts_with_5_for_a_new_snippet() {
		$this->as_admin();
		$html = $this->render( array( 'view' => 'add' ) );
		$this->assertStringContainsString( 'value="latest"> Only the newest posts', $html );
		$this->assertStringContainsString( '<label for="perfhfc-latest">How many of the newest posts</label>', $html );
		$this->assertStringContainsString( 'name="latest" min="1" max="20" value="5"', $html );
		$id   = $this->row(
			array(
				'rule'        => 'latest',
				'rule_values' => '12',
			)
		);
		$html = $this->render(
			array(
				'view' => 'edit',
				'id'   => $id,
			)
		);
		$this->assertStringContainsString( 'name="latest" min="1" max="20" value="12"', $html );
	}
}
