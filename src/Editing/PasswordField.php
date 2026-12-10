<?php

namespace Tomorrow\Forms\Editing;

use Tomorrow\Forms\FieldType;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Submission;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The form field picked as a new user's password, which must be a password field to be used at all.
 */
final class PasswordField {

	/**
	 * The password a visitor typed, or an empty string when the picked field is not a password field.
	 */
	public static function input( array $settings, Submission $submission ): string {
		$field = Picker::field( $settings['password'] ?? null, $submission );
		$input = $field && self::isPassword( $field ) ? $field['_input'] ?? null : null;

		return is_string( $input ) ? trim( $input ) : '';
	}

	/**
	 * Blank a field of another type saved as the password, so what was typed reaches no entry, email, post or meta.
	 */
	public static function redact( mixed $form ): void {
		$submission = Forms::submission();
		$settings   = is_array( $form ) ? Config::user( $form ) : null;
		$key        = Picker::fieldKey( $settings['password'] ?? null );

		if ( ! $submission || '' === $key ) {
			return;
		}

		foreach ( $submission->fields as $index => $field ) {
			if ( $key !== $field['key'] || self::isPassword( $field ) ) {
				continue;
			}

			$submission->fields[ $index ] = [
				'_input' => '',
				'value'  => '',
			] + $field;
		}
	}

	private static function isPassword( array $field ): bool {
		return FieldType::Password->value === ( $field['type'] ?? '' );
	}
}
