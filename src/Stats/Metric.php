<?php

namespace Tomorrow\Forms\Stats;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a daily stats counter counts. The browser reports the first three; the server counts the rest itself.
 */
enum Metric: string {

	case View       = 'view';
	case Start      = 'start';
	case Page       = 'page';
	case Completion = 'completion';
	case Failure    = 'failure';

	/**
	 * The metric a beacon names, or null for one the server counts itself or does not know.
	 */
	public static function reported( mixed $name ): ?self {
		$metric = is_string( $name ) ? self::tryFrom( $name ) : null;

		return in_array( $metric, [ self::View, self::Start, self::Page ], true ) ? $metric : null;
	}
}
