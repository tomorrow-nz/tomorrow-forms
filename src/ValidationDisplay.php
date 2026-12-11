<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How a failed submit is announced to someone looking at the form.
 */
enum ValidationDisplay: string {

	case Toast = 'toast';
	case Bar   = 'bar';
	case Both  = 'both';
}
