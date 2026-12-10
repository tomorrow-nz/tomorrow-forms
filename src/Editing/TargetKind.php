<?php

namespace Tomorrow\Forms\Editing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

enum TargetKind {

	case Create;
	case Existing;
	case None;
}
