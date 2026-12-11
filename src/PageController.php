<?php

namespace Tomorrow\Forms;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The REST endpoint a multi-page form asks before moving on from a page: does this page validate?
 */
final class PageController {

	const ROUTE = '/forms/' . FormRequest::KEY_PATTERN . '/validate';

	const PAGE_PARAM = '_page';

	public static function init(): void {
		add_action( 'rest_api_init', [ self::class, 'register' ] );
	}

	public static function register(): void {
		register_rest_route(
			Forms::REST_NAMESPACE,
			self::ROUTE,
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ self::class, 'validate' ],
				'permission_callback' => '__return_true',
			]
		);
	}

	public static function validate( WP_REST_Request $request ): WP_REST_Response {
		$reply = self::check( $request );

		return new WP_REST_Response( $reply->body, $reply->status );
	}

	private static function check( WP_REST_Request $request ): Reply {
		$opened = FormRequest::open( $request );
		$fields = $opened instanceof Reply ? $opened : $opened->fields();

		if ( $fields instanceof Reply ) {
			return $fields;
		}

		$page = Pages::of( $fields )[ self::index( $request ) ] ?? null;

		if ( null === $page ) {
			return FormRequest::stale();
		}

		$submission = SubmissionPipeline::draft( $opened->form, $opened->args, FieldResolver::inputs( $fields ), $opened->posted() );

		Validator::validate( $submission );

		$errors = array_intersect_key( $submission->fieldErrors, array_flip( self::checked( $page, $submission ) ) );

		return $errors ? Responder::invalidFields( $errors ) : new Reply( Reply::OK, [ 'valid' => true ] );
	}

	private static function index( WP_REST_Request $request ): int {
		$index = $request->get_param( self::PAGE_PARAM );

		return is_scalar( $index ) && ctype_digit( (string) $index ) ? (int) $index : -1;
	}

	/**
	 * The error keys of the page's fields and their sub-fields. Files are not sent until the form is submitted,
	 * so the browser checks a required file field itself.
	 */
	private static function checked( array $page, Submission $submission ): array {
		$on_page = array_filter(
			Nested::flat( $submission->fields ),
			fn ( array $field ): bool => in_array( $field[ Nested::ROOT ], $page['keys'], true ) && ! FieldType::isUpload( $field['type'] )
		);

		return array_column( $on_page, Nested::ERROR_KEY );
	}
}
