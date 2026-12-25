<?php
/**
 * Tests for the post editor box (SPEC §8 F10).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Admin\Actions;
use Performant\HeaderFooterCode\Admin\PostBox;
use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\Lifecycle;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB, WordPress.Security, WordPress.Arrays.ArrayDeclarationSpacing, WordPress.NamingConventions.PrefixAllGlobals, Generic.Formatting.MultipleStatementAlignment, WordPress.WP.AlternativeFunctions, PEAR.Functions.FunctionCallSignature

/**
 * The box's registration and its render, with output buffering.
 */
class PostBoxTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::activate();
		$this->login( 'administrator' );
	}

	public function tear_down() {
		remove_all_filters( 'perfhfc_max_snippets' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfhfc_snippets, {$wpdb->prefix}perfhfc_history" );
		foreach ( array( 'perfhfc_front', 'perfhfc_db_version', 'perfhfc_settings', 'perfhfc_state' ) as $name ) {
			delete_option( $name );
		}
		wp_cache_delete( 'on', 'perfhfc' );
	}

	private function login( string $role, bool $super = true ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		if ( $super && 'administrator' === $role && ! current_user_can( 'unfiltered_html' ) ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	private function snippet( string $ids, string $title = 'Mine', string $status = 'on' ): int {
		return ChangeService::commit( 'added', 0, array(
			'title'       => $title,
			'code'        => '<!-- x -->',
			'spot'        => 'footer',
			'rule'        => 'only_ids',
			'rule_values' => $ids,
			'audience'    => 'everyone',
			'priority'    => 10,
			'status'      => $status,
		) )['id'];
	}

	private function box( \WP_Post $post ): string {
		ob_start();
		PostBox::render( $post );
		return (string) ob_get_clean();
	}

	private function registered( \WP_Post $post ): bool {
		global $wp_meta_boxes;
		unset( $wp_meta_boxes[ $post->post_type ] );
		PostBox::add( $post->post_type, $post );
		return isset( $wp_meta_boxes[ $post->post_type ]['side']['default'][ PostBox::ID ] );
	}

	public function test_lists_the_snippet_with_link_spot_status_and_button(): void {
		$page = self::factory()->post->create_and_get( array( 'post_type' => 'page' ) );
		$id   = $this->snippet( (string) $page->ID );
		$html = $this->box( $page );
		$this->assertStringContainsString( 'Mine</a>', $html );
		$this->assertStringContainsString( 'view=edit&#038;id=' . $id, $html );
		$this->assertStringContainsString( 'Before <code>&lt;/body&gt;</code>', $html );
		$this->assertStringContainsString( 'On', $html );
		$this->assertStringContainsString( 'Add a snippet for this page', $html );
		$this->assertStringContainsString( 'action=perfhfc_new&#038;post=' . $page->ID, $html );
		preg_match( '/_wpnonce=([a-z0-9]+)/', $html, $m );
		$this->assertNotFalse( wp_verify_nonce( $m[1], 'perfhfc_new_' . $page->ID ) );
	}

	public function test_empty_autodraft_and_cap(): void {
		$page = self::factory()->post->create_and_get( array( 'post_type' => 'page' ) );
		$html = $this->box( $page );
		$this->assertStringContainsString( 'No snippet is set for this page only.', $html );
		$draft = self::factory()->post->create_and_get( array( 'post_status' => 'auto-draft' ) );
		$html  = $this->box( $draft );
		$this->assertStringContainsString( 'Save this page first, then add a snippet for it.', $html );
		$this->assertStringNotContainsString( 'Add a snippet for this page', $html );
		add_filter( 'perfhfc_max_snippets', static fn() => 1 );
		$this->snippet( '999999' );
		$html = $this->box( $page );
		$this->assertStringContainsString( '1 snippets is the limit.', $html );
		$this->assertStringNotContainsString( 'Add a snippet for this page', $html );
	}

	public function test_whole_ids_only(): void {
		$this->snippet( '12,34' );
		$a = self::factory()->post->create_and_get( array( 'import_id' => 34 ) );
		$b = self::factory()->post->create_and_get( array( 'import_id' => 3 ) );
		$this->assertStringContainsString( 'Mine', $this->box( $a ) );
		$this->assertStringContainsString( 'No snippet is set', $this->box( $b ) );
	}

	public function test_view_only_user_gets_no_links_or_button(): void {
		$page = self::factory()->post->create_and_get( array( 'post_type' => 'page' ) );
		$this->snippet( (string) $page->ID );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps, 10, 2 );
		$html = $this->box( $page );
		$this->assertStringNotContainsString( '</a></strong>', $html );
		$this->assertStringNotContainsString( 'Add a snippet for this page', $html );
		$this->assertStringContainsString( 'Only a user who may post unfiltered HTML can add or change snippets.', $html );
	}

	public function test_no_box_for_editor_subscriber_trash_or_unregistered_type(): void {
		$page = self::factory()->post->create_and_get( array( 'post_type' => 'page' ) );
		$this->assertTrue( $this->registered( $page ) );
		foreach ( array( 'editor', 'subscriber' ) as $role ) {
			$this->login( $role );
			$this->assertFalse( $this->registered( $page ), $role );
		}
		$this->login( 'administrator' );
		$page->post_status = 'trash';
		$this->assertFalse( $this->registered( $page ) );
		$page->post_status = 'publish';
		$page->post_type   = 'gone_type';
		$this->assertFalse( $this->registered( $page ) );
	}

	public function test_one_query_and_nothing_elsewhere(): void {
		global $wpdb;
		$page = self::factory()->post->create_and_get( array( 'post_type' => 'page' ) );
		$this->snippet( (string) $page->ID );
		$ours = array();
		add_filter( 'query', static function ( $q ) use ( &$ours ) {
			if ( false !== strpos( $q, 'perfhfc_' ) ) {
				$ours[] = $q;
			}
			return $q;
		} );
		$this->box( $page );
		$this->assertCount( 1, $ours );
		$ours = array();
		set_current_screen( 'edit-post' );
		do_action( 'admin_enqueue_scripts', 'edit.php' );
		$this->assertSame( array(), $ours );
		$this->assertFalse( wp_script_is( 'perfhfc-post-box' ) );
		$this->assertSame( array(), array_filter( wp_scripts()->queue, static fn( $h ) => 0 === strpos( $h, 'perfhfc' ) ) );
		$this->assertSame( array(), array_filter( wp_styles()->queue, static fn( $h ) => 0 === strpos( $h, 'perfhfc' ) ) );
	}

	/**
	 * The list follows the spot order first (head, then body, then footer), so a footer snippet with the
	 * higher priority must not come first (the box and the list share one order, SPEC F10).
	 */
	public function test_spot_order_then_priority_for_a_shared_page(): void {
		$page = self::factory()->post->create_and_get( array( 'post_type' => 'page' ) );
		foreach ( array( array( 'Footer one', 'footer', 10 ), array( 'Head one', 'head', 20 ) ) as $row ) {
			ChangeService::commit( 'added', 0, array(
				'title'       => $row[0],
				'code'        => '<!-- x -->',
				'spot'        => $row[1],
				'rule'        => 'only_ids',
				'rule_values' => (string) $page->ID,
				'audience'    => 'everyone',
				'priority'    => $row[2],
				'status'      => 'on',
			) );
		}
		$html = $this->box( $page );
		$this->assertNotFalse( strpos( $html, 'Head one' ) );
		$this->assertLessThan( strpos( $html, 'Footer one' ), strpos( $html, 'Head one' ) );
	}

	/**
	 * Multisite: a site administrator who is not a super admin sees the snippet without a link or an add
	 * button, and gets 403 from perfhfc_new for the page (SPEC F10 criterion 4).
	 */
	public function test_multisite_site_admin_who_is_not_super_gets_no_links_and_403(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: run the multisite suite.' );
		}
		$page = self::factory()->post->create_and_get( array( 'post_type' => 'page' ) );
		$this->snippet( (string) $page->ID );
		$this->login( 'administrator', false );
		$this->assertFalse( current_user_can( 'unfiltered_html' ) );
		$html = $this->box( $page );
		$this->assertStringContainsString( 'Mine', $html );
		$this->assertStringNotContainsString( '</a></strong>', $html );
		$this->assertStringNotContainsString( 'Add a snippet for this page', $html );
		$this->assertStringContainsString( 'Only a user who may post unfiltered HTML can add or change snippets.', $html );

		$_GET = array(
			'action'   => 'perfhfc_new',
			'post'     => $page->ID,
			'_wpnonce' => wp_create_nonce( 'perfhfc_new_' . $page->ID ),
		);
		$_REQUEST = $_GET;
		add_filter( 'wp_die_handler', static fn() => static function ( $message, $title = '', $args = array() ) {
			throw new \RuntimeException( 'die:' . ( is_array( $args ) ? ( $args['response'] ?? 0 ) : 0 ) );
		} );
		try {
			Actions::new_for_post();
			$this->fail( 'perfhfc_new did not stop the user' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'die:403', $e->getMessage() );
		} finally {
			remove_all_filters( 'wp_die_handler' );
			$_GET = array();
			$_REQUEST = array();
		}
	}
}
