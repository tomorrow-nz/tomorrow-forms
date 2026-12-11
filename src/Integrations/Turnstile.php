<?php

namespace Tomorrow\Forms\Integrations;

use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Renderer;
use Tomorrow\Forms\SubmissionPipeline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guards a form with Cloudflare Turnstile, alongside or instead of reCAPTCHA.
 */
final class Turnstile {

	const FORM_KEY = 'turnstile';

	const SIGNED_ARG = '_turnstile';

	const SITE_KEY_ATTRIBUTE = 'data-turnstile-site-key';

	const ERROR_ATTRIBUTE = 'data-turnstile-error';

	const MODULE_ATTRIBUTE = 'data-turnstile-module';

	const TOKEN_NAME = 'cf-turnstile-response';

	const TOKEN_MAX_LENGTH = 2048;

	const SCRIPT_HANDLE = 'tomorrow-forms-turnstile';

	const SCRIPT_PATH = 'assets/turnstile.js';

	const ADMIN_CAPABILITY = 'manage_options';

	const OPTIONS = 'options';

	const AFTER_RECAPTCHA = 21;

	public static function init(): void {
		add_filter( 'af/settings_fields', [ TurnstileFields::class, 'addKeyFields' ] );
		add_filter( 'af/form/settings_fields', [ TurnstileFields::class, 'addFormToggle' ], self::AFTER_RECAPTCHA );
		add_filter( 'acf/prepare_field/key=' . TurnstileFields::MISSING_KEYS, [ self::class, 'warnOfMissingKeys' ] );

		add_filter( 'af/form/valid_form', [ self::class, 'defaultOff' ] );
		add_filter( 'af/form/from_post', [ self::class, 'load' ], 10, 2 );

		add_filter( 'af/form/restriction', [ self::class, 'closeWithoutKeys' ], 10, 2 );
		add_filter( 'af/form/attributes', [ self::class, 'addSiteKey' ], 10, 2 );
		add_action( 'af/form/enqueue', [ self::class, 'enqueue' ] );
		add_filter( Renderer::SIGNED_FILTER, [ self::class, 'signRequirement' ], 10, 2 );
		add_action( SubmissionPipeline::VERIFY_HOOK, [ self::class, 'check' ] );
	}

	public static function defaultOff( mixed $form ): mixed {
		if ( is_array( $form ) && ! isset( $form[ self::FORM_KEY ] ) ) {
			$form[ self::FORM_KEY ] = false;
		}

		return $form;
	}

	public static function load( array $form, object $post ): array {
		$form[ self::FORM_KEY ] = (bool) get_field( TurnstileFields::TOGGLE_NAME, $post->ID );

		return $form;
	}

	/**
	 * Hides the missing-keys warning on the form settings once both keys are saved.
	 */
	public static function warnOfMissingKeys( mixed $field ): mixed {
		return self::hasKeys() ? false : $field;
	}

	/**
	 * A protected form without keys is closed, because it could neither run nor verify the challenge.
	 */
	public static function closeWithoutKeys( mixed $restriction, mixed $form ): mixed {
		if ( $restriction || ! self::isOn( $form ) || self::hasKeys() ) {
			return $restriction;
		}

		if ( current_user_can( self::ADMIN_CAPABILITY ) ) {
			return __( 'This form has Cloudflare Turnstile enabled but the site key or secret key is missing, so it is closed to visitors. Add both keys under Forms → Settings, or turn Turnstile off for this form.', 'tomorrow-forms' );
		}

		return __( 'This form is not available.', 'tomorrow-forms' );
	}

	public static function addSiteKey( mixed $attributes, mixed $form ): mixed {
		if ( ! is_array( $attributes ) || ! self::isOn( $form ) || ! self::hasKeys() ) {
			return $attributes;
		}

		$attributes[ self::SITE_KEY_ATTRIBUTE ] = self::siteKey();
		$attributes[ self::MODULE_ATTRIBUTE ]   = self::moduleUrl();
		$attributes[ self::ERROR_ATTRIBUTE ]    = __( 'The security check could not be completed. Please try again.', 'tomorrow-forms' );

		return $attributes;
	}

	public static function enqueue( mixed $form ): void {
		if ( ! self::isOn( $form ) || ! self::hasKeys() ) {
			return;
		}

		wp_enqueue_script_module(
			self::SCRIPT_HANDLE,
			Forms::url( self::SCRIPT_PATH ),
			[],
			(string) filemtime( Forms::path( self::SCRIPT_PATH ) )
		);
	}

	/**
	 * Records in the signed arguments that this render is protected, so the requirement cannot be stripped by the browser.
	 */
	public static function signRequirement( mixed $signed, mixed $form ): mixed {
		if ( ! is_array( $signed ) ) {
			return $signed;
		}

		unset( $signed[ self::SIGNED_ARG ] );

		if ( self::isOn( $form ) ) {
			$signed[ self::SIGNED_ARG ] = true;
		}

		return $signed;
	}

	/**
	 * Fails the submission unless Cloudflare confirms the posted token.
	 */
	public static function check( mixed $form ): void {
		if ( ! self::isOn( $form ) && ! self::wasSigned() ) {
			return;
		}

		$token = self::postedToken();

		if ( '' === $token ) {
			self::reject( __( 'Please complete the security check.', 'tomorrow-forms' ) );

			return;
		}

		if ( ! TurnstileVerifier::passes( $token, self::secretKey() ) ) {
			self::reject( __( 'The security check failed. Please try again.', 'tomorrow-forms' ) );
		}
	}

	public static function siteKey(): string {
		return self::option( TurnstileFields::SITE_KEY );
	}

	private static function secretKey(): string {
		return self::option( TurnstileFields::SECRET_KEY );
	}

	private static function hasKeys(): bool {
		return '' !== self::siteKey() && '' !== self::secretKey();
	}

	private static function option( string $field_key ): string {
		$value = get_field( $field_key, self::OPTIONS );

		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * The address WordPress prints for the enqueued module, so forms.js importing it for a late-added form loads it once.
	 */
	private static function moduleUrl(): string {
		return add_query_arg( 'ver', (string) filemtime( Forms::path( self::SCRIPT_PATH ) ), Forms::url( self::SCRIPT_PATH ) );
	}

	private static function isOn( mixed $form ): bool {
		return is_array( $form ) && ! empty( $form[ self::FORM_KEY ] );
	}

	private static function wasSigned(): bool {
		return ! empty( Forms::submission()?->args[ self::SIGNED_ARG ] );
	}

	private static function postedToken(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$token = $_POST[ self::TOKEN_NAME ] ?? '';

		if ( ! is_string( $token ) || strlen( $token ) > self::TOKEN_MAX_LENGTH ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( $token ) );
	}

	private static function reject( string $message ): void {
		Forms::submission()?->addError( $message );
	}
}
