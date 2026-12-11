<?php

namespace Tomorrow\Forms\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Integrations tab of a form's settings, which several features add their settings to.
 */
final class IntegrationsTab {

	const KEY = 'field_form_integrations_tab';

	const TYPE = 'tab';

	/**
	 * Add settings at the end of the tab, creating the tab when nobody else has.
	 */
	public static function append( mixed $field_group, array $settings ): mixed {
		if ( ! is_array( $field_group ) ) {
			return $field_group;
		}

		$fields = is_array( $field_group['fields'] ?? null ) ? array_values( $field_group['fields'] ) : [];

		if ( null === self::index( $fields ) ) {
			$fields[] = self::tab();
		}

		array_splice( $fields, self::end( $fields ), 0, $settings );

		$field_group['fields'] = $fields;

		return $field_group;
	}

	private static function index( array $fields ): ?int {
		foreach ( $fields as $index => $field ) {
			if ( self::KEY === ( $field['key'] ?? '' ) ) {
				return $index;
			}
		}

		return null;
	}

	private static function end( array $fields ): int {
		$count = count( $fields );

		for ( $index = self::index( $fields ) + 1; $index < $count; $index++ ) {
			if ( self::TYPE === ( $fields[ $index ]['type'] ?? '' ) ) {
				return $index;
			}
		}

		return $count;
	}

	private static function tab(): array {
		return [
			'key'       => self::KEY,
			'label'     => __( 'Integrations', 'tomorrow-forms' ),
			'name'      => '',
			'type'      => self::TYPE,
			'placement' => 'left',
		];
	}
}
