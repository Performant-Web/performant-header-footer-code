<?php
/**
 * Tests for Context.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Context;
use WP_UnitTestCase;

/**
 * SPEC Must never 3: only a front-end page is one.
 */
class ContextTest extends WP_UnitTestCase {

	public function tear_down() {
		unset( $GLOBALS['pagenow'], $_GET['legacy-widget-preview'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function test_true_for_front_end_pages() {
		$post = self::factory()->post->create();
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$cat  = self::factory()->category->create();
		foreach ( array( '/', "/?p=$post", "/?page_id=$page", "/?cat=$cat", '/?s=hello', '/?p=999999' ) as $url ) {
			$this->go_to( $url );
			$this->assertTrue( Context::is_front_page_request(), $url );
		}
	}

	public function test_false_for_non_page_requests() {
		$post = self::factory()->post->create();
		foreach ( array( '/?feed=rss2', "/?p=$post&embed=true", '/?robots=1', '/?favicon=1' ) as $url ) {
			$this->go_to( $url );
			$this->assertFalse( Context::is_front_page_request(), $url );
		}
	}

	public function test_false_for_a_trackback() {
		$this->set_permalink_structure( '/%postname%/' );
		self::factory()->post->create( array( 'post_name' => 'hello-tb' ) );
		$this->go_to( '/hello-tb/trackback/' );
		$this->assertTrue( is_trackback() );
		$this->assertFalse( Context::is_front_page_request() );
	}

	public function test_false_for_a_sitemap() {
		$this->go_to( '/' );
		set_query_var( 'sitemap', 'index' );
		$this->assertFalse( Context::is_front_page_request() );
	}

	public function test_false_in_the_admin() {
		set_current_screen( 'dashboard' );
		$this->assertFalse( Context::is_front_page_request() );
	}

	public function test_false_for_ajax_and_cron() {
		$this->go_to( '/' );
		foreach ( array( 'wp_doing_ajax', 'wp_doing_cron' ) as $filter ) {
			add_filter( $filter, '__return_true' );
			$this->assertFalse( Context::is_front_page_request(), $filter );
			remove_filter( $filter, '__return_true' );
		}
	}

	public function test_false_for_core_files_that_render_a_themed_page() {
		$this->go_to( '/' );
		foreach ( array( 'wp-login.php', 'wp-signup.php', 'wp-activate.php' ) as $file ) {
			$GLOBALS['pagenow'] = $file; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulates the entry file.
			$this->assertFalse( Context::is_front_page_request(), $file );
		}
	}

	public function test_false_for_the_legacy_widget_preview() {
		$this->go_to( '/' );
		$_GET['legacy-widget-preview'] = array( 'idBase' => 'text' );
		$this->assertFalse( Context::is_front_page_request() );
	}
}
