<?php

namespace Tomorrow\Forms\Editing;

use acf_field;
use Tomorrow\Forms\Admin\MergeTagMenu;
use Tomorrow\Forms\FieldScope;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The ACF field type behind the editing settings, stored as `[ 'field' => …, 'format' => … ]` like the legacy one.
 */
final class FieldPicker extends acf_field {

	public function initialize() {
		$this->name     = Fields::PICKER_TYPE;
		$this->label    = __( 'Field picker', 'tomorrow-forms' );
		$this->public   = false;
		$this->defaults = [
			'allow_null'    => 0,
			'allow_custom'  => 0,
			'choices'       => [],
			'field_type'    => '',
			'default_value' => Picker::EMPTY,
			'placeholder'   => '',
		];
	}

	public function render_field( $field ) {
		$value = Picker::normalise( $field['value'] ?? null );

		printf( '<select id="%s" name="%s[field]" class="af-picker-select">', esc_attr( $field['id'] ), esc_attr( $field['name'] ) );
		$this->options( Choices::picker( $field ), (string) $value['field'] );
		echo '</select>';

		if ( empty( $field['allow_custom'] ) ) {
			return;
		}

		printf(
			'<div class="af-picker-format" data-when="%1$s"%2$s>%3$s<input type="text" name="%4$s[format]" value="%5$s" aria-label="%6$s"></div>',
			esc_attr( Picker::CUSTOM ),
			Picker::CUSTOM === $value['field'] ? '' : ' hidden',
			MergeTagMenu::markup( FieldScope::Stringable ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_attr( $field['name'] ),
			esc_attr( (string) $value['format'] ),
			esc_attr__( 'Custom format', 'tomorrow-forms' )
		);
	}

	public function validate_value( $valid, $value, $field, $input ) {
		if ( empty( $field['required'] ) || '' !== Picker::choice( $value ) ) {
			return $valid;
		}

		return sprintf( __( '%s value is required', 'tomorrow-forms' ), $field['label'] );
	}

	public function format_value( $value, $post_id, $field ) {
		return Picker::normalise( $value );
	}

	private function options( array $choices, string $selected ): void {
		foreach ( $choices as $value => $label ) {
			if ( is_array( $label ) ) {
				printf( '<optgroup label="%s">', esc_attr( (string) $value ) );
				$this->options( $label, $selected );
				echo '</optgroup>';

				continue;
			}

			printf( '<option value="%s"%s>%s</option>', esc_attr( (string) $value ), selected( (string) $value, $selected, false ), esc_html( (string) $label ) );
		}
	}
}
