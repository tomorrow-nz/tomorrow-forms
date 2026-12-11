<?php

namespace Tomorrow\Forms\Preview;

use Tomorrow\Forms\FormRequest;
use Tomorrow\Forms\Renderer;
use Tomorrow\Forms\Submission;
use Tomorrow\Forms\SubmissionPipeline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets an editor try a form on the front end before it is placed on a page, saving and sending nothing.
 */
final class Preview {

	const QUERY_VAR = 'tomorrow_form_preview';

	const NONCE_PARAM = '_wpnonce';

	const NONCE_ACTION = 'tomorrow_form_preview_';

	const SIGNED_ARG = '_preview';

	const TEMPLATE_FILTER = 'tomorrow/forms/preview/template';

	const EARLY = 1;

	const LAST = PHP_INT_MAX;

	public static function init(): void {
		add_action( 'template_redirect', [ Page::class, 'serve' ], self::EARLY );
		add_filter( 'af/form/before_render', [ Page::class, 'lift' ], self::LAST );
		add_filter( Renderer::SIGNED_FILTER, [ Page::class, 'sign' ], self::LAST, 2 );

		add_filter( FormRequest::FORM_FILTER, [ Submissions::class, 'find' ], 10, 3 );
		add_action( SubmissionPipeline::VERIFY_HOOK, [ Submissions::class, 'guard' ] );

		add_filter( 'post_row_actions', [ AdminLinks::class, 'rowAction' ], 10, 2 );
		add_action( 'post_submitbox_minor_actions', [ AdminLinks::class, 'publishButton' ] );
	}

	/**
	 * The front-end address that previews a form post for the current user.
	 */
	public static function url( int $post_id ): string {
		return add_query_arg(
			[
				self::QUERY_VAR   => $post_id,
				self::NONCE_PARAM => wp_create_nonce( self::nonceAction( $post_id ) ),
			],
			home_url( '/' )
		);
	}

	public static function nonceAction( int $post_id ): string {
		return self::NONCE_ACTION . $post_id;
	}

	/**
	 * A submission from a preview, which is validated but never stored, sent or handed to integrations.
	 */
	public static function isPreview( Submission $submission ): bool {
		return ! empty( $submission->args[ self::SIGNED_ARG ] );
	}
}
