<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds a form's fields of types the front end cannot show, and closes the form when one of them is required.
 */
final class UnsupportedFields {

	const EDITOR_CAPABILITY = 'edit_posts';

	public static function in( array $fields ): array {
		$unsupported = array_filter( $fields, fn ( array $field ): bool => ! FieldType::supports( (string) $field['type'] ) );
		$groups      = array_filter( $fields, fn ( array $field ): bool => FieldType::Group->value === $field['type'] );

		return array_values( array_merge( $unsupported, ...array_map( Groups::unsupported( ... ), array_values( $groups ) ) ) );
	}

	/**
	 * A required field nobody can fill in would let visitors skip it, so it blocks the whole form.
	 */
	public static function blocking( array $fields ): array {
		return array_values( array_filter( self::in( $fields ), fn ( array $field ): bool => ! empty( $field['required'] ) ) );
	}

	/**
	 * The plain-text message to show in place of the form, or null when the form can be used; only editors are told why.
	 */
	public static function closure( array $fields ): ?string {
		$blocking = self::blocking( $fields );

		if ( ! $blocking ) {
			return null;
		}

		if ( ! current_user_can( self::EDITOR_CAPABILITY ) ) {
			return __( 'This form is not available.', 'tomorrow-forms' );
		}

		return sprintf(
			__( 'This form is not available: it has required fields of a type that cannot be shown on the site. %s', 'tomorrow-forms' ),
			implode( '; ', array_map( self::describe( ... ), $blocking ) )
		);
	}

	public static function describe( array $field ): string {
		return sprintf( '%s (%s, %s)', $field['label'] ?? '', $field['key'], $field['type'] );
	}
}
