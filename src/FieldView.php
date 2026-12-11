<?php

namespace Tomorrow\Forms;

use DateTimeImmutable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns an ACF field array into the data views/forms/field.twig and the fields/<type>.twig templates print.
 */
final class FieldView {

	const ID_PREFIX = 'acf-';

	const NATIVE_DATE = 'Y-m-d';

	const DATE_FORMATS = [ 'Ymd', self::NATIVE_DATE ];

	const DEFAULT_ROWS = 8;

	const DEFAULT_RANGE = [
		'min'  => 0,
		'max'  => 100,
		'step' => 1,
	];

	const PICKER_PATH = 'assets/date-picker.js';

	const ANY_IMAGE = 'image/*';

	const DISPLAY_FORMAT = 'd/m/Y';

	const AUTOCOMPLETE_DEFAULTS = [
		'email' => 'email',
		'url'   => 'url',
	];

	const AUTOCOMPLETE_TYPES = [
		FieldType::Text,
		FieldType::Textarea,
		FieldType::Number,
		FieldType::Email,
		FieldType::Url,
		FieldType::Password,
		FieldType::Select,
		FieldType::DatePicker,
	];

	/**
	 * The wrapper attributes Advanced Forms printed, before the af/form/field_attributes filters.
	 */
	public static function wrapper( array $field ): array {
		$wrapper = (array) ( $field['wrapper'] ?? [] );
		$width   = $wrapper['width'] ?? '';
		$classes = sprintf(
			'%1$s af-field af-field-type-%2$s af-field-%3$s acf-field acf-field-%2$s acf-field-%4$s',
			$wrapper['class'] ?? '',
			$field['type'],
			$field['name'],
			$field['key']
		);

		if ( ! empty( $field['required'] ) ) {
			$classes .= ' af-field-required';
		}

		$attributes = [
			'id'    => $wrapper['id'] ?? '',
			'class' => trim( str_replace( [ '_', 'field-field-' ], [ '-', 'field-' ], $classes ) ),
		];

		if ( is_numeric( $width ) && $width > 0 ) {
			$attributes['data-width'] = $width;
			$attributes['style']      = "width:{$width}%";
		}

		$attributes['data-name'] = $field['name'];
		$attributes['data-key']  = $field['key'];
		$attributes['data-type'] = $field['type'];

		if ( ! empty( $field['conditional_logic'] ) && is_array( $field['conditional_logic'] ) ) {
			$attributes['data-conditions'] = $field['conditional_logic'];
		}

		return $attributes;
	}

	/**
	 * The suffix keeps ids unique when the same form is printed again on a page; the first instance has none.
	 */
	public static function context( array $field, string $instruction_placement, string $id_suffix = '' ): array {
		$type         = FieldType::of( $field['type'] );
		$id           = self::ID_PREFIX . ( $field[ Groups::ID_PATH ] ?? $field['key'] ) . $id_suffix;
		$instructions = wp_kses_post( (string) ( $field['instructions'] ?? '' ) );
		$required     = ! empty( $field['required'] );
		$described_by = self::describedBy( $type, $id, $instructions );
		$label        = wp_kses_post( (string) ( $field['label'] ?? '' ) );

		return [
			'field'                 => $field,
			'type'                  => $type->value,
			'template'              => "forms/fields/{$type->value}.twig",
			'id'                    => $id,
			'label'                 => $label,
			'label_id'              => "{$id}-label",
			'required'              => $required,
			'announce_required'     => $required && FieldType::Checkbox === $type,
			'required_label'        => __( 'required', 'tomorrow-forms' ),
			'grouped'               => self::isGrouped( $type ),
			'takes_input'           => $type->takesInput(),
			'instructions'          => $instructions,
			'instructions_id'       => "{$id}-instructions",
			'instruction_placement' => $instruction_placement,
			'error_id'              => "{$id}-error",
			'group'                 => self::group( $type, $label ? "{$id}-label" : '', $described_by ),
			'input'                 => self::input( $field, $type, $id, $described_by ),
			'value'                 => self::value( $field ),
			'choices'               => self::choices( $field, $type, $id ),
			'layout'                => (string) ( $field['layout'] ?? 'vertical' ),
			'picker'                => self::picker( $field, $type ),
			'message'               => self::message( $field, $type ),
			'custom'                => self::custom( $field, $type, $id ),
			'prepend'               => wp_kses_post( (string) ( $field['prepend'] ?? '' ) ),
			'append'                => wp_kses_post( (string) ( $field['append'] ?? '' ) ),
		];
	}

	/**
	 * The bounds and step a range input is rendered with, which the validator holds a submitted value to.
	 */
	public static function range( array $field ): array {
		return [
			'min'  => self::setting( $field, 'min', self::DEFAULT_RANGE['min'] ),
			'max'  => self::setting( $field, 'max', self::DEFAULT_RANGE['max'] ),
			'step' => self::setting( $field, 'step', self::DEFAULT_RANGE['step'] ),
		];
	}

	private static function isGrouped( FieldType $type ): bool {
		return in_array( $type, [ FieldType::Checkbox, FieldType::Radio, FieldType::ButtonGroup, ...FieldType::NESTING ], true );
	}

	/**
	 * A set of checkboxes or radios is announced as one group named by the field label.
	 */
	private static function group( FieldType $type, string $label_id, string $described_by ): array {
		if ( ! self::isGrouped( $type ) ) {
			return [];
		}

		return Attributes::clean( [
			'role'             => in_array( $type, [ FieldType::Checkbox, ...FieldType::NESTING ], true ) ? 'group' : 'radiogroup',
			'aria-labelledby'  => $label_id,
			'aria-describedby' => $described_by,
		] );
	}

	/**
	 * What the calendar script needs to take over a date field; without it the browser's own date input is used.
	 */
	private static function picker( array $field, FieldType $type ): array {
		if ( FieldType::DatePicker !== $type || ! apply_filters( 'tomorrow/forms/date_picker', true, $field ) ) {
			return [];
		}

		return Attributes::clean( [
			'data-module'    => add_query_arg( 'ver', (string) filemtime( Forms::path( self::PICKER_PATH ) ), Forms::url( self::PICKER_PATH ) ),
			'data-format'    => self::setting( $field, 'display_format', self::DISPLAY_FORMAT ),
			'data-first-day' => (string) (int) ( $field['first_day'] ?? 1 ),
			'data-labels'    => [
				'choose'   => __( 'Choose a date', 'tomorrow-forms' ),
				'previous' => __( 'Previous month', 'tomorrow-forms' ),
				'next'     => __( 'Next month', 'tomorrow-forms' ),
				'clear'    => __( 'Clear', 'tomorrow-forms' ),
			],
		] );
	}

	private static function describedBy( FieldType $type, string $id, string $instructions ): string {
		if ( ! $type->takesInput() ) {
			return '';
		}

		return trim( ( $instructions ? "{$id}-instructions " : '' ) . "{$id}-error" );
	}

	private static function input( array $field, FieldType $type, string $id, string $described_by ): array {
		$common = [
			'id'               => $id,
			'name'             => self::name( $field, $type ),
			'required'         => ! empty( $field['required'] ),
			'aria-describedby' => $described_by,
			'autocomplete'     => self::autocomplete( $field, $type ),
		];

		return Attributes::clean( self::typeAttributes( $field, $type ) + $common );
	}

	/**
	 * A token the theme set on the ACF field wins; otherwise only types with one obvious purpose get a default.
	 */
	private static function autocomplete( array $field, FieldType $type ): string {
		if ( ! in_array( $type, self::AUTOCOMPLETE_TYPES, true ) ) {
			return '';
		}

		$token = $field['autocomplete'] ?? '';

		return is_string( $token ) && '' !== $token ? $token : self::AUTOCOMPLETE_DEFAULTS[ $type->value ] ?? '';
	}

	private static function typeAttributes( array $field, FieldType $type ): array {
		$value = self::value( $field );

		return match ( $type ) {
			FieldType::Text, FieldType::Email, FieldType::Url => [
				'type'        => $type->value,
				'value'       => $value,
				'placeholder' => $field['placeholder'] ?? '',
				'maxlength'   => $field['maxlength'] ?? '',
			],
			FieldType::Password => [
				'type'        => $type->value,
				'placeholder' => $field['placeholder'] ?? '',
			],
			FieldType::Number => [
				'type'        => $type->value,
				'value'       => $value,
				'placeholder' => $field['placeholder'] ?? '',
				'min'         => $field['min'] ?? '',
				'max'         => $field['max'] ?? '',
				'step'        => self::setting( $field, 'step', 'any' ),
			],
			FieldType::Range => self::rangeAttributes( $field, $value ),
			FieldType::Textarea => [
				'placeholder' => $field['placeholder'] ?? '',
				'maxlength'   => $field['maxlength'] ?? '',
				'rows'        => self::setting( $field, 'rows', self::DEFAULT_ROWS ),
			],
			FieldType::Select => [
				'multiple' => ! empty( $field['multiple'] ),
			],
			FieldType::DatePicker => [
				'type'  => 'date',
				'value' => self::nativeDate( $value ),
			],
			FieldType::File,
			FieldType::Image => [
				'type'     => FieldType::File->value,
				'accept'   => self::accept( $field ) ?: ( FieldType::Image === $type ? self::ANY_IMAGE : '' ),
				'required' => ! empty( $field['required'] ) && ! SubmissionFactory::storedFile( $field ),
			],
			FieldType::TrueFalse => [
				'type'    => 'checkbox',
				'value'   => '1',
				'checked' => ! empty( $field['value'] ),
			],
			default => [],
		};
	}

	private static function rangeAttributes( array $field, string $value ): array {
		$range = self::range( $field );

		return [
			'type'  => FieldType::Range->value,
			'value' => '' === $value ? (string) $range['min'] : $value,
			'min'   => (string) $range['min'],
			'max'   => (string) $range['max'],
			'step'  => (string) $range['step'],
		];
	}

	/**
	 * A custom field type prints its own control, the way it does in an ACF form, under the name the form posts.
	 */
	private static function custom( array $field, FieldType $type, string $id ): string {
		if ( FieldType::Custom !== $type ) {
			return '';
		}

		ob_start();

		$named = [
			'id'    => $id,
			'name'  => self::name( $field, $type ),
			'value' => self::value( $field ),
		];

		// Every ACF field type prints through this hook, including ones a theme only half registers.
		do_action( "acf/render_field/type={$field['type']}", $named + $field );

		return (string) ob_get_clean();
	}

	private static function setting( array $field, string $name, mixed $fallback ): mixed {
		$value = $field[ $name ] ?? '';

		return '' === $value || null === $value ? $fallback : $value;
	}

	private static function name( array $field, FieldType $type ): string {
		$name = $field[ Groups::INPUT_NAME ] ?? "acf[{$field['key']}]";

		return self::isMultiple( $field, $type ) ? $name . '[]' : $name;
	}

	private static function isMultiple( array $field, FieldType $type ): bool {
		if ( FieldType::Checkbox === $type ) {
			return true;
		}

		return FieldType::Select === $type && ! empty( $field['multiple'] );
	}

	private static function value( array $field ): string {
		$value = $field['value'] ?? '';

		return is_scalar( $value ) ? (string) $value : '';
	}

	private static function values( array $field ): array {
		$value = $field['value'] ?? [];

		if ( '' === $value || null === $value || false === $value ) {
			return [];
		}

		return array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) );
	}

	private static function choices( array $field, FieldType $type, string $id ): array {
		$choices = (array) ( $field['choices'] ?? [] );
		$values  = self::values( $field );

		if ( FieldType::Select === $type ) {
			return self::options( self::withEmptyOption( $field, $choices ), $values );
		}

		if ( ! self::isGrouped( $type ) || in_array( $type, FieldType::NESTING, true ) ) {
			return [];
		}

		return self::checkables( $field, $type, $id, $choices, $values );
	}

	private static function withEmptyOption( array $field, array $choices ): array {
		if ( empty( $field['allow_null'] ) || ! empty( $field['multiple'] ) || isset( $choices[''] ) ) {
			return $choices;
		}

		$label = self::setting( $field, 'placeholder', __( '- Select -', 'tomorrow-forms' ) );

		return [ '' => $label ] + $choices;
	}

	private static function options( array $choices, array $values ): array {
		$options = [];

		foreach ( $choices as $value => $label ) {
			if ( is_array( $label ) ) {
				$options[] = [
					'label'   => (string) $value,
					'choices' => self::options( $label, $values ),
				];

				continue;
			}

			$options[] = [
				'value'    => (string) $value,
				'label'    => (string) $label,
				'selected' => in_array( (string) $value, $values, true ),
			];
		}

		return $options;
	}

	private static function checkables( array $field, FieldType $type, string $id, array $choices, array $values ): array {
		$is_checkbox = FieldType::Checkbox === $type;
		$checkables  = [];

		foreach ( array_filter( $choices, 'is_scalar' ) as $value => $label ) {
			$checkables[] = [
				'value' => (string) $value,
				'label' => wp_kses_post( (string) $label ),
				'input' => Attributes::clean( [
					'type'     => $is_checkbox ? 'checkbox' : 'radio',
					'id'       => $id . '-' . count( $checkables ),
					'name'     => self::name( $field, $type ),
					'value'    => (string) $value,
					'checked'  => in_array( (string) $value, $values, true ),
					'required' => ! $is_checkbox && ! empty( $field['required'] ),
				] ),
			];
		}

		return $checkables;
	}

	private static function message( array $field, FieldType $type ): string {
		$message = (string) ( $field['message'] ?? '' );

		if ( FieldType::Message !== $type ) {
			return wp_kses_post( $message );
		}

		$message = empty( $field['esc_html'] ) ? wp_kses_post( $message ) : esc_html( $message );

		return match ( $field['new_lines'] ?? '' ) {
			'wpautop' => wpautop( $message ),
			'br'      => nl2br( $message ),
			default   => $message,
		};
	}

	private static function nativeDate( string $value ): string {
		foreach ( self::DATE_FORMATS as $format ) {
			$date = DateTimeImmutable::createFromFormat( '!' . $format, $value );

			if ( $date && $date->format( $format ) === $value ) {
				return $date->format( self::NATIVE_DATE );
			}
		}

		return '';
	}

	private static function accept( array $field ): string {
		$types = array_filter( array_map( 'trim', explode( ',', (string) ( $field['mime_types'] ?? '' ) ) ) );

		return implode( ',', array_map( self::acceptToken( ... ), $types ) );
	}

	private static function acceptToken( string $type ): string {
		return str_contains( $type, '/' ) || str_starts_with( $type, '.' ) ? $type : '.' . $type;
	}
}
