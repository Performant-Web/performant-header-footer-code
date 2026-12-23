<?php
/**
 * The personal-data exporter, the eraser and the suggested privacy-policy text (SPEC §13, CORE C13).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode;

use Performant\HeaderFooterCode\Admin\HistoryView;

/**
 * One job: answer WordPress's privacy tools for the history and the alert address.
 */
final class Privacy {

	const KEY = 'performant-header-footer-code';

	const NAME = 'Header & Footer Code';

	const RETAINED = 'The change-alert address is a site setting: change it on Settings → Header & Footer Code.';

	const ERASED = '(erased)';

	/**
	 * Hook the exporter, the eraser and the policy text. Adding filters only; nothing runs until a privacy
	 * request or an admin page.
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
		add_action( 'admin_init', array( self::class, 'policy_text' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param mixed $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public static function exporters( $exporters ): array {
		$exporters              = is_array( $exporters ) ? $exporters : array();
		$exporters[ self::KEY ] = array(
			'exporter_friendly_name' => self::NAME,
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param mixed $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public static function erasers( $erasers ): array {
		$erasers              = is_array( $erasers ) ? $erasers : array();
		$erasers[ self::KEY ] = array(
			'eraser_friendly_name' => self::NAME,
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * One page of export: the user's entries, then the alert entries holding the address (skipping the
	 * user's own), then on page 1 the live alert address when it matches.
	 *
	 * @param string $email Address.
	 * @param int    $page  1-based page.
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$email = (string) $email;
		$page  = max( 1, (int) $page );
		if ( '' !== Lifecycle::verify() ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$user_id = self::user_id( $email );
		$own     = $user_id ? History::by_user( $user_id, $page ) : array();
		$held    = History::with_address( $email, $page );
		$data    = array();
		foreach ( $own as $row ) {
			$data[] = self::item( $row, $email );
		}
		foreach ( $held['rows'] as $row ) {
			if ( ! $user_id || (int) $row['user_id'] !== $user_id ) {
				$data[] = self::item( $row, $email );
			}
		}
		if ( 1 === $page && self::is_live( $email ) ) {
			$data[] = array(
				'group_id'    => 'perfhfc-settings',
				'group_label' => 'Header & Footer Code settings',
				'item_id'     => 'perfhfc-settings',
				'data'        => array( self::field( 'Change-alert address', ChangeService::settings()['alerts_to'] ) ),
			);
		}
		return array(
			'data' => $data,
			'done' => count( $own ) < History::PAGE && ! $held['full'],
		);
	}

	/**
	 * One page of erasure: on page 1, blank the user's entries; then replace the address in the alert
	 * entries. Writes no history entry and touches no snippet (SPEC §13).
	 *
	 * @param string $email Address.
	 * @param int    $page  1-based page.
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		$email  = (string) $email;
		$first  = 1 === max( 1, (int) $page );
		$result = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
		if ( '' !== Lifecycle::verify() ) {
			return $result;
		}
		$user_id = self::user_id( $email );
		if ( $first && $user_id ) {
			$result['items_removed'] = History::erase_user( $user_id ) > 0;
		}
		// Erased rows leave the match, so each page reads the first page of what is left.
		$held    = History::with_address( $email, 1 );
		$changed = false;
		foreach ( $held['rows'] as $row ) {
			$before  = self::replaced( $row['before'], $email );
			$after   = self::replaced( $row['after'], $email );
			$changed = History::erase_address( (int) $row['id'], $before, $after ) || $changed;
		}
		$result['items_removed'] = $result['items_removed'] || $changed;
		$result['done']          = ! $held['full'] || ! $changed;
		if ( $first && self::is_live( $email ) ) {
			$result['items_retained'] = true;
			$result['messages'][]     = self::RETAINED;
		}
		return $result;
	}

	/**
	 * Suggest the privacy-policy text (CORE C13), on admin_init.
	 */
	public static function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = implode(
			"\n\n",
			array(
				'The Performant Header Footer Code plugin keeps a history of changes to its snippets and settings. Each entry holds the user ID and login of whoever made the change, and any change-alert email address. Entries are kept for 365 days at most.',
				'The plugin stores no data about visitors and sets no cookies.',
				'The snippets the site owner adds may load third-party services, such as analytics, ad pixels or chat widgets, that set cookies and receive visitor data. List those services in this policy, and ask visitors for consent where the law requires it.',
			)
		);
		wp_add_privacy_policy_content( 'Performant Header Footer Code', wp_kses_post( wpautop( $text ) ) );
	}

	/**
	 * One history entry as an export item.
	 *
	 * @param array<string, string|null> $row   Entry.
	 * @param string                     $email Address requested.
	 * @return array<string, mixed>
	 */
	private static function item( array $row, string $email ): array {
		$action = (string) $row['action'];
		$data   = array(
			self::field( 'Time', HistoryView::when( (string) $row['created_at'] ) ),
			self::field( 'Action', HistoryView::LABELS[ $action ] ?? $action ),
			self::field( 'Snippet', History::title( $row ) ),
			self::field( 'Source', 'cli' === $row['source'] ? 'cli' : 'screen' ),
		);
		if ( History::holds( $row['before'], $email ) || History::holds( $row['after'], $email ) ) {
			$data[] = self::field( 'Alert address', $email );
		}
		return array(
			'group_id'    => 'perfhfc-history',
			'group_label' => 'Header & Footer Code history',
			'item_id'     => 'perfhfc-history-' . (int) $row['id'],
			'data'        => $data,
		);
	}

	/**
	 * One name and value pair.
	 *
	 * @param string $name  Field name.
	 * @param string $value Value.
	 * @return array{name: string, value: string}
	 */
	private static function field( string $name, string $value ): array {
		return array(
			'name'  => $name,
			'value' => $value,
		);
	}

	/**
	 * A side with the address replaced, re-encoded; null when the side doesn't hold it.
	 *
	 * @param string|null $json  Stored JSON.
	 * @param string      $email Address.
	 * @return string|null
	 */
	private static function replaced( ?string $json, string $email ): ?string {
		if ( ! History::holds( $json, $email ) ) {
			return null;
		}
		$values              = (array) History::side( $json );
		$values['alerts_to'] = self::ERASED;
		$encoded             = wp_json_encode( $values );
		return false === $encoded ? null : $encoded;
	}

	/**
	 * The ID of the user with this address, or 0.
	 *
	 * @param string $email Address.
	 * @return int
	 */
	private static function user_id( string $email ): int {
		$user = '' === $email ? false : get_user_by( 'email', $email );
		return $user ? (int) $user->ID : 0;
	}

	/**
	 * Whether the live alert address is this one.
	 *
	 * @param string $email Address.
	 * @return bool
	 */
	private static function is_live( string $email ): bool {
		return '' !== $email && 0 === strcasecmp( ChangeService::settings()['alerts_to'], $email );
	}
}
