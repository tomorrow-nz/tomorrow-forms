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

	const ROUTE = '/forms/(?P<key>' . FormRepository::KEY_PATTERN . ')';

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
		// Body and query params outrank the route's in get_param(), so the key is read from the URL alone.
		$key  = $request->get_url_params()['key'] ?? '';
		$form = is_string( $key ) ? FormRepository::findPublic( $key ) : null;

		if ( null === $form ) {
			return Responder::failure( Reply::NOT_FOUND, __( 'This form no longer exists.', 'tomorrow-forms' ) );
		}

		$token = $request->get_param( '_args' );
		$args  = is_string( $token ) ? SignedArgs::decode( $form->key, $token ) : null;

		if ( null === $args ) {
			return self::stale();
		}

		if ( self::isBot( $request ) ) {
			return Responder::success( $form, $args );
		}

		$restriction = Restrictions::message( $form, $args );

		if ( null !== $restriction ) {
			return Responder::failure( Reply::FORBIDDEN, $restriction );
		}

		$fields = FieldResolver::offered( $form, $args );

		if ( null === $fields ) {
			return self::stale();
		}

		$closure = UnsupportedFields::closure( $fields );

		if ( null !== $closure ) {
			return Responder::failure( Reply::FORBIDDEN, $closure );
		}

		$submission = SubmissionPipeline::run(
			$form,
			$args,
			FieldResolver::inputs( $fields ),
			self::posted( $request ),
			self::files( $request ),
			self::origin( $request )
		);

		return $submission->failed() ? Responder::invalid( $submission ) : Responder::success( $form, $args, $submission );
	}

	private static function stale(): Reply {
		return Responder::failure( Reply::BAD_REQUEST, __( 'Your submission failed. Please reload the page and try again.', 'tomorrow-forms' ) );
	}

	private static function isBot( WP_REST_Request $request ): bool {
		return ! empty( $request->get_param( self::HONEYPOT ) );
	}

	/**
	 * The REST server has already unslashed body params, so they are not unslashed again here.
	 */
	private static function posted( WP_REST_Request $request ): array {
		$posted = $request->get_body_params()[ Validator::INPUT_PREFIX ] ?? [];

		return is_array( $posted ) ? $posted : [];
	}

	private static function files( WP_REST_Request $request ): array {
		$files = $request->get_file_params()[ Validator::INPUT_PREFIX ] ?? [];

		return is_array( $files ) ? $files : [];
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
