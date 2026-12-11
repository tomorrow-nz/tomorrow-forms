<?php

namespace Tomorrow\Forms;

use Tomorrow\Forms\Admin\SettingsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The site-wide choice of how a failed submit is announced, and in which words.
 */
final class ValidationNotice {

	const HEADING = 'field_af_validation';

	const DISPLAY_KEY = 'field_af_validation_display';

	const DISPLAY_NAME = 'af_validation_display';

	const ONE_KEY = 'field_af_validation_message_one';

	const ONE_NAME = 'af_validation_message_one';

	const MANY_KEY = 'field_af_validation_message_many';

	const MANY_NAME = 'af_validation_message_many';

	const FORM_KEY = 'validation';

	const FORM_FIELDS = [
		'display' => 'form_validation_display',
		'one'     => 'form_validation_message_one',
		'many'    => 'form_validation_message_many',
	];

	const SITE_DEFAULT = '';

	public static function init(): void {
		add_filter( SettingsPage::FIELDS_FILTER, [ self::class, 'addFields' ] );
		add_filter( 'af/form/settings_fields', [ self::class, 'addFormFields' ] );
		add_filter( 'af/form/from_post', [ self::class, 'load' ], 10, 2 );
	}

	public static function addFields( mixed $field_group ): mixed {
		if ( ! is_array( $field_group ) ) {
			return $field_group;
		}

		$fields = is_array( $field_group['fields'] ?? null ) ? $field_group['fields'] : [];

		$field_group['fields'] = [ ...self::fields(), ...$fields ];

		return $field_group;
	}

	/**
	 * Add a form's own choice to the end of its Display tab; left alone, the form follows the site.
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
	 * The form attributes the script reads to announce a failed submit.
	 */
	public static function attributes( Form $form ): array {
		$own = is_array( $form->extra[ self::FORM_KEY ] ?? null ) ? $form->extra[ self::FORM_KEY ] : [];

		return [
			'data-validation'    => self::display( (string) ( $own['display'] ?? '' ) )->value,
			'data-problems-one'  => self::message( (string) ( $own['one'] ?? '' ), self::ONE_NAME, self::oneProblem() ),
			'data-problems-many' => self::message( (string) ( $own['many'] ?? '' ), self::MANY_NAME, self::manyProblems() ),
		];
	}

	private static function display( string $own ): ValidationDisplay {
		return ValidationDisplay::tryFrom( $own )
			?? ValidationDisplay::tryFrom( (string) get_field( self::DISPLAY_NAME, SettingsPage::OPTIONS_ID ) )
			?? ValidationDisplay::Toast;
	}

	private static function message( string $own, string $name, string $default ): string {
		foreach ( [ $own, (string) get_field( $name, SettingsPage::OPTIONS_ID ) ] as $message ) {
			if ( '' !== trim( $message ) ) {
				return trim( $message );
			}
		}

		return $default;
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
				'key'           => 'field_' . self::FORM_FIELDS['display'],
				'name'          => self::FORM_FIELDS['display'],
				'label'         => __( 'Show validation problems in', 'tomorrow-forms' ),
				'type'          => 'button_group',
				'choices'       => [ self::SITE_DEFAULT => __( 'Site default', 'tomorrow-forms' ) ] + self::choices(),
				'default_value' => self::SITE_DEFAULT,
			],
			[
				'key'          => 'field_' . self::FORM_FIELDS['one'],
				'name'         => self::FORM_FIELDS['one'],
				'label'        => __( 'Message for one problem', 'tomorrow-forms' ),
				'instructions' => __( 'Leave blank to use the site\'s message.', 'tomorrow-forms' ),
				'type'         => 'text',
				'wrapper'      => [ 'width' => 50 ],
			],
			[
				'key'          => 'field_' . self::FORM_FIELDS['many'],
				'name'         => self::FORM_FIELDS['many'],
				'label'        => __( 'Message for several problems', 'tomorrow-forms' ),
				'instructions' => __( '%d is replaced with the number of problems.', 'tomorrow-forms' ),
				'type'         => 'text',
				'wrapper'      => [ 'width' => 50 ],
			],
		];
	}

	private static function choices(): array {
		return [
			ValidationDisplay::Toast->value => __( 'Toast', 'tomorrow-forms' ),
			ValidationDisplay::Bar->value   => __( 'Notification bar', 'tomorrow-forms' ),
		];
	}

	private static function oneProblem(): string {
		return __( 'There is 1 problem with this form.', 'tomorrow-forms' );
	}

	private static function manyProblems(): string {
		return __( 'There are %d problems with this form.', 'tomorrow-forms' );
	}

	private static function fields(): array {
		return [
			[
				'key'   => self::HEADING,
				'label' => __( 'Validation', 'tomorrow-forms' ),
				'type'  => 'message',
			],
			[
				'key'           => self::DISPLAY_KEY,
				'name'          => self::DISPLAY_NAME,
				'label'         => __( 'Show problems in', 'tomorrow-forms' ),
				'instructions'  => __( 'Each field always shows its own error. This is the notice that says the form could not be sent.', 'tomorrow-forms' ),
				'type'          => 'button_group',
				'choices'       => self::choices(),
				'default_value' => ValidationDisplay::Toast->value,
			],
			[
				'key'         => self::ONE_KEY,
				'name'        => self::ONE_NAME,
				'label'       => __( 'Message for one problem', 'tomorrow-forms' ),
				'type'        => 'text',
				'placeholder' => self::oneProblem(),
				'wrapper'     => [ 'width' => 50 ],
			],
			[
				'key'          => self::MANY_KEY,
				'name'         => self::MANY_NAME,
				'label'        => __( 'Message for several problems', 'tomorrow-forms' ),
				'instructions' => __( '%d is replaced with the number of problems.', 'tomorrow-forms' ),
				'type'         => 'text',
				'placeholder'  => self::manyProblems(),
				'wrapper'      => [ 'width' => 50 ],
			],
		];
	}
}
