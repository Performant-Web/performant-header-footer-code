<?php
/**
 * WP-CLI: list, show, off and history (SPEC §8 F6). There is no command that adds, edits or turns on code.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

/**
 * Each command is a static method that returns its output and exit code, so PHPUnit can test it without a shell;
 * the run_* methods print that result through WP-CLI.
 */
final class Cli {

	const FORMATS      = array( 'table', 'json', 'csv' );
	const LIST_COLUMNS = array( 'id', 'title', 'spot', 'rule', 'audience', 'priority', 'status', 'hosts', 'changed', 'by' );
	const HIST_COLUMNS = array( 'id', 'time', 'by', 'source', 'action', 'snippet', 'title', 'fields' );

	/**
	 * Register `wp performant-hfc` and its four subcommands.
	 */
	public static function register(): void {
		\WP_CLI::add_command(
			'performant-hfc',
			'WP_CLI\Dispatcher\CommandNamespace',
			array( 'shortdesc' => 'Read snippets and turn them off. No command adds or changes code.' )
		);
		$commands = array(
			'list'    => array( 'List snippets.', '[--status=<on|off>] [--format=<table|json|csv>]', 'wp performant-hfc list --status=on' ),
			'show'    => array( 'Print one snippet\'s code exactly as stored.', '<id>', 'wp performant-hfc show 7' ),
			'off'     => array( 'Turn snippets off. Needs --user=<a user who can manage snippets>.', '<id>...', 'wp performant-hfc off 7 8 --user=admin' ),
			'history' => array( 'List history entries, newest first.', '[--snippet=<id>] [--limit=<n>] [--format=<table|json|csv>]', 'wp performant-hfc history --snippet=7 --limit=5' ),
		);
		foreach ( $commands as $name => $help ) {
			\WP_CLI::add_command(
				'performant-hfc ' . $name,
				static function ( $args, $assoc ) use ( $name ) {
					self::run( $name, (array) $args, (array) $assoc );
				},
				array(
					'shortdesc' => $help[0],
					'synopsis'  => $help[1],
					'longdesc'  => "## EXAMPLES\n\n    " . $help[2],
				)
			);
		}
	}

	/**
	 * Run one command through WP-CLI: print, then exit with its code.
	 *
	 * @param string               $name  list, show, off or history.
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	private static function run( string $name, array $args, array $assoc ): void {
		$result = self::setup();
		if ( null === $result ) {
			$result = 'list' === $name ? self::list_snippets( $assoc ) : null;
			$result = $result ?? ( 'show' === $name ? self::show( $args ) : ( 'off' === $name ? self::off( $args ) : self::history( $assoc ) ) );
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Command-line output, not HTML.
		echo implode( '', $result['out'] );
		foreach ( $result['err'] as $line ) {
			\WP_CLI::warning( $line );
		}
		if ( 0 !== $result['code'] ) {
			\WP_CLI::halt( $result['code'] );
		}
	}

	/**
	 * Create what is missing on this site and check the tables.
	 *
	 * @return array{code: int, out: string[], err: string[]}|null An exit-1 result, or null when fine.
	 */
	private static function setup(): ?array {
		Lifecycle::ensure_site();
		$error = Lifecycle::verify();
		return '' === $error ? null : self::result( 1, array(), array( "The plugin's tables could not be created: " . $error ) );
	}

	/**
	 * `list [--status=] [--format=]`.
	 *
	 * @param array<string, mixed> $assoc Named arguments.
	 * @return array{code: int, out: string[], err: string[]}
	 */
	public static function list_snippets( array $assoc ): array {
		$status = isset( $assoc['status'] ) ? (string) $assoc['status'] : null;
		if ( null !== $status && ! in_array( $status, array( 'on', 'off' ), true ) ) {
			return self::result( 2, array(), array( '--status must be on or off.' ) );
		}
		$format = self::format( $assoc );
		if ( null === $format ) {
			return self::refuse_format();
		}
		$snippets = Snippets::list( $status );
		$latest   = History::latest_for( array_column( $snippets, 'id' ) );
		$rows     = array();
		foreach ( $snippets as $snippet ) {
			$entry  = $latest[ $snippet['id'] ] ?? null;
			$rows[] = array(
				'id'       => $snippet['id'],
				'title'    => $snippet['title'],
				'spot'     => $snippet['spot'],
				'rule'     => $snippet['rule'],
				'audience' => $snippet['audience'],
				'priority' => $snippet['priority'],
				'status'   => $snippet['status'],
				'hosts'    => implode( ',', CodeCheck::hosts( (string) $snippet['code'] ) ),
				'changed'  => $entry ? $entry['created_at'] : '',
				'by'       => $entry ? $entry['user_login'] : '',
			);
		}
		return self::result( 0, array( self::table( $rows, self::LIST_COLUMNS, $format ) ) );
	}

	/**
	 * `show <id>`: the code exactly as stored.
	 *
	 * @param array<int, mixed> $args Positional arguments.
	 * @return array{code: int, out: string[], err: string[]}
	 */
	public static function show( array $args ): array {
		$raw  = (string) ( $args[0] ?? '' );
		$code = ctype_digit( $raw ) ? Snippets::code( (int) $raw ) : null;
		if ( null === $code ) {
			return self::result( 2, array(), array( "Snippet {$raw} doesn't exist." ) );
		}
		return self::result( 0, array( $code ) );
	}

	/**
	 * `off <id>...`: needs `--user`; every id is processed and the highest-priority outcome is the exit code.
	 *
	 * @param array<int, mixed> $args Snippet IDs.
	 * @return array{code: int, out: string[], err: string[]}
	 */
	public static function off( array $args ): array {
		if ( 0 === get_current_user_id() ) {
			return self::result( 1, array(), array( 'Run with --user=<a user who can manage snippets>' ) );
		}
		if ( ! Permissions::can_view() ) {
			return self::result( 1, array(), array( "This user can't manage snippets on this site." ) );
		}
		$code   = 0;
		$out    = array();
		$err    = array();
		$source = 'cli';
		foreach ( $args as $arg ) {
			$raw    = (string) $arg;
			$result = ctype_digit( $raw ) ? ChangeService::commit( 'off', (int) $raw, array(), null, $source ) : array( 'status' => 'gone' );
			switch ( $result['status'] ) {
				case 'saved':
					$out[] = "Snippet {$raw} turned off.\n";
					break;
				case 'already':
					$out[] = "Snippet {$raw} is already off.\n";
					break;
				case 'gone':
					$err[] = "Snippet {$raw} doesn't exist.";
					$code  = 1 === $code ? 1 : 2;
					break;
				default:
					$err[] = "Snippet {$raw} could not be turned off: " . ( $result['error'] ?? '' );
					$code  = 1;
			}
		}
		return self::result( $code, $out, $err );
	}

	/**
	 * `history [--snippet=] [--limit=] [--format=]`.
	 *
	 * @param array<string, mixed> $assoc Named arguments.
	 * @return array{code: int, out: string[], err: string[]}
	 */
	public static function history( array $assoc ): array {
		$limit = $assoc['limit'] ?? 20;
		$whole = is_int( $limit ) || ( is_string( $limit ) && ctype_digit( $limit ) );
		if ( ! $whole || (int) $limit < 1 || (int) $limit > 1000 ) {
			return self::result( 2, array(), array( '--limit must be a whole number from 1 to 1000.' ) );
		}
		$snippet = null;
		if ( isset( $assoc['snippet'] ) ) {
			$raw = (string) $assoc['snippet'];
			if ( ! ctype_digit( $raw ) || (int) $raw < 1 ) {
				return self::result( 2, array(), array( '--snippet must be a whole number of 1 or more.' ) );
			}
			$snippet = (int) $raw;
		}
		$format = self::format( $assoc );
		if ( null === $format ) {
			return self::refuse_format();
		}
		$titles = array();
		foreach ( Snippets::list() as $row ) {
			$titles[ $row['id'] ] = (string) $row['title'];
		}
		$rows = array();
		foreach ( History::list( $snippet, 1, (int) $limit ) as $entry ) {
			$rows[] = array(
				'id'      => $entry['id'],
				'time'    => $entry['created_at'],
				'by'      => $entry['user_login'],
				'source'  => $entry['source'],
				'action'  => $entry['action'],
				'snippet' => $entry['snippet_id'],
				'title'   => self::entry_title( $entry, $titles ),
				'fields'  => $entry['fields'],
			);
		}
		return self::result( 0, array( self::table( $rows, self::HIST_COLUMNS, $format ) ) );
	}

	/**
	 * The title column of a history row: the snippet's current title, "Deleted: <title>", or empty for settings.
	 *
	 * @param array<string, string|null> $entry  History row.
	 * @param array<int, string>         $titles Current titles by snippet ID.
	 * @return string
	 */
	private static function entry_title( array $entry, array $titles ): string {
		$id = (int) $entry['snippet_id'];
		if ( 0 === $id ) {
			return '';
		}
		if ( 'deleted' === $entry['action'] ) {
			return 'Deleted: ' . History::title( $entry );
		}
		return $titles[ $id ] ?? History::title( $entry );
	}

	/**
	 * The checked --format, or null when it is not one we accept.
	 *
	 * @param array<string, mixed> $assoc Named arguments.
	 * @return string|null
	 */
	private static function format( array $assoc ): ?string {
		$format = isset( $assoc['format'] ) ? (string) $assoc['format'] : 'table';
		return in_array( $format, self::FORMATS, true ) ? $format : null;
	}

	/**
	 * The exit-2 result for a bad --format.
	 *
	 * @return array{code: int, out: string[], err: string[]}
	 */
	private static function refuse_format(): array {
		return self::result( 2, array(), array( '--format must be table, json or csv.' ) );
	}

	/**
	 * Render rows: through WP-CLI's formatter when it is there, else as tab-separated lines (tests).
	 *
	 * @param array<int, array<string, mixed>> $rows    Rows.
	 * @param string[]                         $columns Column order.
	 * @param string                           $format  table, json or csv.
	 * @return string
	 */
	private static function table( array $rows, array $columns, string $format ): string {
		if ( function_exists( 'WP_CLI\Utils\format_items' ) ) {
			ob_start();
			\WP_CLI\Utils\format_items( $format, $rows, $columns );
			return (string) ob_get_clean();
		}
		$lines = array( implode( "\t", $columns ) );
		foreach ( $rows as $row ) {
			$lines[] = implode( "\t", array_map( static fn( $column ) => (string) $row[ $column ], $columns ) );
		}
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * A command result.
	 *
	 * @param int      $code Exit code.
	 * @param string[] $out  Printed as is.
	 * @param string[] $err  One warning each.
	 * @return array{code: int, out: string[], err: string[]}
	 */
	private static function result( int $code, array $out = array(), array $err = array() ): array {
		return array(
			'code' => $code,
			'out'  => $out,
			'err'  => $err,
		);
	}
}
