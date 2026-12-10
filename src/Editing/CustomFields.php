<?php

namespace Tomorrow\Forms\Editing;

use Tomorrow\Forms\FieldType;
use Tomorrow\Forms\Submission;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Copies submitted field values onto the saved post or user as ACF values, for the fields the form maps.
 */
final class CustomFields {

	const NEVER_MAPPED = [ FieldType::Password->value, FieldType::Calculated->value ];

	/**
	 * Whether a field's value is saved to, and prefilled from, the edited object.
	 */
	public static function maps( array $settings, array $field ): bool {
		if ( in_array( $field['type'] ?? '', self::NEVER_MAPPED, true ) ) {
			return false;
		}

		if ( ! empty( $settings['map_all_fields'] ) ) {
			return true;
		}

		$mapped = (array) ( $settings['custom_fields'] ?? [] );

		return in_array( $field['key'], $mapped, true ) || in_array( $field['name'], $mapped, true );
	}

	/**
	 * Only submitted, allow-listed fields are written; ACF's metadata calls unslash, so values are slashed here.
	 */
	public static function save( array $settings, int|string $object_id, Submission $submission, array $skipped_keys = [] ): void {
		foreach ( $submission->fields as $field ) {
			if ( in_array( $field['key'], $skipped_keys, true ) || ! self::maps( $settings, $field ) ) {
				continue;
			}

			acf_update_value( wp_slash( $field['_input'] ?? '' ), $object_id, $field );
		}
	}
}
