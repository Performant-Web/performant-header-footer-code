<?php
/**
 * Does a snippet's page rule and visitor rule match this request? (SPEC §8 F2)
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

/**
 * Pure decisions against the main query. Adds no query, apart from the one newest-posts list
 * the latest rule reads on a single post (SPEC §10 v0.2).
 */
final class Rules {

	/** The most posts a latest rule may name (SPEC §8 F8). */
	public const MAX_LATEST = 20;

	/**
	 * The newest published post IDs, keyed by the posts cache's last_changed, so every latest snippet
	 * on a page shares one query and a change to any post starts a fresh list.
	 *
	 * @var array{key:string,ids:int[]}|null
	 */
	private static $newest = null;

	/**
	 * Does the snippet's page rule and visitor rule both match this request?
	 *
	 * @param array<string,mixed> $snippet Carries rule, rule_values and audience.
	 * @return bool
	 */
	public static function applies( array $snippet ) {
		return self::page_matches( $snippet ) && self::visitor_matches( $snippet );
	}

	/**
	 * Does the snippet's page rule match the main query? An unknown rule matches nothing.
	 *
	 * @param array<string,mixed> $snippet Carries rule and rule_values.
	 * @return bool
	 */
	public static function page_matches( array $snippet ) {
		$rule = isset( $snippet['rule'] ) ? (string) $snippet['rule'] : '';
		$ids  = self::ids( $snippet );

		if ( 'everywhere' === $rule ) {
			return true;
		}
		if ( 'front_page' === $rule ) {
			return is_front_page();
		}
		if ( 'only_ids' === $rule ) {
			return self::on_listed_page( $ids );
		}
		if ( 'except_ids' === $rule ) {
			return ! self::on_listed_page( $ids );
		}
		if ( 'post_types' === $rule ) {
			return self::is_listed_post_type( $snippet );
		}
		if ( 'terms' === $rule ) {
			return self::on_listed_term( self::split( $snippet ) );
		}
		if ( 'archives' === $rule ) {
			return self::on_listed_archive( self::split( $snippet ) );
		}
		if ( 'urls' === $rule ) {
			return self::on_listed_address( $snippet );
		}
		if ( 'latest' === $rule ) {
			return self::is_newest_post( $snippet );
		}
		return false;
	}

	/**
	 * Does the snippet's visitor rule match this visitor? An unknown audience matches nothing.
	 *
	 * @param array<string,mixed> $snippet Carries audience.
	 * @return bool
	 */
	public static function visitor_matches( array $snippet ) {
		$audience = isset( $snippet['audience'] ) ? (string) $snippet['audience'] : '';

		if ( 'everyone' === $audience ) {
			return true;
		}
		if ( 'logged_out' === $audience ) {
			return ! is_user_logged_in();
		}
		return false;
	}

	/**
	 * Is the request one of the listed IDs: a single post or page, or the static posts page as the home page?
	 *
	 * @param int[] $ids Positive post IDs.
	 * @return bool
	 */
	private static function on_listed_page( array $ids ) {
		if ( ! $ids ) {
			return false;
		}
		if ( is_singular() && in_array( (int) get_queried_object_id(), $ids, true ) ) {
			return true;
		}
		return is_home()
			&& 'page' === get_option( 'show_on_front' )
			&& in_array( (int) get_option( 'page_for_posts' ), $ids, true );
	}

	/**
	 * Is the request a post in a listed term, or the archive of one? Child terms are not included.
	 *
	 * @param string[] $pairs Stored taxonomy:id pairs.
	 * @return bool
	 */
	private static function on_listed_term( array $pairs ) {
		$by_taxonomy = array();
		foreach ( $pairs as $pair ) {
			$parts = explode( ':', $pair, 2 );
			if ( 2 === count( $parts ) && taxonomy_exists( $parts[0] ) ) {
				$by_taxonomy[ $parts[0] ][] = (int) $parts[1];
			}
		}
		if ( is_singular() ) {
			foreach ( $by_taxonomy as $taxonomy => $ids ) {
				if ( has_term( $ids, $taxonomy, get_queried_object_id() ) ) {
					return true;
				}
			}
			return false;
		}
		$object = ( is_category() || is_tag() || is_tax() ) ? get_queried_object() : null;
		return $object instanceof \WP_Term && in_array( $object->taxonomy . ':' . $object->term_id, $pairs, true );
	}

	/**
	 * Is the request one of the listed kinds of archive?
	 *
	 * @param string[] $kinds Stored kinds.
	 * @return bool
	 */
	private static function on_listed_archive( array $kinds ) {
		return ( in_array( 'taxonomy', $kinds, true ) && ( is_category() || is_tag() || is_tax() ) )
			|| ( in_array( 'author', $kinds, true ) && is_author() )
			|| ( in_array( 'date', $kinds, true ) && is_date() )
			|| ( in_array( 'post_type', $kinds, true ) && is_post_type_archive() );
	}

	/**
	 * Does the request's path, from the site's own root, equal a listed address or start with one ending in *?
	 * Reads only the request and home_url(), so it works on any front-end page, 404 included.
	 *
	 * @param array<string,mixed> $snippet Carries rule_values, newline-separated addresses.
	 * @return bool
	 */
	private static function on_listed_address( array $snippet ) {
		$path = self::request_path();
		foreach ( explode( "\n", isset( $snippet['rule_values'] ) ? (string) $snippet['rule_values'] : '' ) as $address ) {
			if ( '' === $address ) {
				continue;
			}
			if ( '*' === substr( $address, -1 ) ) {
				if ( 0 === strpos( $path, substr( $address, 0, -1 ) ) ) {
					return true;
				}
				continue;
			}
			if ( self::untrail( $address ) === $path ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The request's decoded path, relative to the site's own path, without a trailing slash (but at least /).
	 *
	 * @return string
	 */
	private static function request_path() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared, never printed or stored.
		$path = rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		$home = self::untrail( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '/' !== $home && ( $path === $home || 0 === strpos( $path, $home . '/' ) ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		return self::untrail( '' === $path ? '/' : $path );
	}

	/**
	 * A path without its trailing slash; the root stays /.
	 *
	 * @param string $path A path.
	 * @return string
	 */
	private static function untrail( string $path ) {
		$trimmed = rtrim( $path, '/' );
		return '' === $trimmed ? '/' : $trimmed;
	}

	/**
	 * Is the request a single post of one of the listed post types that still exist?
	 *
	 * @param array<string,mixed> $snippet Carries rule_values.
	 * @return bool
	 */
	private static function is_listed_post_type( array $snippet ) {
		$types = array_values( array_filter( self::split( $snippet ), 'post_type_exists' ) );
		return $types && is_singular( $types );
	}

	/**
	 * Is the request a single post among the newest N published posts? Other pages run no query.
	 *
	 * @param array<string,mixed> $snippet Carries rule_values, the number N.
	 * @return bool
	 */
	private static function is_newest_post( array $snippet ) {
		$count = isset( $snippet['rule_values'] ) ? (string) $snippet['rule_values'] : '';
		if ( ! preg_match( '/^\d+$/', $count ) || (int) $count < 1 || ! is_singular( 'post' ) ) {
			return false;
		}
		$newest = array_slice( self::newest_ids(), 0, min( (int) $count, self::MAX_LATEST ) );
		return in_array( (int) get_queried_object_id(), $newest, true );
	}

	/**
	 * The newest published post IDs, newest first by date and then by ID: one query for the largest N,
	 * cached by core's query cache against last_changed (0 queries with a persistent object cache).
	 *
	 * @return int[]
	 */
	private static function newest_ids() {
		$key = (string) wp_cache_get_last_changed( 'posts' );
		if ( null === self::$newest || self::$newest['key'] !== $key ) {
			$query        = new \WP_Query(
				array(
					'post_type'           => 'post',
					'post_status'         => 'publish',
					'orderby'             => array(
						'date' => 'DESC',
						'ID'   => 'DESC',
					),
					'fields'              => 'ids',
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
					'posts_per_page'      => self::MAX_LATEST,
				)
			);
			self::$newest = array(
				'key' => $key,
				'ids' => wp_parse_id_list( (array) $query->posts ),
			);
		}
		return self::$newest['ids'];
	}

	/**
	 * The stored IDs, as positive integers. Anything else never matches.
	 *
	 * @param array<string,mixed> $snippet Carries rule_values.
	 * @return int[]
	 */
	private static function ids( array $snippet ) {
		$ids = array_map( 'intval', self::split( $snippet ) );
		return array_values( array_filter( $ids, static fn( int $id ): bool => $id > 0 ) );
	}

	/**
	 * The comma-separated rule values, as a list of strings.
	 *
	 * @param array<string,mixed> $snippet Carries rule_values.
	 * @return string[]
	 */
	private static function split( array $snippet ) {
		$values = isset( $snippet['rule_values'] ) ? (string) $snippet['rule_values'] : '';
		return '' === $values ? array() : explode( ',', $values );
	}
}
