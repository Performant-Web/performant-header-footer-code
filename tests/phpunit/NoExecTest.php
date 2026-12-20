<?php
/**
 * Build scan "no-exec" (SPEC Must never 1): the plugin's own PHP runs and writes nothing stored.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Scans every shipped .php file with the tokenizer.
 */
class NoExecTest extends TestCase {

	private const BANNED_CALLS  = array( 'assert', 'create_function', 'file_put_contents', 'fwrite', 'move_uploaded_file' );
	private const SKIP_DIRS     = array( 'tests', 'vendor', 'node_modules', '_factory', 'artifacts', '.git', '.github', 'bin', 'scripts', 'docker', 'wp-content' );
	private const SAFE_INCLUDES = array( 'PERFHFC_DIR', 'ABSPATH', 'WPINC' );

	public function test_the_plugin_has_no_exec_or_write() {
		$root       = dirname( __DIR__, 2 );
		$violations = array();
		foreach ( $this->plugin_files( $root ) as $file ) {
			$source     = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			$violations = array_merge( $violations, self::scan( $source, substr( $file, strlen( $root ) + 1 ) ) );
		}
		$this->assertSame( array(), $violations );
	}

	public function test_the_scanner_catches_what_it_should() {
		$this->assertNotEmpty( self::scan( '<?php eval( $x );', 'fixture.php' ) );
		$this->assertNotEmpty( self::scan( '<?php fopen( $p, "w" );', 'fixture.php' ) );
		$this->assertNotEmpty( self::scan( '<?php require $file;', 'fixture.php' ) );
		$this->assertNotEmpty( self::scan( '<?php preg_replace( "/a/e", "b", $s );', 'fixture.php' ) );
		$this->assertSame( array(), self::scan( '<?php fopen( $p, "rb" ); require __DIR__ . "/a.php";', 'fixture.php' ) );
	}

	/**
	 * The .php files that ship with the plugin.
	 *
	 * @param string $root Plugin root.
	 * @return string[]
	 */
	private function plugin_files( string $root ): array {
		$files    = array();
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ),
				static fn( $item ): bool => ! ( $item->isDir() && in_array( $item->getFilename(), self::SKIP_DIRS, true ) )
			)
		);
		foreach ( $iterator as $item ) {
			if ( 'php' === $item->getExtension() ) {
				$files[] = $item->getPathname();
			}
		}
		sort( $files );
		return $files;
	}

	/**
	 * Violations in one source string.
	 *
	 * @param string $source PHP source.
	 * @param string $name   File name for messages.
	 * @return string[]
	 */
	private static function scan( string $source, string $name ): array {
		$out    = array();
		$tokens = array_values(
			array_filter(
				token_get_all( $source ),
				static fn( $t ): bool => ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true )
			)
		);
		$lines  = explode( "\n", $source );
		$line   = 1;
		foreach ( $tokens as $i => $token ) {
			$line = is_array( $token ) ? $token[2] : $line;
			$id   = is_array( $token ) ? $token[0] : null;
			$text = is_array( $token ) ? $token[1] : $token;
			if ( T_EVAL === $id ) {
				$out[] = "$name:$line eval";
			} elseif ( in_array( $id, array( T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE ), true ) ) {
				if ( ! self::include_ok( $tokens, $i ) && ! self::is_autoloader_require( $name, $lines[ $line - 1 ] ?? '' ) ) {
					$out[] = "$name:$line include with a path not rooted in a known constant";
				}
			} elseif ( T_STRING === $id ) {
				$msg = self::call_problem( $tokens, $i, $text );
				if ( '' !== $msg ) {
					$out[] = "$name:$line $msg";
				}
			}
		}
		return $out;
	}

	/**
	 * What is banned about the T_STRING at $i, or ''.
	 *
	 * @param array<int,mixed> $tokens Tokens without whitespace.
	 * @param int              $i      Index of a T_STRING.
	 * @param string           $text   Its text.
	 */
	private static function call_problem( array $tokens, int $i, string $text ): string {
		$lower = strtolower( $text );
		if ( 'wp_filesystem' === $lower ) {
			return 'WP_Filesystem';
		}
		$prev    = $tokens[ $i - 1 ] ?? null;
		$skipped = array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW );
		$is_call = '(' === ( $tokens[ $i + 1 ] ?? null ) && ! ( is_array( $prev ) && in_array( $prev[0], $skipped, true ) );
		if ( ! $is_call ) {
			return '';
		}
		if ( in_array( $lower, self::BANNED_CALLS, true ) ) {
			return $lower;
		}
		$args = self::arguments( $tokens, $i + 1 );
		if ( 'fopen' === $lower ) {
			$mode = $args[1] ?? null;
			if ( ! is_array( $mode ) || T_CONSTANT_ENCAPSED_STRING !== $mode[0] || ! in_array( trim( $mode[1], '"\'' ), array( 'r', 'rb' ), true ) ) {
				return 'fopen with a mode other than r/rb';
			}
		}
		if ( 'preg_replace' === $lower ) {
			$pattern = $args[0] ?? null;
			if ( ! is_array( $pattern ) || T_CONSTANT_ENCAPSED_STRING !== $pattern[0] || preg_match( '~[^\w\s]\w*e\w*[\'"]$~', $pattern[1] ) ) {
				return 'preg_replace with an e modifier, or a pattern that is not a literal';
			}
		}
		return '';
	}

	/**
	 * The first token of each top-level argument of the call opening at $open.
	 *
	 * @param array<int,mixed> $tokens Tokens.
	 * @param int              $open   Index of "(".
	 * @return array<int,mixed>
	 */
	private static function arguments( array $tokens, int $open ): array {
		$args  = array();
		$depth = 0;
		$fresh = true;
		$count = count( $tokens );
		for ( $j = $open; $j < $count; $j++ ) {
			$t = $tokens[ $j ];
			if ( in_array( $t, array( '(', '[', '{' ), true ) || ( is_array( $t ) && T_CURLY_OPEN === $t[0] ) ) {
				++$depth;
				if ( $j === $open ) {
					continue;
				}
			} elseif ( in_array( $t, array( ')', ']', '}' ), true ) ) {
				--$depth;
				if ( 0 === $depth ) {
					break;
				}
			}
			if ( 1 === $depth && ',' === $t ) {
				$fresh = true;
				continue;
			}
			if ( $fresh ) {
				$args[] = $t;
				$fresh  = false;
			}
		}
		return $args;
	}

	/**
	 * Whether an include's path starts with __DIR__ or a known constant.
	 *
	 * @param array<int,mixed> $tokens Tokens.
	 * @param int              $i      Index of the include keyword.
	 */
	private static function include_ok( array $tokens, int $i ): bool {
		$j = $i + 1;
		while ( '(' === ( $tokens[ $j ] ?? null ) ) {
			++$j;
		}
		$t = $tokens[ $j ] ?? null;
		if ( ! is_array( $t ) ) {
			return false;
		}
		return T_DIR === $t[0] || ( T_STRING === $t[0] && in_array( $t[1], self::SAFE_INCLUDES, true ) );
	}

	/**
	 * The one allowed variable include: the autoloader's, built from the src/ directory the bootstrap passes in.
	 *
	 * @param string $name Relative file name.
	 * @param string $line The source line.
	 */
	private static function is_autoloader_require( string $name, string $line ): bool {
		return 'src/Autoloader.php' === str_replace( '\\', '/', $name ) && 'require $file;' === trim( $line );
	}
}
