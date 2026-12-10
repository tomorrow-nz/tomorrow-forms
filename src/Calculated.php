<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out a form's calculated fields: each is a template of merge tags from the form's settings, open to theme filters.
 */
final class Calculated {

	const SETTING = 'calculated';

	const SETTINGS_FIELD = 'field_form_calculated_fields';

	const VALUE_FILTER = 'af/field/calculate_value';

	const FIELD_TAG = '/{field:([^}\[]+)/';

	public static function init(): void {
		add_filter( 'af/form/valid_form', [ self::class, 'addDefault' ] );
		add_filter( 'af/form/from_post', [ self::class, 'load' ], 10, 2 );
		add_filter( 'af/form/settings_fields', [ Admin\CalculatedSettings::class, 'add' ] );
	}

	public static function addDefault( array $form ): array {
		return $form + [ self::SETTING => [] ];
	}

	public static function load( array $form, object $post ): array {
		$templates = get_field( self::SETTINGS_FIELD, $post->ID );

		if ( is_array( $templates ) && $templates ) {
			$form[ self::SETTING ] = $templates;
		}

		return $form;
	}

	/**
	 * Give every calculated field of the submission its value. A field another one uses in its template is worked out
	 * first; otherwise they go in the order of the form's settings.
	 */
	public static function apply( Submission $submission ): void {
		$templates = self::templates( $submission->form );
		$pending   = self::pending( $submission->fields, $templates );

		while ( $pending ) {
			self::settle( $submission, (string) array_key_first( $pending ), $templates, $pending );
		}
	}

	/**
	 * The content of each calculated field of a submission, by field key.
	 */
	public static function values( Submission $submission ): array {
		$calculated = array_filter( $submission->fields, self::isCalculated( ... ) );

		return array_column( $calculated, 'value', 'key' );
	}

	private static function templates( Form $form ): array {
		$templates = $form->extra[ self::SETTING ] ?? [];

		return is_array( $templates ) ? array_filter( $templates, 'is_string' ) : [];
	}

	/**
	 * The index of each calculated field in the submission by key, those with a saved template first and in that order.
	 */
	private static function pending( array $fields, array $templates ): array {
		$indexes = array_flip( array_map( fn ( array $field ): string => $field['key'], array_filter( $fields, self::isCalculated( ... ) ) ) );

		return array_replace( array_intersect_key( $templates, $indexes ), $indexes );
	}

	// Taken off the pending list before its dependencies settle, so fields that use each other cannot loop.
	private static function settle( Submission $submission, string $key, array $templates, array &$pending ): void {
		$index    = $pending[ $key ];
		$template = $templates[ $key ] ?? '';

		unset( $pending[ $key ] );

		foreach ( self::dependencies( $template, $submission->fields, $pending ) as $dependency ) {
			if ( isset( $pending[ $dependency ] ) ) {
				self::settle( $submission, $dependency, $templates, $pending );
			}
		}

		$field = $submission->fields[ $index ];
		$value = MergeTags::resolveWith( $template, $submission->fields );
		$value = Hooks::fieldFilter( self::VALUE_FILTER, $field, $value, $field, $submission->form->toArray(), $submission->args );
		$value = wp_kses_post( is_scalar( $value ) ? (string) $value : '' );

		$submission->fields[ $index ]['_input'] = $value;
		$submission->fields[ $index ]['value']  = $value;
	}

	/**
	 * The keys of the calculated fields still pending that a template's {field:…} tags name.
	 */
	private static function dependencies( string $template, array $fields, array $pending ): array {
		preg_match_all( self::FIELD_TAG, $template, $tags );

		$named = array_filter( $fields, fn ( array $field ): bool => (bool) array_intersect( [ $field['key'], $field['name'] ], $tags[1] ) );

		return array_values( array_intersect( array_column( $named, 'key' ), array_keys( $pending ) ) );
	}

	private static function isCalculated( array $field ): bool {
		return FieldType::Calculated->value === $field['type'];
	}
}
