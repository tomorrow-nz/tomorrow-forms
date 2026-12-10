<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The post types forms and their entries are stored as, unchanged from Advanced Forms.
 */
final class PostTypes {

	const FORM = 'af_form';

	const ENTRY = 'af_entry';

	const MENU_ICON = 'dashicons-list-view';

	const MENU_POSITION = 80;

	public static function init(): void {
		add_action( 'init', [ self::class, 'register' ] );
	}

	public static function register(): void {
		$show_admin = (bool) apply_filters( 'af/settings/show_admin', true );

		register_post_type( self::FORM, self::args( 'Form', 'Forms', $show_admin, $show_admin ) );
		register_post_type( self::ENTRY, self::args( 'Entry', 'Entries', $show_admin, 'edit.php?post_type=' . self::FORM ) );
	}

	private static function args( string $singular, string $plural, bool $show_ui, bool|string $show_in_menu ): array {
		return [
			'label'             => $singular,
			'description'       => $singular,
			'labels'            => self::labels( $singular, $plural ),
			'supports'          => [ 'title' ],
			'hierarchical'      => false,
			'public'            => false,
			'show_ui'           => $show_ui,
			'show_in_menu'      => $show_in_menu,
			'menu_icon'         => self::MENU_ICON,
			'menu_position'     => self::MENU_POSITION,
			'show_in_admin_bar' => false,
			'can_export'        => true,
			'rewrite'           => false,
			'capability_type'   => 'page',
			'query_var'         => false,
		];
	}

	private static function labels( string $singular, string $plural ): array {
		$one  = strtolower( $singular );
		$many = strtolower( $plural );

		return [
			'name'                  => $plural,
			'singular_name'         => $singular,
			'menu_name'             => $plural,
			'name_admin_bar'        => $singular,
			'archives'              => "{$singular} Archives",
			'parent_item_colon'     => "Parent {$singular}:",
			'all_items'             => $plural,
			'add_new_item'          => "Add New {$singular}",
			'add_new'               => 'Add New',
			'new_item'              => "New {$singular}",
			'edit_item'             => "Edit {$singular}",
			'update_item'           => "Update {$singular}",
			'view_item'             => "View {$singular}",
			'search_items'          => "Search {$singular}",
			'not_found'             => 'Not found',
			'not_found_in_trash'    => 'Not found in Trash',
			'insert_into_item'      => "Insert into {$one}",
			'uploaded_to_this_item' => "Uploaded to this {$one}",
			'items_list'            => "{$plural} list",
			'items_list_navigation' => "{$plural} list navigation",
			'filter_items_list'     => "Filter {$many} list",
		];
	}
}
