<?php
/**
 * The diagnostics text for Copy diagnostics and Site Health → Info (CORE C8, SPEC §8 F6): part of the Status component.
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

use Performant\HeaderFooterCode\Core\Events;

// The web server name is read for display only, and sanitised.
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated

/**
 * One job: list what support needs to know. Never code, titles, rule values, logins, email addresses or full URLs.
 */
final class Diagnostics {

	/**
	 * The diagnostics as plain text, `label: value` per line (CORE C8, SPEC §8 F6). No code, titles, logins or addresses.
	 *
	 * @param string|null $table_error The tables' error when the caller already checked, '' when they are fine, null to check.
	 * @return string
	 */
	public static function text( ?string $table_error = null ): string {
		$lines = array();
		foreach ( self::fields( $table_error ) as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Site Health → Info: our section, the same fields as the copy block.
	 *
	 * @param array<string, mixed> $info Site Health's sections.
	 * @return array<string, mixed>
	 */
	public static function site_health( array $info ): array {
		$fields = array();
		foreach ( self::fields() as $label => $value ) {
			$fields[ sanitize_key( $label ) . '_' . count( $fields ) ] = array(
				'label'   => $label,
				'value'   => $value,
				'private' => false,
			);
		}
		$info['performant-header-footer-code'] = array(
			'label'  => 'Performant Header Footer Code',
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * Every diagnostic line, label to value, in the order SPEC lists them.
	 *
	 * @param string|null $table_error The tables' error, '' for none, null to check.
	 * @return array<string, string>
	 */
	public static function fields( ?string $table_error = null ): array {
		$table_error = $table_error ?? Lifecycle::verify();
		$fields      = self::general_fields();
		$counts      = null;
		if ( function_exists( 'wp_prime_option_caches' ) ) {
			wp_prime_option_caches( array( 'perfhfc_state', 'perfhfc_events' ) ); // One query for the two options that are not autoloaded.
		}
		if ( '' !== $table_error ) {
			$fields['Snippets']        = 'tables missing: ' . $table_error;
			$fields['History entries'] = 'tables missing: ' . $table_error;
		} else {
			$fields += self::snippet_fields( $counts );
		}
		return $fields + self::option_fields( $table_error, $counts ) + self::event_fields();
	}

	/**
	 * Counts by status and spot, by page rule, the host count and the history count.
	 *
	 * @param mixed $counts Set to the on, off and on-in-body_open counts.
	 * @param-out array{on: int, off: int, on_body_open: int} $counts
	 * @return array<string, string>
	 */
	private static function snippet_fields( &$counts ): array {
		$counts  = array( 'on' => 0, 'off' => 0, 'on_body_open' => 0 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$by_spot = array();
		$by_rule = array();
		foreach ( Snippets::breakdown() as $row ) {
			$spot             = $row['status'] . ' ' . $row['spot'];
			$by_spot[ $spot ] = ( $by_spot[ $spot ] ?? 0 ) + $row['n'];
			if ( isset( $counts[ $row['status'] ] ) ) {
				$counts[ $row['status'] ] += $row['n'];
			}
			if ( 'on' === $row['status'] && 'body_open' === $row['spot'] ) {
				$counts['on_body_open'] += $row['n'];
			}
			$rule             = $row['rule'];
			$by_rule[ $rule ] = ( $by_rule[ $rule ] ?? 0 ) + $row['n'];
		}
		$hosts = array();
		foreach ( Snippets::on_codes() as $code ) {
			$hosts += array_flip( CodeCheck::hosts( $code ) );
		}
		return array(
			'Snippets by status and spot'          => self::pairs( $by_spot ),
			'Snippets by page rule'                => self::pairs( $by_rule ),
			'Different hosts named by on snippets' => (string) count( $hosts ),
			'History entries'                      => (string) History::count( null ),
		);
	}

	/**
	 * CORE C8's general lines.
	 *
	 * @return array<string, string>
	 */
	private static function general_fields(): array {
		global $wpdb;
		$theme   = wp_get_theme();
		$plugins = array();
		foreach ( self::active_plugins() as $file => $data ) {
			$plugins[] = $data['Name'] . ' ' . $data['Version'];
			unset( $file );
		}
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown';
		$home   = (array) wp_parse_url( home_url() );
		return array(
			'Plugin version'             => defined( 'PERFHFC_VERSION' ) ? (string) PERFHFC_VERSION : 'unknown',
			'WordPress version'          => get_bloginfo( 'version' ),
			'PHP version'                => PHP_VERSION,
			'Database server'            => (string) $wpdb->db_server_info(),
			'Web server'                 => $server,
			'Multisite'                  => self::yes_no( is_multisite() ),
			'Home URL'                   => ( $home['scheme'] ?? '' ) . '://' . ( $home['host'] ?? '' ),
			'Theme'                      => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'Active plugins (this site)' => implode( ', ', $plugins ),
			'Persistent object cache'    => self::yes_no( (bool) wp_using_ext_object_cache() ),
			'Action Scheduler loaded'    => self::yes_no( function_exists( 'as_has_scheduled_action' ) ),
		);
	}

	/**
	 * The lines read from our options and constants, and the status header's line.
	 *
	 * @param string                                           $table_error The tables' error, or ''.
	 * @param array{on: int, off: int, on_body_open: int}|null $counts      From the breakdown, so the header line costs no query.
	 * @return array<string, string>
	 */
	private static function option_fields( string $table_error, ?array $counts ): array {
		$front = get_option( ThemeSupport::OPTION, array() );
		$seen  = is_array( $front ) && is_array( $front['body_open'] ?? null ) ? $front['body_open'] : null;
		$fires = 'not recorded';
		if ( $seen && get_stylesheet() === ( $seen['theme'] ?? null ) ) {
			$fires = self::yes_no( ! empty( $seen['fires'] ) );
		}
		$state   = get_option( 'perfhfc_state', array() );
		$cleanup = is_array( $state ) && is_array( $state['cleanup'] ?? null ) ? $state['cleanup'] : null;
		return array(
			'DISALLOW_UNFILTERED_HTML set' => self::yes_no( defined( 'DISALLOW_UNFILTERED_HTML' ) && DISALLOW_UNFILTERED_HTML ),
			'Theme fires wp_body_open'     => $fires,
			'Last clean-up (UTC)'          => $cleanup ? sanitize_text_field( (string) $cleanup['time'] ) . ', ' . (int) $cleanup['deleted'] . ' rows deleted' : 'never',
			'alerts'                       => ChangeService::settings()['alerts'] ? 'on' : 'off',
			'Schema version'               => (string) get_option( 'perfhfc_db_version', 'none' ),
			'Status header'                => self::header_line( $table_error, $counts ),
		);
	}

	/**
	 * The status header's level and text.
	 *
	 * @param string                                           $table_error The tables' error, or ''.
	 * @param array{on: int, off: int, on_body_open: int}|null $counts      Or null.
	 * @return string
	 */
	private static function header_line( string $table_error, ?array $counts ): string {
		$line = Status::line( $table_error, $counts );
		return $line['level'] . ': ' . $line['text'];
	}

	/**
	 * The last 20 event-log lines, newest first, as "Event 1" and so on.
	 *
	 * @return array<string, string>
	 */
	private static function event_fields(): array {
		$out = array();
		foreach ( Events::recent( 20 ) as $i => $e ) {
			$failed = 'failure' === ( $e['type'] ?? '' );
			$detail = $failed ? (string) ( $e['source'] ?? '' ) . ': ' . (string) ( $e['error'] ?? '' ) : self::pairs( (array) ( $e['data'] ?? array() ) );
			$when   = gmdate( 'Y-m-d H:i:s', (int) ( $e['time'] ?? 0 ) );
			$result = $failed ? 'failed' : 'ok';
			$label  = 'Event ' . ( $i + 1 );
			$line   = $when . ' UTC, ' . (string) ( $e['type'] ?? '' ) . ', ' . $result . ', ' . $detail;

			$out[ $label ] = sanitize_text_field( $line );
		}
		return $out;
	}

	/**
	 * Active plugins' names and versions for this site. Network-active ones are left out: reading them is a query the Snippets tab's budget (SPEC §10) can't spare.
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function active_plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );

		return array_intersect_key( get_plugins(), array_flip( $active ) );
	}

	/**
	 * "a=1, b=2" from a map of plain values.
	 *
	 * @param array<int|string, mixed> $map Key to scalar.
	 * @return string
	 */
	private static function pairs( array $map ): string {
		$out = array();
		foreach ( $map as $key => $value ) {
			$out[] = $key . '=' . ( is_scalar( $value ) ? $value : '' );
		}
		return $out ? implode( ', ', $out ) : 'none';
	}

	/**
	 * Yes or no.
	 *
	 * @param bool $value The flag.
	 * @return string
	 */
	private static function yes_no( bool $value ): string {
		return $value ? 'yes' : 'no';
	}
}
