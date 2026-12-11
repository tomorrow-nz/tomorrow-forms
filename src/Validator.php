<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates a submission on the server: required fields, ACF's own rules, choices, dates, uploads and theme handlers.
 */
final class Validator {

	const VALIDATE_HOOK = 'af/form/validate';

	const INPUT_PREFIX = 'acf';

	const ERROR_KEY = '_error_key';

	const INPUT_NAME = '/^acf\[(field_[^\]]+)\]/';

	const STORED_DATE = '/^(\d{4})(\d{2})(\d{2})$/';

	const CHOICE_TYPES = [ FieldType::Select, FieldType::Checkbox, FieldType::Radio, FieldType::ButtonGroup ];

	const STEP_TOLERANCE = 1e-9;

	/**
	 * Record every validation error on the submission; uploads are the pending files keyed by field key.
	 */
	public static function validate( Submission $submission, array $uploads = [] ): void {
		acf_reset_validation_errors();

		foreach ( array_filter( self::flat( $submission->fields ), self::takesInput( ... ) ) as $field ) {
			self::validateField( $submission, $field, $uploads[ $field['key'] ] ?? null );
		}

		self::collectAcfErrors( $submission );

		Hooks::action( self::VALIDATE_HOOK, $submission->form, $submission->form->toArray(), $submission->args );

		self::collectAcfErrors( $submission );
	}

	/**
	 * Reduce a message from ACF or a theme, which may carry markup or entities, to text the client can escape itself.
	 */
	public static function plain( mixed $message ): string {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $message ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	private static function takesInput( array $field ): bool {
		$type = FieldType::tryFrom( (string) $field['type'] );

		return FieldType::Group !== $type && (bool) $type?->takesInput();
	}

	/**
	 * The submitted fields with each group followed by the sub-fields it shows, which are validated as fields of their own.
	 */
	private static function flat( array $fields, string $scope = '' ): array {
		$flat = [];

		foreach ( $fields as $field ) {
			$flat[] = [ self::ERROR_KEY => $scope . $field['key'] ] + $field;

			if ( FieldType::Group->value === $field['type'] ) {
				array_push( $flat, ...self::flat( Groups::submitted( $field ), $scope ) );
			}

			if ( FieldType::Repeater->value === $field['type'] ) {
				array_push( $flat, ...self::rows( $field, $scope ) );
			}
		}

		return $flat;
	}

	/**
	 * A sub-field in a row is addressed as repeater/row/sub-field, which is how the browser finds it again.
	 */
	private static function rows( array $repeater, string $scope ): array {
		$flat = [];

		foreach ( Repeaters::submitted( $repeater ) as $index => $row ) {
			array_push( $flat, ...self::flat( $row, "{$scope}{$repeater['key']}/{$index}/" ) );
		}

		return $flat;
	}

	private static function validateField( Submission $submission, array $field, ?array $upload ): void {
		$message = self::ownError( $field, $upload );

		if ( null !== $message ) {
			$submission->addFieldError( $field[ self::ERROR_KEY ], $message );

			return;
		}

		if ( FieldType::isUpload( $field['type'] ) || FieldType::Repeater->value === $field['type'] ) {
			return;
		}

		$field += [
			'_name'    => $field['name'],
			'required' => 0,
		];

		acf_validate_value( $field['_input'], $field, self::inputNameOf( $field ) );
	}

	private static function ownError( array $field, ?array $upload ): ?string {
		if ( null !== $upload ) {
			return Uploads::check( $field, $upload );
		}

		if ( self::isBlank( $field ) ) {
			return empty( $field['required'] ) ? null : self::requiredMessage( $field );
		}

		return self::choiceError( $field ) ?? self::dateError( $field ) ?? self::rangeError( $field ) ?? self::rowsError( $field );
	}

	private static function rowsError( array $field ): ?string {
		return FieldType::Repeater->value === $field['type'] ? Repeaters::violation( $field ) : null;
	}

	private static function isBlank( array $field ): bool {
		$input = $field['_input'] ?? '';

		if ( FieldType::TrueFalse->value === $field['type'] ) {
			return ! $input;
		}

		return empty( $input ) && ! is_numeric( $input );
	}

	private static function requiredMessage( array $field ): string {
		return sprintf( __( '%s is required', 'tomorrow-forms' ), self::plain( $field['label'] ?? '' ) );
	}

	/**
	 * Fields set to take custom choices are held to their list too: the front end has no control for adding one.
	 */
	private static function choiceError( array $field ): ?string {
		if ( ! in_array( FieldType::tryFrom( $field['type'] ), self::CHOICE_TYPES, true ) ) {
			return null;
		}

		$offered = array_map( strval( ... ), array_keys( self::flatChoices( $field['choices'] ?? [] ) ) );
		$unknown = array_diff( array_map( strval( ... ), (array) $field['_input'] ), $offered );

		return $unknown ? __( 'Please choose one of the available options.', 'tomorrow-forms' ) : null;
	}

	/**
	 * Select choices may be nested one level under optgroup labels.
	 */
	private static function flatChoices( mixed $choices ): array {
		$flat = [];

		foreach ( (array) $choices as $value => $label ) {
			$flat += is_array( $label ) ? $label : [ $value => $label ];
		}

		return $flat;
	}

	private static function dateError( array $field ): ?string {
		if ( FieldType::DatePicker->value !== $field['type'] ) {
			return null;
		}

		$is_date = preg_match( self::STORED_DATE, (string) $field['_input'], $parts )
			&& checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );

		return $is_date ? null : __( 'Please enter a valid date.', 'tomorrow-forms' );
	}

	private static function rangeError( array $field ): ?string {
		if ( FieldType::Range->value !== $field['type'] ) {
			return null;
		}

		$range = FieldView::range( $field );

		if ( self::isInRange( $field['_input'], $range ) ) {
			return null;
		}

		return sprintf( __( 'Please choose a value between %1$s and %2$s.', 'tomorrow-forms' ), $range['min'], $range['max'] );
	}

	private static function isInRange( mixed $input, array $range ): bool {
		if ( ! is_numeric( $input ) || $input < $range['min'] || $input > $range['max'] ) {
			return false;
		}

		$step = (float) $range['step'];

		if ( $step <= 0 ) {
			return true;
		}

		$steps = ( (float) $input - (float) $range['min'] ) / $step;

		return abs( $steps - round( $steps ) ) < self::STEP_TOLERANCE;
	}

	private static function inputNameOf( array $field ): string {
		return $field[ Groups::INPUT_NAME ] ?? self::INPUT_PREFIX . "[{$field['key']}]";
	}

	/**
	 * ACF keys its errors by input name; anything not tied to a submitted field becomes a form-level error.
	 */
	private static function collectAcfErrors( Submission $submission ): void {
		$fields = self::flat( $submission->fields );
		$known  = array_combine( array_map( self::inputNameOf( ... ), $fields ), array_column( $fields, self::ERROR_KEY ) );

		foreach ( acf_get_validation_errors() ?: [] as $error ) {
			$message   = self::plain( $error['message'] ?? '' );
			$input     = (string) ( $error['input'] ?? '' );
			$field_key = $known[ $input ] ?? self::fieldKey( $input );

			if ( null === $field_key || ! in_array( $field_key, $known, true ) ) {
				$submission->addError( $message );

				continue;
			}

			if ( ! isset( $submission->fieldErrors[ $field_key ] ) ) {
				$submission->addFieldError( $field_key, $message );
			}
		}

		acf_reset_validation_errors();
	}

	private static function fieldKey( string $input ): ?string {
		return preg_match( self::INPUT_NAME, $input, $matches ) ? $matches[1] : null;
	}
}
