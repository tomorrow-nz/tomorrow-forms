<?php

namespace Tomorrow\Forms\Acf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Hide from admin?" field setting, for fields that should only appear on the front-end form.
 */
final class HideFromAdmin {

	const SETTING = 'hide_admin';

	const LATE = 100;

	public static function init(): void {
		add_action( 'acf/render_field_settings', [ self::class, 'renderSetting' ], self::LATE );
		add_filter( 'acf/prepare_field', [ self::class, 'hide' ], self::LATE );
	}

	public static function renderSetting( array $field ): void {
		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Hide from admin?', 'tomorrow-forms' ),
				'instructions' => __( 'Only show this field in forms.', 'tomorrow-forms' ),
				'name'         => self::SETTING,
				'type'         => 'true_false',
				'ui'           => 1,
			],
			true
		);
	}

	public static function hide( array|false $field ): array|false {
		if ( ! $field || empty( $field[ self::SETTING ] ) ) {
			return $field;
		}

		return is_admin() ? false : $field;
	}
}
