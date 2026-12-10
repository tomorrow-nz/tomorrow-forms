<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets a theme's submission handler call wp_redirect() and exit, as it could when forms posted to the page: the redirect becomes the endpoint's reply and the submission's emails still go out.
 */
final class HookRedirect {

	const SEE_OTHER = 303;

	private static ?Submission $watching = null;

	private static string $location = '';

	private static bool $registered = false;

	public static function watch( Submission $submission ): void {
		self::$watching = $submission;
		self::$location = '';

		add_filter( 'wp_redirect', [ self::class, 'capture' ], PHP_INT_MAX );

		if ( self::$registered ) {
			return;
		}

		self::$registered = true;

		register_shutdown_function( [ self::class, 'finish' ] );
	}

	/**
	 * Hold the address and cancel the redirect itself, which would answer the form script with a page.
	 */
	public static function capture( mixed $location ): bool {
		self::$location = wp_sanitize_redirect( (string) $location );

		return false;
	}

	/**
	 * Stop watching once the handlers have returned, giving the address one of them redirected to without exiting.
	 */
	public static function release(): string {
		remove_filter( 'wp_redirect', [ self::class, 'capture' ], PHP_INT_MAX );

		self::$watching = null;

		return self::$location;
	}

	/**
	 * Still watching at shutdown means a handler exited after its redirect, so the reply and the emails are sent from here.
	 */
	public static function finish(): void {
		$submission = self::$watching;
		$location   = self::release();

		if ( null === $submission || '' === $location || $submission->failed() ) {
			return;
		}

		self::reply( $location );

		AfterResponse::queue( $submission );
		AfterResponse::dispatch();
	}

	public static function body( string $location ): array {
		return [
			'type'         => Reply::TYPE_REDIRECT,
			'redirect_url' => $location,
		];
	}

	private static function reply( string $location ): void {
		if ( headers_sent() ) {
			return;
		}

		if ( ! str_contains( (string) ( $_SERVER['HTTP_ACCEPT'] ?? '' ), 'application/json' ) ) {
			header( 'Location: ' . $location, true, self::SEE_OTHER );

			return;
		}

		status_header( Reply::OK );
		header( 'Content-Type: application/json; charset=UTF-8' );

		echo wp_json_encode( self::body( $location ) );
	}
}
