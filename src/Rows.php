<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Marks the fields that start a row of fields sharing a line, the job ACF's script did in the browser with its -c0 class.
 */
final class Rows {

	const START_CLASS = '-c0';

	const FULL_WIDTH = 100;

	const ROUNDING = 0.5;

	public static function mark( array $fields ): array {
		$taken = 0.0;

		foreach ( $fields as $index => $field ) {
			$width = self::width( $field );

			if ( null === $width ) {
				$taken = 0.0;

				continue;
			}

			if ( $taken > 0 && $taken + $width <= self::FULL_WIDTH + self::ROUNDING ) {
				$taken += $width;

				continue;
			}

			$taken                               = $width;
			$fields[ $index ]['wrapper']['class'] = trim( ( $field['wrapper']['class'] ?? '' ) . ' ' . self::START_CLASS );
		}

		return $fields;
	}

	private static function width( array $field ): ?float {
		$width = $field['wrapper']['width'] ?? '';

		if ( ! is_numeric( $width ) || $width <= 0 || $width >= self::FULL_WIDTH ) {
			return null;
		}

		return (float) $width;
	}
}
