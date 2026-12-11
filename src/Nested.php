<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Walks a submission's fields with the sub-fields of its groups and repeater rows, each knowing where it sits.
 */
final class Nested {

	const ERROR_KEY = '_error_key';

	const ROOT = '_root';

	const PATH = '_path';

	/**
	 * Every submitted field, each group and repeater followed by the sub-fields it shows.
	 * A sub-field in a row is addressed as repeater/row/sub-field, which is how the browser finds it again.
	 */
	public static function flat( array $fields ): array {
		$flat = [];

		foreach ( $fields as $field ) {
			array_push( $flat, ...self::walk( [ $field ], '', $field['key'], [] ) );
		}

		return $flat;
	}

	public static function inputName( array $field ): string {
		return $field[ Groups::INPUT_NAME ] ?? "acf[{$field['key']}]";
	}

	/**
	 * The path is the keys from the top-level field down, kept only while every step is a group.
	 */
	private static function walk( array $fields, string $scope, string $root, ?array $path ): array {
		$flat = [];

		foreach ( $fields as $field ) {
			$here   = null === $path ? null : [ ...$path, $field['key'] ];
			$flat[] = [
				self::ERROR_KEY => $scope . $field['key'],
				self::ROOT      => $root,
				self::PATH      => $here,
			] + $field;

			if ( FieldType::Group->value === $field['type'] ) {
				array_push( $flat, ...self::walk( Groups::submitted( $field ), $scope, $root, $here ) );
			}

			if ( FieldType::Repeater->value !== $field['type'] ) {
				continue;
			}

			foreach ( Repeaters::submitted( $field ) as $index => $row ) {
				array_push( $flat, ...self::walk( $row, "{$scope}{$field['key']}/{$index}/", $root, null ) );
			}
		}

		return $flat;
	}
}
