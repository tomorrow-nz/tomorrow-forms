<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds a submission from posted values, reading only the fields the form allows.
 */
final class SubmissionFactory {

	const VALUE_FILTER = 'af/form/submission/value';

	const UNSAVED = 0;

	const REMOVE_FILE = 'remove';

	/**
	 * Uploads are keyed by field key; their fields get a value once the file is stored.
	 */
	public static function create( Form $form, array $args, array $fields, array $posted, array $uploads = [], string $origin = '' ): Submission {
		$shown     = Conditions::shown( $fields, self::inputs( $fields, $posted, $uploads ) );
		$submitted = [];

		foreach ( $fields as $field ) {
			if ( ! $shown[ $field['key'] ] ) {
				continue;
			}

			$submitted[] = isset( $uploads[ $field['key'] ] )
				? self::awaitingUpload( $field )
				: self::withValue( $field, self::storable( $field, $posted[ $field['key'] ] ?? null ), $form, $args );
		}

		return new Submission( $form, $args, $submitted, $origin );
	}

	/**
	 * Set a field's raw `_input` and formatted `value` the way Advanced Forms handed them to hooks.
	 */
	public static function withValue( array $field, mixed $raw, Form $form, array $args ): array {
		$raw = Hooks::filter( self::VALUE_FILTER, $form, $raw, $field, $form->toArray(), $args );

		// ACF caches formatted values by post ID and field name, so same-named fields would share the first one's.
		acf_flush_value_cache( self::UNSAVED, (string) $field['name'] );

		$field['_input'] = $raw;
		$field['value']  = acf_format_value( $raw, self::UNSAVED, $field );

		return $field;
	}

	/**
	 * Coerce a posted value into the shape acf_update_value() stores for the field type.
	 */
	public static function storable( array $field, mixed $posted ): mixed {
		return match ( FieldType::tryFrom( (string) ( $field['type'] ?? '' ) ) ) {
			FieldType::File,
			FieldType::Image      => self::REMOVE_FILE === $posted ? '' : ( self::storedFile( $field ) ?: '' ),
			FieldType::TrueFalse  => self::text( $posted ) ? 1 : 0,
			FieldType::Checkbox   => self::choices( $posted ),
			FieldType::Select     => empty( $field['multiple'] ) ? self::text( $posted ) : self::choices( $posted ),
			FieldType::DatePicker => Conditions::storedDate( self::text( $posted ) ),
			FieldType::Calculated => '',
			FieldType::Group      => Groups::storable( $field, $posted ),
			FieldType::Repeater   => Repeaters::storable( $field, $posted ),
			default               => self::text( $posted ),
		};
	}

	/**
	 * The attachment a file field was prefilled with from the post or user being edited, kept unless replaced or removed.
	 */
	public static function storedFile( array $field ): int {
		$stored = $field['value'] ?? null;
		$stored = is_array( $stored ) ? $stored['ID'] ?? null : $stored;

		return is_numeric( $stored ) ? max( 0, (int) $stored ) : 0;
	}

	private static function inputs( array $fields, array $posted, array $uploads ): array {
		$inputs = [];

		foreach ( $fields as $field ) {
			$key            = $field['key'];
			$inputs[ $key ] = isset( $uploads[ $key ] ) ? $uploads[ $key ]['name'] : self::storable( $field, $posted[ $key ] ?? null );
		}

		return $inputs;
	}

	private static function awaitingUpload( array $field ): array {
		$field['_input'] = '';
		$field['value']  = false;

		return $field;
	}

	private static function text( mixed $posted ): string {
		return is_scalar( $posted ) ? (string) $posted : '';
	}

	private static function choices( mixed $posted ): array|string {
		$chosen = array_filter( (array) $posted, fn ( mixed $choice ): bool => is_scalar( $choice ) && '' !== (string) $choice );

		return $chosen ? array_values( array_map( strval( ... ), $chosen ) ) : '';
	}
}
