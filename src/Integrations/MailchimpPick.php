<?php

namespace Tomorrow\Forms\Integrations;

use Tomorrow\Forms\MergeTags;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A field picker setting: which submitted field, or which merge tag format, supplies a value.
 */
final class MailchimpPick {

	const TYPE = 'mailchimp_field_picker';

	const CUSTOM = 'custom';

	const EMPTY = [
		'field'  => '',
		'format' => '',
	];

	const SECRET_TYPE = 'password';

	/**
	 * The saved setting as a `[ 'field' => …, 'format' => … ]` array, whatever was stored.
	 */
	public static function shape( mixed $pick ): array {
		$pick = is_array( $pick ) ? $pick : [];

		return [
			'field'  => is_string( $pick['field'] ?? null ) ? $pick['field'] : '',
			'format' => is_string( $pick['format'] ?? null ) ? $pick['format'] : '',
		];
	}

	/**
	 * The plain-text value a pick resolves to for a submission's fields, matched by field key or name.
	 */
	public static function value( mixed $pick, array $fields ): string {
		$pick = self::shape( $pick );

		if ( self::CUSTOM === $pick['field'] ) {
			return self::plain( MergeTags::resolveWith( $pick['format'], $fields ) );
		}

		if ( '' === $pick['field'] ) {
			return '';
		}

		foreach ( $fields as $field ) {
			if ( $pick['field'] === $field['key'] || $pick['field'] === $field['name'] ) {
				return self::submitted( $field );
			}
		}

		return '';
	}

	private static function submitted( array $field ): string {
		if ( self::SECRET_TYPE === ( $field['type'] ?? '' ) ) {
			return '';
		}

		$value = $field['value'] ?? null;
		$value = is_scalar( $value ) ? $value : $field['_input'] ?? '';

		return is_scalar( $value ) ? self::plain( (string) $value ) : '';
	}

	private static function plain( string $text ): string {
		return sanitize_text_field( wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) );
	}
}
