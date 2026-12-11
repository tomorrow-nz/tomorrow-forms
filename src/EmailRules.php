<?php

namespace Tomorrow\Forms;

use Tomorrow\Forms\Admin\EmailRuleFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Only send when" rules of a notification email, checked against the submitted values before it is sent.
 */
final class EmailRules {

	const RULES = 'conditions';

	const MATCH = 'conditions_match';

	const SKIPPED = 'tomorrow/forms/email/skipped';

	public static function init(): void {
		add_filter( 'af/form/settings_fields', [ EmailRuleFields::class, 'add' ] );
		add_filter( 'acf/prepare_field/key=' . EmailRuleFields::FIELD_KEY, [ EmailRuleFields::class, 'fieldChoices' ] );
	}

	/**
	 * Whether the email goes out for these fields, announcing it when its rules hold it back.
	 */
	public static function allow( array $email, Form $form, array $fields ): bool {
		if ( self::passes( $email, $fields ) ) {
			return true;
		}

		do_action( self::SKIPPED, $email, $form, Forms::submission() );

		return false;
	}

	/**
	 * An email without rules always passes. A rule names a field by key, or a top-level field by name.
	 */
	public static function passes( array $email, array $fields ): bool {
		$rules = array_values( array_filter( is_array( $email[ self::RULES ] ?? null ) ? $email[ self::RULES ] : [], self::isRule( ... ) ) );

		if ( ! $rules ) {
			return true;
		}

		$fields = self::addressable( $fields );
		$rules  = array_map( fn ( array $rule ): array => self::logic( $rule, $fields[ $rule['field'] ] ?? [] ), $rules );
		$groups = RuleMatch::Any === self::match( $email ) ? array_map( fn ( array $rule ): array => [ $rule ], $rules ) : [ $rules ];

		return Conditions::visible( [ 'conditional_logic' => $groups ], array_map( fn ( array $field ): mixed => $field['_input'] ?? '', $fields ) );
	}

	private static function isRule( mixed $rule ): bool {
		return is_array( $rule ) && is_string( $rule['field'] ?? null ) && '' !== $rule['field'];
	}

	private static function match( array $email ): RuleMatch {
		return RuleMatch::tryFrom( (string) ( $email[ self::MATCH ] ?? '' ) ) ?? RuleMatch::All;
	}

	/**
	 * The submitted fields a rule can name: top-level fields and the sub-fields of groups, not those inside repeater rows.
	 */
	private static function addressable( array $fields ): array {
		$addressable = [];

		foreach ( Nested::flat( $fields ) as $field ) {
			if ( null !== $field[ Nested::PATH ] ) {
				$addressable[ $field['key'] ] = $field;
			}
		}

		foreach ( array_filter( $fields, fn ( array $field ): bool => '' !== (string) ( $field['name'] ?? '' ) ) as $field ) {
			$addressable[ $field['name'] ] ??= $field;
		}

		return $addressable;
	}

	/**
	 * A date is compared in the Ymd form ACF stores, so "greater than 2026-01-31" means after that day.
	 */
	private static function logic( array $rule, array $field ): array {
		$value = is_scalar( $rule['value'] ?? null ) ? trim( (string) $rule['value'] ) : '';

		if ( FieldType::DatePicker->value === ( $field['type'] ?? '' ) ) {
			$value = Conditions::storedDate( $value );
		}

		return [
			'field'    => $rule['field'],
			'operator' => ( RuleOperator::tryFrom( (string) ( $rule['operator'] ?? '' ) ) ?? RuleOperator::Is )->logic(),
			'value'    => $value,
		];
	}
}
