<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The ACF field types the front-end renderer has a template for.
 */
enum FieldType: string {

	case Text        = 'text';
	case Textarea    = 'textarea';
	case Number      = 'number';
	case Range       = 'range';
	case Email       = 'email';
	case Url         = 'url';
	case Password    = 'password';
	case Select      = 'select';
	case Checkbox    = 'checkbox';
	case Radio       = 'radio';
	case ButtonGroup = 'button_group';
	case TrueFalse   = 'true_false';
	case DatePicker  = 'date_picker';
	case File        = 'file';
	case Image       = 'image';
	case Message     = 'message';
	case Page        = 'page';
	case Calculated  = 'calculated';
	case Group       = 'group';
	case Repeater    = 'repeater';
	case Custom      = 'custom';

	const CUSTOM_TYPES_HOOK = 'tomorrow/forms/custom_field_types';

	const NESTING = [ self::Group, self::Repeater ];

	const UPLOADS = [ self::File, self::Image ];

	const WITHOUT_CONTROL = [ self::Message, self::Page, self::Calculated ];

	/**
	 * The type of an ACF field, with the types a theme registered through the custom types filter read as Custom.
	 */
	public static function of( mixed $type ): ?self {
		$known = self::tryFrom( (string) $type );

		if ( null !== $known && self::Custom !== $known ) {
			return $known;
		}

		return in_array( (string) $type, (array) apply_filters( self::CUSTOM_TYPES_HOOK, [] ), true ) ? self::Custom : null;
	}

	public static function supports( string $type ): bool {
		return null !== self::of( $type );
	}

	public static function isUpload( mixed $type ): bool {
		return in_array( self::of( $type ), self::UPLOADS, true );
	}

	public static function nests( mixed $type ): bool {
		return in_array( self::of( $type ), self::NESTING, true );
	}

	public function takesInput(): bool {
		return ! in_array( $this, self::WITHOUT_CONTROL, true );
	}

	/**
	 * Whether the field is part of a submission: a visitor's input, or a value worked out from it.
	 */
	public function isSubmitted(): bool {
		return $this->takesInput() || self::Calculated === $this;
	}
}
