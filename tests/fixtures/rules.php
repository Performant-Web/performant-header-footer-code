<?php
/**
 * The v0.2 rules fixture (SPEC §12): terms, a second author, six dated posts, a shop and a pricing page,
 * and one snippet for each new page rule, made through ChangeService as an administrator.
 * Run: wp eval-file wp-content/plugins/performant-header-footer-code/tests/fixtures/rules.php --user=admin
 * Replaces every snippet and history entry (like snippets.php) and drafts any other published post, so the
 * six are the newest; safe to run again. Prints the IDs as JSON.
 *
 * @package Performant\HeaderFooterCode
 */

use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\Snippets;
use Performant\HeaderFooterCode\History;

global $wpdb;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.WP.GlobalVariablesOverride
$wpdb->query( 'DELETE FROM ' . Snippets::table() );
$wpdb->query( 'DELETE FROM ' . History::table() );
// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
Snippets::recount_front();
wp_cache_delete( 'on', 'perfhfc' );

/**
 * A term by taxonomy and slug, made when missing.
 *
 * @param string $name     Name.
 * @param string $taxonomy Taxonomy.
 * @param int    $parent   Parent term ID.
 * @return int
 */
function perfhfc_fixture_term( $name, $taxonomy, $parent = 0 ) {
	$slug = sanitize_title( $name );
	$term = get_term_by( 'slug', $slug, $taxonomy );
	if ( $term ) {
		return (int) $term->term_id;
	}
	$made = wp_insert_term( $name, $taxonomy, array( 'parent' => $parent ) );
	if ( is_wp_error( $made ) ) {
		throw new RuntimeException( 'Fixture: could not add term ' . $name ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}
	return (int) $made['term_id'];
}

/**
 * A published post or page by type and slug; made when missing, otherwise brought back to these values.
 *
 * @param array<string,mixed> $args wp_insert_post arguments; post_name is required.
 * @return int
 */
function perfhfc_fixture_post( array $args ) {
	$type     = isset( $args['post_type'] ) ? $args['post_type'] : 'post';
	$existing = get_posts(
		array(
			'name'           => $args['post_name'],
			'post_type'      => $type,
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	if ( $existing ) {
		$args['ID'] = (int) $existing[0];
	}
	$id = wp_insert_post( array_merge( array( 'post_status' => 'publish' ), $args ), true );
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( 'Fixture: could not save ' . $args['post_name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}
	return (int) $id;
}

$perfhfc_news   = perfhfc_fixture_term( 'News', 'category' );
$perfhfc_local  = perfhfc_fixture_term( 'Local', 'category', $perfhfc_news );
$perfhfc_world  = perfhfc_fixture_term( 'World', 'category' );
$perfhfc_europe = perfhfc_fixture_term( 'Europe', 'category', $perfhfc_world );
$perfhfc_sale   = perfhfc_fixture_term( 'Sale', 'post_tag' );

$perfhfc_author = get_user_by( 'login', 'perfhfc-author2' );
$perfhfc_author = $perfhfc_author ? (int) $perfhfc_author->ID : (int) wp_insert_user(
	array(
		'user_login'   => 'perfhfc-author2',
		'user_pass'    => wp_generate_password( 24 ),
		'user_email'   => 'perfhfc-author2@example.test',
		'display_name' => 'Second Author',
		'role'         => 'author',
	)
);

$perfhfc_posts = array(
	'news'    => array( '2026-03-10 10:00:00', array( $perfhfc_news ), array() ),
	'local'   => array( '2026-03-20 10:00:00', array( $perfhfc_local ), array() ),
	'europe'  => array( '2026-04-05 10:00:00', array( $perfhfc_europe ), array() ),
	'sale'    => array( '2026-04-12 10:00:00', array( 1 ), array( $perfhfc_sale ) ),
	'plain-1' => array( '2026-04-20 10:00:00', array( 1 ), array() ),
	'plain-2' => array( '2026-04-25 10:00:00', array( 1 ), array() ),
);

$perfhfc_post_ids = array();
foreach ( $perfhfc_posts as $perfhfc_slug => $perfhfc_def ) {
	$perfhfc_post_ids[ $perfhfc_slug ] = perfhfc_fixture_post(
		array(
			'post_title'    => 'Fixture ' . $perfhfc_slug,
			'post_name'     => 'perfhfc-v02-' . $perfhfc_slug,
			'post_content'  => 'Fixture post.',
			'post_date'     => $perfhfc_def[0],
			'post_date_gmt' => $perfhfc_def[0],
			'post_author'   => 'plain-2' === $perfhfc_slug ? $perfhfc_author : 1,
			'post_category' => $perfhfc_def[1],
			'tags_input'    => $perfhfc_def[2],
		)
	);
}

// Any other published post (the sample post, a post an earlier spec made) would be among the newest: draft it.
foreach ( get_posts(
	array(
		'post_type'      => 'post',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'post__not_in'   => array_values( $perfhfc_post_ids ),
		'fields'         => 'ids',
	)
) as $perfhfc_other ) {
	wp_update_post(
		array(
			'ID'          => $perfhfc_other,
			'post_status' => 'draft',
		)
	);
}

$perfhfc_shop    = perfhfc_fixture_post(
	array(
		'post_type'    => 'page',
		'post_title'   => 'Shop',
		'post_name'    => 'shop',
		'post_content' => 'Shop.',
	)
);
$perfhfc_boots   = perfhfc_fixture_post(
	array(
		'post_type'    => 'page',
		'post_title'   => 'Boots',
		'post_name'    => 'boots',
		'post_parent'  => $perfhfc_shop,
		'post_content' => 'Boots.',
	)
);
$perfhfc_pricing = perfhfc_fixture_post(
	array(
		'post_type'    => 'page',
		'post_title'   => 'Pricing',
		'post_name'    => 'pricing',
		'post_content' => 'Pricing.',
	)
);

// The pretty addresses (category archives, nested pages) need current rewrite rules.
flush_rewrite_rules();

$perfhfc_rows = array(
	array( 'terms', 'category:' . $perfhfc_news . ',post_tag:' . $perfhfc_sale ),
	array( 'archives', 'author,date' ),
	array( 'latest', '2' ),
	array( 'urls', "/shop/*\n/pricing" ),
);

$perfhfc_ids = array();
foreach ( $perfhfc_rows as $perfhfc_row ) {
	$perfhfc_result = ChangeService::commit(
		'added',
		0,
		array(
			'title'       => 'Fixture v0.2 ' . $perfhfc_row[0],
			'code'        => '<!-- perfhfc-v02-' . $perfhfc_row[0] . ' -->',
			'spot'        => 'footer',
			'rule'        => $perfhfc_row[0],
			'rule_values' => $perfhfc_row[1],
			'audience'    => 'everyone',
			'priority'    => 10,
			'status'      => 'on',
		)
	);
	if ( 'saved' !== $perfhfc_result['status'] ) {
		throw new RuntimeException( 'Fixture: could not add ' . $perfhfc_row[0] . ' (' . $perfhfc_result['status'] . ').' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}
	$perfhfc_ids[ $perfhfc_row[0] ] = $perfhfc_result['id'];
}

echo wp_json_encode(
	array(
		'ids'    => $perfhfc_ids,
		'posts'  => $perfhfc_post_ids,
		'terms'  => array(
			'news'  => $perfhfc_news,
			'world' => $perfhfc_world,
		),
		'author' => $perfhfc_author,
		'shop'   => $perfhfc_shop,
		'boots'  => $perfhfc_boots,
	)
) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
