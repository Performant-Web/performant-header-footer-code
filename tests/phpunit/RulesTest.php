<?php
/**
 * Tests for Rules.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Rules;
use WP_UnitTestCase;

/**
 * SPEC §8 F2's page rules and visitor rule.
 */
class RulesTest extends WP_UnitTestCase {

	public function tear_down() {
		wp_set_current_user( 0 );
		delete_option( 'show_on_front' );
		delete_option( 'page_for_posts' );
		unregister_post_type( 'book' );
		parent::tear_down();
	}

	/**
	 * A snippet as Snippets::printable() returns it, for one rule and audience.
	 *
	 * @param string $rule     The page rule.
	 * @param string $values   The stored rule values.
	 * @param string $audience The visitor rule.
	 * @return array<string,string>
	 */
	private function snippet( string $rule, string $values = '', string $audience = 'everyone' ): array {
		return array(
			'rule'        => $rule,
			'rule_values' => $values,
			'audience'    => $audience,
		);
	}

	/**
	 * Does the page rule match the current request?
	 *
	 * @param string $rule   The page rule.
	 * @param string $values The stored rule values.
	 * @return bool
	 */
	private function page_matches( string $rule, string $values = '' ): bool {
		return Rules::page_matches( $this->snippet( $rule, $values ) );
	}

	public function test_everywhere_matches_home_post_and_archive() {
		$post = self::factory()->post->create();
		$cat  = self::factory()->category->create();
		foreach ( array( '/', "/?p=$post", "/?cat=$cat" ) as $url ) {
			$this->go_to( $url );
			$this->assertTrue( $this->page_matches( 'everywhere' ), $url );
		}
	}

	public function test_front_page_matches_home_with_latest_posts_and_with_a_static_front_page() {
		$this->go_to( '/' );
		$this->assertTrue( $this->page_matches( 'front_page' ) );

		$post = self::factory()->post->create();
		$this->go_to( "/?p=$post" );
		$this->assertFalse( $this->page_matches( 'front_page' ) );

		$front = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		$this->go_to( '/' );
		$this->assertTrue( $this->page_matches( 'front_page' ) );
	}

	public function test_only_ids_matches_that_page_only() {
		$page  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$other = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( "/?page_id=$page" );
		$this->assertTrue( $this->page_matches( 'only_ids', (string) $page ) );
		$this->go_to( "/?page_id=$other" );
		$this->assertFalse( $this->page_matches( 'only_ids', (string) $page ) );
	}

	public function test_only_ids_matches_the_static_posts_page_as_home() {
		$posts_page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_for_posts', $posts_page );
		$this->go_to( "/?page_id=$posts_page" );
		$this->assertTrue( is_home() );
		$this->assertTrue( $this->page_matches( 'only_ids', (string) $posts_page ) );
	}

	public function test_except_ids_matches_every_other_page_and_not_the_listed_one() {
		$about = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$other = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( "/?page_id=$about" );
		$this->assertFalse( $this->page_matches( 'except_ids', (string) $about ) );
		$this->go_to( "/?page_id=$other" );
		$this->assertTrue( $this->page_matches( 'except_ids', (string) $about ) );
	}

	public function test_a_trashed_id_matches_nothing() {
		$trash = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'trash',
			)
		);
		$this->go_to( "/?page_id=$trash" );
		$this->assertFalse( $this->page_matches( 'only_ids', (string) $trash ) );
	}

	public function test_post_types_matches_a_single_post_and_not_a_page() {
		$post = self::factory()->post->create();
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( "/?p=$post" );
		$this->assertTrue( $this->page_matches( 'post_types', 'post' ) );
		$this->go_to( "/?page_id=$page" );
		$this->assertFalse( $this->page_matches( 'post_types', 'post' ) );
	}

	public function test_post_types_ignores_a_type_that_is_no_longer_registered() {
		register_post_type( 'book', array( 'public' => true ) );
		$post = self::factory()->post->create();
		$book = self::factory()->post->create( array( 'post_type' => 'book' ) );

		$this->go_to( "/?p=$post" );
		$this->assertTrue( $this->page_matches( 'post_types', 'post,book' ) );

		unregister_post_type( 'book' );
		$this->go_to( "/?p=$post" );
		$this->assertTrue( $this->page_matches( 'post_types', 'post,book' ) );

		$this->go_to( "/?p=$book" );
		$this->assertFalse( $this->page_matches( 'post_types', 'book' ) );
	}

	public function test_post_types_with_only_unregistered_types_matches_nothing() {
		$post = self::factory()->post->create();
		$this->go_to( "/?p=$post" );
		$this->assertFalse( $this->page_matches( 'post_types', 'no_such_type' ) );
	}

	public function test_logged_out_matches_only_visitors_who_are_not_logged_in() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->go_to( '/' );
		$this->assertTrue( Rules::visitor_matches( $this->snippet( 'everywhere', '', 'logged_out' ) ) );
		wp_set_current_user( $admin );
		$this->assertFalse( Rules::visitor_matches( $this->snippet( 'everywhere', '', 'logged_out' ) ) );
		$this->assertTrue( Rules::visitor_matches( $this->snippet( 'everywhere', '', 'everyone' ) ) );
	}

	public function test_unknown_rule_or_audience_matches_nothing() {
		$this->go_to( '/' );
		$this->assertFalse( $this->page_matches( 'sometimes' ) );
		$this->assertFalse( Rules::visitor_matches( $this->snippet( 'everywhere', '', 'admins' ) ) );
	}

	public function test_applies_combines_page_and_visitor_and_runs_no_query() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( "/?page_id=$page" );
		$snippet = $this->snippet( 'only_ids', (string) $page, 'logged_out' );
		$this->assertTrue( Rules::applies( $snippet ) );

		$before = $GLOBALS['wpdb']->num_queries;
		Rules::applies( $snippet );
		Rules::applies( $this->snippet( 'front_page' ) );
		$this->assertSame( $before, $GLOBALS['wpdb']->num_queries );
	}

	public function test_terms_apply_on_posts_and_archive_of_a_listed_term_only() {
		$news  = self::factory()->category->create( array( 'name' => 'News' ) );
		$other = self::factory()->category->create( array( 'name' => 'Other' ) );
		$in    = self::factory()->post->create( array( 'post_category' => array( $news ) ) );
		$out   = self::factory()->post->create( array( 'post_category' => array( $other ) ) );
		$pair  = "category:$news";

		$this->go_to( "/?p=$in" );
		$this->assertTrue( $this->page_matches( 'terms', $pair ) );
		$this->go_to( "/?cat=$news" );
		$this->assertTrue( $this->page_matches( 'terms', $pair ) );
		$this->go_to( "/?p=$out" );
		$this->assertFalse( $this->page_matches( 'terms', $pair ) );
		$this->go_to( "/?cat=$other" );
		$this->assertFalse( $this->page_matches( 'terms', $pair ) );
	}

	public function test_terms_do_not_include_child_terms() {
		$world  = self::factory()->category->create( array( 'name' => 'World' ) );
		$europe = self::factory()->category->create(
			array(
				'name'   => 'Europe',
				'parent' => $world,
			)
		);
		$post   = self::factory()->post->create( array( 'post_category' => array( $europe ) ) );
		$this->go_to( "/?p=$post" );
		$this->assertFalse( $this->page_matches( 'terms', "category:$world" ) );
		$this->assertTrue( $this->page_matches( 'terms', "category:$europe" ) );
	}

	public function test_a_post_in_two_listed_terms_is_one_match_and_a_deleted_term_matches_nowhere() {
		$a    = self::factory()->category->create();
		$b    = self::factory()->category->create();
		$post = self::factory()->post->create( array( 'post_category' => array( $a, $b ) ) );
		$this->go_to( "/?p=$post" );
		$this->assertTrue( $this->page_matches( 'terms', "category:$a,category:$b" ) );

		wp_delete_term( $a, 'category' );
		wp_delete_term( $b, 'category' );
		$this->go_to( "/?p=$post" );
		$this->assertFalse( $this->page_matches( 'terms', "category:$a,category:$b" ) );
	}

	public function test_a_term_of_an_unregistered_taxonomy_is_ignored() {
		$post = self::factory()->post->create();
		$this->go_to( "/?p=$post" );
		$this->assertFalse( $this->page_matches( 'terms', 'gone:5' ) );
	}

	public function test_archives_match_by_kind() {
		$user = self::factory()->user->create();
		$post = self::factory()->post->create(
			array(
				'post_author' => $user,
				'post_date'   => '2024-03-05 10:00:00',
			)
		);
		$cat  = self::factory()->category->create();

		$this->go_to( "/?author=$user" );
		$this->assertTrue( $this->page_matches( 'archives', 'author,date' ) );
		$this->go_to( '/?m=202403' );
		$this->assertTrue( $this->page_matches( 'archives', 'author,date' ) );
		$this->go_to( '/' );
		$this->assertFalse( $this->page_matches( 'archives', 'author,date' ) );
		$this->go_to( "/?cat=$cat" );
		$this->assertFalse( $this->page_matches( 'archives', 'author,date' ) );
		$this->assertTrue( $this->page_matches( 'archives', 'taxonomy' ) );
		$this->go_to( "/?p=$post" );
		$this->assertFalse( $this->page_matches( 'archives', 'taxonomy,author,date,post_type' ) );

		register_post_type(
			'book',
			array(
				'public'      => true,
				'has_archive' => true,
			)
		);
		$this->go_to( '/?post_type=book' );
		$this->assertTrue( $this->page_matches( 'archives', 'post_type' ) );
	}

	public function test_terms_and_archives_add_no_query_of_ours_on_a_primed_post() {
		$cat  = self::factory()->category->create();
		$post = self::factory()->post->create( array( 'post_category' => array( $cat ) ) );
		$this->go_to( "/?p=$post" );
		get_the_terms( $post, 'category' );

		$before = $GLOBALS['wpdb']->num_queries;
		$this->assertTrue( $this->page_matches( 'terms', "category:$cat" ) );
		$this->page_matches( 'archives', 'taxonomy,author,date,post_type' );
		$this->assertSame( $before, $GLOBALS['wpdb']->num_queries );
	}

	/**
	 * Go to an address the way a visitor's request names it.
	 *
	 * @param string $uri The request URI.
	 */
	private function visit( string $uri ): void {
		$this->go_to( $uri );
		$_SERVER['REQUEST_URI'] = $uri;
	}

	public function test_urls_match_exact_addresses_and_prefixes_ending_in_a_star() {
		$this->visit( '/shop/' );
		$this->assertTrue( $this->page_matches( 'urls', '/shop' ) );
		$this->assertFalse( $this->page_matches( 'urls', '/shop/*' ) );
		$this->assertFalse( $this->page_matches( 'urls', '/Shop' ) );
		$this->visit( '/shop/boots/' );
		$this->assertFalse( $this->page_matches( 'urls', '/shop' ) );
		$this->assertTrue( $this->page_matches( 'urls', '/shop/*' ) );
		$this->assertTrue( $this->page_matches( 'urls', "/nope\n/shop/*" ) );
		$this->visit( '/pricing/?utm_source=x' );
		$this->assertTrue( $this->page_matches( 'urls', '/pricing' ) );
		$this->visit( '/a%20b/' );
		$this->assertTrue( $this->page_matches( 'urls', '/a b' ) );
	}

	public function test_urls_root_matches_a_query_only_request_and_not_a_sub_path() {
		$post = self::factory()->post->create();
		$this->visit( "/?p=$post" );
		$this->assertTrue( $this->page_matches( 'urls', '/' ) );
		$this->visit( '/a/' );
		$this->assertFalse( $this->page_matches( 'urls', '/' ) );
	}

	public function test_urls_match_a_404() {
		$this->visit( '/nope/' );
		$this->assertTrue( is_404() );
		$this->assertTrue( $this->page_matches( 'urls', '/nope' ) );
	}

	public function test_urls_are_compared_from_the_sites_own_root() {
		$home = static fn() => 'http://example.org/blog';
		add_filter( 'home_url', $home );
		$this->visit( '/blog/about/' );
		$about = $this->page_matches( 'urls', '/about' );
		$whole = $this->page_matches( 'urls', '/blog/about' );
		remove_filter( 'home_url', $home );
		$this->assertTrue( $about );
		$this->assertFalse( $whole );
	}

	public function test_urls_add_no_query() {
		$this->visit( '/shop/boots/' );
		$before = $GLOBALS['wpdb']->num_queries;
		$this->assertTrue( Rules::applies( $this->snippet( 'urls', "/x\n/shop/*" ) ) );
		$this->assertSame( $before, $GLOBALS['wpdb']->num_queries );
	}

	/**
	 * A published post at a given date.
	 *
	 * @param string $date   Y-m-d H:i:s.
	 * @param string $status Post status.
	 * @return int
	 */
	private function post_at( string $date, string $status = 'publish' ): int {
		return self::factory()->post->create(
			array(
				'post_date'   => $date,
				'post_status' => $status,
			)
		);
	}

	/**
	 * Does latest = $n match the single post $id?
	 *
	 * @param int $id A post ID.
	 * @param int $n  How many of the newest posts.
	 * @return bool
	 */
	private function latest_on( int $id, int $n ): bool {
		$this->go_to( get_permalink( $id ) );
		return $this->page_matches( 'latest', (string) $n );
	}

	public function test_latest_matches_only_the_newest_n_published_posts() {
		$d1   = $this->post_at( '2026-01-01 10:00:00' );
		$d2   = $this->post_at( '2026-01-02 10:00:00' );
		$d3   = $this->post_at( '2026-01-03 10:00:00' );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertTrue( $this->latest_on( $d3, 2 ) );
		$this->assertTrue( $this->latest_on( $d2, 2 ) );
		$this->assertFalse( $this->latest_on( $d1, 2 ) );
		$this->assertFalse( $this->latest_on( $page, 2 ) );
		$this->go_to( '/' );
		$this->assertFalse( $this->page_matches( 'latest', '2' ) );

		$this->post_at( '2026-01-05 10:00:00', 'draft' );
		$this->assertTrue( $this->latest_on( $d2, 2 ), 'a newer draft takes no place' );

		$d4 = $this->post_at( '2026-01-04 10:00:00' );
		$this->assertTrue( $this->latest_on( $d4, 2 ) );
		$this->assertFalse( $this->latest_on( $d2, 2 ), 'a newer post pushes d2 out' );

		wp_update_post(
			array(
				'ID'          => $d4,
				'post_status' => 'draft',
			)
		);
		$this->assertTrue( $this->latest_on( $d2, 2 ), 'a post moved to draft leaves the N' );
		$this->assertFalse( $this->latest_on( $d1, 2 ) );
	}

	public function test_latest_orders_posts_of_the_same_date_higher_id_first() {
		$low  = $this->post_at( '2026-02-01 10:00:00' );
		$high = $this->post_at( '2026-02-01 10:00:00' );
		$this->assertTrue( $this->latest_on( $high, 1 ) );
		$this->assertFalse( $this->latest_on( $low, 1 ) );
	}

	public function test_latest_adds_one_query_on_a_single_post_and_none_elsewhere() {
		$post  = $this->post_at( '2026-03-01 10:00:00' );
		$page  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$two   = array( $this->snippet( 'latest', '2' ), $this->snippet( 'latest', '5' ) );
		$count = function () use ( $two ): int {
			$before = $GLOBALS['wpdb']->num_queries;
			foreach ( $two as $snippet ) {
				Rules::applies( $snippet );
			}
			return $GLOBALS['wpdb']->num_queries - $before;
		};
		$this->go_to( get_permalink( $post ) );
		$this->assertSame( 1, $count(), 'two latest snippets share one query (SPEC §10)' );
		$this->go_to( get_permalink( $page ) );
		$this->assertSame( 0, $count() );
		$this->go_to( '/' );
		$this->assertSame( 0, $count() );
	}
}
