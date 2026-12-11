<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each form's choice of how a failed submit is announced, and in which words.
 */
final class ValidationNotice {

	const TAB_KEY = 'field_form_validation_tab';

	const COUNT_TAG = '{count}';

	const HINT = 'af_hint';

	const FORM_KEY = 'validation';

	const FORM_FIELDS = [
		'display' => 'form_validation_display',
		'one'     => 'form_validation_message_one',
		'many'    => 'form_validation_message_many',
	];

	public static function init(): void {
		add_filter( 'af/form/settings_fields', [ self::class, 'addFormFields' ] );
		add_filter( 'af/form/from_post', [ self::class, 'load' ], 10, 2 );
		add_filter( 'acf/get_field_label', [ self::class, 'hint' ], 10, 2 );
	}

	/**
	 * Add a Validation tab to the form's settings, after Display.
	 */
	public static function addFormFields( mixed $field_group ): mixed {
		if ( ! is_array( $field_group ) ) {
			return $field_group;
		}

		$fields = is_array( $field_group['fields'] ?? null ) ? array_values( $field_group['fields'] ) : [];

		array_splice( $fields, self::endOfFirstTab( $fields ), 0, self::formFields() );

		$field_group['fields'] = $fields;

		return $field_group;
	}

	public static function load( array $form, object $post ): array {
		$form[ self::FORM_KEY ] = array_map( fn( string $name ) => (string) get_field( $name, $post->ID ), self::FORM_FIELDS );

		return $form;
	}

	/**
	 * Put a field's hint behind ACF's help tooltip, so fields side by side keep the same height.
	 */
	public static function hint( mixed $label, mixed $field ): mixed {
		if ( ! is_array( $field ) || empty( $field[ self::HINT ] ) ) {
			return $label;
		}

		return sprintf( '%s <span class="acf-js-tooltip dashicons dashicons-editor-help af-hint" title="%s"></span>', $label, esc_attr( $field[ self::HINT ] ) );
	}

	/**
	 * The form attributes the script reads to announce a failed submit.
	 */
	public static function attributes( Form $form ): array {
		$own = is_array( $form->extra[ self::FORM_KEY ] ?? null ) ? $form->extra[ self::FORM_KEY ] : [];

		return [
			'data-validation'    => self::display( (string) ( $own['display'] ?? '' ) )->value,
			'data-problems-one'  => self::message( (string) ( $own['one'] ?? '' ), self::oneProblem() ),
			'data-problems-many' => self::message( (string) ( $own['many'] ?? '' ), self::manyProblems() ),
		];
	}

	private static function display( string $own ): ValidationDisplay {
		return ValidationDisplay::tryFrom( $own ) ?? ValidationDisplay::Toast;
	}

	private static function message( string $own, string $default ): string {
		return '' === trim( $own ) ? $default : trim( $own );
	}

	private static function oneProblem(): string {
		return __( 'There is 1 problem with this form.', 'tomorrow-forms' );
	}

	private static function manyProblems(): string {
		return str_replace( '%d', self::COUNT_TAG, __( 'There are %d problems with this form.', 'tomorrow-forms' ) );
	}

	private static function endOfFirstTab( array $fields ): int {
		foreach ( $fields as $index => $field ) {
			if ( $index > 0 && 'tab' === ( $field['type'] ?? '' ) ) {
				return $index;
			}
		}

		return count( $fields );
	}

	private static function formFields(): array {
		return [
			[
				'key'       => self::TAB_KEY,
				'label'     => __( 'Validation', 'tomorrow-forms' ),
				'name'      => '',
				'type'      => 'tab',
				'placement' => 'left',
			],
			[
				'key'           => 'field_' . self::FORM_FIELDS['display'],
				'name'          => self::FORM_FIELDS['display'],
				'label'         => __( 'Show problems in', 'tomorrow-forms' ),
				'instructions'  => __( 'Each field always shows its own error. This is the notice that says the form could not be sent.', 'tomorrow-forms' ),
				'type'          => 'button_group',
				'choices'       => [
					ValidationDisplay::Toast->value => __( 'Toast', 'tomorrow-forms' ),
					ValidationDisplay::Bar->value   => __( 'Notification bar', 'tomorrow-forms' ),
					ValidationDisplay::Both->value  => __( 'Both', 'tomorrow-forms' ),
				],
				'default_value' => ValidationDisplay::Toast->value,
			],
			[
				'key'         => 'field_' . self::FORM_FIELDS['one'],
				'name'        => self::FORM_FIELDS['one'],
				'label'       => __( 'Message for one problem', 'tomorrow-forms' ),
				self::HINT    => __( 'Shown when a single field needs fixing.', 'tomorrow-forms' ),
				'type'        => 'text',
				'placeholder' => self::oneProblem(),
				'wrapper'     => [ 'width' => 50 ],
			],
			[
				'key'          => 'field_' . self::FORM_FIELDS['many'],
				'name'         => self::FORM_FIELDS['many'],
				'label'       => __( 'Message for several problems', 'tomorrow-forms' ),
				self::HINT    => sprintf( __( '%s becomes the number of fields to fix.', 'tomorrow-forms' ), self::COUNT_TAG ),
				'type'        => 'text',
				'placeholder' => self::manyProblems(),
				'wrapper'     => [ 'width' => 50 ],
			],
		];
	}
}
