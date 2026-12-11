<?php

namespace Tomorrow\Forms\Stats;

use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\FormRequest;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Pages;
use Tomorrow\Forms\Reply;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The public REST endpoint a rendered form reports a view, a start or a page reached to.
 */
final class EventController {

	const ROUTE = '/forms/' . FormRequest::KEY_PATTERN . '/stats';

	const NO_CONTENT = 204;

	public static function register(): void {
		register_rest_route(
			Forms::REST_NAMESPACE,
			self::ROUTE,
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ self::class, 'record' ],
				'permission_callback' => '__return_true',
			]
		);
	}

	public static function path( string $form_key ): string {
		return Forms::REST_NAMESPACE . '/forms/' . $form_key . '/stats';
	}

	public static function record( WP_REST_Request $request ): WP_REST_Response {
		$key    = $request->get_url_params()['key'] ?? '';
		$form   = is_string( $key ) ? FormRepository::findPublic( $key ) : null;
		$metric = Metric::reported( $request->get_param( 'metric' ) );

		if ( null === $form ) {
			return new WP_REST_Response( null, Reply::NOT_FOUND );
		}

		$subject = Metric::Page === $metric ? self::page( $form, $request->get_param( 'page' ) ) : '';

		if ( null === $metric || null === $subject ) {
			return new WP_REST_Response( null, Reply::BAD_REQUEST );
		}

		if ( Stats::counts( $form->key ) ) {
			Table::add( $form->key, $metric, [ $subject ] );
		}

		return new WP_REST_Response( null, self::NO_CONTENT );
	}

	/**
	 * A page after the first that the form has, as the subject its counter is kept under.
	 */
	private static function page( Form $form, mixed $index ): ?string {
		if ( ! is_scalar( $index ) || ! ctype_digit( (string) $index ) ) {
			return null;
		}

		$index = (int) $index;

		return $index > 0 && $index < count( Pages::of( FormRepository::fields( $form ) ) ) ? (string) $index : null;
	}
}
