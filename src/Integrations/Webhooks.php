<?php

namespace Tomorrow\Forms\Integrations;

use Tomorrow\Forms\AfterResponse;
use Tomorrow\Forms\Entries;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Submission;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Posts each successful submission as JSON to the form's active webhooks, once the visitor has their response.
 */
final class Webhooks {

	const FORM_KEY = 'webhooks';

	const EVENT = 'submission';

	const SENT = 'tomorrow/forms/webhook/sent';

	const FAILED = 'tomorrow/forms/webhook/failed';

	const PAYLOAD_FILTER = 'tomorrow/forms/webhook/payload';

	const ARGS_FILTER = 'tomorrow/forms/webhook/args';

	const SIGNATURE_HEADER = 'X-Tomorrow-Forms-Signature';

	const EVENT_HEADER = 'X-Tomorrow-Forms-Event';

	const SIGNATURE_ALGORITHM = 'sha256';

	const TIMEOUT = 5;

	const HTTP_OK = 200;

	const HTTP_REDIRECT = 300;

	const SECURE_SCHEME = 'https';

	const DEBUG_SCHEME = 'http';

	const LOG_NAME = 'webhook';

	const AFTER_OTHER_INTEGRATIONS = 30;

	const AFTER_EMAILS = 20;

	private static ?string $version = null;

	public static function init(): void {
		add_filter( 'af/form/settings_fields', [ WebhookFields::class, 'add' ], self::AFTER_OTHER_INTEGRATIONS );
		add_filter( 'acf/validate_value/key=' . WebhookFields::URL_KEY, [ self::class, 'validateUrl' ], 10, 2 );
		add_filter( 'af/form/from_post', [ self::class, 'load' ], 10, 2 );
		add_action( AfterResponse::HOOK, [ self::class, 'sendAll' ], self::AFTER_EMAILS );
	}

	public static function load( array $form, object $post ): array {
		$webhooks = get_field( WebhookFields::REPEATER_NAME, $post->ID );

		$form[ self::FORM_KEY ] = is_array( $webhooks ) ? $webhooks : [];

		return $form;
	}

	/**
	 * Refuse a webhook address that is not https, allowing http while WP_DEBUG is on.
	 */
	public static function validateUrl( mixed $valid, mixed $value ): mixed {
		if ( ! $valid || is_string( $valid ) || ! is_string( $value ) || '' === $value || self::allowed( $value ) ) {
			return $valid;
		}

		return __( 'Enter an address starting with https://.', 'tomorrow-forms' );
	}

	public static function sendAll( Submission $submission ): void {
		$webhooks = $submission->form->extra[ self::FORM_KEY ] ?? [];
		$webhooks = array_filter( is_array( $webhooks ) ? $webhooks : [], self::isActive( ... ) );

		if ( ! $webhooks ) {
			return;
		}

		$payload = WebhookPayload::build( $submission );

		foreach ( $webhooks as $webhook ) {
			self::send( $webhook, $payload, $submission );
		}
	}

	public static function signature( string $body, string $secret ): string {
		return self::SIGNATURE_ALGORITHM . '=' . hash_hmac( self::SIGNATURE_ALGORITHM, $body, $secret );
	}

	/**
	 * Hooks are handed the webhook without its secret.
	 */
	private static function send( array $webhook, array $payload, Submission $submission ): void {
		$url    = trim( (string) ( $webhook['url'] ?? '' ) );
		$secret = (string) ( $webhook['secret'] ?? '' );
		$public = array_diff_key( $webhook, [ 'secret' => true ] );

		if ( ! self::allowed( $url ) ) {
			self::fail( $public, $submission, 'The URL is not an https address.' );

			return;
		}

		$payload = apply_filters( self::PAYLOAD_FILTER, $payload, $public, $submission );

		if ( ! is_array( $payload ) ) {
			return;
		}

		$body     = (string) wp_json_encode( $payload );
		$args     = (array) apply_filters( self::ARGS_FILTER, self::args( $body, $secret ), $public, $submission );
		$response = wp_safe_remote_post( $url, $args );
		$failure  = self::failure( $response );

		if ( '' !== $failure ) {
			self::fail( $public, $submission, $failure, $response );

			return;
		}

		self::record( $public, $submission, '' );

		do_action( self::SENT, $public, $submission, $response );
	}

	private static function args( string $body, string $secret ): array {
		$headers = [
			'Content-Type'     => 'application/json; charset=utf-8',
			self::EVENT_HEADER => self::EVENT,
		];

		if ( '' !== $secret ) {
			$headers[ self::SIGNATURE_HEADER ] = self::signature( $body, $secret );
		}

		return [
			'timeout'     => self::TIMEOUT,
			'redirection' => 0,
			'user-agent'  => 'Tomorrow Forms/' . self::version(),
			'headers'     => $headers,
			'body'        => $body,
			'data_format' => 'body',
		];
	}

	private static function isActive( mixed $webhook ): bool {
		return is_array( $webhook ) && ( ! array_key_exists( 'active', $webhook ) || ! empty( $webhook['active'] ) );
	}

	private static function allowed( string $url ): bool {
		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return false;
		}

		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );

		return self::SECURE_SCHEME === $scheme || ( self::DEBUG_SCHEME === $scheme && defined( 'WP_DEBUG' ) && WP_DEBUG );
	}

	/**
	 * Why a response failed, or an empty string for a 2xx reply.
	 */
	private static function failure( mixed $response ): string {
		if ( is_wp_error( $response ) ) {
			return sprintf( 'Request failed: %s', $response->get_error_message() );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		return $status >= self::HTTP_OK && $status < self::HTTP_REDIRECT ? '' : sprintf( 'HTTP %d', $status );
	}

	private static function fail( array $webhook, Submission $submission, string $failure, mixed $response = null ): void {
		error_log( sprintf( 'Tomorrow Forms: webhook "%s" for form %s failed. %s', $webhook['name'] ?? '', $submission->form->key, $failure ) );

		self::record( $webhook, $submission, $failure );

		do_action( self::FAILED, $webhook, $submission, $failure, $response );
	}

	/**
	 * Note the outcome on the entry, beside Mailchimp's, without the address, which may carry a token.
	 */
	private static function record( array $webhook, Submission $submission, string $failure ): void {
		if ( ! $submission->entryId ) {
			return;
		}

		add_post_meta( $submission->entryId, Entries::INTEGRATION_LOG_META, [
			'integration' => self::LOG_NAME,
			'target'      => (string) ( $webhook['name'] ?? '' ),
			'sent'        => '' === $failure,
			'error'       => $failure,
			'date'        => gmdate( Entries::DATE_FORMAT ),
		] );
	}

	private static function version(): string {
		return self::$version ??= (string) ( get_file_data( Forms::path( Forms::PLUGIN_FILE ), [ 'version' => 'Version' ] )['version'] ?? '' );
	}
}
