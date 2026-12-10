<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Replaces {field:name}, {all_fields} and custom tags in emails and success messages with submitted values.
 */
final class MergeTags {

	const RESOLVE = 'af/merge_tags/resolve';

	const PATTERN = '/{(.*?)}/';

	const SUB_FIELD_PATTERN = '/^field:(.*?)\[(.*)\]$/';

	const ALL_FIELDS = 'all_fields';

	const FIELD_PREFIX = 'field:';

	public static function init(): void {
		add_filter( self::RESOLVE, [ self::class, 'allFields' ], 10, 3 );
		add_filter( self::RESOLVE, [ self::class, 'subField' ], 10, 3 );
		add_filter( self::RESOLVE, [ self::class, 'field' ], 10, 3 );
	}

	public static function resolve( string $input, ?Submission $submission = null ): string {
		$submission ??= Forms::submission();

		return self::resolveWith( $input, $submission->fields ?? [] );
	}

	/**
	 * Resolve tags against a given set of fields, as af_resolve_merge_tags( $input, $fields ) does.
	 * The converter fits each resolved value to where it lands, such as one mailbox in a recipient list.
	 */
	public static function resolveWith( string $input, array $fields, ?callable $convert = null ): string {
		$convert ??= fn( string $value ) => $value;

		return (string) preg_replace_callback( self::PATTERN, fn( array $match ) => (string) $convert( self::value( $match[1], $fields ) ), $input );
	}

	public static function allFields( mixed $output, string $tag, array $fields ): mixed {
		if ( ! empty( $output ) || self::ALL_FIELDS !== $tag ) {
			return $output;
		}

		return FieldPresenter::table( $fields );
	}

	public static function subField( mixed $output, string $tag, array $fields ): mixed {
		if ( ! empty( $output ) || ! preg_match( self::SUB_FIELD_PATTERN, $tag, $match ) ) {
			return $output;
		}

		$field = self::find( $fields, $match[1] );
		$value = $field['value'] ?? null;

		foreach ( explode( '][', $match[2] ) as $name ) {
			$field = self::find( $field['sub_fields'] ?? [], $name );
			$value = is_array( $value ) ? $value[ $name ] ?? null : null;
		}

		return $field ? FieldPresenter::render( $field, $value ?? '' ) : $output;
	}

	public static function field( mixed $output, string $tag, array $fields ): mixed {
		if ( ! empty( $output ) || ! str_starts_with( $tag, self::FIELD_PREFIX ) ) {
			return $output;
		}

		$field = self::find( $fields, substr( $tag, strlen( self::FIELD_PREFIX ) ) );

		return $field ? FieldPresenter::render( $field ) : '';
	}

	private static function value( string $tag, array $fields ): string {
		$value = apply_filters( self::RESOLVE, '', $tag, $fields );

		return is_scalar( $value ) ? (string) $value : '';
	}

	private static function find( array $fields, string $key_or_name ): ?array {
		foreach ( $fields as $field ) {
			if ( $field['key'] === $key_or_name || $field['name'] === $key_or_name ) {
				return $field;
			}
		}

		return null;
	}
}
