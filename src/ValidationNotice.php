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

	public static function init(): void {
		add_filter( SettingsPage::FIELDS_FILTER, [ self::class, 'addFields' ] );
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
	 * The form attributes the script reads to announce a failed submit.
	 */
	public static function attributes(): array {
		return [
			'data-validation'    => self::display()->value,
			'data-problems-one'  => self::message( self::ONE_NAME, self::oneProblem() ),
			'data-problems-many' => self::message( self::MANY_NAME, self::manyProblems() ),
		];
	}

	private static function display(): ValidationDisplay {
		return ValidationDisplay::tryFrom( (string) get_field( self::DISPLAY_NAME, SettingsPage::OPTIONS_ID ) ) ?? ValidationDisplay::Toast;
	}

	private static function message( string $name, string $default ): string {
		$message = trim( (string) get_field( $name, SettingsPage::OPTIONS_ID ) );

		return '' === $message ? $default : $message;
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
				'choices'       => [
					ValidationDisplay::Toast->value => __( 'Toast', 'tomorrow-forms' ),
					ValidationDisplay::Bar->value   => __( 'Notification bar', 'tomorrow-forms' ),
				],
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
