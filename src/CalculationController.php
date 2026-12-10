<?php

namespace Tomorrow\Forms;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The REST endpoint a form with calculated fields asks for their content as the visitor fills it in.
 */
final class CalculationController {

	const ROUTE = '/forms/' . FormRequest::KEY_PATTERN . '/calculate';

	public static function init(): void {
		add_action( 'rest_api_init', [ self::class, 'register' ] );
	}

	public static function register(): void {
		register_rest_route(
			Forms::REST_NAMESPACE,
			self::ROUTE,
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ self::class, 'calculate' ],
				'permission_callback' => '__return_true',
			]
		);
	}

	public static function calculate( WP_REST_Request $request ): WP_REST_Response {
		$reply = self::values( $request );

		return new WP_REST_Response( $reply->body, $reply->status );
	}

	private static function values( WP_REST_Request $request ): Reply {
		$opened = FormRequest::open( $request );
		$fields = $opened instanceof Reply ? $opened : $opened->fields();

		if ( $fields instanceof Reply ) {
			return $fields;
		}

		$submission = SubmissionPipeline::draft( $opened->form, $opened->args, FieldResolver::inputs( $fields ), $opened->posted() );

		return new Reply( Reply::OK, [ 'values' => (object) Calculated::values( $submission ) ] );
	}
}
