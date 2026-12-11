<?php

namespace Tomorrow\Forms\Preview;

use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\SignedArgs;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets a preview's posts reach its form, draft or restricted, for as long as the poster can still edit it.
 */
final class Submissions {

	const TOKEN_PARAM = '_args';

	/**
	 * The previewed form, open past its restrictions, in place of the published one the endpoint looked up.
	 */
	public static function find( mixed $form, string $key, WP_REST_Request $request ): mixed {
		$post_id = self::previewOf( $key, $request );

		if ( 0 === $post_id || ! Access::canEdit( $post_id ) ) {
			return $form;
		}

		$preview = FormRepository::find( $post_id );

		return $key === $preview?->key ? Lifted::form( $preview ) : $form;
	}

	/**
	 * Turns away a preview's post from anyone who cannot edit the form, such as a logged-out visitor given the link.
	 */
	public static function guard(): void {
		$submission = Forms::submission();

		if ( ! $submission || ! Preview::isPreview( $submission ) ) {
			return;
		}

		if ( Access::canEdit( (int) $submission->args[ Preview::SIGNED_ARG ] ) ) {
			return;
		}

		$submission->addError( __( 'Only someone who can edit this form can try its preview. Log in and try again.', 'tomorrow-forms' ) );
	}

	private static function previewOf( string $key, WP_REST_Request $request ): int {
		$token = $request->get_param( self::TOKEN_PARAM );
		$args  = is_string( $token ) ? SignedArgs::decode( $key, $token ) : null;

		return (int) ( $args[ Preview::SIGNED_ARG ] ?? 0 );
	}
}
