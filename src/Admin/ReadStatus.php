<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\Entries;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\PostTypes;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Marks entries submitted through a form as unread until someone opens them, and shows it in the entries list and menu.
 */
final class ReadStatus {

	const META = '_tomorrow_forms_unread';

	const LIST_SCREEN = 'edit-af_entry';

	const LIST_SLUG = 'edit.php?post_type=af_entry';

	const MENU_SLUG = 'edit.php?post_type=af_form';

	const ROW_CLASS = 'af-entry-unread';

	const ROW_ACTION = 'af_read';

	const BULK_NONCE = 'bulk-posts';

	const MARKED_VAR = 'af_marked';

	const MARKED_STATE_VAR = 'af_marked_state';

	const STYLE = 'tomorrow-forms-entries';

	public static function init(): void {
		add_action( 'af/form/entry_created', [ self::class, 'markNew' ] );
		add_action( 'load-post.php', [ self::class, 'markOpened' ] );

		add_filter( 'post_class', [ self::class, 'rowClass' ], 10, 3 );
		add_filter( 'post_row_actions', [ self::class, 'rowActions' ], 10, 2 );
		add_filter( 'bulk_actions-' . self::LIST_SCREEN, [ self::class, 'bulkActions' ] );
		add_filter( 'handle_bulk_actions-' . self::LIST_SCREEN, [ self::class, 'handleBulk' ], 10, 3 );
		add_filter( 'removable_query_args', [ self::class, 'removableArgs' ] );
		add_action( 'admin_notices', [ self::class, 'notice' ] );

		add_action( 'restrict_manage_posts', [ self::class, 'renderFilter' ] );
		add_action( 'pre_get_posts', [ self::class, 'filterList' ] );

		add_action( 'admin_menu', [ self::class, 'menuBubble' ], PHP_INT_MAX );
		add_action( 'admin_enqueue_scripts', [ self::class, 'enqueue' ] );
	}

	public static function markNew( int $entry_id ): void {
		self::mark( $entry_id, ReadState::Unread );
	}

	/**
	 * Opening an entry's edit screen marks it read.
	 */
	public static function markOpened(): void {
		$entry_id = $_GET['post'] ?? 0;
		$entry_id = is_numeric( $entry_id ) ? (int) $entry_id : 0;

		if ( ! self::canMark( $entry_id ) ) {
			return;
		}

		self::mark( $entry_id, ReadState::Read );
	}

	public static function rowClass( array $classes, mixed $css_class, int $post_id ): array {
		if ( ! is_admin() || PostTypes::ENTRY !== get_post_type( $post_id ) || ReadState::Unread !== self::state( $post_id ) ) {
			return $classes;
		}

		$classes[] = self::ROW_CLASS;

		return $classes;
	}

	public static function rowActions( array $actions, object $post ): array {
		if ( PostTypes::ENTRY !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}

		$state = self::state( $post->ID )->opposite();

		$actions[ self::ROW_ACTION ] = sprintf( '<a href="%s">%s</a>', esc_url( self::actionUrl( $post->ID, $state ) ), esc_html( $state->actionLabel() ) );

		return $actions;
	}

	public static function bulkActions( array $actions ): array {
		foreach ( ReadState::cases() as $state ) {
			$actions[ $state->action() ] = $state->actionLabel();
		}

		return $actions;
	}

	/**
	 * Mark the chosen entries read or unread; edit.php has already checked the bulk nonce.
	 */
	public static function handleBulk( string $sendback, string $action, array $post_ids ): string {
		$state = ReadState::fromAction( $action );

		if ( ! $state ) {
			return $sendback;
		}

		$entry_ids = array_filter( array_map( 'intval', $post_ids ), self::canMark( ... ) );

		foreach ( $entry_ids as $entry_id ) {
			self::mark( $entry_id, $state );
		}

		return add_query_arg( [ self::MARKED_VAR => count( $entry_ids ), self::MARKED_STATE_VAR => $state->value ], $sendback );
	}

	public static function removableArgs( array $args ): array {
		return [ ...$args, self::MARKED_VAR, self::MARKED_STATE_VAR ];
	}

	public static function notice(): void {
		$count = $_GET[ self::MARKED_VAR ] ?? null;
		$state = ReadState::tryFrom( (string) ( $_GET[ self::MARKED_STATE_VAR ] ?? '' ) );

		if ( ! is_numeric( $count ) || ! $state || ! self::onList() ) {
			return;
		}

		$count   = (int) $count;
		$message = ReadState::Read === $state
			? _n( '%s entry marked as read.', '%s entries marked as read.', $count, 'tomorrow-forms' )
			: _n( '%s entry marked as unread.', '%s entries marked as unread.', $count, 'tomorrow-forms' );

		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( sprintf( $message, number_format_i18n( $count ) ) ) );
	}

	public static function renderFilter( string $post_type ): void {
		if ( PostTypes::ENTRY !== $post_type ) {
			return;
		}

		$current = ReadState::requested()?->value ?? '';

		printf(
			'<label class="screen-reader-text" for="filter-by-read">%s</label>',
			esc_html__( 'Filter by read or unread', 'tomorrow-forms' )
		);

		printf( '<select name="%s" id="filter-by-read">', esc_attr( ReadState::QUERY_VAR ) );
		printf( '<option value="">%s</option>', esc_html__( 'Read and unread', 'tomorrow-forms' ) );

		foreach ( ReadState::cases() as $state ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $state->value ), selected( $current, $state->value, false ), esc_html( $state->label() ) );
		}

		echo '</select>';
	}

	public static function filterList( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || PostTypes::ENTRY !== $query->get( 'post_type' ) ) {
			return;
		}

		$state = ReadState::requested();

		if ( ! $state ) {
			return;
		}

		$meta_query   = $query->get( 'meta_query' );
		$meta_query   = is_array( $meta_query ) ? $meta_query : [];
		$meta_query[] = $state->clause();

		$query->set( 'meta_query', $meta_query );
	}

	/**
	 * Show the number of unread entries on the Entries menu item and on the Forms menu it sits in.
	 */
	public static function menuBubble(): void {
		global $menu, $submenu;

		$type  = get_post_type_object( PostTypes::ENTRY );
		$count = $type && current_user_can( $type->cap->edit_posts ) ? self::unreadCount() : 0;

		if ( ! $count ) {
			return;
		}

		$bubble = self::bubble( $count );

		foreach ( (array) $submenu as $parent => $items ) {
			$submenu[ $parent ] = self::withBubble( (array) $items, self::LIST_SLUG, $bubble );
		}

		$menu = self::withBubble( (array) $menu, self::MENU_SLUG, $bubble );
	}

	public static function enqueue(): void {
		if ( ! self::onList() ) {
			return;
		}

		wp_enqueue_style( self::STYLE, Forms::url( 'assets/entries.css' ), [], (string) filemtime( Forms::path( 'assets/entries.css' ) ) );
	}

	private static function mark( int $entry_id, ReadState $state ): void {
		if ( ReadState::Read === $state ) {
			delete_post_meta( $entry_id, self::META );

			return;
		}

		update_post_meta( $entry_id, self::META, '1' );
	}

	private static function state( int $entry_id ): ReadState {
		return '' === (string) get_post_meta( $entry_id, self::META, true ) ? ReadState::Read : ReadState::Unread;
	}

	private static function unreadCount(): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT posts.ID) FROM {$wpdb->posts} posts
			INNER JOIN {$wpdb->postmeta} meta ON meta.post_id = posts.ID
			WHERE posts.post_type = %s AND posts.post_status = %s AND meta.meta_key = %s",
			PostTypes::ENTRY,
			Entries::STATUS,
			self::META
		) );
	}

	private static function canMark( int $entry_id ): bool {
		return $entry_id > 0 && PostTypes::ENTRY === get_post_type( $entry_id ) && current_user_can( 'edit_post', $entry_id );
	}

	/**
	 * A row action rides on edit.php's bulk action handling, so one handler serves both.
	 */
	private static function actionUrl( int $entry_id, ReadState $state ): string {
		$query = [
			'post_type' => PostTypes::ENTRY,
			'action'    => $state->action(),
			'post'      => [ $entry_id ],
			'_wpnonce'  => wp_create_nonce( self::BULK_NONCE ),
		];

		return add_query_arg( $query, admin_url( 'edit.php' ) );
	}

	private static function bubble( int $count ): string {
		return sprintf(
			' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span></span>',
			$count,
			esc_html( number_format_i18n( $count ) ),
			esc_html( sprintf( _n( '%s unread entry', '%s unread entries', $count, 'tomorrow-forms' ), number_format_i18n( $count ) ) )
		);
	}

	private static function withBubble( array $items, string $slug, string $bubble ): array {
		return array_map(
			fn ( mixed $item ): mixed => is_array( $item ) && $slug === ( $item[2] ?? null ) ? [ 0 => $item[0] . $bubble ] + $item : $item,
			$items
		);
	}

	private static function onList(): bool {
		return self::LIST_SCREEN === ( get_current_screen()?->id ?? '' );
	}
}
