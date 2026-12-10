<?php

namespace Tomorrow\Forms\Integrations;

use Tomorrow\Forms\Admin\SettingsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Mailchimp settings fields, keeping the Advanced Forms keys and names so saved settings still load.
 */
final class MailchimpFields {

	const TAB_KEY = 'field_form_integrations_tab';

	const TAB_TYPE = 'tab';

	const TOGGLE_KEY = 'field_form_mailchimp';

	const API_KEY_FIELD = 'field_af_mailchimp_api_key';

	const HALF = [ 'width' => '50' ];

	/**
	 * The fields for the form settings: the audience and field pickers once an API key is saved, a prompt for one until then.
	 */
	public static function form( bool $connected ): array {
		$settings = $connected ? self::mapping() : [ self::missingKey() ];

		return [ self::toggle(), ...$settings ];
	}

	public static function tab(): array {
		return [
			'key'       => self::TAB_KEY,
			'label'     => __( 'Integrations', 'tomorrow-forms' ),
			'name'      => '',
			'type'      => self::TAB_TYPE,
			'placement' => 'left',
		];
	}

	public static function apiKey(): array {
		return [
			'key'          => self::API_KEY_FIELD,
			'label'        => __( 'Mailchimp API key', 'tomorrow-forms' ),
			'name'         => MailchimpClient::KEY_OPTION,
			'type'         => 'password',
			'instructions' => __( 'Create one in Mailchimp under Profile → Extras → API keys.', 'tomorrow-forms' ),
		];
	}

	private static function toggle(): array {
		return [
			'key'           => self::TOGGLE_KEY,
			'label'         => __( 'Mailchimp', 'tomorrow-forms' ),
			'name'          => 'form_mailchimp',
			'type'          => 'true_false',
			'instructions'  => __( 'Use your form to sign people up for campaigns.', 'tomorrow-forms' ),
			'default_value' => 0,
			'ui'            => 1,
		];
	}

	private static function mapping(): array {
		return [
			[
				'key'               => 'field_form_mailchimp_list',
				'label'             => __( 'Audience', 'tomorrow-forms' ),
				'name'              => Mailchimp::LIST_FIELD,
				'type'              => 'select',
				'required'          => 1,
				'choices'           => [],
				'conditional_logic' => self::whenEnabled(),
				'wrapper'           => self::HALF,
			],
			self::picker( 'email_field', __( 'Email field', 'tomorrow-forms' ), 1 ),
			self::picker( 'first_name', __( 'First name', 'tomorrow-forms' ), 0 ),
			self::picker( 'last_name', __( 'Last name', 'tomorrow-forms' ), 0 ),
		];
	}

	private static function picker( string $name, string $label, int $required ): array {
		return [
			'key'               => "field_form_mailchimp_{$name}",
			'label'             => $label,
			'name'              => "form_mailchimp_{$name}",
			'type'              => MailchimpPick::TYPE,
			'required'          => $required,
			'allow_null'        => 1,
			'allow_custom'      => 1,
			'placeholder'       => __( 'None', 'tomorrow-forms' ),
			'conditional_logic' => self::whenEnabled(),
			'wrapper'           => self::HALF,
		];
	}

	private static function missingKey(): array {
		return [
			'key'               => 'field_form_mailchimp_missing_key',
			'label'             => __( 'Missing API key', 'tomorrow-forms' ),
			'name'              => 'form_mailchimp_missing_key',
			'type'              => 'message',
			'message'           => sprintf(
				'<a href="%s">%s</a>',
				esc_url( SettingsPage::url() ),
				esc_html__( 'Enter a Mailchimp API key in the Forms settings to choose an audience.', 'tomorrow-forms' )
			),
			'conditional_logic' => self::whenEnabled(),
		];
	}

	private static function whenEnabled(): array {
		return [
			[
				[
					'field'    => self::TOGGLE_KEY,
					'operator' => '==',
					'value'    => '1',
				],
			],
		];
	}
}
