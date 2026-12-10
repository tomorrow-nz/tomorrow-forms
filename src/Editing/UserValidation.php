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

	private static function checkEmail( array $settings, Target $target, Submission $submission ): void {
		$field_key = Picker::fieldKey( $settings['email'] ?? null );
		$email     = (string) UserWriter::email( $settings, $submission );

		if ( '' === $field_key || isset( $submission->fieldErrors[ $field_key ] ) || ! $submission->field( $field_key ) ) {
			return;
		}

		if ( ! is_email( $email ) ) {
			self::requireEmail( $email, $target, $submission, $field_key );

			return;
		}

		$owner = (int) email_exists( $email );

		if ( $owner && $owner !== $target->id ) {
			$submission->addFieldError( $field_key, __( 'This email has already been used', 'tomorrow-forms' ) );
		}
	}

	/**
	 * A new account needs an email; an existing one keeps its own when the field is left blank.
	 */
	private static function requireEmail( string $email, Target $target, Submission $submission, string $field_key ): void {
		if ( '' === $email && $target->exists() ) {
			return;
		}

		$submission->addFieldError( $field_key, __( 'Please enter a valid email address', 'tomorrow-forms' ) );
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
