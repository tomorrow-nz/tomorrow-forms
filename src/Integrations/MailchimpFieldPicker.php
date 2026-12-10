<?php

namespace Tomorrow\Forms\Integrations;

use acf_field;
use Tomorrow\Forms\Admin\FormSettings;
use Tomorrow\Forms\FieldScope;
use Tomorrow\Forms\FormRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The ACF field type behind the Mailchimp settings that pick one of the form's own fields, or a merge tag format.
 */
final class MailchimpFieldPicker extends acf_field {

	public function initialize(): void {
		$this->name     = MailchimpPick::TYPE;
		$this->label    = __( 'Form field picker', 'tomorrow-forms' );
		$this->public   = false;
		$this->defaults = [
			'allow_null'    => 0,
			'allow_custom'  => 0,
			'placeholder'   => '',
			'default_value' => MailchimpPick::EMPTY,
		];
	}

	public function render_field( $field ) {
		$pick = MailchimpPick::shape( $field['value'] ?? null );

		printf( '<select id="%s" name="%s[field]">', esc_attr( $field['id'] ), esc_attr( $field['name'] ) );

		foreach ( $this->choices( $field ) as $value => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $value ),
				(string) $value === $pick['field'] ? ' selected' : '',
				esc_html( $label )
			);
		}

		echo '</select>';

		if ( empty( $field['allow_custom'] ) ) {
			return;
		}

		printf(
			'<input type="text" name="%s[format]" value="%s" placeholder="%s" aria-label="%s" style="margin-top:10px">',
			esc_attr( $field['name'] ),
			esc_attr( $pick['format'] ),
			esc_attr__( 'Custom format, e.g. {field:first_name}', 'tomorrow-forms' ),
			esc_attr__( 'Custom format', 'tomorrow-forms' )
		);
	}

	public function validate_value( $valid, $value, $field, $input ) {
		if ( empty( $field['required'] ) || '' !== MailchimpPick::shape( $value )['field'] ) {
			return $valid;
		}

		/* translators: %s: field label */
		return sprintf( __( '%s value is required', 'tomorrow-forms' ), $field['label'] );
	}

	public function update_value( $value, $post_id, $field ) {
		return array_map( 'sanitize_text_field', MailchimpPick::shape( $value ) );
	}

	public function format_value( $value, $post_id, $field ) {
		return MailchimpPick::shape( $value );
	}

	private function choices( array $field ): array {
		$choices = [];

		if ( ! empty( $field['allow_null'] ) ) {
			$choices[''] = sprintf( '- %s -', $field['placeholder'] ?: __( 'Select', 'tomorrow-forms' ) );
		}

		if ( ! empty( $field['allow_custom'] ) ) {
			$choices[ MailchimpPick::CUSTOM ] = __( 'Custom format', 'tomorrow-forms' );
		}

		return $choices + $this->formFields();
	}

	private function formFields(): array {
		$form_key = FormSettings::currentKey();

		if ( '' === $form_key ) {
			return [];
		}

		$fields = FormRepository::fields( $form_key, FieldScope::Stringable );

		return array_column( $fields, 'label', 'key' );
	}
}
