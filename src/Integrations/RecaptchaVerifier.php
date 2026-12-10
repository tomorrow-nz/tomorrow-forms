<?php

namespace Tomorrow\Forms\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Asks Google whether a reCAPTCHA token is genuine; anything short of a clear yes is a no.
 */
final class RecaptchaVerifier {

	const URL = 'https://www.google.com/recaptcha/api/siteverify';

	const TIMEOUT_SECONDS = 5;

	const HTTP_OK = 200;

	const HOSTS_FILTER = 'tomorrow/forms/recaptcha/hosts';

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
			error_log( 'Tomorrow Forms: reCAPTCHA verification request failed: ' . sanitize_key( (string) $response->get_error_code() ) );

			return false;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( self::HTTP_OK !== $status ) {
			error_log( 'Tomorrow Forms: reCAPTCHA verification returned HTTP ' . $status );

			return false;
		}

		$result = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $result ) || true !== ( $result['success'] ?? false ) ) {
			return false;
		}

		if ( ! self::issuedHere( $result['hostname'] ?? '' ) ) {
			error_log( 'Tomorrow Forms: reCAPTCHA token was issued for a host this site does not allow' );

			return false;
		}

		return true;
	}

	/**
	 * A key shared with staging, or one with Google's domain check off, yields valid tokens for other hosts.
	 */
	private static function issuedHere( mixed $hostname ): bool {
		$hosts = (array) apply_filters( self::HOSTS_FILTER, [ strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ] );
		$hosts = array_map( 'strtolower', array_filter( $hosts, 'is_string' ) );

		return is_string( $hostname ) && '' !== $hostname && in_array( strtolower( $hostname ), $hosts, true );
	}
}
