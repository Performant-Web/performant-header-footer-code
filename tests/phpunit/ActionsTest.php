<?php
/**
 * Tests for the admin-post handlers (SPEC §8 F1, F4).
 *
 * @package Performant\HeaderFooterCode
 */

namespace Performant\HeaderFooterCode\Tests;

use Performant\HeaderFooterCode\Admin\Actions;
use Performant\HeaderFooterCode\Admin\Editor;
use Performant\HeaderFooterCode\Admin\Screen;
use Performant\HeaderFooterCode\ChangeService;
use Performant\HeaderFooterCode\History;
use Performant\HeaderFooterCode\Lifecycle;
use Performant\HeaderFooterCode\Snippets;
use WP_UnitTestCase;
use WPDieException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput, WordPress.Arrays.ArrayDeclarationSpacing, WordPress.WP.EnqueuedResources.NonEnqueuedScript, WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.NamingConventions.PrefixAllGlobals, Generic.Formatting.MultipleStatementAlignment, PEAR.Functions.FunctionCallSignature

/**
 * The handlers, called through do_action() with $_POST set.
 */
class ActionsTest extends WP_UnitTestCase {

	const GA = '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>';

	/**
	 * The redirect location the handler tried.
	 *
	 * @var string
	 */
	private string $location = '';

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::activate();
		Actions::register();
		$this->as( 'administrator' );
		add_filter(
			'wp_redirect',
			function ( $location ) {
				$this->location = (string) $location;
				throw new \RuntimeException( 'redirected' );
			}
		);
		add_filter( 'wp_die_handler', static fn() => static function ( $message, $title = '', $args = array() ) {
			throw new WPDieException( (string) ( is_array( $args ) ? ( $args['response'] ?? 0 ) : $args ) . ':' . $message );
		} );
	}

	public function tear_down() {
		remove_all_filters( 'perfhfc_capability' );
		remove_all_filters( 'perfhfc_max_snippets' );
		$_POST = array();
		$_GET  = array();
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfhfc_snippets, {$wpdb->prefix}perfhfc_history" );
		foreach ( array( 'perfhfc_front', 'perfhfc_db_version', 'perfhfc_settings', 'perfhfc_state' ) as $name ) {
			delete_option( $name );
		}
		wp_cache_delete( 'on', 'perfhfc' );
	}

	private function as( string $role, string $login = '' ): int {
		$args = array( 'role' => $role );
		if ( $login ) {
			$args['user_login'] = $login;
		}
		$id = self::factory()->user->create( $args );
		if ( 'administrator' === $role && is_multisite() ) {
			grant_super_admin( $id );
		}
		wp_set_current_user( $id );
		return $id;
	}

	/**
	 * Run a handler. Returns 'redirect', or 'die:<code>' when WordPress died.
	 *
	 * @param string              $action Action without prefix.
	 * @param int                 $id     Snippet ID.
	 * @param array<string,mixed> $fields Other POST fields.
	 * @param string|null         $nonce  Nonce override; null makes a valid one.
	 */
	private function post( string $action, int $id, array $fields = array(), ?string $nonce = null ): string {
		$_POST    = wp_slash(
			array_merge(
				array(
					'action'   => 'perfhfc_' . $action,
					'id'       => $id,
					'_wpnonce' => $nonce ?? wp_create_nonce( 'perfhfc_' . $action . '_' . $id ),
				),
				$fields
			)
		);
		$_REQUEST = $_POST;
		$this->location = '';
		try {
			do_action( 'admin_post_perfhfc_' . $action );
		} catch ( \RuntimeException $e ) {
			return 'redirect';
		} catch ( WPDieException $e ) {
			return 'die:' . explode( ':', $e->getMessage() )[0];
		}
		return 'none';
	}

	private function fields( array $over = array() ): array {
		return array_merge(
			array(
				'title'    => 'GA',
				'code'     => self::GA,
				'spot'     => 'head',
				'rule'     => 'everywhere',
				'audience' => 'everyone',
				'priority' => '10',
				'status'   => 'on',
				'revision' => '0',
			),
			$over
		);
	}

	private function add_snippet( array $over = array() ): int {
		$v = array_merge(
			array(
				'title'       => 'GA',
				'code'        => self::GA,
				'spot'        => 'head',
				'rule'        => 'everywhere',
				'rule_values' => '',
				'audience'    => 'everyone',
				'priority'    => 10,
				'status'      => 'on',
			),
			$over
		);
		return ChangeService::commit( 'added', 0, $v )['id'];
	}

	private function entries(): int {
		return (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . History::table() );
	}

	private function query_arg( string $name ): ?string {
		parse_str( (string) wp_parse_url( $this->location, PHP_URL_QUERY ), $args );
		return $args[ $name ] ?? null;
	}

	public function test_admin_saves_a_new_snippet() {
		$this->assertSame( 'redirect', $this->post( 'save', 0, $this->fields() ) );
		$this->assertSame( 'saved', $this->query_arg( 'perfhfc_msg' ) );
		$row = Snippets::get( (int) $this->query_arg( 'perfhfc_id' ) );
		$this->assertSame( 'on', $row['status'] );
		$this->assertSame( 1, $row['revision'] );
		$this->assertSame( self::GA, $row['code'] );
		$this->assertSame( 1, $this->entries() );
	}

	public function test_php_is_refused_and_the_code_kept() {
		$code = '<?PHP phpinfo(); ?>';
		$this->assertSame( 'redirect', $this->post( 'save', 0, $this->fields( array( 'code' => $code ) ) ) );
		$this->assertSame( 'add', $this->query_arg( 'view' ) );
		$this->assertSame( 0, Snippets::count() );
		$this->assertSame( 0, $this->entries() );
		$form = get_transient( 'perfhfc_form_' . get_current_user_id() );
		$this->assertSame( $code, $form['values']['code'] );
		$this->assertStringContainsString( 'PHP', $form['message'] );
	}

	public function test_users_who_cannot_edit_get_403_and_nothing_changes() {
		$id = $this->add_snippet();
		foreach ( array( 'subscriber', 'editor' ) as $role ) {
			$this->as( $role );
			$this->assertSame( 'die:403', $this->post( 'save', 0, $this->fields() ), $role );
			$this->assertSame( 'die:403', $this->post( 'on', $id ), $role );
			$this->assertSame( 'die:403', $this->post( 'off', $id ), $role );
			$this->assertSame( 'die:403', $this->post( 'delete', $id ), $role );
		}
		// Can view only: an editor when the view capability is edit_posts.
		add_filter( 'perfhfc_capability', static fn() => 'edit_posts' );
		$this->as( 'editor' );
		$this->assertSame( 'die:403', $this->post( 'save', 0, $this->fields() ) );
		$this->assertSame( 'die:403', $this->post( 'on', $id ) );
		$this->assertSame( 'die:403', $this->post( 'delete', $id ) );
		$this->assertSame( 1, Snippets::count() );
		$this->assertSame( 1, $this->entries() );
		$this->assertSame( 'redirect', $this->post( 'off', $id ) );
		$this->assertSame( 'off', $this->query_arg( 'perfhfc_msg' ) );
		$this->assertSame( 'off', Snippets::get( $id )['status'] );
	}

	public function test_a_missing_or_wrong_nonce_is_refused() {
		$id = $this->add_snippet();
		$this->assertSame( 'die:403', $this->post( 'delete', $id, array(), 'bad' ) );
		$this->assertSame( 'die:403', $this->post( 'save', 0, $this->fields(), '' ) );
		$this->assertSame( 1, Snippets::count() );
		$this->assertSame( 1, $this->entries() );
	}

	public function test_no_nopriv_hook() {
		foreach ( array( 'save', 'on', 'off', 'delete' ) as $action ) {
			$this->assertFalse( has_action( 'admin_post_nopriv_perfhfc_' . $action ) );
			$this->assertNotFalse( has_action( 'admin_post_perfhfc_' . $action ) );
		}
	}

	public function test_cap_refuses_new_but_not_edit() {
		add_filter( 'perfhfc_max_snippets', static fn() => 1 );
		$id = $this->add_snippet();
		$this->assertSame( 'redirect', $this->post( 'save', 0, $this->fields() ) );
		$this->assertSame( 'add', $this->query_arg( 'view' ) );
		$this->assertStringContainsString( '1 snippets is the limit.', get_transient( 'perfhfc_form_' . get_current_user_id() )['message'] );
		$this->assertSame( 1, Snippets::count() );
		$this->assertSame( 'redirect', $this->post( 'save', $id, $this->fields( array( 'title' => 'New', 'revision' => '1' ) ) ) );
		$this->assertSame( 'saved', $this->query_arg( 'perfhfc_msg' ) );
		$this->assertSame( 'New', Snippets::get( $id )['title'] );
	}

	public function test_ids_ignored_and_conflict_and_already_and_gone() {
		$page  = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'draft' ) );
		$other = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$ids   = $page . ', 99999, abc';
		$this->post( 'save', 0, $this->fields( array( 'rule' => 'only_ids', 'ids' => $ids ) ) );
		$id = (int) $this->query_arg( 'perfhfc_id' );
		$this->assertSame( '99999,abc', $this->query_arg( 'perfhfc_ignored' ) );
		$this->assertSame( (string) $page, Snippets::get( $id )['rule_values'] );
		$this->assertNotSame( $other, $page );

		$this->as( 'administrator', 'rival' );
		$this->post( 'save', $id, $this->fields( array( 'title' => 'Rival', 'revision' => '1' ) ) );
		$this->assertSame( 'saved', $this->query_arg( 'perfhfc_msg' ) );
		$this->as( 'administrator', 'late' );
		$this->assertSame( 'redirect', $this->post( 'save', $id, $this->fields( array( 'title' => 'Late', 'revision' => '1' ) ) ) );
		$this->assertSame( 'edit', $this->query_arg( 'view' ) );
		$this->assertStringContainsString( 'Someone else changed this snippet since you opened it (rival,', get_transient( 'perfhfc_form_' . get_current_user_id() )['message'] );
		$this->assertSame( 'Rival', Snippets::get( $id )['title'] );

		$this->post( 'on', $id );
		$this->assertSame( 'already_on', $this->query_arg( 'perfhfc_msg' ) );
		$this->post( 'delete', $id );
		$this->assertSame( 'deleted', $this->query_arg( 'perfhfc_msg' ) );
		$this->post( 'delete', $id );
		$this->assertSame( 'gone', $this->query_arg( 'perfhfc_msg' ) );
	}

	public function test_a_new_save_stays_in_the_query_and_http_budget() {
		global $wpdb;
		$http = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$http ) {
				++$http;
				return $pre;
			}
		);
		$before = $wpdb->num_queries;
		$this->post( 'save', 0, $this->fields() );
		$this->assertLessThanOrEqual( 15, $wpdb->num_queries - $before );
		$this->assertSame( 0, $http );
	}

	public function test_uninstall_removes_form_transients() {
		set_transient( 'perfhfc_form_1', array( 'message' => 'x' ), 60 );
		Lifecycle::uninstall();
		global $wpdb;
		$this->assertSame( '0', (string) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%perfhfc\\_form\\_%'" ) );
	}

	/**
	 * Run perfhfc_new (a GET from the post editor's box, F10). Returns 'redirect', or 'die:<code>'.
	 *
	 * @param int         $post_id Post ID.
	 * @param string|null $nonce   Nonce override; null makes a valid one.
	 */
	private function new_for_post( int $post_id, ?string $nonce = null ): string {
		$_GET           = array(
			'action'   => 'perfhfc_new',
			'post'     => $post_id,
			'_wpnonce' => $nonce ?? wp_create_nonce( 'perfhfc_new_' . $post_id ),
		);
		$_REQUEST       = $_GET;
		$this->location = '';
		try {
			do_action( 'admin_post_perfhfc_new' );
		} catch ( \RuntimeException $e ) {
			return 'redirect';
		} catch ( WPDieException $e ) {
			return 'die:' . explode( ':', $e->getMessage() )[0];
		}
		return 'none';
	}

	private function editor_html(): string {
		ob_start();
		Editor::render( 0 );
		return (string) ob_get_clean();
	}

	public function test_new_opens_the_editor_filled_for_the_page() {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$this->assertSame( 'redirect', $this->new_for_post( $page ) );
		$this->assertSame( 'add', $this->query_arg( 'view' ) );
		$form = get_transient( 'perfhfc_form_' . get_current_user_id() );
		$this->assertSame( 'only_ids', $form['values']['rule'] );
		$this->assertSame( (string) $page, $form['values']['rule_values'] );
		$this->assertSame( 0, $form['values']['revision'] );
		$html = $this->editor_html();
		$this->assertMatchesRegularExpression( '/value="only_ids" checked=[\'"]checked[\'"]/', $html );
		$this->assertStringContainsString( 'name="ids" value="' . $page . '"', $html );
		$this->assertStringContainsString( 'name="revision" value="0"', $html );
		$this->assertStringContainsString( esc_html( Screen::TRUST ), $html );
		$this->assertSame( 0, Snippets::count() );
		$this->assertSame( 0, $this->entries() );
	}

	public function test_new_refuses_a_user_who_cannot_edit_with_403() {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		foreach ( array( 'subscriber', 'editor' ) as $role ) {
			$this->as( $role );
			$this->assertSame( 'die:403', $this->new_for_post( $page ), $role );
		}
		$this->assertFalse( get_transient( 'perfhfc_form_' . get_current_user_id() ) );
	}

	public function test_new_with_a_bad_nonce_dies() {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$this->assertStringStartsWith( 'die:', $this->new_for_post( $page, 'bogus' ) );
		$this->assertSame( 0, Snippets::count() );
	}

	public function test_new_for_a_missing_or_gone_post_says_so_on_the_list() {
		$trashed = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'trash' ) );
		$draft   = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'auto-draft' ) );
		foreach ( array( 99999, $trashed, $draft ) as $post_id ) {
			$this->assertSame( 'redirect', $this->new_for_post( $post_id ), (string) $post_id );
			$this->assertNull( $this->query_arg( 'view' ) );
			$this->assertSame( 'This post no longer exists.', get_transient( 'perfhfc_form_' . get_current_user_id() )['message'] );
		}
	}

	public function test_new_for_a_post_type_not_shown_on_the_site_is_refused() {
		register_post_type( 'perfhfc_hidden', array( 'public' => false, 'publicly_queryable' => false, 'show_ui' => true ) );
		$post = self::factory()->post->create( array( 'post_type' => 'perfhfc_hidden', 'post_status' => 'publish' ) );
		$this->assertSame( 'redirect', $this->new_for_post( $post ) );
		$this->assertNull( $this->query_arg( 'view' ) );
		$this->assertSame( "This post type isn't shown on the site, so snippets can't be added for it.", get_transient( 'perfhfc_form_' . get_current_user_id() )['message'] );
		unregister_post_type( 'perfhfc_hidden' );
	}

	public function test_new_at_the_cap_shows_the_cap_message_in_the_editor() {
		add_filter( 'perfhfc_max_snippets', static fn() => 1 );
		$this->add_snippet();
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$this->assertSame( 'redirect', $this->new_for_post( $page ) );
		$this->assertStringContainsString( '1 snippets is the limit.', $this->editor_html() );
		$this->assertSame( 1, Snippets::count() );
	}
}
