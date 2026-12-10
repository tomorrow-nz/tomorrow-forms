<?php

namespace Tomorrow\Forms\Acf;

use acf_field;
use Tomorrow\Forms\FieldType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Calculated field type: read-only content worked out from the other fields, set up on the form's Calculated tab.
 */
final class CalculatedField extends acf_field {

	public function initialize() {
		$this->name     = FieldType::Calculated->value;
		$this->label    = __( 'Calculated', 'tomorrow-forms' );
		$this->category = FieldTypes::CATEGORY;
	}

	/**
	 * On an entry's edit screen, the value worked out when the form was submitted.
	 */
	public function render_field( $field ) {
		printf( '<div class="af-calculated-content">%s</div>', wp_kses_post( (string) ( $field['value'] ?? '' ) ) );
	}

	public function render_field_settings( $field ) {
		acf_render_field_setting( $field, [
			'label'   => __( 'Instructions', 'tomorrow-forms' ),
			'type'    => 'message',
			'name'    => 'instruction_message',
			'message' => __( 'Set what this field shows on the Calculated tab of the form\'s settings.', 'tomorrow-forms' ),
		] );
	}
}
