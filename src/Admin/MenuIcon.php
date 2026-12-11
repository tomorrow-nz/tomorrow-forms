<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Forms menu icon: an outline icon of our own where WordPress draws its menu from the icon registry, a Dashicon before that.
 */
final class MenuIcon {

	const COLLECTION = 'tomorrow-forms';

	const NAME = self::COLLECTION . '/form';

	const FILE = 'assets/images/menu-icon.svg';

	const DASHICON = 'dashicons-list-view';

	/**
	 * Register the icon and return its name, or the Dashicon where menus cannot take a registered icon (before WordPress 7.2).
	 */
	public static function name(): string {
		if ( ! function_exists( 'wp_is_valid_icon_name' ) || ! function_exists( 'wp_register_icon' ) ) {
			return self::DASHICON;
		}

		wp_register_icon_collection( self::COLLECTION, [
			'label'  => 'Tomorrow Forms',
			'public' => false,
		] );

		$registered = wp_register_icon( self::NAME, [
			'label'     => __( 'Form', 'tomorrow-forms' ),
			'file_path' => Forms::path( self::FILE ),
		] );

		return $registered ? self::NAME : self::DASHICON;
	}
}
