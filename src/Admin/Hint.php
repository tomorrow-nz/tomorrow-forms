<?php

namespace Tomorrow\Forms\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Help text behind a tooltip beside a setting's label, so settings that share a row keep the same height.
 */
final class Hint {

	const KEY = 'af_hint';

	const FULL_WIDTH = 100;

	public static function init(): void {
		add_filter( 'acf/get_field_label', [ self::class, 'label' ], 10, 2 );
	}

	public static function label( mixed $label, mixed $field ): mixed {
		if ( ! is_array( $field ) || empty( $field[ self::KEY ] ) ) {
			return $label;
		}

		return sprintf( '%s <span class="acf-js-tooltip dashicons dashicons-editor-help af-hint" title="%s"></span>', $label, esc_attr( wp_strip_all_tags( (string) $field[ self::KEY ] ) ) );
	}

	/**
	 * Turn the instructions of every setting narrower than its row into hints.
	 */
	public static function forNarrow( array $fields ): array {
		return array_map( self::narrow( ... ), $fields );
	}

	private static function narrow( array $field ): array {
		if ( is_array( $field['sub_fields'] ?? null ) ) {
			$field['sub_fields'] = self::forNarrow( $field['sub_fields'] );
		}

		$width = (int) ( $field['wrapper']['width'] ?? self::FULL_WIDTH );

		if ( $width <= 0 || $width >= self::FULL_WIDTH || empty( $field['instructions'] ) ) {
			return $field;
		}

		$field[ self::KEY ]    = $field['instructions'];
		$field['instructions'] = '';

		return $field;
	}
}
