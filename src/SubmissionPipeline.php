<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Takes posted values through verification, validation, upload storage and the af/ submission hooks.
 */
final class SubmissionPipeline {

	const VERIFY_HOOK = 'tomorrow/forms/verify';

	const BEFORE_HOOK = 'af/form/before_submission';

	const SUBMISSION_HOOK = 'af/form/submission';

	/**
	 * Process a post for the allow-listed fields; the returned submission reports failure through failed().
	 */
	public static function run( Form $form, array $args, array $fields, array $posted, array $files = [], string $origin = '' ): Submission {
		$uploads    = Uploads::collect( $fields, $files );
		$submission = SubmissionFactory::create( $form, $args, $fields, $posted, $uploads, $origin );
		$uploads    = self::forSubmitted( $uploads, $submission );

		// Begun before validation because theme validators read values through af_get_field().
		Forms::begin( $submission );

		Calculated::apply( $submission );

		// Before validation and upload storage, which look up accounts and write to the media library.
		self::fire( self::VERIFY_HOOK, $submission );

		if ( $submission->failed() ) {
			return $submission;
		}

		Validator::validate( $submission, $uploads );

		if ( $submission->failed() ) {
			return $submission;
		}

		$stored = self::storeUploads( $submission, $uploads );

		if ( ! $submission->failed() ) {
			self::fire( self::BEFORE_HOOK, $submission );
		}

		if ( $submission->failed() ) {
			Uploads::discard( $stored );

			return $submission;
		}

		HookRedirect::watch( $submission );
		self::fire( self::SUBMISSION_HOOK, $submission );
		$submission->redirect = HookRedirect::release();

		// A handler that could not save (the entry, an edited post) fails the submission: no notifications go out.
		if ( $submission->failed() ) {
			Uploads::discard( $stored );

			return $submission;
		}

		AfterResponse::queue( $submission );

		return $submission;
	}

	/**
	 * A submission of what has been filled in so far, with its calculated values but nothing validated or saved.
	 */
	public static function draft( Form $form, array $args, array $fields, array $posted ): Submission {
		$submission = SubmissionFactory::create( $form, $args, $fields, $posted );

		Forms::begin( $submission );

		Calculated::apply( $submission );

		return $submission;
	}

	private static function forSubmitted( array $uploads, Submission $submission ): array {
		return array_intersect_key( $uploads, array_column( $submission->fields, null, 'key' ) );
	}

	private static function storeUploads( Submission $submission, array $uploads ): array {
		$stored = [];

		foreach ( $submission->fields as $index => $field ) {
			$upload = $uploads[ $field['key'] ] ?? null;

			if ( null === $upload ) {
				continue;
			}

			$attachment_id = Uploads::store( $upload );

			if ( null === $attachment_id ) {
				$submission->addFieldError( $field['key'], __( 'The file could not be saved. Please try again.', 'tomorrow-forms' ) );

				continue;
			}

			$stored[]                     = $attachment_id;
			$submission->fields[ $index ] = SubmissionFactory::withValue( $field, $attachment_id, $submission->form, $submission->args );
		}

		return $stored;
	}

	private static function fire( string $hook, Submission $submission ): void {
		Hooks::action( $hook, $submission->form, $submission->form->toArray(), $submission->fields, $submission->args );
	}
}
