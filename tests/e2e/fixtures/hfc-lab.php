<?php
/**
 * The header-footer lab (SPEC §12): a test-only mu-plugin. tests/ never ships (.distignore).
 *
 * tests/e2e/utils/lab.ts copies this file into the tests site's wp-content/mu-plugins and removes it,
 * with its logs and options, afterwards. It logs and blocks every outside request, captures mail,
 * and writes the plugin's tables around the plugin, so specs can prove what the plugin must never do.
 *
 * @package Performant\HeaderFooterCode
 */

/**
 * The lab's log file for a kind (`http` or `mail`).
 *
 * @param string $kind http or mail.
 * @return string
 */
function perfhfc_lab_log_file( string $kind ): string {
	return WP_CONTENT_DIR . '/perfhfc-lab-' . $kind . '.jsonl';
}

/**
 * Append one JSON line to a lab log.
 *
 * @param string               $kind http or mail.
 * @param array<string, mixed> $line What to record.
 */
function perfhfc_lab_log( string $kind, array $line ): void {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a test-only log.
	file_put_contents( perfhfc_lab_log_file( $kind ), wp_json_encode( $line ) . "\n", FILE_APPEND | LOCK_EX );
}

/**
 * The plugin's table name for `snippets` or `history`.
 *
 * @param string $table snippets or history.
 * @return string Empty for anything else.
 */
function perfhfc_lab_table( string $table ): string {
	global $wpdb;
	return in_array( $table, array( 'snippets', 'history' ), true ) ? $wpdb->prefix . 'perfhfc_' . $table : '';
}

/**
 * Change one field of a row directly: no history entry, and the plugin's object cache is left alone.
 *
 * @param string $table snippets or history.
 * @param int    $id    Row ID.
 * @param string $field Column.
 * @param mixed  $value New value.
 * @return bool Whether a row changed.
 */
function perfhfc_lab_tamper( string $table, int $id, string $field, $value ): bool {
	global $wpdb;
	$name = perfhfc_lab_table( $table );
	if ( '' === $name ) {
		return false;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the lab writes around the plugin on purpose.
	return (bool) $wpdb->update( $name, array( $field => $value ), array( 'id' => $id ) );
}

/**
 * Insert a row directly, bypassing every check.
 *
 * @param string               $table snippets or history.
 * @param array<string, mixed> $row   Column values.
 * @return int The new ID, or 0.
 */
function perfhfc_lab_insert_raw( string $table, array $row ): int {
	global $wpdb;
	$name = perfhfc_lab_table( $table );
	if ( '' === $name ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the lab writes around the plugin on purpose.
	return $wpdb->insert( $name, $row ) ? (int) $wpdb->insert_id : 0;
}

/**
 * Make the next INSERT into the plugin's table fail with a real database error.
 *
 * @param string $table snippets or history.
 */
function perfhfc_lab_fail_next_insert( string $table ): void {
	if ( '' !== perfhfc_lab_table( $table ) ) {
		update_option( 'perfhfc_lab_fail_insert', $table, false );
	}
}

/**
 * The `query` filter: sends the armed INSERT to a missing table, once.
 *
 * @param string $query The SQL.
 * @return string
 */
function perfhfc_lab_query( $query ) {
	static $reading = false; // get_option() may query, which would come back here.
	if ( $reading || 0 !== stripos( ltrim( (string) $query ), 'INSERT INTO' ) ) {
		return $query;
	}
	$reading = true;
	$table   = get_option( 'perfhfc_lab_fail_insert' );
	$reading = false;
	if ( ! is_string( $table ) || '' === $table ) {
		return $query;
	}
	$name = perfhfc_lab_table( $table );
	if ( '' !== $name && 0 === stripos( ltrim( (string) $query ), 'INSERT INTO `' . $name . '`' ) ) {
		delete_option( 'perfhfc_lab_fail_insert' );
		return str_replace( '`' . $name . '`', '`' . $name . '_lab_missing`', $query );
	}
	return $query;
}

/**
 * `pre_http_request`: log and fail every outside request.
 *
 * @param mixed  $preempt Unused.
 * @param mixed  $args    Unused.
 * @param string $url     The URL.
 * @return WP_Error
 */
function perfhfc_lab_pre_http( $preempt, $args, $url ) {
	unset( $preempt, $args );
	perfhfc_lab_log( 'http', array( 'url' => (string) $url ) );
	return new WP_Error( 'perfhfc_lab', 'The lab blocks every outside request.' );
}

/**
 * `pre_wp_mail`: capture the mail, and fail while `perfhfc_lab_mail_fail` is set.
 *
 * @param mixed                $preempt Unused.
 * @param array<string, mixed> $atts    wp_mail()'s arguments.
 * @return bool
 */
function perfhfc_lab_pre_mail( $preempt, $atts ) {
	unset( $preempt );
	perfhfc_lab_log(
		'mail',
		array(
			'to'      => $atts['to'] ?? '',
			'subject' => $atts['subject'] ?? '',
			'message' => $atts['message'] ?? '',
		)
	);
	return ! get_option( 'perfhfc_lab_mail_fail' );
}

add_filter( 'query', 'perfhfc_lab_query' );
add_filter( 'pre_http_request', 'perfhfc_lab_pre_http', PHP_INT_MAX, 3 );
add_filter( 'pre_wp_mail', 'perfhfc_lab_pre_mail', PHP_INT_MAX, 2 );
