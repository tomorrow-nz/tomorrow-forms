<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\EmailRules;
use Tomorrow\Forms\FieldType;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\RuleMatch;
use Tomorrow\Forms\RuleOperator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Only send when" settings at the end of each email in a form's Emails repeater.
 */
final class EmailRuleFields {

	const RULES_KEY = 'field_form_email_conditions';

	const MATCH_KEY = 'field_form_email_conditions_match';

	const FIELD_KEY = 'field_form_email_condition_field';

	const OPERATOR_KEY = 'field_form_email_condition_operator';

	const VALUE_KEY = 'field_form_email_condition_value';

	const GROUP_SEPARATOR = ' → ';

	/**
	 * Add the rule settings to the sub-fields of the Emails repeater.
	 */
	public static function add( mixed $field_group ): mixed {
		if ( ! is_array( $field_group ) || ! is_array( $field_group['fields'] ?? null ) ) {
			return $field_group;
		}

		foreach ( $field_group['fields'] as $index => $field ) {
			if ( FormSettings::EMAILS_FIELD !== ( $field['key'] ?? '' ) ) {
				continue;
			}

			$field_group['fields'][ $index ]['sub_fields'] = [ ...(array) ( $field['sub_fields'] ?? [] ), ...self::fields() ];
		}

		return $field_group;
	}

	public static function fieldChoices( mixed $field ): mixed {
		$form_key = FormSettings::currentKey();

		if ( ! is_array( $field ) || '' === $form_key ) {
			return $field;
		}

		$field['choices'] = self::choices( FormRepository::fields( $form_key ) );

		return $field;
	}

	/**
	 * The fields a rule can test, by key: every submitted field except passwords, a group's sub-fields named after it.
	 */
	public static function choices( array $fields, string $prefix = '' ): array {
		$choices = [];

		foreach ( $fields as $field ) {
			$type  = FieldType::of( (string) ( $field['type'] ?? '' ) );
			$label = $prefix . wp_strip_all_tags( (string) ( ( $field['label'] ?? '' ) ?: ( $field['name'] ?? '' ) ) );

			if ( FieldType::Group === $type ) {
				$choices += self::choices( (array) ( $field['sub_fields'] ?? [] ), $label . self::GROUP_SEPARATOR );

				continue;
			}

			if ( $type?->isSubmitted() && FieldType::Password !== $type ) {
				$choices[ $field['key'] ] = $label;
			}
		}

		return $choices;
	}

	private static function fields(): array {
		return [
			[
				'key'          => self::RULES_KEY,
				'label'        => __( 'Only send when', 'tomorrow-forms' ),
				'name'         => EmailRules::RULES,
				'type'         => 'repeater',
				'instructions' => __( 'Without rules the email is always sent. A choice field is compared by its value, and a true / false field is 1 when ticked.', 'tomorrow-forms' ),
				'layout'       => 'table',
				'button_label' => __( 'Add rule', 'tomorrow-forms' ),
				'sub_fields'   => self::ruleFields(),
			],
			[
				'key'           => self::MATCH_KEY,
				'label'         => __( 'Rules to match', 'tomorrow-forms' ),
				'name'          => EmailRules::MATCH,
				'type'          => 'button_group',
				'choices'       => [
					RuleMatch::All->value => __( 'All', 'tomorrow-forms' ),
					RuleMatch::Any->value => __( 'Any', 'tomorrow-forms' ),
				],
				'default_value' => RuleMatch::All->value,
			],
		];
	}

	private static function ruleFields(): array {
		return [
			[
				'key'      => self::FIELD_KEY,
				'label'    => __( 'Field', 'tomorrow-forms' ),
				'name'     => 'field',
				'type'     => 'select',
				'required' => 1,
				'choices'  => [],
			],
			[
				'key'           => self::OPERATOR_KEY,
				'label'         => __( 'Operator', 'tomorrow-forms' ),
				'name'          => 'operator',
				'type'          => 'select',
				'required'      => 1,
				'choices'       => RuleOperator::choices(),
				'default_value' => RuleOperator::Is->value,
			],
			[
				'key'               => self::VALUE_KEY,
				'label'             => __( 'Value', 'tomorrow-forms' ),
				'name'              => 'value',
				'type'              => 'text',
				'conditional_logic' => [
					[
						[
							'field'    => self::OPERATOR_KEY,
							'operator' => '!=',
							'value'    => RuleOperator::IsEmpty->value,
						],
						[
							'field'    => self::OPERATOR_KEY,
							'operator' => '!=',
							'value'    => RuleOperator::IsNotEmpty->value,
						],
					],
				],
			],
		];
	}
}
