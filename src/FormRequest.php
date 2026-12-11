<?php

namespace Tomorrow\Forms;

use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A request to one of a form's REST routes, once its form and signed render arguments have checked out.
 */
final readonly class FormRequest {

	const KEY_PATTERN = '(?P<key>' . FormRepository::KEY_PATTERN . ')';

	const FORM_FILTER = 'tomorrow/forms/request_form';

	private function __construct(
		public Form $form,
		public array $args,
		private WP_REST_Request $request,
	) {
	}

	/**
	 * The request for a published form with a valid token, or the reply that turns it away.
	 */
	public static function open( WP_REST_Request $request ): self|Reply {
		// Body and query params outrank the route's in get_param(), so the key is read from the URL alone.
		$key  = $request->get_url_params()['key'] ?? '';
		$form = is_string( $key ) ? self::find( $key, $request ) : null;

		if ( null === $form ) {
			return Responder::failure( Reply::NOT_FOUND, __( 'This form no longer exists.', 'tomorrow-forms' ) );
		}

		$token = $request->get_param( '_args' );
		$args  = is_string( $token ) ? SignedArgs::decode( $form->key, $token ) : null;

		return null === $args ? self::stale() : new self( $form, $args, $request );
	}

	/**
	 * The fields the render offered, or the reply for a form that is restricted, stale or closed.
	 */
	public function fields(): array|Reply {
		$restriction = Restrictions::message( $this->form, $this->args );

		if ( null !== $restriction ) {
			return Responder::failure( Reply::FORBIDDEN, $restriction );
		}

		$fields = FieldResolver::offered( $this->form, $this->args );

		if ( null === $fields ) {
			return self::stale();
		}

		$closure = UnsupportedFields::closure( $fields );

		return null === $closure ? $fields : Responder::failure( Reply::FORBIDDEN, $closure );
	}

	/**
	 * The REST server has already unslashed body params, so they are not unslashed again here.
	 */
	public function posted(): array {
		$posted = $this->request->get_body_params()[ Validator::INPUT_PREFIX ] ?? [];

		return is_array( $posted ) ? $posted : [];
	}

	public function files(): array {
		$files = $this->request->get_file_params()[ Validator::INPUT_PREFIX ] ?? [];

		return is_array( $files ) ? $files : [];
	}

	public static function stale(): Reply {
		return Responder::failure( Reply::BAD_REQUEST, __( 'Your submission failed. Please reload the page and try again.', 'tomorrow-forms' ) );
	}

	/**
	 * The published form a key names; the filter lets a preview reach its draft.
	 */
	private static function find( string $key, WP_REST_Request $request ): ?Form {
		$form = apply_filters( self::FORM_FILTER, FormRepository::findPublic( $key ), $key, $request );

		return $form instanceof Form ? $form : null;
	}
}
