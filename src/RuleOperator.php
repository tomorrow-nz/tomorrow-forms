<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How a notification rule compares a submitted value, each evaluated as the ACF conditional logic operator Conditions knows.
 */
enum RuleOperator: string {

	case Is          = 'is';
	case IsNot       = 'is_not';
	case Contains    = 'contains';
	case IsEmpty     = 'empty';
	case IsNotEmpty  = 'not_empty';
	case GreaterThan = 'greater';
	case LessThan    = 'less';

	public static function choices(): array {
		$choices = [];

		foreach ( self::cases() as $operator ) {
			$choices[ $operator->value ] = $operator->label();
		}

		return $choices;
	}

	public function logic(): string {
		return match ( $this ) {
			self::Is          => '==',
			self::IsNot       => '!=',
			self::Contains    => '==contains',
			self::IsEmpty     => '==empty',
			self::IsNotEmpty  => '!=empty',
			self::GreaterThan => '>',
			self::LessThan    => '<',
		};
	}

	public function label(): string {
		return match ( $this ) {
			self::Is          => __( 'is', 'tomorrow-forms' ),
			self::IsNot       => __( 'is not', 'tomorrow-forms' ),
			self::Contains    => __( 'contains', 'tomorrow-forms' ),
			self::IsEmpty     => __( 'is empty', 'tomorrow-forms' ),
			self::IsNotEmpty  => __( 'is not empty', 'tomorrow-forms' ),
			self::GreaterThan => __( 'is greater than', 'tomorrow-forms' ),
			self::LessThan    => __( 'is less than', 'tomorrow-forms' ),
		};
	}
}
