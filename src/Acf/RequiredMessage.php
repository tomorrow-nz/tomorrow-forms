<?php

namespace Tomorrow\Forms\Acf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Required message" field setting, shown in place of "<Label> is required" on a form.
 */
final class RequiredMessage {

	const SETTING = 'required_message';

	public static function init(): void {
		add_action( 'acf/render_field_validation_settings', [ self::class, 'renderSetting' ] );
	}

	public static function renderSetting( array $field ): void {
		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Required message', 'tomorrow-forms' ),
				'instructions' => __( 'Shown on forms when this required field is left empty.', 'tomorrow-forms' ),
				'name'         => self::SETTING,
				'type'         => 'text',
				/* translators: %s: field label */
				'placeholder'  => sprintf( __( '%s is required', 'tomorrow-forms' ), $field['label'] ?? '' ),
			],
			true
		);
	}

	public static function of( array $field ): string {
		return trim( (string) ( $field[ self::SETTING ] ?? '' ) );
	}
}
