<?php

namespace Tomorrow\Forms;

use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs the slow follow-up work of a submission (emails) once the visitor already has their response.
 */
final class AfterResponse {

	const HOOK = 'tomorrow/forms/after_response';

	private static ?Submission $queued = null;

	private static bool $registered = false;

	public static function queue( Submission $submission ): void {
		self::$queued = $submission;

		if ( self::$registered ) {
			return;
		}

		self::$registered = true;

		register_shutdown_function( [ self::class, 'dispatch' ] );
	}

	/**
	 * Fire the after-response action for the queued submission, once, logging anything a listener throws.
	 */
	public static function dispatch(): void {
		$submission   = self::$queued;
		self::$queued = null;

		if ( null === $submission ) {
			return;
		}

		self::releaseVisitor();

		try {
			do_action( self::HOOK, $submission );
		} catch ( Throwable $error ) {
			error_log( self::describe( $submission, $error ) );
		}
	}

	private static function releaseVisitor(): void {
		ignore_user_abort( true );

		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();

			return;
		}

		flush();
	}

	private static function describe( Submission $submission, Throwable $error ): string {
		return sprintf(
			'Tomorrow Forms: after-response work failed for %s: %s in %s:%d',
			$submission->form->key,
			$error->getMessage(),
			$error->getFile(),
			$error->getLine()
		);
	}
}
