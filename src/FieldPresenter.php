<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns a submitted field's value into escaped HTML for emails and success messages.
 */
final class FieldPresenter {

	const HOOK = 'af/field/render_include';

	const ESCAPED_LINE_TAG = '#&lt;(/?p|br ?/?)&gt;#i';

	public static function render( array $field, mixed $value = null ): string {
		if ( self::isSecret( $field ) ) {
			return '';
		}

		$value ??= $field['value'] ?? '';

		$output = match ( FieldType::Custom === FieldType::of( $field['type'] ?? '' ) ? FieldType::Custom->value : ( $field['type'] ?? '' ) ) {
			FieldType::TrueFalse->value  => self::toggle( $field, $value ),
			FieldType::File->value,
			FieldType::Image->value      => self::file( $value ),
			FieldType::Textarea->value   => self::multiline( $field, $value ),
			FieldType::Calculated->value => wp_kses_post( self::text( $value ) ),
			FieldType::Group->value      => self::group( $field, $value ),
			FieldType::Repeater->value   => self::rows( $field, $value ),
			FieldType::Custom->value     => self::custom( $value ),
			default                      => esc_html( self::text( $value ) ),
		};

		return (string) Hooks::fieldFilter( self::HOOK, $field, $output, $field, $value );
	}

	/**
	 * The fields as a two-row-per-field table, the markup {all_fields} has always produced.
	 */
	public static function table( array $fields ): string {
		$rows = array_map(
			fn( array $field ) => sprintf( '<tr><th>%s</th></tr><tr><td>%s</td></tr>', esc_html( $field['label'] ?? '' ), self::render( $field ) ),
			array_filter( $fields, fn( array $field ) => ! self::isSecret( $field ) )
		);

		return '<table class="af-field-include">' . implode( '', $rows ) . '</table>';
	}

	/**
	 * A group's sub-fields as a table of their own, from the group's value keyed by sub-field name.
	 */
	private static function group( array $field, mixed $value ): string {
		$values = is_array( $value ) ? $value : [];
		$fields = array_map(
			fn ( array $sub_field ): array => [ 'value' => $values[ $sub_field['name'] ] ?? '' ] + $sub_field,
			(array) ( $field['sub_fields'] ?? [] )
		);

		return self::table( $fields );
	}

	/**
	 * What the type's own format_value made of the value, which may be markup such as an image with a data address.
	 */
	private static function custom( mixed $value ): string {
		return wp_kses( self::text( $value ), 'post', [ ...wp_allowed_protocols(), 'data' ] );
	}

	private static function rows( array $field, mixed $value ): string {
		$rows = array_filter( is_array( $value ) ? $value : [], 'is_array' );

		return implode( '', array_map( fn ( array $row ): string => self::group( $field, $row ), $rows ) );
	}

	private static function isSecret( array $field ): bool {
		return FieldType::Password->value === ( $field['type'] ?? '' );
	}

	private static function toggle( array $field, mixed $value ): string {
		if ( $value ) {
			return esc_html( ( $field['ui_on_text'] ?? '' ) ?: __( 'Yes', 'tomorrow-forms' ) );
		}

		return esc_html( ( $field['ui_off_text'] ?? '' ) ?: __( 'No', 'tomorrow-forms' ) );
	}

	private static function file( mixed $value ): string {
		[ $url, $title ] = self::fileLink( $value );

		if ( ! $url ) {
			return '';
		}

		return sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $title ?: __( 'Download', 'tomorrow-forms' ) ) );
	}

	private static function fileLink( mixed $value ): array {
		if ( is_array( $value ) ) {
			return [ (string) ( $value['url'] ?? '' ), (string) ( $value['title'] ?? '' ) ];
		}

		if ( is_numeric( $value ) ) {
			return [ (string) wp_get_attachment_url( (int) $value ), (string) get_the_title( (int) $value ) ];
		}

		return [ is_string( $value ) ? $value : '', '' ];
	}

	/**
	 * Escaped for text and attribute context alike, keeping only the line tags ACF's own formatting may have added.
	 */
	private static function multiline( array $field, mixed $value ): string {
		$html = (string) preg_replace( self::ESCAPED_LINE_TAG, '<$1>', esc_html( self::text( $value ) ) );

		return empty( $field['new_lines'] ) ? nl2br( $html ) : $html;
	}

	private static function text( mixed $value ): string {
		if ( ! is_array( $value ) ) {
			return is_scalar( $value ) ? (string) $value : '';
		}

		if ( isset( $value['label'] ) ) {
			return self::text( $value['label'] );
		}

		return implode( ', ', array_filter( array_map( [ self::class, 'text' ], $value ), 'strlen' ) );
	}
}
