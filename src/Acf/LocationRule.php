<?php

namespace Tomorrow\Forms\Acf;

use Tomorrow\Forms\FormRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Form" location rule that attaches a field group to a form and to that form's entries.
 */
final class LocationRule {

	const PARAM = 'af_form';

	const ENTRY_POST_TYPE = 'af_entry';

	const ENTRY_FORM_META = 'entry_form';

	const NOT_EQUAL = '!=';

	public static function init(): void {
		add_filter( 'acf/location/rule_types', [ self::class, 'types' ] );
		add_filter( 'acf/location/rule_values/' . self::PARAM, [ self::class, 'values' ] );
		add_filter( 'acf/location/rule_match/' . self::PARAM, [ self::class, 'matches' ], 10, 3 );
	}

	public static function types( array $types ): array {
		$types[ __( 'Forms', 'tomorrow-forms' ) ][ self::PARAM ] = __( 'Form', 'tomorrow-forms' );

		return $types;
	}

	public static function values( array $values ): array {
		foreach ( FormRepository::all() as $form ) {
			$values[ $form->key ] = $form->title;
		}

		return $values;
	}

	/**
	 * Screens that belong to no form keep the incoming result, so a "not equal" rule never leaks onto ordinary posts.
	 */
	public static function matches( bool $match, array $rule, array $screen ): bool {
		$form_key = self::screenForm( $screen );

		if ( null === $form_key ) {
			return $match;
		}

		$equal = $form_key === (string) ( $rule['value'] ?? '' );

		return self::NOT_EQUAL === ( $rule['operator'] ?? '' ) ? ! $equal : $equal;
	}

	private static function screenForm( array $screen ): ?string {
		if ( isset( $screen[ self::PARAM ] ) ) {
			return (string) $screen[ self::PARAM ];
		}

		if ( self::ENTRY_POST_TYPE !== ( $screen['post_type'] ?? '' ) || empty( $screen['post_id'] ) ) {
			return null;
		}

		$form_key = get_post_meta( (int) $screen['post_id'], self::ENTRY_FORM_META, true );

		return is_string( $form_key ) && '' !== $form_key ? $form_key : null;
	}
}
