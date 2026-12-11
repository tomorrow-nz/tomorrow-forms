<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

enum RuleMatch: string {

	case All = 'all';
	case Any = 'any';
}
