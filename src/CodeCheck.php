<?php
/**
 * The save checks, the warnings and the hosts list for a snippet's code.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

/**
 * Pure checks over a submitted array (SPEC §8 F1), apart from the post lookups for the ID check.
 * Never runs, writes or fetches anything it is given.
 */
final class CodeCheck {

	public const MAX_BYTES = 32768;
	public const MAX_TITLE = 100;
	public const MAX_IDS   = 50;
	public const MAX_TYPES = 20;
	public const MAX_HOSTS = 20;
	public const MAX_URLS  = 20;
	public const MAX_URL   = 200;

	private const HOST_PATTERN   = '~(?:https?:)?//([a-z0-9.-]+\.[a-z]{2,}|\d{1,3}(?:\.\d{1,3}){3})~i';
	private const DYNAMIC_TOKENS = array( 'import(', 'fetch(', 'atob(', 'eval(', 'new Function', 'document.write', 'createElement(', 'data:' );
	private const SPOTS          = array( 'head', 'body_open', 'footer' );
	private const RULES          = array( 'everywhere', 'front_page', 'only_ids', 'except_ids', 'post_types', 'terms', 'archives', 'urls', 'latest' );
	private const KINDS          = array( 'taxonomy', 'author', 'date', 'post_type' );
	private const AUDIENCES      = array( 'everyone', 'logged_out' );
	private const LABELS         = array(
		'title'      => 'Title',
		'code'       => 'Code',
		'spot'       => 'Where',
		'rule'       => 'Pages',
		'ids'        => 'Pages',
		'post_types' => 'Pages',
		'terms'      => 'Pages',
		'archives'   => 'Pages',
		'urls'       => 'Pages',
		'latest'     => 'Pages',
		'audience'   => 'Visitors',
		'priority'   => 'Order',
		'status'     => 'On',
	);

	/**
	 * Check and normalise a submitted snippet.
	 *
	 * @param array<string,mixed> $input Keys: title, code, spot, rule, ids, post_types, terms, archives, urls, latest, audience, priority, status.
	 * @return array{ok:bool,error:string,values:array<string,mixed>,ignored:string[]}
	 */
	public static function check( array $input ): array {
		$in    = self::read( $input );
		$error = self::first_error( $in );
		$ids   = array(
			'kept'    => array(),
			'ignored' => array(),
		);
		if ( '' === $error && 'urls' === $in['rule'] ) {
			$error = self::urls_error( $in['urls'] );
		}
		if ( '' === $error ) {
			$ids   = self::resolve_ids( $in );
			$error = self::ids_and_types_error( $in, $ids['kept'] );
		}
		if ( '' !== $error ) {
			return array(
				'ok'      => false,
				'error'   => $error,
				'values'  => array(),
				'ignored' => array(),
			);
		}

		$title = trim( $in['title'] );
		return array(
			'ok'      => true,
			'error'   => '',
			'values'  => array(
				'title'       => '' === $title ? 'Untitled snippet' : $title,
				'code'        => $in['code'],
				'spot'        => $in['spot'],
				'rule'        => $in['rule'],
				'rule_values' => self::rule_values( $in, $ids['kept'] ),
				'audience'    => $in['audience'],
				'priority'    => (int) $in['priority'],
				'status'      => 'on' === $in['status'] ? 'on' : 'off',
			),
			'ignored' => $ids['ignored'],
		);
	}

	/**
	 * The warnings that never block a save.
	 *
	 * @param string $code The snippet's code.
	 * @return string[]
	 */
	public static function warnings( string $code ): array {
		$warnings = array();
		$opens    = (int) preg_match_all( '/<script/i', $code );
		$closes   = (int) preg_match_all( '~</script>~i', $code );
		if ( $opens !== $closes ) {
			$warnings[] = sprintf( 'This code opens %d `<script>` tags and closes %d. Check that it was copied whole.', $opens, $closes );
		}
		foreach ( self::DYNAMIC_TOKENS as $token ) {
			if ( false !== stripos( $code, $token ) ) {
				$warnings[] = 'This code builds or loads addresses while it runs, so the hosts below may be incomplete.';
				break;
			}
		}
		return $warnings;
	}

	/**
	 * The hosts the code names: lower-cased, no duplicates, the first 20 in order of appearance.
	 *
	 * @param string $code The snippet's code.
	 * @return string[]
	 */
	public static function hosts( string $code ): array {
		if ( ! preg_match_all( self::HOST_PATTERN, $code, $matches ) ) {
			return array();
		}
		$hosts = array_unique( array_map( 'strtolower', $matches[1] ) );
		return array_slice( array_values( $hosts ), 0, self::MAX_HOSTS );
	}

	/**
	 * The line shown under a snippet, or '' for no hosts.
	 *
	 * @param string[] $hosts From hosts().
	 */
	public static function hosts_line( array $hosts ): string {
		if ( ! $hosts ) {
			return '';
		}
		$own = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		foreach ( $hosts as $i => $host ) {
			if ( '' !== $own && $host === $own ) {
				$hosts[ $i ] = $host . ' (this site)';
			}
		}
		return 'Hosts named in the code (may be incomplete): ' . implode( ', ', $hosts );
	}

	/**
	 * Read the input into strings with defaults.
	 *
	 * @param array<string,mixed> $input Raw input.
	 * @return array<string,mixed>
	 */
	private static function read( array $input ): array {
		$str  = static function ( string $key, string $fallback = '' ) use ( $input ): string {
			return isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? (string) $input[ $key ] : $fallback;
		};
		$list = static function ( string $key ) use ( $input ): array {
			$raw = isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? $input[ $key ] : array();
			return array_values( array_map( static fn( $t ): string => is_scalar( $t ) ? (string) $t : "\xff", $raw ) );
		};
		return array(
			'title'      => $str( 'title' ),
			'code'       => $str( 'code' ),
			'spot'       => $str( 'spot', 'head' ),
			'rule'       => $str( 'rule', 'everywhere' ),
			'ids'        => $str( 'ids' ),
			'post_types' => $list( 'post_types' ),
			'terms'      => $list( 'terms' ),
			'archives'   => $list( 'archives' ),
			'urls'       => $str( 'urls' ),
			'latest'     => $str( 'latest' ),
			'audience'   => $str( 'audience', 'everyone' ),
			'priority'   => $str( 'priority', '10' ),
			'status'     => $str( 'status' ),
		);
	}

	/**
	 * The refusals that need no database, in SPEC order.
	 *
	 * @param array<string,mixed> $in Read input.
	 */
	private static function first_error( array $in ): string {
		foreach ( $in as $key => $value ) {
			foreach ( (array) $value as $text ) {
				if ( wp_check_invalid_utf8( (string) $text ) !== (string) $text ) {
					return self::invalid( $key );
				}
			}
		}
		if ( '' === trim( $in['code'] ) ) {
			return 'Add some code, or delete this snippet.';
		}
		$bytes = strlen( $in['code'] );
		if ( $bytes > self::MAX_BYTES ) {
			return sprintf( 'This code is %d KB. The limit is 32 KB.', (int) ceil( $bytes / 1024 ) );
		}
		if ( preg_match( '/<\?(?:php|=)/i', $in['code'] ) ) {
			return 'This code contains PHP (`<?php`). This plugin never runs PHP: remove it, or put PHP code in a child theme or a must-use plugin.';
		}
		return self::out_of_rule( $in );
	}

	/**
	 * Values outside their rule.
	 *
	 * @param array<string,mixed> $in Read input.
	 */
	private static function out_of_rule( array $in ): string {
		if ( mb_strlen( trim( $in['title'] ) ) > self::MAX_TITLE ) {
			return self::invalid( 'title' );
		}
		if ( ! in_array( $in['spot'], self::SPOTS, true ) ) {
			return self::invalid( 'spot' );
		}
		if ( ! in_array( $in['rule'], self::RULES, true ) ) {
			return self::invalid( 'rule' );
		}
		if ( ! in_array( $in['audience'], self::AUDIENCES, true ) ) {
			return self::invalid( 'audience' );
		}
		if ( ! preg_match( '/^[1-9]\d{0,2}$/', trim( $in['priority'] ) ) ) {
			return self::invalid( 'priority' );
		}
		if ( count( self::entries( $in['ids'] ) ) > self::MAX_IDS ) {
			return self::invalid( 'ids' );
		}
		if ( count( $in['post_types'] ) > self::MAX_TYPES ) {
			return self::invalid( 'post_types' );
		}
		if ( count( $in['terms'] ) > self::MAX_IDS || array_filter( $in['terms'], static fn( $t ) => ! preg_match( '/^[a-z0-9_-]+:\d+$/', $t ) ) ) {
			return self::invalid( 'terms' );
		}
		if ( array_diff( $in['archives'], self::KINDS ) ) {
			return self::invalid( 'archives' );
		}
		if ( 'latest' === $in['rule'] && ( ! preg_match( '/^\d+$/', $in['latest'] ) || (int) $in['latest'] < 1 || (int) $in['latest'] > Rules::MAX_LATEST ) ) {
			return self::invalid( 'latest' );
		}
		$viewable = self::viewable_types();
		foreach ( $in['post_types'] as $type ) {
			if ( ! in_array( $type, $viewable, true ) ) {
				return self::invalid( 'post_types' );
			}
		}
		return '';
	}

	/**
	 * The ID and post-type rows.
	 *
	 * @param array<string,mixed> $in   Read input.
	 * @param string[]            $kept IDs that name a post.
	 */
	private static function ids_and_types_error( array $in, array $kept ): string {
		if ( in_array( $in['rule'], array( 'only_ids', 'except_ids' ), true ) && ! $kept ) {
			return 'Enter at least one ID of an existing post or page.';
		}
		if ( 'post_types' === $in['rule'] && ! $in['post_types'] ) {
			return 'Tick at least one post type.';
		}
		if ( 'archives' === $in['rule'] && ! $in['archives'] ) {
			return 'Tick at least one kind of archive.';
		}
		if ( 'terms' === $in['rule'] && ! $kept ) {
			return 'Tick at least one term.';
		}
		return '';
	}

	/**
	 * Split the ID text and look the IDs up in one query.
	 *
	 * @param array<string,mixed> $in Read input.
	 * @return array{kept:string[],ignored:string[]}
	 */
	private static function resolve_ids( array $in ): array {
		$empty = array(
			'kept'    => array(),
			'ignored' => array(),
		);
		if ( 'terms' === $in['rule'] ) {
			return self::resolve_terms( $in['terms'] );
		}
		if ( ! in_array( $in['rule'], array( 'only_ids', 'except_ids' ), true ) ) {
			return $empty;
		}
		$entries    = self::entries( $in['ids'] );
		$candidates = array();
		foreach ( $entries as $entry ) {
			if ( preg_match( '/^[1-9]\d{0,17}$/', $entry ) ) {
				$candidates[] = (int) $entry;
			}
		}
		$found = array();
		if ( $candidates ) {
			$found = array_map(
				'intval',
				get_posts(
					array(
						'include'        => $candidates,
						'post_type'      => self::viewable_types(),
						'post_status'    => array_values( array_diff( get_post_stati(), array( 'trash', 'auto-draft' ) ) ),
						'fields'         => 'ids',
						'posts_per_page' => -1,
						'orderby'        => 'none',
					)
				)
			);
		}
		$kept    = array();
		$ignored = array();
		foreach ( $entries as $entry ) {
			if ( preg_match( '/^[1-9]\d{0,17}$/', $entry ) && in_array( (int) $entry, $found, true ) ) {
				$kept[ (int) $entry ] = (string) (int) $entry;
			} else {
				$ignored[ $entry ] = $entry;
			}
		}
		return array(
			'kept'    => array_values( $kept ),
			'ignored' => array_values( array_map( 'strval', $ignored ) ),
		);
	}

	/**
	 * Keep the taxonomy:id pairs that name an existing term of a viewable taxonomy.
	 *
	 * @param string[] $pairs Submitted pairs.
	 * @return array{kept:string[],ignored:string[]}
	 */
	private static function resolve_terms( array $pairs ): array {
		$kept    = array();
		$ignored = array();
		foreach ( array_unique( $pairs ) as $pair ) {
			list( $taxonomy, $id ) = explode( ':', $pair, 2 );
			$term                  = taxonomy_exists( $taxonomy ) && is_taxonomy_viewable( $taxonomy ) ? get_term( (int) $id, $taxonomy ) : null;
			if ( $term instanceof \WP_Term && $term->taxonomy === $taxonomy ) {
				$kept[] = $taxonomy . ':' . (int) $id;
			} else {
				$ignored[] = $pair;
			}
		}
		return array(
			'kept'    => array_values( array_unique( $kept ) ),
			'ignored' => $ignored,
		);
	}

	/**
	 * The stored rule values.
	 *
	 * @param array<string,mixed> $in   Read input.
	 * @param string[]            $kept IDs that name a post.
	 */
	private static function rule_values( array $in, array $kept ): string {
		if ( in_array( $in['rule'], array( 'only_ids', 'except_ids' ), true ) ) {
			return implode( ',', $kept );
		}
		if ( 'terms' === $in['rule'] ) {
			return implode( ',', $kept );
		}
		if ( 'urls' === $in['rule'] ) {
			return implode( "\n", self::addresses( $in['urls'] ) );
		}
		if ( 'latest' === $in['rule'] ) {
			return (string) (int) $in['latest'];
		}
		if ( 'archives' === $in['rule'] ) {
			return implode( ',', array_intersect( self::KINDS, $in['archives'] ) );
		}
		if ( 'post_types' === $in['rule'] ) {
			$types = array_unique( $in['post_types'] );
			sort( $types );
			return implode( ',', $types );
		}
		return '';
	}

	/**
	 * The address refusals (SPEC §8 F9): none kept, then each line in order, then too many.
	 *
	 * @param string $text The typed addresses, one per line.
	 */
	private static function urls_error( string $text ): string {
		$kept = self::addresses( $text );
		if ( ! $kept ) {
			return 'Enter at least one address.';
		}
		foreach ( $kept as $line => $address ) {
			if ( '/' !== $address[0] || strpbrk( $address, '?#' ) || false !== strpos( substr( $address, 0, -1 ), '*' ) || mb_strlen( $address ) > self::MAX_URL ) {
				return sprintf( 'Address %d must start with /, have no ? or #, and use * only at the end.', $line );
			}
		}
		return count( $kept ) > self::MAX_URLS ? self::invalid( 'urls' ) : '';
	}

	/**
	 * The typed addresses, trimmed, without blank lines or repeats, keyed by their 1-based line number as typed.
	 *
	 * @param string $text The typed addresses, one per line.
	 * @return array<int,string>
	 */
	private static function addresses( string $text ): array {
		$kept = array();
		foreach ( explode( "\n", str_replace( "\r\n", "\n", $text ) ) as $i => $line ) {
			$line = trim( $line );
			if ( '' !== $line && ! in_array( $line, $kept, true ) ) {
				$kept[ $i + 1 ] = $line;
			}
		}
		return $kept;
	}

	/**
	 * Registered, viewable post types.
	 *
	 * @return string[]
	 */
	private static function viewable_types(): array {
		return array_values( array_filter( get_post_types(), 'is_post_type_viewable' ) );
	}

	/**
	 * Comma-separated text to trimmed, non-empty entries.
	 *
	 * @param string $text The typed list.
	 * @return string[]
	 */
	private static function entries( string $text ): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', $text ) ), static fn( $e ): bool => '' !== $e ) );
	}

	/**
	 * The "outside its rule" message for a field.
	 *
	 * @param string $key Input key.
	 */
	private static function invalid( string $key ): string {
		return ( self::LABELS[ $key ] ?? 'Value' ) . " has a value this plugin doesn't accept.";
	}
}
