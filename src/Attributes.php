<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prepares an HTML attribute map for views/forms/attributes.twig, which prints and escapes it.
 */
final class Attributes {

	/**
	 * Drop unset attributes, keep true as a bare attribute and JSON-encode arrays.
	 */
	public static function clean( array $attributes ): array {
		$clean = [];

		foreach ( $attributes as $name => $value ) {
			if ( null === $value || false === $value || '' === $value ) {
				continue;
			}

			$clean[ $name ] = self::scalar( $value );
		}

		return $clean;
	}

	private static function scalar( mixed $value ): string|bool {
		if ( true === $value ) {
			return true;
		}

		if ( is_array( $value ) || is_object( $value ) ) {
			return (string) wp_json_encode( $value );
		}

		return trim( (string) $value );
	}
}
