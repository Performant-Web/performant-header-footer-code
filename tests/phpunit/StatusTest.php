<?php
/**
 * Tests for Status: the status header's first matching line (SPEC §8 F6, §12; issue #26).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Snippets;
use Performant\HeaderFooterCode\Status;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

/**
 * One test per line of F6's table, then the precedence between lines and the query budget.
 */
class StatusTest extends WP_UnitTestCase {

	const CONSTANT_TWO = "Unfiltered HTML is turned off on this site (DISALLOW_UNFILTERED_HTML), so snippets can't be added or changed. The 2 snippets that are on keep printing; you can turn them off here.";
	const VIEW_ONLY    = 'Only a user who may post unfiltered HTML can add or change snippets. On a multisite network, that is a super admin. You can view snippets and turn them off.';
	const THEME_ONE    = "Your theme doesn't support \"Right after <body> opens\", so 1 snippet there isn't printed. Move it to the head or the footer.";
	const EMPTY_STATE  = 'No snippets yet. Add your first: an analytics tag, a site verification tag or a chat widget.';

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::activate();
		$this->as_editor();
	}

	public function tear_down() {
		remove_all_filters( 'perfhfc_max_snippets' );
		remove_filter( 'map_meta_cap', array( $this, 'no_unfiltered_html' ) );
		$this->wipe();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfhfc_snippets, {$wpdb->prefix}perfhfc_history" );
		foreach ( array( 'perfhfc_front', 'perfhfc_db_version', 'perfhfc_settings', 'perfhfc_state' ) as $name ) {
			delete_option( $name );
		}
	}

	/**
	 * An administrator who may post unfiltered HTML (a super admin on multisite).
	 */
	private function as_editor(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	/**
	 * An administrator who may not post unfiltered HTML: on multisite a site administrator, on a single site an
	 * administrator whose unfiltered_html is taken away.
	 */
	private function as_viewer(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'map_meta_cap', array( $this, 'no_unfiltered_html' ), 10, 2 );
	}

	/**
	 * Refuse unfiltered_html to everyone.
	 *
	 * @param string[] $caps Primitive capabilities.
	 * @param string   $cap  The capability asked for.
	 * @return string[]
	 */
	public function no_unfiltered_html( $caps, $cap ) {
		return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
	}

	/**
	 * Insert a snippet straight into the table.
	 *
	 * @param array<string, mixed> $over Values that differ from the defaults.
	 */
	private function add( array $over = array() ): void {
		$id = Snippets::insert(
			array_merge(
				array(
					'title'       => 'Tag',
					'code'        => '<!-- tag -->',
					'spot'        => 'head',
					'rule'        => 'everywhere',
					'rule_values' => '',
					'audience'    => 'everyone',
					'priority'    => 10,
					'status'      => 'on',
				),
				$over
			)
		);
		$this->assertGreaterThan( 0, $id );
	}

	/**
	 * Record that the given stylesheet does not fire wp_body_open.
	 *
	 * @param string $theme Stylesheet.
	 */
	private function record_no_body_open( string $theme ): void {
		update_option( 'perfhfc_front', array( 'on' => 1, 'body_open' => array( 'theme' => $theme, 'fires' => false ) ) );
	}

	private function assert_line( string $level, string $text, array $line ): void {
		$this->assertSame( $level, $line['level'] );
		$this->assertSame( $text, $line['text'] );
	}

	public function test_a_table_error_gives_red_with_the_error() {
		$this->assert_line( 'red', "The plugin's tables could not be created: Table is full", Status::line( 'Table is full' ) );
	}

	/**
	 * A constant can't be undefined, so this runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_constant_gives_the_amber_constant_line_with_the_on_count() {
		define( 'DISALLOW_UNFILTERED_HTML', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant, under test.
		$this->add();
		$this->add();
		$this->add( array( 'status' => 'off' ) );

		$this->assert_line( 'amber', self::CONSTANT_TWO, Status::line() );
	}

	/**
	 * A constant can't be undefined, so this runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_constant_line_says_one_snippet_in_the_singular() {
		define( 'DISALLOW_UNFILTERED_HTML', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant, under test.
		$this->add();

		$this->assert_line( 'amber', "Unfiltered HTML is turned off on this site (DISALLOW_UNFILTERED_HTML), so snippets can't be added or changed. The 1 snippet that is on keeps printing; you can turn it off here.", Status::line() );
	}

	public function test_a_user_who_can_view_but_not_edit_gives_the_view_only_line() {
		$this->add();
		$this->as_viewer();

		$this->assert_line( 'amber', self::VIEW_ONLY, Status::line() );
	}

	public function test_an_on_body_open_snippet_on_a_theme_without_body_open_gives_the_theme_line() {
		$this->add( array( 'spot' => 'body_open' ) );
		$this->add( array( 'spot' => 'body_open', 'status' => 'off' ) );
		$this->record_no_body_open( get_stylesheet() );

		$this->assert_line( 'amber', self::THEME_ONE, Status::line() );
	}

	public function test_the_theme_line_counts_several_snippets_in_the_plural() {
		$this->add( array( 'spot' => 'body_open' ) );
		$this->add( array( 'spot' => 'body_open' ) );
		$this->record_no_body_open( get_stylesheet() );

		$this->assert_line( 'amber', "Your theme doesn't support \"Right after <body> opens\", so 2 snippets there aren't printed. Move them to the head or the footer.", Status::line() );
	}

	public function test_the_cap_reached_gives_the_cap_line() {
		add_filter( 'perfhfc_max_snippets', static fn() => 2 );
		$this->add();
		$this->add( array( 'status' => 'off' ) );

		$this->assert_line( 'amber', '2 snippets is the limit. Raise it with the perfhfc_max_snippets filter.', Status::line() );
	}

	public function test_one_on_and_one_off_gives_green() {
		$this->add();
		$this->add( array( 'status' => 'off' ) );

		$line = Status::line();
		$this->assert_line( 'green', '1 on, 1 off.', $line );
		$this->assertSame( array(), $line['actions'] );
	}

	public function test_no_snippets_gives_grey_with_add_snippet_for_an_editor() {
		$line = Status::line();

		$this->assert_line( 'grey', self::EMPTY_STATE, $line );
		$this->assertCount( 1, $line['actions'] );
		$this->assertSame( 'Add snippet', $line['actions'][0]['label'] );
		$this->assertStringContainsString( 'page=performant-header-footer-code&view=add', $line['actions'][0]['url'] );
	}

	public function test_no_snippets_gives_grey_without_add_snippet_for_a_user_who_cannot_edit() {
		// A view-only user always gets the view-only line, which comes first, so the grey line's action is
		// checked with a user who cannot edit and is not caught by that line: no manage_options at all.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$line = Status::line();
		$this->assertSame( 'grey', $line['level'] );
		$this->assertSame( self::EMPTY_STATE, $line['text'] );
		$this->assertSame( array(), $line['actions'] );
	}

	/**
	 * A constant can't be undefined, so this runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_table_error_beats_the_constant() {
		define( 'DISALLOW_UNFILTERED_HTML', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant, under test.

		$this->assertSame( 'red', Status::line( 'Disk full' )['level'] );
	}

	/**
	 * A constant can't be undefined, so this runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_constant_beats_the_view_only_line() {
		define( 'DISALLOW_UNFILTERED_HTML', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant, under test.
		$this->add();
		$this->add();
		$this->as_viewer();

		$this->assert_line( 'amber', self::CONSTANT_TWO, Status::line() );
	}

	public function test_the_theme_line_beats_the_cap() {
		add_filter( 'perfhfc_max_snippets', static fn() => 1 );
		$this->add( array( 'spot' => 'body_open' ) );
		$this->record_no_body_open( get_stylesheet() );

		$this->assert_line( 'amber', self::THEME_ONE, Status::line() );
	}

	public function test_no_body_open_recorded_for_another_stylesheet_gives_no_theme_line() {
		$this->add( array( 'spot' => 'body_open' ) );
		$this->record_no_body_open( 'some-other-theme' );

		$this->assert_line( 'green', '1 on, 0 off.', Status::line() );
	}

	public function test_line_runs_at_most_one_query_of_ours() {
		$this->add();
		$this->assertLessThanOrEqual( 1, $this->our_queries( static fn() => Status::line() ) );
	}

	public function test_line_runs_no_query_of_ours_after_a_table_error() {
		$this->assertSame( 0, $this->our_queries( static fn() => Status::line( 'Table is full' ) ) );
	}

	public function test_render_prints_the_wordpress_notice_for_each_level_escaped() {
		$red = Status::render( '<b>bad</b>' );
		$this->assertStringContainsString( 'class="notice notice-error inline"', $red );
		$this->assertStringContainsString( 'role="status"', $red );
		$this->assertStringContainsString( '&lt;b&gt;bad&lt;/b&gt;', $red );
		$this->assertStringNotContainsString( '<b>', $red );

		$grey = Status::render();
		$this->assertStringContainsString( 'class="notice inline"', $grey );
		$this->assertStringContainsString( '>Add snippet</a>', $grey );

		$this->add();
		$this->assertStringContainsString( 'class="notice notice-success inline"', Status::render() );

		$this->add( array( 'spot' => 'body_open' ) );
		$this->record_no_body_open( get_stylesheet() );
		$amber = Status::render();
		$this->assertStringContainsString( 'class="notice notice-warning inline"', $amber );
		$this->assertStringContainsString( 'Right after &lt;body&gt; opens', $amber );
	}

	/**
	 * How many queries naming our tables a call runs.
	 *
	 * @param callable $call The call.
	 * @return int
	 */
	private function our_queries( callable $call ): int {
		$count = 0;
		$watch = static function ( $sql ) use ( &$count ) {
			if ( false !== strpos( $sql, 'perfhfc_' ) ) {
				++$count;
			}
			return $sql;
		};
		add_filter( 'query', $watch );
		$call();
		remove_filter( 'query', $watch );
		return $count;
	}

	public function test_alert_failure_line_needs_alerts_on_and_an_error() {
		$line = 'The last change alert could not be sent: the site\'s email isn\'t working.';
		update_option( 'perfhfc_state', array( 'alert_error' => array( 'time' => 'x', 'reason' => 'y' ) ) );
		$this->assertStringNotContainsString( $line, Status::line()['text'] );
		update_option( 'perfhfc_settings', array( 'alerts' => true ) );
		$this->assertSame( $line, Status::line()['text'] );
		$this->assertSame( 'amber', Status::line()['level'] );
		add_filter( 'perfhfc_max_snippets', static fn() => 1 );
		$this->add();
		$this->assertSame( $line, Status::line()['text'], 'it outranks the cap line' );
		update_option( 'perfhfc_settings', array( 'alerts' => false ) );
		$this->assertStringNotContainsString( $line, Status::line()['text'] );
	}

	public function test_the_theme_line_outranks_the_alert_line() {
		update_option( 'perfhfc_settings', array( 'alerts' => true ) );
		update_option( 'perfhfc_state', array( 'alert_error' => array( 'time' => 'x', 'reason' => 'y' ) ) );
		$this->add( array( 'spot' => 'body_open' ) );
		$this->record_no_body_open( get_stylesheet() );
		$this->assertSame( self::THEME_ONE, Status::line()['text'] );
	}
}
