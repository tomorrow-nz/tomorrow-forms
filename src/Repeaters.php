<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The rows of an ACF repeater field: each row is handled as a group of the repeater's sub-fields.
 */
final class Repeaters {

	const ROW_LIMIT = 50;

	const ROW_PREFIX = 'row-';

	/**
	 * The sub-fields of each row to show: the stored rows, padded to the minimum and to one row when required.
	 */
	public static function rows( array $repeater ): array {
		$values = array_values( array_filter( (array) ( $repeater['value'] ?? [] ), 'is_array' ) );
		$count  = max( count( $values ), self::min( $repeater ), empty( $repeater['required'] ) ? 0 : 1 );
		$rows   = [];

		for ( $index = 0; $index < $count; $index++ ) {
			$rows[] = Groups::subFields( self::row( $repeater, self::ROW_PREFIX . $index, [ 'value' => $values[ $index ] ?? [] ] ) );
		}

		return $rows;
	}

	/**
	 * The sub-fields of an empty row for the browser to copy, with the placeholder where the row's own key goes.
	 */
	public static function blank( array $repeater ): array {
		return Groups::subFields( self::row( $repeater, self::placeholder( $repeater ), [] ) );
	}

	public static function placeholder( array $repeater ): string {
		return "__{$repeater['key']}__";
	}

	/**
	 * What the repeater.twig template needs besides its rows.
	 */
	public static function view( array $repeater ): array {
		return [
			'min'          => self::min( $repeater ),
			'max'          => self::max( $repeater ),
			'placeholder'  => self::placeholder( $repeater ),
			'button_label' => ( $repeater['button_label'] ?? '' ) ?: __( 'Add Row', 'tomorrow-forms' ),
			'remove_label' => __( 'Remove row', 'tomorrow-forms' ),
			'move_label'   => __( 'Move row: drag, or use the up and down arrow keys', 'tomorrow-forms' ),
		];
	}

	/**
	 * The posted rows in the shape ACF stores: a list of values by sub-field key.
	 */
	public static function storable( array $repeater, mixed $posted ): array {
		$posted = array_filter( is_array( $posted ) ? $posted : [], 'is_array' );
		$posted = array_slice( array_values( $posted ), 0, self::max( $repeater ) ?: self::ROW_LIMIT );

		return array_map( fn ( array $row ): array => Groups::storable( $repeater, $row ), $posted );
	}

	/**
	 * The sub-fields each submitted row shows, carrying their posted input.
	 */
	public static function submitted( array $repeater ): array {
		$rows = [];

		foreach ( array_values( (array) ( $repeater['_input'] ?? [] ) ) as $index => $input ) {
			$rows[] = Groups::submitted( self::row( $repeater, (string) $index, [ '_input' => $input ] ) );
		}

		return $rows;
	}

	/**
	 * Why the number of submitted rows is not accepted, or null when it is.
	 */
	public static function violation( array $repeater ): ?string {
		$count = count( (array) ( $repeater['_input'] ?? [] ) );

		if ( $count < self::min( $repeater ) ) {
			return sprintf( __( 'Please add at least %d rows.', 'tomorrow-forms' ), self::min( $repeater ) );
		}

		if ( self::max( $repeater ) && $count > self::max( $repeater ) ) {
			return sprintf( __( 'Please add no more than %d rows.', 'tomorrow-forms' ), self::max( $repeater ) );
		}

		return null;
	}

	private static function row( array $repeater, string $row_key, array $extra ): array {
		$name = $repeater[ Groups::INPUT_NAME ] ?? "acf[{$repeater['key']}]";
		$path = $repeater[ Groups::ID_PATH ] ?? $repeater['key'];

		return $extra + [
			'key'              => $repeater['key'],
			'sub_fields'       => $repeater['sub_fields'] ?? [],
			Groups::NO_UPLOADS => true,
			Groups::INPUT_NAME => "{$name}[{$row_key}]",
			Groups::ID_PATH    => "{$path}-{$row_key}",
		];
	}

	private static function min( array $repeater ): int {
		return max( 0, (int) ( $repeater['min'] ?? 0 ) );
	}

	private static function max( array $repeater ): int {
		return max( 0, (int) ( $repeater['max'] ?? 0 ) );
	}
}
