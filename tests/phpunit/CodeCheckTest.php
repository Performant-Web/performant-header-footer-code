<?php
/**
 * Tests for CodeCheck.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\CodeCheck;
use WP_UnitTestCase;

/**
 * SPEC §8 F1's checks, warnings and hosts.
 */
class CodeCheckTest extends WP_UnitTestCase {

	private const PHP_MSG = 'This code contains PHP (`<?php`). This plugin never runs PHP: remove it, or put PHP code in a child theme or a must-use plugin.';
	private const BAD     = " has a value this plugin doesn't accept.";

	private function run_check( array $over = array() ): array {
		return CodeCheck::check( array_merge( array( 'code' => '<b>x</b>' ), $over ) );
	}

	private function rule_check( string $rule, array $values ): array {
		return $this->run_check(
			array(
				'rule' => $rule,
				$rule  => $values,
			)
		);
	}

	public function test_php_is_refused_in_any_case() {
		foreach ( array( '<?PHP phpinfo(); ?>', '<?php', '<?= 1 ?>' ) as $code ) {
			$r = $this->run_check( array( 'code' => $code ) );
			$this->assertFalse( $r['ok'] );
			$this->assertSame( self::PHP_MSG, $r['error'] );
		}
		$this->assertTrue( $this->run_check( array( 'code' => '<!-- comment -->' ) )['ok'] );
	}

	public function test_size_limits() {
		$r = $this->run_check( array( 'code' => str_repeat( 'a', 32769 ) ) );
		$this->assertSame( 'This code is 33 KB. The limit is 32 KB.', $r['error'] );
		$this->assertTrue( $this->run_check( array( 'code' => str_repeat( 'é', 16384 ) ) )['ok'] );
		$this->assertSame( 'Add some code, or delete this snippet.', $this->run_check( array( 'code' => " \n\t" ) )['error'] );
	}

	public function test_ids_are_resolved_and_ignored() {
		$page  = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		$trash = self::factory()->post->create( array( 'post_status' => 'trash' ) );

		$r = $this->run_check(
			array(
				'rule' => 'only_ids',
				'ids'  => "$page, 99999, abc",
			)
		);
		$this->assertTrue( $r['ok'] );
		$this->assertSame( (string) $page, $r['values']['rule_values'] );
		$this->assertSame( array( '99999', 'abc' ), $r['ignored'] );

		$r = $this->run_check(
			array(
				'rule' => 'except_ids',
				'ids'  => (string) $trash,
			)
		);
		$this->assertSame( 'Enter at least one ID of an existing post or page.', $r['error'] );

		$r = $this->run_check(
			array(
				'rule' => 'only_ids',
				'ids'  => implode( ',', range( 1, 51 ) ),
			)
		);
		$this->assertSame( 'Pages' . self::BAD, $r['error'] );
	}

	public function test_post_types() {
		$this->assertSame( 'Tick at least one post type.', $this->run_check( array( 'rule' => 'post_types' ) )['error'] );
		$r = $this->run_check(
			array(
				'rule'       => 'post_types',
				'post_types' => array( 'nope' ),
			)
		);
		$this->assertSame( 'Pages' . self::BAD, $r['error'] );
		$r = $this->run_check(
			array(
				'rule'       => 'post_types',
				'post_types' => array_fill( 0, 21, 'post' ),
			)
		);
		$this->assertSame( 'Pages' . self::BAD, $r['error'] );
		$r = $this->run_check(
			array(
				'rule'       => 'post_types',
				'post_types' => array( 'post', 'page' ),
			)
		);
		$this->assertSame( 'page,post', $r['values']['rule_values'] );
	}

	public function test_values_outside_their_rule() {
		$this->assertSame( 'Where' . self::BAD, $this->run_check( array( 'spot' => 'sidebar' ) )['error'] );
		$this->assertSame( 'Order' . self::BAD, $this->run_check( array( 'priority' => 0 ) )['error'] );
		$this->assertSame( 'Order' . self::BAD, $this->run_check( array( 'priority' => 1000 ) )['error'] );
		$this->assertSame( 'Visitors' . self::BAD, $this->run_check( array( 'audience' => 'admins' ) )['error'] );
		$this->assertSame( 'Title' . self::BAD, $this->run_check( array( 'title' => str_repeat( 'a', 101 ) ) )['error'] );
		$this->assertSame( 'Title' . self::BAD, $this->run_check( array( 'title' => "bad \xC3\x28" ) )['error'] );
		$title = str_repeat( 'é', 100 );
		$this->assertSame( $title, $this->run_check( array( 'title' => $title ) )['values']['title'] );
		$this->assertSame( 'Untitled snippet', $this->run_check( array( 'title' => '  ' ) )['values']['title'] );
	}

	public function test_warnings() {
		$this->assertSame(
			array( 'This code opens 2 `<script>` tags and closes 1. Check that it was copied whole.' ),
			CodeCheck::warnings( '<script>a()</script><script>b()' )
		);
		$this->assertSame(
			array( 'This code builds or loads addresses while it runs, so the hosts below may be incomplete.' ),
			CodeCheck::warnings( '<script>fetch(u)</script>' )
		);
		$this->assertSame( array(), CodeCheck::warnings( '<b>x</b>' ) );
	}

	public function test_hosts() {
		$ga = '<script async src="https://www.googletagmanager.com/gtag/js?id=G-TEST123"></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Test data.
		$this->assertSame( array( 'www.googletagmanager.com' ), CodeCheck::hosts( $ga ) );
		$this->assertSame( array( 'cdn.example.com', '203.0.113.5' ), CodeCheck::hosts( '//CDN.Example.com/x.js http://203.0.113.5/p //cdn.example.com/y' ) );
		$many = '';
		for ( $i = 1; $i <= 25; $i++ ) {
			$many .= "//h$i.example.com/ ";
		}
		$hosts = CodeCheck::hosts( $many );
		$this->assertCount( 20, $hosts );
		$this->assertSame( 'h1.example.com', $hosts[0] );
	}

	public function test_hosts_line() {
		$own = wp_parse_url( home_url(), PHP_URL_HOST );
		$this->assertSame( '', CodeCheck::hosts_line( array() ) );
		$this->assertSame(
			"Hosts named in the code (may be incomplete): a.example.com, $own (this site)",
			CodeCheck::hosts_line( array( 'a.example.com', $own ) )
		);
	}

	public function test_archives_and_terms() {
		$this->assertSame( 'Tick at least one kind of archive.', $this->run_check( array( 'rule' => 'archives' ) )['error'] );
		$r = $this->rule_check( 'archives', array( 'date', 'author', 'date' ) );
		$this->assertSame( 'author,date', $r['values']['rule_values'] );

		$cat = self::factory()->category->create();
		$r   = $this->rule_check( 'terms', array( "category:$cat", 'category:99999' ) );
		$this->assertTrue( $r['ok'] );
		$this->assertSame( "category:$cat", $r['values']['rule_values'] );
		$this->assertSame( array( 'category:99999' ), $r['ignored'] );

		$this->assertSame( 'Tick at least one term.', $this->run_check( array( 'rule' => 'terms' ) )['error'] );
		$this->assertSame( 'Tick at least one term.', $this->rule_check( 'terms', array( 'category:99999' ) )['error'] );
	}

	public function test_terms_and_archives_outside_their_rule() {
		$many = array_map( static fn( $i ) => "category:$i", range( 1, 51 ) );
		$this->assertSame( 'Pages' . self::BAD, $this->rule_check( 'terms', $many )['error'] );
		$this->assertSame( 'Pages' . self::BAD, $this->rule_check( 'terms', array( 'category:abc' ) )['error'] );
		$this->assertSame( 'Pages' . self::BAD, $this->rule_check( 'archives', array( 'weekly' ) )['error'] );
	}

	private const ADDRESS_MSG = 'Address %d must start with /, have no ? or #, and use * only at the end.';

	private function urls_check( string $urls ): array {
		return $this->run_check(
			array(
				'rule' => 'urls',
				'urls' => $urls,
			)
		);
	}

	public function test_urls_refuse_a_bad_line_naming_its_number_as_typed() {
		foreach ( array( 'shop', '/a?b=1', '/x*y', '/a#b' ) as $line ) {
			$this->assertSame( sprintf( self::ADDRESS_MSG, 1 ), $this->urls_check( $line )['error'], $line );
		}
		$this->assertSame( sprintf( self::ADDRESS_MSG, 2 ), $this->urls_check( "\nshop" )['error'] );
		$this->assertSame( sprintf( self::ADDRESS_MSG, 3 ), $this->urls_check( "/ok\r\n\r\nshop" )['error'] );
	}

	public function test_urls_length_count_and_empty() {
		$this->assertTrue( $this->urls_check( '/' . str_repeat( 'é', 199 ) )['ok'] );
		$this->assertSame( sprintf( self::ADDRESS_MSG, 1 ), $this->urls_check( '/' . str_repeat( 'a', 200 ) )['error'] );
		$many = implode( "\n", array_map( static fn( $i ) => "/p$i", range( 1, 21 ) ) );
		$this->assertSame( 'Pages' . self::BAD, $this->urls_check( $many )['error'] );
		$this->assertTrue( $this->urls_check( implode( "\n", array_map( static fn( $i ) => "/p$i", range( 1, 20 ) ) ) . "\n/p1" )['ok'] );
		$this->assertSame( 'Enter at least one address.', $this->urls_check( " \n\r\n  " )['error'] );
	}

	public function test_urls_store_kept_lines_in_order_without_blanks_or_repeats() {
		$r = $this->urls_check( "  /shop/* \n\n/about\r\n/shop/*\n/" );
		$this->assertTrue( $r['ok'] );
		$this->assertSame( 'urls', $r['values']['rule'] );
		$this->assertSame( "/shop/*\n/about\n/", $r['values']['rule_values'] );
	}

	private function latest_check( string $n ): array {
		return $this->run_check(
			array(
				'rule'   => 'latest',
				'latest' => $n,
			)
		);
	}

	public function test_latest_takes_a_whole_number_from_1_to_20() {
		foreach ( array( '0', '21', 'abc', '', '5.5' ) as $n ) {
			$r = $this->latest_check( $n );
			$this->assertSame( 'Pages' . self::BAD, $r['error'], "latest = '$n'" );
		}
		foreach ( array( '1', '20' ) as $n ) {
			$r = $this->latest_check( $n );
			$this->assertTrue( $r['ok'], $n );
			$this->assertSame( 'latest', $r['values']['rule'] );
			$this->assertSame( $n, $r['values']['rule_values'] );
		}
	}
}
