<?php

namespace Tomorrow\Forms\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Asks Cloudflare whether a Turnstile token is genuine; anything short of a clear yes is a no.
 */
final class TurnstileVerifier {

	const URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

	const TIMEOUT_SECONDS = 5;

	const HTTP_OK = 200;

	const HOSTS_FILTER = 'tomorrow/forms/turnstile/hosts';

	public static function passes( string $token, string $secret_key ): bool {
		if ( '' === $token || '' === $secret_key ) {
			return false;
		}

		$response = wp_remote_post(
			self::URL,
			[
				'timeout' => self::TIMEOUT_SECONDS,
				'body'    => [
					'secret'   => $secret_key,
					'response' => $token,
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			error_log( 'Tomorrow Forms: Turnstile verification request failed: ' . sanitize_key( (string) $response->get_error_code() ) );

			return false;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( self::HTTP_OK !== $status ) {
			error_log( 'Tomorrow Forms: Turnstile verification returned HTTP ' . $status );

			return false;
		}

		$result = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $result ) || true !== ( $result['success'] ?? false ) ) {
			return false;
		}

		if ( ! self::issuedHere( $result['hostname'] ?? '' ) ) {
			error_log( 'Tomorrow Forms: Turnstile token was issued for a host this site does not allow' );

			return false;
		}

		return true;
	}

	/**
	 * A widget shared with staging lists other hostnames, and yields valid tokens for them too.
	 */
	private static function issuedHere( mixed $hostname ): bool {
		$hosts = (array) apply_filters( self::HOSTS_FILTER, [ strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ] );
		$hosts = array_map( 'strtolower', array_filter( $hosts, 'is_string' ) );

		return is_string( $hostname ) && '' !== $hostname && in_array( strtolower( $hostname ), $hosts, true );
	}
}
