<?php
/**
 * Tests for Printer: the snippets that apply, printed at their spots (SPEC §8 F2, §10; Must never 1, 2, 3).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Plugin;
use Performant\HeaderFooterCode\Printer;
use ReflectionProperty;
use WP_UnitTestCase;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Printer against real tables and WordPress's in-process object cache (standing in for a persistent one, #9).
 */
class PrinterTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::activate();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	public function tear_down() {
		remove_all_filters( 'perfhfc_print' );
		remove_all_filters( 'perfhfc_hook_priority' );
		remove_all_filters( 'query' );
		$this->go_to( '/' );
		set_current_screen( 'front' );
		$this->wipe();
		Printer::prepare();
		wp_set_current_user( 0 );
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

	/**
	 * Add a snippet through ChangeService; returns its ID.
	 *
	 * @param array<string, mixed> $over Values to change.
	 * @return int
	 */
	private function add( array $over = array() ): int {
		$result = ChangeService::commit(
			'added',
			0,
			array_merge(
				array(
					'title'       => 'Snippet',
					'code'        => '<meta name="perfhfc-test" content="1" />',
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
		$this->assertSame( 'saved', $result['status'] );
		return (int) $result['id'];
	}

	/**
	 * What a hook prints, after prepare() on this URL.
	 *
	 * @param string $hook wp_head, wp_body_open or wp_footer.
	 * @return string
	 */
	private function printed( string $hook ): string {
		$printer = array( Printer::class, 'print_' . array( 'wp_head' => 'head', 'wp_body_open' => 'body_open', 'wp_footer' => 'footer' )[ $hook ] );
		ob_start();
		if ( false !== has_action( $hook, $printer ) ) {
			call_user_func( $printer );
		}
		return (string) ob_get_clean();
	}

	private function count_queries( callable $run ): int {
		global $wpdb;
		$before = $wpdb->num_queries;
		$run();
		return $wpdb->num_queries - $before;
	}

	public function test_boot_adds_no_template_redirect_when_no_snippet_is_on() {
		$booted = new ReflectionProperty( Plugin::class, 'booted' );
		$booted->setAccessible( true );
		remove_action( 'template_redirect', array( Printer::class, 'prepare' ) );

		update_option( 'perfhfc_front', array( 'on' => 0 ) );
		$booted->setValue( null, false );
		Plugin::boot();
		$this->assertFalse( has_action( 'template_redirect', array( Printer::class, 'prepare' ) ) );

		update_option( 'perfhfc_front', array( 'on' => 1 ) );
		$booted->setValue( null, false );
		Plugin::boot();
		$this->assertSame( 10, has_action( 'template_redirect', array( Printer::class, 'prepare' ) ) );
		remove_action( 'template_redirect', array( Printer::class, 'prepare' ) );
	}

	public function test_prints_in_order_of_priority_then_id_each_followed_by_a_line_break() {
		$this->add( array( 'code' => '<!-- a20 -->', 'priority' => 20 ) );
		$this->add( array( 'code' => '<!-- b5 -->', 'priority' => 5 ) );
		$this->add( array( 'code' => '<!-- c5 -->', 'priority' => 5 ) );
		$this->add( array( 'code' => '<!-- foot -->', 'spot' => 'footer' ) );
		$this->add( array( 'code' => '<!-- body -->', 'spot' => 'body_open' ) );
		$this->go_to( '/' );
		Printer::prepare();

		$this->assertSame( "<!-- b5 -->\n<!-- c5 -->\n<!-- a20 -->\n", $this->printed( 'wp_head' ) );
		$this->assertSame( "<!-- body -->\n", $this->printed( 'wp_body_open' ) );
		$this->assertSame( "<!-- foot -->\n", $this->printed( 'wp_footer' ) );
		$this->assertSame( 1, has_action( 'wp_head', array( Printer::class, 'print_head' ) ) );
		$this->assertSame( 1, has_action( 'wp_body_open', array( Printer::class, 'print_body_open' ) ) );
		$this->assertSame( 100, has_action( 'wp_footer', array( Printer::class, 'print_footer' ) ) );
	}

	public function test_code_is_echoed_exactly_as_stored_never_run() {
		$this->add( array( 'code' => "<?php echo 'PWNED-' . ( 6 * 7 ); ?>" ) );
		$this->go_to( '/' );
		Printer::prepare();
		$this->assertSame( "<?php echo 'PWNED-' . ( 6 * 7 ); ?>\n", $this->printed( 'wp_head' ) );
	}

	public function test_a_spot_with_no_snippet_gets_no_printer() {
		$this->add();
		$this->go_to( '/' );
		Printer::prepare();
		$this->assertFalse( has_action( 'wp_footer', array( Printer::class, 'print_footer' ) ) );
		$this->assertFalse( has_action( 'wp_body_open', array( Printer::class, 'print_body_open' ) ) );
	}

	public function test_perfhfc_print_may_stop_a_snippet_but_never_start_one() {
		$stopped = $this->add( array( 'code' => '<!-- stopped -->' ) );
		$this->add( array( 'code' => '<!-- kept -->' ) );
		$this->add( array( 'code' => '<!-- other page -->', 'rule' => 'only_ids', 'rule_values' => '999999' ) );
		add_filter( 'perfhfc_print', static fn( $keep, $row ) => $stopped === $row['id'] ? false : $keep, 10, 2 );
		$this->go_to( '/' );
		Printer::prepare();
		$this->assertSame( "<!-- kept -->\n", $this->printed( 'wp_head' ) );
	}

	public function test_perfhfc_hook_priority_moves_the_footer_printer() {
		$this->add( array( 'spot' => 'footer' ) );
		add_filter( 'perfhfc_hook_priority', static fn( $priority, $spot ) => 'footer' === $spot ? 5 : $priority, 10, 2 );
		$this->go_to( '/' );
		Printer::prepare();
		$this->assertSame( 5, has_action( 'wp_footer', array( Printer::class, 'print_footer' ) ) );
	}

	public function test_a_non_integer_priority_falls_back_to_the_default() {
		$this->add( array( 'spot' => 'footer' ) );
		add_filter( 'perfhfc_hook_priority', static fn() => 'late' );
		$this->go_to( '/' );
		Printer::prepare();
		$this->assertSame( 100, has_action( 'wp_footer', array( Printer::class, 'print_footer' ) ) );
	}

	public function test_one_query_then_none_while_cached_and_reloaded_after_a_change() {
		$id = $this->add( array( 'code' => '<!-- cached -->' ) );
		$this->go_to( '/' );

		$this->assertSame( 1, $this->count_queries( array( Printer::class, 'prepare' ) ), '+1 query with snippets on (SPEC §10)' );
		$this->assertSame( 0, $this->count_queries( array( Printer::class, 'prepare' ) ), '0 queries once cached' );
		$this->assertSame( "<!-- cached -->\n", $this->printed( 'wp_head' ) );

		$this->assertSame( 'saved', ChangeService::commit( 'off', $id )['status'] );
		$this->assertSame( 1, $this->count_queries( array( Printer::class, 'prepare' ) ) );
		$this->assertSame( '', $this->printed( 'wp_head' ) );
		$this->assertFalse( has_action( 'wp_head', array( Printer::class, 'print_head' ) ) );
	}

	public function test_an_empty_set_is_cached_too() {
		$this->go_to( '/' );
		$this->assertSame( 1, $this->count_queries( array( Printer::class, 'prepare' ) ) );
		$this->assertSame( 0, $this->count_queries( array( Printer::class, 'prepare' ) ) );
	}

	public function test_not_a_front_end_page_adds_no_printer_and_no_query() {
		$this->add();
		$this->go_to( '/?feed=rss2' );
		$this->assertSame( 0, $this->count_queries( array( Printer::class, 'prepare' ) ) );
		$this->assertFalse( has_action( 'wp_head', array( Printer::class, 'print_head' ) ) );

		$this->go_to( '/' );
		set_current_screen( 'dashboard' );
		Printer::prepare();
		$this->assertFalse( has_action( 'wp_head', array( Printer::class, 'print_head' ) ) );
	}

	public function test_a_missing_table_prints_nothing() {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfhfc_snippets" );
		wp_cache_delete( 'on', 'perfhfc' );
		$this->go_to( '/' );
		Printer::prepare();
		$this->assertFalse( has_action( 'wp_head', array( Printer::class, 'print_head' ) ) );
	}
}
