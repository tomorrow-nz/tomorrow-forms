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
	case Message     = 'message';

	public static function supports( string $type ): bool {
		return null !== self::tryFrom( $type );
	}

	public function takesInput(): bool {
		return self::Message !== $this;
	}
}
