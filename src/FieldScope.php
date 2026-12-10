<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

enum FieldScope {

	case All;
	case Stringable;
}
