<?php

namespace Tomorrow\Forms\Integrations;

use Tomorrow\Forms\Admin\IntegrationsTab;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Cloudflare Turnstile admin fields: the site-wide keys and each form's toggle.
 */
final class TurnstileFields {

	const SITE_KEY = 'field_af_turnstile_site_key';

	const SECRET_KEY = 'field_af_turnstile_secret_key';

	const HEADING = 'field_af_turnstile';

	const TOGGLE_KEY = 'field_form_integrations_turnstile';

	const TOGGLE_NAME = 'form_integrations_turnstile';

	const MISSING_KEYS = 'field_form_turnstile_missing_keys';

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

	public static function addFormToggle( mixed $field_group ): mixed {
		return IntegrationsTab::append( $field_group, self::formFields() );
	}

	private static function formFields(): array {
		return [
			[
				'key'           => self::TOGGLE_KEY,
				'label'         => __( 'Cloudflare Turnstile', 'tomorrow-forms' ),
				'name'          => self::TOGGLE_NAME,
				'type'          => 'true_false',
				'instructions'  => __( 'Protect the form against spam with Cloudflare Turnstile, which asks most visitors nothing. Visitors need JavaScript to submit a protected form.', 'tomorrow-forms' ),
				'default_value' => 0,
				'ui'            => 1,
				'ui_on_text'    => __( 'Enabled', 'tomorrow-forms' ),
				'ui_off_text'   => __( 'Disabled', 'tomorrow-forms' ),
			],
			[
				'key'               => self::MISSING_KEYS,
				'label'             => __( 'Missing keys', 'tomorrow-forms' ),
				'name'              => 'form_turnstile_missing_keys',
				'type'              => 'message',
				'message'           => __( 'Go to Forms → Settings to enter a Turnstile site key and secret key. Until both are saved this form is closed to visitors.', 'tomorrow-forms' ),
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
				'label'   => __( 'Cloudflare Turnstile', 'tomorrow-forms' ),
				'name'    => 'af_turnstile',
				'type'    => 'message',
				'message' => __( 'Add a Turnstile widget for this site\'s domain in the Cloudflare dashboard and copy its keys here. The Managed or Invisible widget mode suits forms best.', 'tomorrow-forms' ),
			],
			[
				'key'     => self::SITE_KEY,
				'label'   => __( 'Site Key', 'tomorrow-forms' ),
				'name'    => 'af_turnstile_site_key',
				'type'    => 'text',
				'wrapper' => self::HALF,
			],
			[
				'key'     => self::SECRET_KEY,
				'label'   => __( 'Secret Key', 'tomorrow-forms' ),
				'name'    => 'af_turnstile_secret_key',
				'type'    => 'password',
				'wrapper' => self::HALF,
			],
		];
	}
}
