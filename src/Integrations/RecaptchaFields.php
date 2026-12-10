<?php

namespace Tomorrow\Forms\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The reCAPTCHA admin fields, keeping the Advanced Forms Pro keys and names so saved values still load.
 */
final class RecaptchaFields {

	const SITE_KEY = 'field_af_recaptcha_site_key';

	const SECRET_KEY = 'field_af_recaptcha_secret_key';

	const HEADING = 'field_af_recaptcha';

	const TOGGLE_KEY = 'field_form_integrations_recaptcha';

	const TOGGLE_NAME = 'form_integrations_recaptcha';

	const MISSING_KEYS = 'field_form_recaptcha_missing_keys';

	const TAB_KEY = 'field_form_integrations_tab';

	const TAB_TYPE = 'tab';

	const HALF = [ 'width' => '50' ];

	/**
	 * Add the site and secret key to the Forms settings page.
	 */
	public static function addKeyFields( mixed $field_group ): mixed {
		if ( ! is_array( $field_group ) ) {
			return $field_group;
		}

		$fields = is_array( $field_group['fields'] ?? null ) ? $field_group['fields'] : [];

		$field_group['fields'] = [ ...$fields, ...self::keyFields() ];

		return $field_group;
	}

	/**
	 * Add the per-form toggle at the end of the Integrations tab, creating the tab when nobody else has.
	 */
	public static function addFormToggle( mixed $field_group ): mixed {
		if ( ! is_array( $field_group ) ) {
			return $field_group;
		}

		$fields = is_array( $field_group['fields'] ?? null ) ? array_values( $field_group['fields'] ) : [];

		if ( null === self::tabIndex( $fields ) ) {
			$fields[] = self::tab();
		}

		array_splice( $fields, self::endOfTab( $fields ), 0, self::formFields() );

		$field_group['fields'] = $fields;

		return $field_group;
	}

	private static function tabIndex( array $fields ): ?int {
		foreach ( $fields as $index => $field ) {
			if ( self::TAB_KEY === ( $field['key'] ?? '' ) ) {
				return $index;
			}
		}

		return null;
	}

	private static function endOfTab( array $fields ): int {
		$count = count( $fields );

		for ( $index = self::tabIndex( $fields ) + 1; $index < $count; $index++ ) {
			if ( self::TAB_TYPE === ( $fields[ $index ]['type'] ?? '' ) ) {
				return $index;
			}
		}

		return $count;
	}

	private static function tab(): array {
		return [
			'key'       => self::TAB_KEY,
			'label'     => __( 'Integrations', 'tomorrow-forms' ),
			'name'      => '',
			'type'      => self::TAB_TYPE,
			'placement' => 'left',
		];
	}

	private static function formFields(): array {
		return [
			[
				'key'           => self::TOGGLE_KEY,
				'label'         => __( 'Google reCAPTCHA', 'tomorrow-forms' ),
				'name'          => self::TOGGLE_NAME,
				'type'          => 'true_false',
				'instructions'  => __( 'Protect the form against spam with an invisible captcha. Visitors need JavaScript to submit a protected form.', 'tomorrow-forms' ),
				'default_value' => 0,
				'ui'            => 1,
				'ui_on_text'    => __( 'Enabled', 'tomorrow-forms' ),
				'ui_off_text'   => __( 'Disabled', 'tomorrow-forms' ),
			],
			[
				'key'               => self::MISSING_KEYS,
				'label'             => __( 'Missing keys', 'tomorrow-forms' ),
				'name'              => 'form_recaptcha_missing_keys',
				'type'              => 'message',
				'message'           => __( 'Go to Forms → Settings to enter a reCAPTCHA site key and secret key. Until both are saved this form is closed to visitors.', 'tomorrow-forms' ),
				'conditional_logic' => [
					[
						[
							'field'    => self::TOGGLE_KEY,
							'operator' => '==',
							'value'    => '1',
						],
					],
				],
			],
		];
	}

	private static function keyFields(): array {
		return [
			[
				'key'     => self::HEADING,
				'label'   => __( 'Google reCAPTCHA', 'tomorrow-forms' ),
				'name'    => 'af_recaptcha',
				'type'    => 'message',
				'message' => __( 'Use a reCAPTCHA v2 "Invisible reCAPTCHA badge" key pair. Keys of other types (v2 checkbox, v3) will not work.', 'tomorrow-forms' ),
			],
			[
				'key'     => self::SITE_KEY,
				'label'   => __( 'Site Key', 'tomorrow-forms' ),
				'name'    => self::SITE_KEY,
				'type'    => 'text',
				'wrapper' => self::HALF,
			],
			[
				'key'     => self::SECRET_KEY,
				'label'   => __( 'Secret Key', 'tomorrow-forms' ),
				'name'    => self::SECRET_KEY,
				'type'    => 'password',
				'wrapper' => self::HALF,
			],
		];
	}
}
