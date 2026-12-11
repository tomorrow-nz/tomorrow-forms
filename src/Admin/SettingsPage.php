<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Forms → Settings options page, where integrations keep their site-wide keys.
 */
final class SettingsPage {

	const GROUP_KEY = 'group_5957d1766a514';

	const SLUG = 'acf-options-settings';

	const PARENT_SLUG = 'edit.php?post_type=af_form';

	const CAPABILITY = 'manage_options';

	const OPTIONS_ID = 'options';

	const FIELDS_FILTER = 'af/settings_fields';

	const INTEGRATIONS_TAB = 'field_af_settings_integrations_tab';

	public static function init(): void {
		add_action( 'acf/init', [ self::class, 'register' ] );
		add_action( 'acf/input/admin_enqueue_scripts', [ self::class, 'enqueue' ] );
	}

	public static function register(): void {
		if ( function_exists( 'acf_add_options_sub_page' ) ) {
			acf_add_options_sub_page( self::page() );
		}

		acf_add_local_field_group( apply_filters( self::FIELDS_FILTER, self::group() ) );
	}

	/**
	 * Load the admin stylesheet, which puts each integration's logo beside its heading.
	 */
	public static function enqueue(): void {
		if ( self::SLUG !== ( $_GET['page'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		wp_enqueue_style( MergeTagMenu::HANDLE, Forms::url( 'assets/admin.css' ), [], (string) filemtime( Forms::path( 'assets/admin.css' ) ) );
	}

	public static function url(): string {
		return admin_url( self::PARENT_SLUG . '&page=' . self::SLUG );
	}

	private static function page(): array {
		return [
			'page_title'  => __( 'Forms settings', 'tomorrow-forms' ),
			'menu_title'  => __( 'Settings', 'tomorrow-forms' ),
			'menu_slug'   => self::SLUG,
			'parent_slug' => self::PARENT_SLUG,
			'capability'  => self::CAPABILITY,
			'post_id'     => self::OPTIONS_ID,
		];
	}

	private static function group(): array {
		return [
			'key'                   => self::GROUP_KEY,
			'title'                 => __( 'Form settings', 'tomorrow-forms' ),
			'fields'                => [
				[
					'key'       => self::INTEGRATIONS_TAB,
					'label'     => __( 'Integrations', 'tomorrow-forms' ),
					'type'      => 'tab',
					'placement' => 'left',
				],
			],
			'location'              => [
				[
					[
						'param'    => 'options_page',
						'operator' => '==',
						'value'    => self::SLUG,
					],
				],
			],
			'position'              => 'normal',
			'style'                 => 'default',
			'label_placement'       => 'top',
			'instruction_placement' => 'label',
			'active'                => true,
		];
	}
}
