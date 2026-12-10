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
			error_log( 'Tomorrow Forms: reCAPTCHA verification request failed: ' . $response->get_error_message() );

			return false;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( self::HTTP_OK !== $status ) {
			error_log( 'Tomorrow Forms: reCAPTCHA verification returned HTTP ' . $status );

			return false;
		}

		$result = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		return is_array( $result ) && true === ( $result['success'] ?? false );
	}
}
