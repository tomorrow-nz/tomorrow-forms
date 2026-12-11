<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sub-fields of an ACF group field or of one repeater row: which can be shown, what they post as and the values they carry.
 */
final class Groups {

	const INPUT_NAME = '_input_name';

	const ID_PATH = '_id_path';

	const NO_UPLOADS = '_no_uploads';

	const NOT_NESTED = [ FieldType::Page, FieldType::Calculated, FieldType::Password ];

	/**
	 * The sub-fields that can be shown, each posting under the group and prefilled from the group's value.
	 */
	public static function subFields( array $group ): array {
		$values = is_array( $group['value'] ?? null ) ? $group['value'] : [];
		$name   = $group[ self::INPUT_NAME ] ?? "acf[{$group['key']}]";
		$path   = $group[ self::ID_PATH ] ?? $group['key'];
		$fields = [];

		$in_row = self::isInRow( $group );

		foreach ( (array) ( $group['sub_fields'] ?? [] ) as $field ) {
			if ( ! self::isNestable( $field, $in_row ) ) {
				continue;
			}

			$field[ self::NO_UPLOADS ] = $in_row;
			$field[ self::INPUT_NAME ] = "{$name}[{$field['key']}]";
			$field[ self::ID_PATH ]    = "{$path}-{$field['key']}";
			$field['value']            = $values[ $field['name'] ] ?? $values[ $field['key'] ] ?? $field['default_value'] ?? '';

			$fields[] = $field;
		}

		return $fields;
	}

	/**
	 * Sub-fields at any depth that cannot be shown; a file can sit in a group but not in a repeater row.
	 */
	public static function unsupported( array $group ): array {
		$unsupported = [];
		$in_row      = self::isInRow( $group );

		foreach ( (array) ( $group['sub_fields'] ?? [] ) as $field ) {
			if ( ! self::isNestable( $field, $in_row ) ) {
				$unsupported[] = $field;
			}

			if ( FieldType::nests( $field['type'] ) ) {
				array_push( $unsupported, ...self::unsupported( [ self::NO_UPLOADS => $in_row ] + $field ) );
			}
		}

		return $unsupported;
	}

	/**
	 * The posted values of a group in the shape ACF stores: by sub-field key, with hidden sub-fields left empty.
	 */
	public static function storable( array $group, mixed $posted ): array {
		$posted = is_array( $posted ) ? $posted : [];
		$fields = self::subFields( $group );
		$inputs = [];

		foreach ( $fields as $field ) {
			$inputs[ $field['key'] ] = SubmissionFactory::storable( $field, $posted[ $field['key'] ] ?? null );
		}

		foreach ( Conditions::shown( $fields, $inputs ) as $key => $shown ) {
			$inputs[ $key ] = $shown ? $inputs[ $key ] : '';
		}

		return $inputs;
	}

	/**
	 * The sub-fields a submitted group shows, each carrying its own posted input.
	 */
	public static function submitted( array $group ): array {
		$inputs = (array) ( $group['_input'] ?? [] );
		$fields = self::subFields( $group );
		$shown  = Conditions::shown( $fields, $inputs );

		return array_map(
			fn ( array $field ): array => [ '_input' => $inputs[ $field['key'] ] ?? '' ] + $field,
			array_values( array_filter( $fields, fn ( array $field ): bool => $shown[ $field['key'] ] ) )
		);
	}

	private static function isInRow( array $group ): bool {
		return ! empty( $group[ self::NO_UPLOADS ] ) || FieldType::Repeater->value === ( $group['type'] ?? '' );
	}

	private static function isNestable( array $field, bool $in_row ): bool {
		$type = FieldType::of( $field['type'] );

		if ( $in_row && FieldType::isUpload( $field['type'] ) ) {
			return false;
		}

		return null !== $type && ! in_array( $type, self::NOT_NESTED, true );
	}
}
