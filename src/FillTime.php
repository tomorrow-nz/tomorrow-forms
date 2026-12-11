<?php

namespace Tomorrow\Forms;

use Tomorrow\Forms\Admin\IntegrationsTab;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns away submissions sent sooner after the form was rendered than a person could fill it in.
 */
final class FillTime {

	const FORM_KEY = 'min_fill_seconds';

	const FIELD_KEY = 'field_form_min_fill_seconds';

	const FIELD_NAME = 'form_min_fill_seconds';

	const SIGNED_ARG = '_rendered';

	const FILTER = 'tomorrow/forms/min_fill_seconds';

	const MAX_AGE_SECONDS = 86400;

	const AFTER_CAPTCHAS = 22;

	const BEFORE_CAPTCHAS = 5;

	public static function init(): void {
		add_filter( 'af/form/settings_fields', [ self::class, 'addFormField' ], self::AFTER_CAPTCHAS );
		add_filter( 'af/form/from_post', [ self::class, 'load' ], 10, 2 );
		add_filter( Renderer::SIGNED_FILTER, [ self::class, 'signRenderTime' ], 10, 2 );
		add_action( SubmissionPipeline::VERIFY_HOOK, [ self::class, 'check' ], self::BEFORE_CAPTCHAS );
	}

	public static function addFormField( mixed $field_group ): mixed {
		return IntegrationsTab::append( $field_group, [ self::field() ] );
	}

	public static function load( array $form, object $post ): array {
		$form[ self::FORM_KEY ] = max( 0, (int) get_field( self::FIELD_NAME, $post->ID ) );

		return $form;
	}

	/**
	 * The render time rides in the signed arguments, so the browser can neither drop nor backdate it.
	 */
	public static function signRenderTime( mixed $signed, mixed $form ): mixed {
		if ( ! is_array( $signed ) ) {
			return $signed;
		}

		unset( $signed[ self::SIGNED_ARG ] );

		if ( self::seconds( $form ) > 0 ) {
			$signed[ self::SIGNED_ARG ] = time();
		}

		return $signed;
	}

	/**
	 * A cached page carries the time it was cached, which only ever makes the form look slower to fill.
	 */
	public static function check( mixed $form ): void {
		$submission = Forms::submission();
		$seconds    = self::seconds( $form );

		if ( null === $submission || $seconds < 1 || self::tookLongEnough( $submission->args[ self::SIGNED_ARG ] ?? null, $seconds ) ) {
			return;
		}

		$submission->addError( __( 'Your submission could not be sent. Please try again.', 'tomorrow-forms' ) );
	}

	/**
	 * A token with no render time was issued before the limit was set, and is refused like one that is too fast.
	 */
	private static function tookLongEnough( mixed $rendered, int $seconds ): bool {
		if ( ! is_int( $rendered ) ) {
			return false;
		}

		$elapsed = time() - $rendered;

		return $elapsed < 0 || $elapsed > self::MAX_AGE_SECONDS || $elapsed >= $seconds;
	}

	private static function seconds( mixed $form ): int {
		$own = is_array( $form ) ? (int) ( $form[ self::FORM_KEY ] ?? 0 ) : 0;

		return max( 0, (int) apply_filters( self::FILTER, $own, $form ) );
	}

	private static function field(): array {
		return [
			'key'          => self::FIELD_KEY,
			'label'        => __( 'Reject submissions faster than', 'tomorrow-forms' ),
			'name'         => self::FIELD_NAME,
			'type'         => 'number',
			'instructions' => __( 'Bots often submit a form the moment it loads. Leave blank or 0 to accept submissions however quickly they arrive.', 'tomorrow-forms' ),
			'min'          => 0,
			'step'         => 1,
			'append'       => __( 'seconds', 'tomorrow-forms' ),
		];
	}
}
