<?php

namespace Tomorrow\Forms\Acf;

use acf_field;
use Tomorrow\Forms\FieldType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Page field type: every field after one, up to the next, is a page of a multi-page form.
 */
final class PageField extends acf_field {

	const UNUSED_SETTINGS = [ 'name', 'instructions', 'required', 'hide_admin', 'conditional_logic', 'wrapper' ];

	public function initialize() {
		$this->name     = FieldType::Page->value;
		$this->label    = __( 'Page', 'tomorrow-forms' );
		$this->category = FieldTypes::CATEGORY;
		$this->defaults = [
			'show_numbering' => 1,
			'previous_text'  => '',
			'next_text'      => '',
		];
	}

	public function render_field_settings( $field ) {
		acf_render_field_setting( $field, [
			'label'         => __( 'Show numbering', 'tomorrow-forms' ),
			'instructions'  => __( 'The first page of a form decides this, and the button text below, for the whole form.', 'tomorrow-forms' ),
			'type'          => 'true_false',
			'name'          => 'show_numbering',
			'ui'            => 1,
			'default_value' => 1,
		] );

		acf_render_field_setting( $field, [
			'label'       => __( 'Previous text', 'tomorrow-forms' ),
			'type'        => 'text',
			'name'        => 'previous_text',
			'placeholder' => __( 'Previous', 'tomorrow-forms' ),
		] );

		acf_render_field_setting( $field, [
			'label'       => __( 'Next text', 'tomorrow-forms' ),
			'type'        => 'text',
			'name'        => 'next_text',
			'placeholder' => __( 'Next', 'tomorrow-forms' ),
		] );
	}

	/**
	 * A page holds no value: it has no name to save under and never shows on admin edit screens.
	 */
	public function load_field( $field ) {
		$field['name']       = '';
		$field['required']   = 0;
		$field['value']      = false;
		$field['hide_admin'] = true;

		return $field;
	}

	public function field_group_admin_head() {
		$selectors = array_map( fn ( string $setting ): string => ".acf-field-object-page .acf-field-setting-{$setting}", self::UNUSED_SETTINGS );

		printf( '<style>%s{display:none}</style>', esc_html( implode( ',', $selectors ) ) );
	}
}
