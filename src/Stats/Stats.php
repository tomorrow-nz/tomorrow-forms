<?php

namespace Tomorrow\Forms\Stats;

use Tomorrow\Forms\AfterResponse;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\PageController;
use Tomorrow\Forms\PostTypes;
use Tomorrow\Forms\Reply;
use Tomorrow\Forms\Submission;
use Tomorrow\Forms\SubmissionController;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counts each form's views, starts, pages reached, completions and the fields that fail validation, as daily totals.
 */
final class Stats {

	const ENABLED_FILTER = 'tomorrow/forms/stats/enabled';

	const EDITOR_CAPABILITY = 'edit_pages';

	const ENDPOINT_ATTRIBUTE = 'data-stats';

	const MODULE_ATTRIBUTE = 'data-stats-module';

	const SCRIPT_PATH = 'assets/stats.js';

	const VALIDATING_CALLBACKS = [
		[ SubmissionController::class, 'submit' ],
		[ PageController::class, 'validate' ],
	];

	public static function init(): void {
		add_action( 'init', [ Table::class, 'upgrade' ] );
		add_action( 'rest_api_init', [ EventController::class, 'register' ] );
		add_filter( 'af/form/attributes', [ self::class, 'addEndpoint' ], 10, 2 );
		add_action( AfterResponse::HOOK, [ self::class, 'countCompletion' ] );
		add_filter( 'rest_request_after_callbacks', [ self::class, 'countFailures' ], 10, 3 );
		add_action( 'before_delete_post', [ self::class, 'forgetForm' ], 10, 2 );

		StatsBox::init();
		ConversionColumn::init();
	}

	/**
	 * Whether this request counts towards a form's stats: not from someone who edits forms, nor once a theme turns them off.
	 */
	public static function counts( string $form_key ): bool {
		if ( current_user_can( self::EDITOR_CAPABILITY ) ) {
			return false;
		}

		return (bool) apply_filters( self::ENABLED_FILTER, true, $form_key );
	}

	/**
	 * Give a counted form the address the browser reports to and the module that does it.
	 */
	public static function addEndpoint( mixed $attributes, mixed $form ): mixed {
		$key = is_array( $form ) ? ( $form['key'] ?? '' ) : '';

		if ( ! is_array( $attributes ) || ! FormRepository::isKey( $key ) || ! self::counts( $key ) ) {
			return $attributes;
		}

		$attributes[ self::ENDPOINT_ATTRIBUTE ] = rest_url( EventController::path( $key ) );
		$attributes[ self::MODULE_ATTRIBUTE ]   = add_query_arg( 'ver', (string) filemtime( Forms::path( self::SCRIPT_PATH ) ), Forms::url( self::SCRIPT_PATH ) );

		return $attributes;
	}

	public static function countCompletion( Submission $submission ): void {
		if ( self::counts( $submission->form->key ) ) {
			Table::add( $submission->form->key, Metric::Completion );
		}
	}

	/**
	 * Count the fields a submission or a page check sent back as invalid, read from the reply the visitor gets.
	 */
	public static function countFailures( mixed $response, mixed $handler, mixed $request ): mixed {
		if ( ! self::isValidation( $handler ) || ! $response instanceof WP_REST_Response || Reply::INVALID !== $response->get_status() ) {
			return $response;
		}

		$key = $request instanceof WP_REST_Request ? ( $request->get_url_params()['key'] ?? '' ) : '';

		if ( FormRepository::isKey( $key ) && self::counts( $key ) ) {
			Table::add( $key, Metric::Failure, self::failedFields( $response->get_data() ) );
		}

		return $response;
	}

	public static function forgetForm( int $post_id, mixed $post ): void {
		if ( PostTypes::FORM !== ( is_object( $post ) ? ( $post->post_type ?? '' ) : '' ) ) {
			return;
		}

		$key = get_post_meta( $post_id, FormRepository::KEY_META, true );

		if ( FormRepository::isKey( $key ) ) {
			Table::forget( $key );
		}
	}

	private static function isValidation( mixed $handler ): bool {
		return is_array( $handler ) && in_array( $handler['callback'] ?? null, self::VALIDATING_CALLBACKS, true );
	}

	/**
	 * The field keys in a reply's errors; a sub-field in a repeater row (repeater/row/sub-field) counts as itself.
	 */
	private static function failedFields( mixed $body ): array {
		$errors = is_array( $body ) ? (array) ( $body['errors']['fields'] ?? [] ) : [];

		return array_map( fn ( int|string $key ): string => basename( (string) $key ), array_keys( $errors ) );
	}
}
