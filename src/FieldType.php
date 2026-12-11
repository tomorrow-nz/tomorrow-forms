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

	const NESTING = [ self::Group, self::Repeater ];

	const UPLOADS = [ self::File, self::Image ];

	const WITHOUT_CONTROL = [ self::Message, self::Page, self::Calculated ];

	public static function supports( string $type ): bool {
		return null !== self::tryFrom( $type );
	}

	public static function isUpload( mixed $type ): bool {
		return in_array( self::tryFrom( (string) $type ), self::UPLOADS, true );
	}

	public static function nests( mixed $type ): bool {
		return in_array( self::tryFrom( (string) $type ), self::NESTING, true );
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
