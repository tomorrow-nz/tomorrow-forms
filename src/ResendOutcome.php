<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What came of sending an entry's notifications again.
 */
enum ResendOutcome: string {

	case Sent        = 'sent';
	case Failed      = 'failed';
	case Partial     = 'partial';
	case Nothing     = 'nothing';
	case Unavailable = 'unavailable';

	/**
	 * Judge the delivery log rows the resend added.
	 */
	public static function of( array $rows ): self {
		$sent = array_column( $rows, 'sent' );

		if ( ! $sent ) {
			return self::Nothing;
		}

		if ( ! in_array( false, $sent, true ) ) {
			return self::Sent;
		}

		return in_array( true, $sent, true ) ? self::Partial : self::Failed;
	}
}
