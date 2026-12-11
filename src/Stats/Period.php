<?php

namespace Tomorrow\Forms\Stats;

use DateTimeImmutable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The spans of days the stats are summed over, ending today in the site's timezone.
 */
enum Period: int {

	case Week    = 7;
	case Month   = 30;
	case Quarter = 90;

	public function label(): string {
		return sprintf( __( 'Last %d days', 'tomorrow-forms' ), $this->value );
	}

	/**
	 * The first day counted, in the table's day format.
	 */
	public function since(): string {
		$today = new DateTimeImmutable( 'today', wp_timezone() );

		return $today->modify( sprintf( '-%d days', $this->value - 1 ) )->format( Table::DAY_FORMAT );
	}

	/**
	 * The column the per-form query sums this period into.
	 */
	public function column(): string {
		return 'days_' . $this->value;
	}
}
