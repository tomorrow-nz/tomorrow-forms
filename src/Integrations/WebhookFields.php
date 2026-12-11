<?php

namespace Tomorrow\Forms\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The form's Webhooks repeater, at the end of its Integrations tab.
 */
final class WebhookFields {

	const REPEATER_KEY = 'field_form_webhooks';

	const REPEATER_NAME = 'form_webhooks';

	const NAME_KEY = 'field_form_webhook_name';

	const URL_KEY = 'field_form_webhook_url';

	const TAB_KEY = 'field_form_integrations_tab';

	const TAB_TYPE = 'tab';

	/**
	 * Add the webhooks at the end of the Integrations tab, creating the tab when nobody else has.
	 */
	public static function add( mixed $field_group ): mixed {
		if ( ! is_array( $field_group ) ) {
			return $field_group;
		}

		$fields = is_array( $field_group['fields'] ?? null ) ? array_values( $field_group['fields'] ) : [];

		if ( ! in_array( self::TAB_KEY, array_column( $fields, 'key' ), true ) ) {
			$fields[] = self::tab();
		}

		array_splice( $fields, self::endOfTab( $fields ), 0, [ self::repeater() ] );

		$field_group['fields'] = $fields;

		return $field_group;
	}

	private static function endOfTab( array $fields ): int {
		$tab = (int) array_search( self::TAB_KEY, array_column( $fields, 'key' ), true );

		foreach ( array_slice( $fields, $tab + 1, null, true ) as $index => $field ) {
			if ( self::TAB_TYPE === ( $field['type'] ?? '' ) ) {
				return $index;
			}
		}

		return count( $fields );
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

	private static function repeater(): array {
		return [
			'key'          => self::REPEATER_KEY,
			'label'        => __( 'Webhooks', 'tomorrow-forms' ),
			'name'         => self::REPEATER_NAME,
			'type'         => 'repeater',
			'instructions' => __( 'Each active webhook is sent the submission as JSON once the visitor has their response.', 'tomorrow-forms' ),
			'collapsed'    => self::NAME_KEY,
			'layout'       => 'block',
			'button_label' => __( 'Add webhook', 'tomorrow-forms' ),
			'sub_fields'   => [
				[
					'key'         => self::NAME_KEY,
					'label'       => __( 'Name', 'tomorrow-forms' ),
					'name'        => 'name',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => __( 'Name this webhook for your reference', 'tomorrow-forms' ),
					'wrapper'     => [ 'width' => '66' ],
				],
				[
					'key'           => 'field_form_webhook_active',
					'label'         => __( 'Active?', 'tomorrow-forms' ),
					'name'          => 'active',
					'type'          => 'true_false',
					'default_value' => 1,
					'ui'            => 1,
					'wrapper'       => [ 'width' => '33' ],
				],
				[
					'key'         => self::URL_KEY,
					'label'       => __( 'URL', 'tomorrow-forms' ),
					'name'        => 'url',
					'type'        => 'url',
					'required'    => 1,
					'placeholder' => 'https://',
				],
				[
					'key'          => 'field_form_webhook_secret',
					'label'        => __( 'Secret', 'tomorrow-forms' ),
					'name'         => 'secret',
					'type'         => 'password',
					'instructions' => __( 'Optional. Signs each request with an X-Tomorrow-Forms-Signature header: "sha256=" and the HMAC-SHA256 of the request body.', 'tomorrow-forms' ),
				],
			],
		];
	}
}
