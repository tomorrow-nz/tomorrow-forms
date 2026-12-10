<?php

namespace Tomorrow\Forms\Integrations;

use Tomorrow\Forms\Admin\SettingsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Talks to the Mailchimp account whose API key is saved on the Forms settings page.
 */
final class MailchimpClient {

	const KEY_OPTION = 'af_mailchimp_api_key';

	const API_URL = 'https://%s.api.mailchimp.com/3.0/%s';

	const DATA_CENTER_PATTERN = '/^[a-z]+[0-9]+$/';

	const LISTS_TRANSIENT = 'tomorrow_forms_mailchimp_lists';

	const LISTS_TTL = 600;

	const MAX_LISTS = 1000;

	const TIMEOUT = 10;

	const HTTP_OK = 200;

	public static function apiKey(): string {
		$api_key = get_field( self::KEY_OPTION, SettingsPage::OPTIONS_ID );

		return is_string( $api_key ) ? trim( $api_key ) : '';
	}

	/**
	 * The data center is the suffix of the API key and names the host every request goes to.
	 */
	public static function dataCenter(): string {
		$data_center = explode( '-', self::apiKey() )[1] ?? '';

		return preg_match( self::DATA_CENTER_PATTERN, $data_center ) ? $data_center : '';
	}

	public static function connected(): bool {
		return '' !== self::dataCenter();
	}

	/**
	 * The account's audiences as id and name pairs, or null when Mailchimp cannot be reached.
	 */
	public static function lists(): ?array {
		if ( ! self::connected() ) {
			return null;
		}

		$cached = get_transient( self::LISTS_TRANSIENT );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$lists = self::fetchLists();

		if ( null !== $lists ) {
			set_transient( self::LISTS_TRANSIENT, $lists, self::LISTS_TTL );
		}

		return $lists;
	}

	public static function forgetLists(): void {
		delete_transient( self::LISTS_TRANSIENT );
	}

	public static function send( string $path, array $request ): string {
		return self::failure( wp_remote_request( self::url( $path ), $request ) );
	}

	public static function request( string $method, array $body = [] ): array {
		$request = [
			'method'  => $method,
			'timeout' => self::TIMEOUT,
			'headers' => [
				'Authorization' => 'Basic ' . base64_encode( 'mailchimp:' . self::apiKey() ),
			],
		];

		if ( $body ) {
			$request['headers']['Content-Type'] = 'application/json';
			$request['body']                    = json_encode( $body, JSON_FORCE_OBJECT );
		}

		return $request;
	}

	private static function url( string $path ): string {
		return sprintf( self::API_URL, self::dataCenter(), $path );
	}

	private static function fetchLists(): ?array {
		$path     = sprintf( 'lists?count=%d&fields=lists.id,lists.name', self::MAX_LISTS );
		$response = wp_remote_request( self::url( $path ), self::request( 'GET' ) );
		$failure  = self::failure( $response );

		if ( '' !== $failure ) {
			error_log( sprintf( 'Tomorrow Forms: Mailchimp audiences could not be loaded. %s', $failure ) );

			return null;
		}

		$lists = json_decode( (string) wp_remote_retrieve_body( $response ), true )['lists'] ?? null;

		return is_array( $lists ) ? $lists : null;
	}

	/**
	 * Why a response failed, without the member detail in Mailchimp's error body or a transport message that may quote the key.
	 */
	private static function failure( mixed $response ): string {
		if ( is_wp_error( $response ) ) {
			return sprintf( 'Request failed: %s', sanitize_key( (string) $response->get_error_code() ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( self::HTTP_OK === $status ) {
			return '';
		}

		$title = json_decode( (string) wp_remote_retrieve_body( $response ), true )['title'] ?? '';

		return trim( sprintf( 'HTTP %d %s', $status, is_string( $title ) ? $title : '' ) );
	}
}
