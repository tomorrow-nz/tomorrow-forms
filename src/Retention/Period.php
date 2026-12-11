<?php

namespace Tomorrow\Forms\Retention;

use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How many days a form's entries are kept: the form's own period, else the site's, with the filter having the last word.
 */
final class Period {

	const FORM_KEY = 'entry_retention_days';

	const FILTER = 'tomorrow/forms/entry_retention_days';

	const SITE_FIELD = 'af_entry_retention_days';

	const OPTIONS = 'options';

	const FOREVER = 0;

	/**
	 * Days to keep the entries of a form, where 0 keeps them forever.
	 */
	public static function days( ?Form $form, string $form_key = '' ): int {
		$days = self::own( $form ) ?? self::site();

		return max( self::FOREVER, (int) apply_filters( self::FILTER, $days, $form, $form_key ) );
	}

	/**
	 * The period for entries saved under a form key: an unpublished form keeps its own, one that no longer exists follows the site.
	 */
	public static function forKey( string $form_key ): int {
		$form = '' === $form_key ? null : FormRepository::findStored( $form_key );

		return self::days( $form, $form_key );
	}

	public static function site(): int {
		return self::parse( get_field( self::SITE_FIELD, self::OPTIONS ) ) ?? self::FOREVER;
	}

	/**
	 * A saved number of days, or null when left blank.
	 */
	public static function parse( mixed $value ): ?int {
		if ( ! is_numeric( $value ) ) {
			return null;
		}

		return max( self::FOREVER, (int) $value );
	}

	private static function own( ?Form $form ): ?int {
		return self::parse( $form?->extra[ self::FORM_KEY ] ?? null );
	}
}
