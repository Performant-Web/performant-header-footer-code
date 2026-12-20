<?php
/**
 * F4: the two permission tests, *can view* and *can edit* (SPEC §8).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Permissions;
use WP_UnitTestCase;

/**
 * Covers Permissions.
 */
class PermissionsTest extends WP_UnitTestCase {

	public function test_administrator_can_view_and_edit() {
		$this->single_site_only();
		$id = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertTrue( Permissions::can_view( $id ) );
		$this->assertTrue( Permissions::can_edit( $id ) );
		$this->assertTrue( Permissions::can_open_screen( $id ) );
	}

	public function test_editor_can_neither_view_nor_edit() {
		$id = $this->factory()->user->create( array( 'role' => 'editor' ) );
		$this->assertFalse( Permissions::can_view( $id ) );
		$this->assertFalse( Permissions::can_edit( $id ) );
		$this->assertFalse( Permissions::can_open_screen( $id ) );
	}

	public function test_subscriber_can_neither_view_nor_edit() {
		$id = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->assertFalse( Permissions::can_view( $id ) );
		$this->assertFalse( Permissions::can_edit( $id ) );
		$this->assertFalse( Permissions::can_open_screen( $id ) );
	}

	public function test_logged_out_user_can_do_nothing() {
		$this->assertFalse( Permissions::can_view( 0 ) );
		$this->assertFalse( Permissions::can_edit( 0 ) );
		$this->assertFalse( Permissions::can_open_screen( 0 ) );
	}

	public function test_null_user_means_the_current_user() {
		$this->single_site_only();
		$id = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $id );
		$this->assertTrue( Permissions::can_edit() );
		wp_set_current_user( 0 );
		$this->assertFalse( Permissions::can_edit() );
	}

	public function test_view_filter_can_widen_viewing_but_not_editing() {
		add_filter( 'perfhfc_capability', fn() => 'read' );
		$id = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->assertTrue( Permissions::can_view( $id ) );
		$this->assertFalse( Permissions::can_edit( $id ) );
		$this->assertTrue( Permissions::can_open_screen( $id ) );
		wp_set_current_user( $id );
		$this->assertSame( 'read', Permissions::screen_capability() );
	}

	public function test_view_filter_capability_the_administrator_lacks_does_not_lock_out_editing() {
		$this->single_site_only();
		add_filter( 'perfhfc_capability', fn() => 'perfhfc_nonexistent_cap' );
		$id = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertFalse( Permissions::can_view( $id ) );
		$this->assertTrue( Permissions::can_edit( $id ) );
		$this->assertTrue( Permissions::can_open_screen( $id ) );
		wp_set_current_user( $id );
		$this->assertSame( 'manage_options', Permissions::screen_capability() );
	}

	public function test_invalid_view_filter_result_falls_back_to_manage_options() {
		add_filter( 'perfhfc_capability', fn() => '' );
		$this->assertSame( 'manage_options', Permissions::view_capability() );
		remove_all_filters( 'perfhfc_capability' );
		add_filter( 'perfhfc_capability', fn() => 42 );
		$this->assertSame( 'manage_options', Permissions::view_capability() );
	}

	public function test_editor_given_manage_options_can_edit() {
		$this->single_site_only();
		$id   = $this->factory()->user->create( array( 'role' => 'editor' ) );
		$user = get_userdata( $id );
		$user->add_cap( 'manage_options' );
		$this->assertTrue( Permissions::can_edit( $id ) );
	}

	public function test_disallowed_unfiltered_html_blocks_editing_but_not_viewing() {
		// What core does when DISALLOW_UNFILTERED_HTML is true.
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) {
				return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
			},
			10,
			2
		);
		$id = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertTrue( Permissions::can_view( $id ) );
		$this->assertFalse( Permissions::can_edit( $id ) );
		$this->assertTrue( Permissions::can_open_screen( $id ) );
	}

	public function test_multisite_site_admin_can_view_but_not_edit_and_super_admin_can_edit() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: run the multisite suite.' );
		}
		$site_admin = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertTrue( Permissions::can_view( $site_admin ) );
		$this->assertFalse( Permissions::can_edit( $site_admin ) );

		$super = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $super );
		$this->assertTrue( Permissions::can_edit( $super ) );
	}

	/**
	 * Single-site rules: on multisite only super admins get unfiltered_html, so these need a single site.
	 */
	private function single_site_only() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single site only: multisite grants unfiltered_html to super admins only (see the multisite test).' );
		}
	}
}
