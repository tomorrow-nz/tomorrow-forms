<?php

namespace Tomorrow\Forms\Preview;

use Tomorrow\Forms\Form;
use Tomorrow\Forms\Restrictions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The schedule, entry limit and login rule a preview opens the form past, and notes on which of them visitors would meet.
 */
final class Lifted {

	public static function form( Form $form ): Form {
		return Form::fromArray( self::legacy( $form->toArray() ) ) ?? $form;
	}

	public static function legacy( array $legacy ): array {
		$legacy['restrictions'] = Form::NO_RESTRICTIONS;

		return $legacy;
	}

	/**
	 * One line for each restriction that would close the form to a visitor right now.
	 */
	public static function notes( Form $form ): array {
		$legacy = $form->toArray();
		$login  = $form->restrictions['user'];

		return array_values( array_filter( [
			self::note( __( 'Entry limit reached. Visitors see: %s', 'tomorrow-forms' ), Restrictions::limitEntries( false, $legacy ) ),
			self::note( __( 'Login required. Logged-out visitors see: %s', 'tomorrow-forms' ), $login ? (string) ( $login['message'] ?? '' ) : false ),
			self::note( __( 'Outside the form’s schedule. Visitors see: %s', 'tomorrow-forms' ), Restrictions::keepSchedule( false, $legacy ) ),
		] ) );
	}

	private static function note( string $text, mixed $message ): string {
		return false === $message ? '' : sprintf( $text, self::plain( $message ) );
	}

	private static function plain( mixed $message ): string {
		return trim( wp_strip_all_tags( (string) $message ) ) ?: __( 'This form is not available.', 'tomorrow-forms' );
	}
}
