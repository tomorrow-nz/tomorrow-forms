<?php

namespace Tomorrow\Forms;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The public REST endpoint a rendered form posts to.
 */
final class SubmissionController {

	const ROUTE = '/forms/' . FormRequest::KEY_PATTERN;

	const HONEYPOT = 'email_for_non_humans';

	const SEE_OTHER = 303;

	public static function init(): void {
		add_action( 'rest_api_init', [ self::class, 'register' ] );
	}

	public static function register(): void {
		register_rest_route(
			Forms::REST_NAMESPACE,
			self::ROUTE,
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ self::class, 'submit' ],
				'permission_callback' => '__return_true',
			]
		);
	}

	public static function submit( WP_REST_Request $request ): WP_REST_Response {
		$reply = self::handle( $request );

		if ( self::wantsJson( $request ) ) {
			return new WP_REST_Response( $reply->body, $reply->status );
		}

		self::answerBrowser( $reply, self::origin( $request ) );
	}

	private static function handle( WP_REST_Request $request ): Reply {
		$opened = FormRequest::open( $request );

		if ( $opened instanceof Reply ) {
			return $opened;
		}

		if ( self::isBot( $request ) ) {
			return Responder::success( $opened->form, $opened->args );
		}

		$fields = $opened->fields();

		if ( $fields instanceof Reply ) {
			return $fields;
		}

		$submission = SubmissionPipeline::run(
			$opened->form,
			$opened->args,
			FieldResolver::inputs( $fields ),
			$opened->posted(),
			$opened->files(),
			self::origin( $request )
		);

		if ( $submission->failed() ) {
			return Responder::invalid( $submission );
		}

		if ( '' !== $submission->redirect ) {
			return new Reply( Reply::OK, HookRedirect::body( $submission->redirect ) );
		}

		return Responder::success( $opened->form, $opened->args, $submission );
	}

	private static function isBot( WP_REST_Request $request ): bool {
		return ! empty( $request->get_param( self::HONEYPOT ) );
	}

	private static function origin( WP_REST_Request $request ): string {
		return Responder::safeUrl( $request->get_param( '_origin' ) );
	}

	private static function wantsJson( WP_REST_Request $request ): bool {
		return str_contains( (string) $request->get_header( 'accept' ), 'application/json' );
	}

	/**
	 * Answer a plain form post, made when the form script did not run.
	 */
	private static function answerBrowser( Reply $reply, string $origin ): never {
		if ( $reply->succeeded() ) {
			wp_safe_redirect( $reply->redirectUrl() ?: $origin ?: home_url( '/' ), self::SEE_OTHER );

			exit;
		}

		wp_die(
			self::errorList( $reply ),
			esc_html__( 'Your submission failed', 'tomorrow-forms' ),
			[
				'response'  => $reply->status,
				'back_link' => true,
			]
		);

		exit;
	}

	private static function errorList( Reply $reply ): string {
		$items = array_map( fn ( string $message ): string => '<li>' . esc_html( $message ) . '</li>', $reply->errorMessages() );

		return '<ul>' . implode( '', $items ) . '</ul>';
	}
}
