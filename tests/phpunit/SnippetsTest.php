<?php
/**
 * Tests for Snippets: the snippets table, the 100-snippet cap and the front-end count (SPEC §9, STANDARDS N8).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Snippets;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// Short one-line arrays of snippet values read better than one value per line here.
// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

/**
 * SPEC §8 F1/F2 and §9's `Snippets` component.
 */
class SnippetsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Real tables, so the queries run against InnoDB as they do in production.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::activate();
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
	}

	/**
	 * Insert a snippet with defaults overridden by $over.
	 *
	 * @param array<string, mixed> $over Values that differ from the defaults.
	 * @return int The new ID.
	 */
	private function add( array $over = array() ): int {
		return Snippets::insert(
			array_merge(
				array(
					'title'       => 'Tag',
					'code'        => '<script>1</script>',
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
	}

	public function test_insert_stores_revision_one_and_returns_the_id() {
		$id = $this->add( array( 'title' => 'GA' ) );
		$this->assertGreaterThan( 0, $id );

		$row = Snippets::get( $id );
		$this->assertSame( 'GA', $row['title'] );
		$this->assertSame( 1, $row['revision'] );
		$this->assertSame( $id, $row['id'] );
		$this->assertSame( 10, $row['priority'] );
	}

	public function test_update_changes_only_given_columns_and_sets_revision() {
		$id = $this->add( array( 'title' => 'Old', 'code' => 'keep me' ) );

		$this->assertTrue( Snippets::update( $id, array( 'title' => 'New' ), 2 ) );

		$row = Snippets::get( $id );
		$this->assertSame( 'New', $row['title'] );
		$this->assertSame( 'keep me', $row['code'] );
		$this->assertSame( 2, $row['revision'] );
	}

	public function test_delete_removes_the_row_and_get_of_missing_id_is_null() {
		$id = $this->add();
		$this->assertTrue( Snippets::delete( $id ) );
		$this->assertNull( Snippets::get( $id ) );
		$this->assertNull( Snippets::get( 999999 ) );
	}

	public function test_lock_returns_the_full_row() {
		$id  = $this->add( array( 'code' => 'x' ) );
		$row = Snippets::lock( $id );
		$this->assertSame( 'x', $row['code'] );
		$this->assertSame( 1, $row['revision'] );
		$this->assertNull( Snippets::lock( 999999 ) );
	}

	public function test_list_orders_by_spot_then_priority_then_id() {
		$footer = $this->add( array( 'spot' => 'footer', 'priority' => 1 ) );
		$body   = $this->add( array( 'spot' => 'body_open', 'priority' => 1 ) );
		$head20 = $this->add( array( 'spot' => 'head', 'priority' => 20 ) );
		$head5  = $this->add( array( 'spot' => 'head', 'priority' => 5 ) );
		$head5b = $this->add( array( 'spot' => 'head', 'priority' => 5 ) );

		$this->assertSame(
			array( $head5, $head5b, $head20, $body, $footer ),
			wp_list_pluck( Snippets::list(), 'id' )
		);
	}

	public function test_list_filters_by_status() {
		$on  = $this->add( array( 'status' => 'on' ) );
		$off = $this->add( array( 'status' => 'off' ) );

		$this->assertSame( array( $off ), wp_list_pluck( Snippets::list( 'off' ), 'id' ) );
		$this->assertSame( array( $on ), wp_list_pluck( Snippets::printable(), 'id' ) );
		$this->assertCount( 2, Snippets::list() );
	}

	public function test_printable_returns_only_on_rows_in_print_order_with_print_fields() {
		$this->add( array( 'status' => 'off', 'spot' => 'head' ) );
		$footer = $this->add( array( 'spot' => 'footer', 'priority' => 1 ) );
		$head   = $this->add( array( 'spot' => 'head', 'priority' => 9 ) );

		$rows = Snippets::printable();
		$this->assertSame( array( $head, $footer ), wp_list_pluck( $rows, 'id' ) );
		$this->assertSame( array( 'id', 'code', 'spot', 'rule', 'rule_values', 'audience', 'priority' ), array_keys( $rows[0] ) );
	}

	public function test_printable_is_a_single_query() {
		global $wpdb;
		$this->add();
		$before = $wpdb->num_queries;
		Snippets::printable();
		$this->assertSame( 1, $wpdb->num_queries - $before );
	}

	public function test_code_over_32_kb_is_shown_as_its_size_and_truncated() {
		global $wpdb;
		$id = $this->add();
		// Only a write around the plugin can make this; the limit is for what we show, not what is stored.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}perfhfc_snippets SET code = REPEAT('a', %d) WHERE id = %d", 2097152, $id ) );

		$row = Snippets::get( $id );
		$this->assertSame( 2097152, $row['code_bytes'] );
		$this->assertTrue( $row['too_big'] );
		$this->assertSame( 32768, strlen( $row['code'] ) );

		$listed = Snippets::list();
		$this->assertSame( 2097152, $listed[0]['code_bytes'] );
		$this->assertTrue( $listed[0]['too_big'] );
		$this->assertSame( 32768, strlen( $listed[0]['code'] ) );
	}

	public function test_max_is_100_by_default_and_the_filter_is_clamped() {
		$this->assertSame( 100, Snippets::max() );

		add_filter( 'perfhfc_max_snippets', static fn() => 0 );
		$this->assertSame( 1, Snippets::max() );
		remove_all_filters( 'perfhfc_max_snippets' );

		add_filter( 'perfhfc_max_snippets', static fn() => 750 );
		$this->assertSame( 500, Snippets::max() );
		remove_all_filters( 'perfhfc_max_snippets' );

		add_filter( 'perfhfc_max_snippets', static fn() => 250 );
		$this->assertSame( 250, Snippets::max() );
	}

	public function test_at_cap_is_true_at_the_limit() {
		global $wpdb;
		$this->assertFalse( Snippets::at_cap() );
				$values = array();
		for ( $i = 0; $i < 100; $i++ ) {
			$values[] = "('t', 'c', 'head', 'everywhere', '', 'everyone', 10, 'off', 1)";
		}
		// Bulk-insert, as the large product fixture does; the values are constants written here, not input.
		$wpdb->query( "INSERT INTO {$wpdb->prefix}perfhfc_snippets (title, code, spot, rule, rule_values, audience, priority, status, revision) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$this->assertSame( 100, Snippets::count() );
		$this->assertTrue( Snippets::at_cap() );
	}

	public function test_recount_front_sets_on_count_keeps_body_open_and_skips_unchanged_writes() {
		$front = array( 'on' => 0, 'body_open' => array( 'theme' => 'twenty', 'fires' => true ) );
		update_option( 'perfhfc_front', $front, true );
		$this->add( array( 'status' => 'on' ) );
		$this->add( array( 'status' => 'on' ) );
		$this->add( array( 'status' => 'off' ) );

		Snippets::recount_front();
		$stored = get_option( 'perfhfc_front' );
		$this->assertSame( 2, $stored['on'] );
		$this->assertSame( $front['body_open'], $stored['body_open'] );

		$fired = 0;
		$count = static function () use ( &$fired ) {
			++$fired;
		};
		add_action( 'update_option_perfhfc_front', $count );
		Snippets::recount_front();
		remove_action( 'update_option_perfhfc_front', $count );
		$this->assertSame( 0, $fired, 'An unchanged count must not write the option.' );
	}

	public function test_counts_gives_on_off_and_on_in_body_open_from_one_query() {
		$this->assertSame( array( 'on' => 0, 'off' => 0, 'on_body_open' => 0 ), Snippets::counts() );

		$this->add();
		$this->add( array( 'spot' => 'body_open' ) );
		$this->add( array( 'spot' => 'body_open' ) );
		$this->add( array( 'spot' => 'body_open', 'status' => 'off' ) );
		$this->add( array( 'spot' => 'footer', 'status' => 'off' ) );

		$this->assertSame( array( 'on' => 3, 'off' => 2, 'on_body_open' => 2 ), Snippets::counts() );
	}

	public function test_at_cap_uses_counts_given_to_it() {
		add_filter( 'perfhfc_max_snippets', static fn() => 2 );
		$this->assertTrue( Snippets::at_cap( array( 'on' => 1, 'off' => 1, 'on_body_open' => 0 ) ) );
		$this->assertFalse( Snippets::at_cap( array( 'on' => 1, 'off' => 0, 'on_body_open' => 0 ) ) );
	}
}
