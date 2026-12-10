<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the replies of the submission endpoint, keeping redirects on this site and error text plain.
 */
final class Responder {

	const RESPONSE_FILTER = 'af/form/ajax/response';

	const MESSAGE_FILTER = 'af/form/success_message';

	/**
	 * The reply for an accepted submission; the submission is null when a bot was quietly turned away.
	 */
	public static function success( Form $form, array $args, ?Submission $submission = null ): Reply {
		$body = self::filtered( $form, $args, self::successBody( $form, $args, $submission ) );

		if ( Reply::TYPE_REDIRECT !== ( $body['type'] ?? '' ) ) {
			return new Reply( Reply::OK, $body );
		}

		$url = self::safeUrl( $body['redirect_url'] ?? '' );

		if ( '' === $url ) {
			return new Reply( Reply::OK, self::messageBody( $form, $args, $submission ) );
		}

		return new Reply( Reply::OK, array_merge( $body, [ 'redirect_url' => $url ] ) );
	}

	public static function invalid( Submission $submission ): Reply {
		return self::errors(
			Reply::INVALID,
			array_map( Validator::plain( ... ), $submission->errors ),
			array_map( Validator::plain( ... ), $submission->fieldErrors )
		);
	}

	/**
	 * The reply for one page of a form that did not validate.
	 */
	public static function invalidFields( array $field_errors ): Reply {
		return self::errors( Reply::INVALID, [], array_map( Validator::plain( ... ), $field_errors ) );
	}

	public static function failure( int $status, string $message ): Reply {
		return self::errors( $status, [ Validator::plain( $message ) ] );
	}

	/**
	 * A redirect target that stays on this site, or an empty string.
	 */
	public static function safeUrl( mixed $url ): string {
		if ( ! is_string( $url ) || '' === trim( $url ) ) {
			return '';
		}

		return (string) wp_validate_redirect( wp_sanitize_redirect( trim( $url ) ), '' );
	}

	private static function errors( int $status, array $form_errors, array $field_errors = [] ): Reply {
		return new Reply(
			$status,
			[
				'errors' => [
					'fields' => (object) $field_errors,
					'form'   => array_values( array_filter( $form_errors ) ),
				],
			]
		);
	}

	private static function successBody( Form $form, array $args, ?Submission $submission ): array {
		if ( '' === self::safeUrl( $args['redirect'] ?? '' ) ) {
			return self::messageBody( $form, $args, $submission );
		}

		return [
			'type'         => Reply::TYPE_REDIRECT,
			'redirect_url' => self::safeUrl( $args['redirect'] ),
		];
	}

	private static function messageBody( Form $form, array $args, ?Submission $submission ): array {
		return [
			'type'            => Reply::TYPE_MESSAGE,
			'success_message' => self::successHtml( $form, $args, $submission ),
		];
	}

	private static function successHtml( Form $form, array $args, ?Submission $submission ): string {
		$message = Hooks::filter( self::MESSAGE_FILTER, $form, $form->successMessage, $form->toArray(), $args );
		$message = MergeTags::resolve( (string) $message, $submission );

		return '<div class="af-success" role="status">' . wp_kses_post( $message ) . '</div>';
	}

	private static function filtered( Form $form, array $args, array $body ): array {
		$form_array = $form->toArray();

		$filtered = Hooks::postFilter( self::RESPONSE_FILTER, $form, $body, $form_array, $args );

		return is_array( $filtered ) ? $filtered : $body;
	}
}
