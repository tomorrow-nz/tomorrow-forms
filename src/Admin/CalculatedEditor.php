<?php

namespace Tomorrow\Forms\Admin;

use acf_field;
use Tomorrow\Forms\Calculated;
use Tomorrow\Forms\FieldScope;
use Tomorrow\Forms\FieldType;
use Tomorrow\Forms\FormRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The ACF field type behind the Calculated tab: one editor per calculated field, stored as `[ field key => template ]`.
 */
final class CalculatedEditor extends acf_field {

	public function initialize() {
		$this->name   = CalculatedSettings::EDITOR_TYPE;
		$this->label  = __( 'Calculated fields', 'tomorrow-forms' );
		$this->public = false;
	}

	public function render_field( $field ) {
		$calculated = self::calculatedFields( FormSettings::currentKey() );

		if ( ! $calculated ) {
			printf( '<p class="description">%s</p>', esc_html__( 'This form has no calculated fields. Add a Calculated field to one of its field groups, then set what it shows here.', 'tomorrow-forms' ) );

			return;
		}

		$templates = is_array( $field['value'] ?? null ) ? $field['value'] : [];

		foreach ( $calculated as $calculated_field ) {
			acf_render_field_wrap( self::editor( $calculated_field, $field, $templates ) );
		}
	}

	/**
	 * Only templates keyed by a field key are kept.
	 */
	public function update_value( $value, $post_id, $field ) {
		if ( ! is_array( $value ) ) {
			return [];
		}

		return array_filter( $value, fn ( mixed $template, mixed $key ): bool => is_string( $template ) && acf_is_field_key( (string) $key ), ARRAY_FILTER_USE_BOTH );
	}

	private static function calculatedFields( string $form_key ): array {
		if ( '' === $form_key ) {
			return [];
		}

		return array_values( array_filter( FormRepository::fields( $form_key ), fn ( array $field ): bool => FieldType::Calculated->value === $field['type'] ) );
	}

	private static function editor( array $calculated_field, array $field, array $templates ): array {
		return [
			'key'          => $calculated_field['key'],
			'label'        => $calculated_field['label'],
			'name'         => $calculated_field['name'],
			'type'         => 'wysiwyg',
			'instructions' => has_filter( Calculated::VALUE_FILTER ) ? __( 'A theme filter on af/field/calculate_value may replace this content.', 'tomorrow-forms' ) : '',
			'tabs'         => 'all',
			'toolbar'      => 'full',
			'media_upload' => 0,
			'delay'        => 0,
			'merge_tags'   => FieldScope::All,
			'prefix'       => $field['name'],
			'value'        => $templates[ $calculated_field['key'] ] ?? '',
		];
	}
}
