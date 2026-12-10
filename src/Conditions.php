<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Server-side evaluation of ACF conditional logic, kept in step with forms.js by tests/fixtures/conditions.json.
 */
final class Conditions {

	const NATIVE_DATE = '/^(\d{4})-(\d{2})-(\d{2})$/';

	const ENCODING = 'UTF-8';

	/**
	 * Which of a form's fields conditional logic shows, keyed by field key; inputs are the storable values by field key.
	 * A hidden controller reads as empty and a field in a cycle stays hidden, as in the browser.
	 */
	public static function shown( array $fields, array $inputs ): array {
		$fields = array_column( $fields, null, 'key' );
		$shown  = [];

		foreach ( array_keys( $fields ) as $key ) {
			self::resolve( (string) $key, $fields, $inputs, $shown, [] );
		}

		return array_merge( array_fill_keys( array_keys( $fields ), false ), $shown );
	}

	/**
	 * Whether a field's conditional logic shows it for the given inputs, taking every controller's input as it stands.
	 */
	public static function visible( array $field, array $inputs ): bool {
		return self::logicPasses( $field, fn ( string $key ): mixed => $inputs[ $key ] ?? '', fn ( string $key ): string => '' );
	}

	/**
	 * A date in the format ACF stores, from that or from a native date input's value.
	 */
	public static function storedDate( string $date ): string {
		return preg_match( self::NATIVE_DATE, $date, $parts ) ? $parts[1] . $parts[2] . $parts[3] : $date;
	}

	private static function resolve( string $key, array $fields, array $inputs, array &$shown, array $path ): bool {
		if ( isset( $shown[ $key ] ) ) {
			return $shown[ $key ];
		}

		$looped_from = array_search( $key, $path, true );

		if ( false !== $looped_from ) {
			$shown = array_merge( $shown, array_fill_keys( array_slice( $path, $looped_from ), false ) );

			return false;
		}

		$path[] = $key;

		$value_of = function ( string $controller ) use ( $fields, $inputs, &$shown, $path ): mixed {
			if ( ! self::isController( $fields[ $controller ] ?? null ) ) {
				return '';
			}

			return self::resolve( $controller, $fields, $inputs, $shown, $path ) ? $inputs[ $controller ] ?? '' : '';
		};

		$visible = self::logicPasses( $fields[ $key ], $value_of, fn ( string $controller ): string => (string) ( $fields[ $controller ]['type'] ?? '' ) );

		return $shown[ $key ] ??= $visible;
	}

	private static function isController( ?array $field ): bool {
		return null !== $field && FieldType::Message->value !== ( $field['type'] ?? '' );
	}

	/**
	 * Every rule is evaluated, never short-circuited, so a cycle is found whatever the values are.
	 */
	private static function logicPasses( array $field, callable $value_of, callable $type_of ): bool {
		$groups = $field['conditional_logic'] ?? null;

		if ( ! is_array( $groups ) || ! $groups ) {
			return true;
		}

		$results = array_map( fn ( mixed $group ): bool => self::groupPasses( $group, $value_of, $type_of ), $groups );

		return in_array( true, $results, true );
	}

	private static function groupPasses( mixed $group, callable $value_of, callable $type_of ): bool {
		if ( ! is_array( $group ) ) {
			return false;
		}

		$results = array_map( fn ( mixed $rule ): bool => self::rulePasses( $rule, $value_of, $type_of ), $group );

		return ! in_array( false, $results, true );
	}

	private static function rulePasses( mixed $rule, callable $value_of, callable $type_of ): bool {
		if ( ! is_array( $rule ) || ! is_string( $rule['field'] ?? null ) ) {
			return false;
		}

		$input    = $value_of( $rule['field'] );
		$expected = self::text( $rule['value'] ?? '' );

		if ( FieldType::DatePicker->value === $type_of( $rule['field'] ) ) {
			$expected = self::storedDate( $expected );
		}

		return match ( $rule['operator'] ?? '==' ) {
			'=='         => self::equals( $input, $expected ),
			'!='         => ! self::equals( $input, $expected ),
			'==empty'    => self::isEmpty( $input ),
			'!=empty'    => ! self::isEmpty( $input ),
			'==contains' => self::contains( $input, $expected ),
			'==pattern'  => self::matches( $input, $expected ),
			'<'          => self::compare( $input, $expected ) < 0,
			'>'          => self::compare( $input, $expected ) > 0,
			default      => true,
		};
	}

	private static function equals( mixed $input, string $expected ): bool {
		if ( is_array( $input ) ) {
			return in_array( self::lower( $expected ), array_map( self::lower( ... ), $input ), true );
		}

		return self::lower( $input ) === self::lower( $expected );
	}

	/**
	 * An unchecked true/false is the integer 0 and counts as empty; the text "0" does not.
	 */
	private static function isEmpty( mixed $input ): bool {
		if ( is_array( $input ) ) {
			return ! $input;
		}

		return is_int( $input ) ? 0 === $input : '' === self::text( $input );
	}

	private static function contains( mixed $input, string $expected ): bool {
		if ( is_array( $input ) ) {
			return self::equals( $input, $expected );
		}

		return '' !== $expected && str_contains( self::lower( $input ), self::lower( $expected ) );
	}

	private static function matches( mixed $input, string $pattern ): bool {
		$subject = is_array( $input ) ? implode( ',', array_map( self::text( ... ), $input ) ) : self::text( $input );
		$regex   = '~' . str_replace( '~', '\~', $pattern ) . '~iu';

		return 1 === @preg_match( $regex, $subject );
	}

	/**
	 * Null (never less or greater) unless both sides are numbers; a multi-value input compares by how many are chosen.
	 */
	private static function compare( mixed $input, string $expected ): ?int {
		$actual = is_array( $input ) ? count( $input ) : self::text( $input );

		if ( ! is_numeric( $actual ) || ! is_numeric( $expected ) ) {
			return null;
		}

		return (float) $actual <=> (float) $expected;
	}

	private static function lower( mixed $value ): string {
		return mb_strtolower( self::text( $value ), self::ENCODING );
	}

	private static function text( mixed $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
