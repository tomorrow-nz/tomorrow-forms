<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out a form's effective fields once, the same way for rendering and for accepting a submission.
 */
final class FieldResolver {

	const BEFORE_RENDER = 'af/field/before_render';

	const PREFILL = 'af/field/prefill_value';

	/**
	 * Each field group with the fields left after exclusion and the af/field/before_render filters.
	 */
	public static function groups( Form $form, array $args ): array {
		$legacy   = $form->toArray();
		$excluded = self::excluded( $args );
		$groups   = [];

		foreach ( FormRepository::fieldGroups( $form ) as $group ) {
			$fields = array_map( fn ( array $field ): ?array => self::resolve( $field, $legacy, $args, $excluded ), acf_get_fields( $group ) ?: [] );

			$groups[] = [
				'group'  => $group,
				'fields' => array_values( array_filter( $fields ) ),
			];
		}

		return $groups;
	}

	public static function fields( Form $form, array $args ): array {
		return array_merge( ...array_column( self::groups( $form, $args ), 'fields' ) );
	}

	/**
	 * The only fields a submission may carry values for.
	 */
	public static function inputs( array $fields ): array {
		return array_values( array_filter( $fields, fn ( array $field ): bool => (bool) FieldType::tryFrom( (string) $field['type'] )?->takesInput() ) );
	}

	/**
	 * Keys and names of the form's password fields, whose values must never travel in the signed token.
	 */
	public static function secretNames( Form $form ): array {
		$names = [];

		foreach ( FormRepository::fieldGroups( $form ) as $group ) {
			foreach ( acf_get_fields( $group ) ?: [] as $field ) {
				if ( FieldType::Password->value === $field['type'] ) {
					array_push( $names, $field['key'], $field['name'] );
				}
			}
		}

		return $names;
	}

	private static function resolve( array $field, array $legacy, array $args, array $excluded ): ?array {
		if ( array_intersect( [ $field['key'], $field['name'] ], $excluded ) ) {
			return null;
		}

		$field['hide_admin'] = false;
		$field['value']      = self::prefill( $field, $legacy, $args );

		$field = Hooks::fieldFilter( self::BEFORE_RENDER, $field, $field, $legacy, $args );

		return $field && is_array( $field ) ? $field : null;
	}

	private static function prefill( array $field, array $legacy, array $args ): mixed {
		$value  = $field['value'] ?? null;
		$values = (array) ( $args['values'] ?? [] );

		if ( empty( $value ) && isset( $field['default_value'] ) ) {
			$value = $field['default_value'];
		}

		$value = $values[ $field['name'] ] ?? $value;
		$value = $values[ $field['key'] ] ?? $value;

		return Hooks::fieldFilter( self::PREFILL, $field, $value, $field, $legacy, $args );
	}

	private static function excluded( array $args ): array {
		$excluded = $args['exclude_fields'] ?? [];

		if ( is_string( $excluded ) ) {
			$excluded = explode( ',', $excluded );
		}

		return array_filter( array_map( 'trim', array_filter( (array) $excluded, 'is_string' ) ) );
	}
}
