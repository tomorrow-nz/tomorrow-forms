<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\FieldScope;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists the merge tags a form offers in the instructions of the settings that resolve them.
 */
final class MergeTagHints {

	const FIELDS = [
		'field_form_success_message'        => FieldScope::All,
		'field_form_email_content'          => FieldScope::All,
		'field_form_email_recipient_custom' => FieldScope::Stringable,
		'field_form_email_from'             => FieldScope::Stringable,
		'field_form_email_subject'          => FieldScope::Stringable,
	];

	const ALL_FIELDS_TAG = '{all_fields}';

	private static array $hints = [];

	public static function init(): void {
		foreach ( array_keys( self::FIELDS ) as $field_key ) {
			add_filter( "acf/prepare_field/key={$field_key}", [ self::class, 'addHint' ] );
		}
	}

	public static function addHint( array $field ): array {
		$form_key = FormSettings::currentKey();
		$scope    = self::FIELDS[ $field['key'] ] ?? null;

		if ( '' === $form_key || ! $scope ) {
			return $field;
		}

		$field['instructions'] = trim( ( $field['instructions'] ?? '' ) . ' ' . self::hint( $form_key, $scope ) );

		return $field;
	}

	/**
	 * The tags for a set of form fields, custom tags first, as the strings an editor types.
	 */
	public static function tags( array $custom_tags, array $fields, FieldScope $scope ): array {
		$tags = [];

		foreach ( $custom_tags as $tag ) {
			$tags[] = '{' . ( $tag['value'] ?? '' ) . '}';
		}

		if ( FieldScope::All === $scope ) {
			$tags[] = self::ALL_FIELDS_TAG;
		}

		foreach ( $fields as $field ) {
			$tags[] = "{field:{$field['name']}}";
		}

		return array_values( array_unique( $tags ) );
	}

	private static function hint( string $form_key, FieldScope $scope ): string {
		return self::$hints[ $form_key ][ $scope->name ] ??= self::buildHint( $form_key, $scope );
	}

	private static function buildHint( string $form_key, FieldScope $scope ): string {
		$form = FormRepository::find( $form_key );

		if ( ! $form ) {
			return '';
		}

		$tags = self::tags( self::customTags( $form ), FormRepository::fields( $form, $scope ), $scope );

		if ( ! $tags ) {
			return '';
		}

		$codes = array_map( fn( string $tag ): string => '<code>' . esc_html( $tag ) . '</code>', $tags );

		return esc_html__( 'Merge tags:', 'tomorrow-forms' ) . ' ' . implode( ' ', $codes );
	}

	private static function customTags( Form $form ): array {
		$tags = apply_filters( 'af/merge_tags/custom', [], $form->toArray() );

		return is_array( $tags ) ? $tags : [];
	}
}
