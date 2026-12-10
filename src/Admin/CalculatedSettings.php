<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\Calculated;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Calculated tab of the form settings, keeping the Advanced Forms field key so saved templates still load.
 */
final class CalculatedSettings {

	const TAB = 'field_form_calculated_tab';

	const EDITOR_TYPE = 'af_calculated_admin';

	public static function add( array $group ): array {
		$group['fields'][] = [
			'key'       => self::TAB,
			'label'     => __( 'Calculated', 'tomorrow-forms' ),
			'name'      => '',
			'type'      => 'tab',
			'placement' => 'left',
		];

		$group['fields'][] = [
			'key'          => Calculated::SETTINGS_FIELD,
			'label'        => __( 'Calculated fields', 'tomorrow-forms' ),
			'name'         => 'form_calculated_fields',
			'type'         => self::EDITOR_TYPE,
			'instructions' => __( 'What each calculated field shows as the form is filled in. Merge tags such as {field:name} are replaced with what the visitor has entered, and a theme can work out a value in PHP with the af/field/calculate_value filter.', 'tomorrow-forms' ),
		];

		return $group;
	}
}
