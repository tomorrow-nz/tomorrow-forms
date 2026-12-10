<?php

namespace Tomorrow\Forms\Editing;

use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Submission;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rejects a submission whose email or username already belongs to another account.
 */
final class UserValidation {

	public static function emailNeeded(): string {
		return __( 'An account needs a valid email address.', 'tomorrow-forms' );
	}

	public static function validate( mixed $form, mixed $args = [] ): void {
		$submission = Forms::submission();
		$settings   = is_array( $form ) ? Config::user( $form ) : null;
		$target     = Target::fromArg( ( (array) $args )['user'] ?? null );

		if ( ! $submission || ! $settings || $target->isNone() ) {
			return;
		}

		self::checkEmail( $settings, $target, $submission );

		if ( $target->creates() ) {
			self::checkUsername( $settings, $submission );
		}
	}

	/**
	 * A new account's email is checked wherever it comes from; without a submitted field to mark, the form takes the error.
	 */
	private static function checkEmail( array $settings, Target $target, Submission $submission ): void {
		$field_key = Picker::fieldKey( $settings['email'] ?? null );
		$field_key = $submission->field( $field_key ) ? $field_key : '';

		if ( isset( $submission->fieldErrors[ $field_key ] ) || ( '' === $field_key && $target->exists() ) ) {
			return;
		}

		$error = self::emailError( (string) UserWriter::email( $settings, $submission ), $target, $field_key );

		if ( null === $error ) {
			return;
		}

		if ( '' === $field_key ) {
			$submission->addError( $error );

			return;
		}

		$submission->addFieldError( $field_key, $error );
	}

	/**
	 * A new account needs an email; an existing one keeps its own when the field is left blank.
	 */
	private static function emailError( string $email, Target $target, string $field_key ): ?string {
		if ( '' === $email && $target->exists() ) {
			return null;
		}

		if ( ! is_email( $email ) ) {
			return '' === $field_key ? self::emailNeeded() : __( 'Please enter a valid email address', 'tomorrow-forms' );
		}

		$owner = (int) email_exists( $email );

		return $owner && $owner !== $target->id ? __( 'This email has already been used', 'tomorrow-forms' ) : null;
	}

	private static function checkUsername( array $settings, Submission $submission ): void {
		$picker    = $settings['username'] ?? null;
		$same      = UserWriter::SAME_AS_EMAIL === Picker::choice( $picker );
		$field_key = Picker::fieldKey( $same ? $settings['email'] ?? null : $picker );
		$username  = (string) UserWriter::username( $settings, $submission );

		if ( '' === $field_key || '' === $username || isset( $submission->fieldErrors[ $field_key ] ) ) {
			return;
		}

		if ( username_exists( $username ) ) {
			$submission->addFieldError( $field_key, __( 'This username has already been used', 'tomorrow-forms' ) );
		}
	}
}
