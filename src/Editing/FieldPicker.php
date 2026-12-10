<?php

namespace Tomorrow\Forms\Editing;

use acf_field;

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

		printf( '<select id="%s" name="%s[field]">', esc_attr( $field['id'] ), esc_attr( $field['name'] ) );
		$this->options( Choices::picker( $field ), (string) $value['field'] );
		echo '</select>';

		if ( empty( $field['allow_custom'] ) ) {
			return;
		}

		printf(
			'<p class="description"><label for="%1$s-format">%2$s</label></p><input type="text" id="%1$s-format" name="%3$s[format]" value="%4$s">',
			esc_attr( $field['id'] ),
			esc_html__( 'Format, used when "Custom format" is selected. Merge tags such as {field:name} are replaced.', 'tomorrow-forms' ),
			esc_attr( $field['name'] ),
			esc_attr( (string) $value['format'] )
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
