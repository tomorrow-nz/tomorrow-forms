<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rebuilds a submission from a saved entry, so its notifications can be sent again.
 */
final class EntrySubmission {

	/**
	 * The entry's form with the values it stored, or null when the entry or its form is gone.
	 */
	public static function fromEntry( int $entry_id ): ?Submission {
		$form = self::form( $entry_id );

		if ( ! $form ) {
			return null;
		}

		$fields = array_filter( FieldResolver::inputs( FormRepository::fields( $form ) ), fn ( array $field ): bool => self::isStored( $field, $entry_id ) );
		$fields = array_map( fn ( array $field ): array => self::withStored( $field, $entry_id ), array_values( $fields ) );

		$submission          = new Submission( $form, [], $fields );
		$submission->entryId = $entry_id;

		return $submission;
	}

	public static function form( int $entry_id ): ?Form {
		if ( PostTypes::ENTRY !== get_post_type( $entry_id ) ) {
			return null;
		}

		$form_key = get_post_meta( $entry_id, Entries::FORM_META, true );

		return FormRepository::isKey( $form_key ) ? FormRepository::findStored( $form_key ) : null;
	}

	/**
	 * A field hidden by its conditions when the form was sent has nothing saved, as do passwords.
	 */
	private static function isStored( array $field, int $entry_id ): bool {
		return FieldType::Password->value !== $field['type'] && metadata_exists( 'post', $entry_id, $field['name'] );
	}

	/**
	 * Meta comes back as text; a switch is put back as the number a live submission carries, so email rules read it the same.
	 */
	private static function typed( array $field, mixed $value ): mixed {
		if ( FieldType::TrueFalse->value === $field['type'] ) {
			return (int) $value;
		}

		if ( FieldType::Group->value !== $field['type'] || ! is_array( $value ) ) {
			return $value;
		}

		foreach ( (array) ( $field['sub_fields'] ?? [] ) as $sub_field ) {
			foreach ( [ $sub_field['key'], $sub_field['name'] ] as $index ) {
				if ( array_key_exists( $index, $value ) ) {
					$value[ $index ] = self::typed( $sub_field, $value[ $index ] );
				}
			}
		}

		return $value;
	}

	private static function withStored( array $field, int $entry_id ): array {
		$field['_input'] = self::typed( $field, acf_get_value( $entry_id, $field ) );
		$field['value']  = acf_format_value( $field['_input'], $entry_id, $field );

		return $field;
	}
}
