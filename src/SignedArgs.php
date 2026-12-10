<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Carries a form's render arguments through the browser in a tamper-proof token, so cached pages need no nonce.
 */
final class SignedArgs {

	const ALGORITHM = 'sha256';

	const SEPARATOR = '.';

	public static function encode( string $form_key, array $args ): string {
		$payload = self::toBase64Url( (string) wp_json_encode( $args ) );

		return $payload . self::SEPARATOR . self::sign( $form_key, $payload );
	}

	public static function decode( string $form_key, string $token ): ?array {
		$parts = explode( self::SEPARATOR, $token );

		if ( 2 !== count( $parts ) ) {
			return null;
		}

		[ $payload, $signature ] = $parts;

		if ( ! hash_equals( self::sign( $form_key, $payload ), $signature ) ) {
			return null;
		}

		$args = json_decode( self::fromBase64Url( $payload ), true );

		return is_array( $args ) ? $args : null;
	}

	private static function sign( string $form_key, string $payload ): string {
		return hash_hmac( self::ALGORITHM, $form_key . self::SEPARATOR . $payload, wp_salt( 'nonce' ) );
	}

	private static function toBase64Url( string $value ): string {
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}

	private static function fromBase64Url( string $value ): string {
		return (string) base64_decode( strtr( $value, '-_', '+/' ), true );
	}
}
