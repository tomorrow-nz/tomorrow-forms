<?php

namespace Tomorrow\Forms\Acf;

use Tomorrow\Forms\Admin\CalculatedEditor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the field types forms add to ACF: Page and Calculated for field groups, and the calculated settings editor.
 */
final class FieldTypes {

	const CATEGORY = 'Forms';

	const TYPES = [ PageField::class, CalculatedField::class, CalculatedEditor::class ];

	public static function init(): void {
		add_action( 'acf/include_field_types', [ self::class, 'register' ] );
	}

	public static function register(): void {
		foreach ( self::TYPES as $type ) {
			acf_register_field_type( $type );
		}
	}
}
