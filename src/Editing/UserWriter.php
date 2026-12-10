<?php

namespace Tomorrow\Forms\Editing;

use Tomorrow\Forms\AcfWriter;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Hooks;
use Tomorrow\Forms\Submission;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates or updates the user a submission edits, re-checking the visitor's right to do so.
 */
final class UserWriter {

	const DATA_HOOK = 'af/form/editing/user_data';

	const CREATED_HOOK = 'af/form/editing/user_created';

	const UPDATED_HOOK = 'af/form/editing/user_updated';

	const SAME_AS_EMAIL = 'same_as_email';

	const GENERATE = 'generate';

	const NOTIFY = 'both';

	public static function write( Form $form, array $args, Submission $submission ): void {
		$legacy   = $form->toArray();
		$settings = Config::user( $legacy );
		$target   = Target::fromArg( $args['user'] ?? null );

		if ( ! $settings ) {
			return;
		}

		$denial = match ( $target->kind ) {
			TargetKind::None     => Access::unresolved(),
			TargetKind::Existing => Access::userDenial( $target->id ),
			TargetKind::Create   => null,
		};

		if ( null !== $denial ) {
			$submission->addError( $denial );

			return;
		}

		$data   = self::data( $settings, $target, $submission );
		$data   = self::pinned( (array) Hooks::filter( self::DATA_HOOK, $form, $data, $legacy, $args ), $target );
		$denial = $target->creates() ? self::creationDenial( $data, $legacy ) : null;

		if ( null !== $denial ) {
			$submission->addError( $denial );

			return;
		}

		$user_id = self::save( $data, $target );
		$user    = $user_id ? get_userdata( $user_id ) : null;

		if ( ! $user ) {
			$submission->addError( __( 'The account could not be saved. Please try again.', 'tomorrow-forms' ) );

			return;
		}

		CustomFields::save( $settings, Prefill::USER_PREFIX . $user->ID, $submission, self::unsavedKeys( $settings, $submission ) );
		Results::record( $submission, Results::USER, $user->ID );

		Hooks::action( $target->creates() ? self::CREATED_HOOK : self::UPDATED_HOOK, $form, $user, $legacy, $args );
	}

	/**
	 * Tell a new user about their account, once everything the submission saves has been saved.
	 */
	public static function notify( Form $form, array $args, Submission $submission ): void {
		$settings = Config::user( $form->toArray() );
		$user_id  = self::created( $args, $submission );

		if ( ! $user_id || empty( $settings['send_notification'] ) ) {
			return;
		}

		wp_new_user_notification( $user_id, null, self::NOTIFY );
	}

	/**
	 * Remove the account a submission created when a later save failed, so the visitor can submit again.
	 */
	public static function discard( array $args, Submission $submission ): void {
		$user_id = self::created( $args, $submission );

		if ( ! $user_id ) {
			return;
		}

		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		wp_delete_user( $user_id );
		Results::forget( $submission, Results::USER );
	}

	/**
	 * The email a submission gives the user, or null when the form does not take one from a field.
	 */
	public static function email( array $settings, Submission $submission ): ?string {
		return Picker::text( $settings['email'] ?? null, $submission );
	}

	public static function username( array $settings, Submission $submission ): ?string {
		if ( self::SAME_AS_EMAIL === Picker::choice( $settings['username'] ?? null ) ) {
			return self::email( $settings, $submission );
		}

		return Picker::text( $settings['username'] ?? null, $submission );
	}

	private static function created( array $args, Submission $submission ): int {
		return Target::fromArg( $args['user'] ?? null )->creates() ? (int) Results::userId( $submission ) : 0;
	}

	private static function unsavedKeys( array $settings, Submission $submission ): array {
		$protected = array_filter( $submission->fields, fn( array $field ): bool => UserMeta::isProtected( (string) $field['name'] ) );

		return [ Picker::fieldKey( $settings['password'] ?? null ), ...array_column( $protected, 'key' ) ];
	}

	private static function creationDenial( array $data, array $legacy ): ?string {
		if ( ! is_email( (string) ( $data['user_email'] ?? '' ) ) ) {
			return UserValidation::emailNeeded();
		}

		return Access::roleDenial( (string) ( $data['role'] ?? '' ), $legacy );
	}

	private static function data( array $settings, Target $target, Submission $submission ): array {
		$data  = self::names( $settings, $submission );
		$email = self::email( $settings, $submission );

		if ( $target->exists() ) {
			return $data + ( $email && Picker::fieldKey( $settings['email'] ?? null ) ? [ 'user_email' => $email ] : [] );
		}

		return $data + array_filter( [
			'user_email' => $email,
			'user_login' => self::username( $settings, $submission ),
		] ) + [
			'user_pass' => self::password( $settings, $submission ),
			'role'      => Access::role( $settings ),
		];
	}

	private static function names( array $settings, Submission $submission ): array {
		return array_filter( [
			'first_name' => Picker::text( $settings['first_name'] ?? null, $submission ),
			'last_name'  => Picker::text( $settings['last_name'] ?? null, $submission ),
		] );
	}

	private static function password( array $settings, Submission $submission ): string {
		$input = PasswordField::input( $settings, $submission );

		return '' === $input ? wp_generate_password() : $input;
	}

	/**
	 * Whatever a user_data filter returned, an update keeps its target and cannot hand out a role.
	 */
	private static function pinned( array $data, Target $target ): array {
		unset( $data['ID'] );

		if ( $target->creates() ) {
			return $data;
		}

		if ( ! Access::mayGrant( (string) ( $data['role'] ?? '' ) ) ) {
			unset( $data['role'] );
		}

		return [ 'ID' => $target->id ] + $data;
	}

	/**
	 * WordPress unslashes every value but the password, which it hashes as given.
	 */
	private static function save( array $data, Target $target ): int {
		$data    = array_replace( wp_slash( $data ), array_intersect_key( $data, [ 'user_pass' => '' ] ) );
		$user_id = AcfWriter::guarded( fn() => $target->creates() ? wp_insert_user( $data ) : wp_update_user( $data ) );

		return is_wp_error( $user_id ) ? 0 : (int) $user_id;
	}
}
