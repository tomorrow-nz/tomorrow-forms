<?php

namespace Tomorrow\Forms\Editing;

use Tomorrow\Forms\Admin\FormSettings;
use Tomorrow\Forms\FieldScope;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fills the choices of the editing settings in the form editor only, never on the front end.
 */
final class Choices {

	const POPULATORS = [
		'field_form_editing_posts_custom_fields' => 'formFields',
		'field_form_editing_users_custom_fields' => 'formFields',
		'field_form_editing_user_role'           => 'roles',
		'field_form_editing_post_type'           => 'postTypes',
		'field_form_editing_post_status'         => 'postStatuses',
	];

	const NOT_EDITABLE = [ 'attachment', PostTypes::FORM, PostTypes::ENTRY ];

	public static function init(): void {
		foreach ( self::POPULATORS as $field_key => $method ) {
			add_filter( "acf/prepare_field/key={$field_key}", [ self::class, $method ] );
		}
	}

	public static function formFields( mixed $field ): mixed {
		return self::with( $field, self::ofForm( FieldScope::All ) );
	}

	public static function roles( mixed $field ): mixed {
		return self::with( $field, array_map( fn( array $role ): string => (string) $role['name'], wp_roles()->roles ) );
	}

	public static function postTypes( mixed $field ): mixed {
		$post_types = acf_get_post_types( [
			'show_ui' => 1,
			'exclude' => self::NOT_EDITABLE,
		] );

		return self::with( $field, (array) acf_get_pretty_post_types( $post_types ) );
	}

	public static function postStatuses( mixed $field ): mixed {
		$statuses = get_post_stati( [ 'internal' => false ], 'objects' );

		return self::with( $field, array_map( fn( object $status ): string => (string) $status->label, $statuses ) );
	}

	/**
	 * The options of a field picker: none, its fixed choices, a custom format and the form's fields.
	 */
	public static function picker( array $field ): array {
		$choices = [];

		if ( ! empty( $field['allow_null'] ) ) {
			$choices[''] = '- ' . ( ( $field['placeholder'] ?? '' ) ?: __( 'Select', 'tomorrow-forms' ) ) . ' -';
		}

		$choices += (array) ( $field['choices'] ?? [] );

		if ( ! empty( $field['allow_custom'] ) ) {
			$choices[ Picker::CUSTOM ] = __( 'Custom format', 'tomorrow-forms' );
		}

		$fields = self::ofForm( FieldScope::Stringable, (string) ( $field['field_type'] ?? '' ) );

		if ( $fields ) {
			$choices[ __( 'Fields', 'tomorrow-forms' ) ] = $fields;
		}

		return $choices;
	}

	private static function with( mixed $field, array $choices ): mixed {
		if ( is_array( $field ) ) {
			$field['choices'] = $choices;
		}

		return $field;
	}

	private static function ofForm( FieldScope $scope, string $only_type = '' ): array {
		$form_key = FormSettings::currentKey();

		if ( '' === $form_key ) {
			return [];
		}

		$fields = FormRepository::fields( $form_key, $scope );

		if ( '' !== $only_type ) {
			$fields = array_filter( $fields, fn( array $field ): bool => $only_type === $field['type'] );
		}

		return array_column( $fields, 'label', 'key' );
	}
}
