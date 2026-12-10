<?php

namespace Tomorrow\Forms\Editing;

use Tomorrow\Forms\Form;
use Tomorrow\Forms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets a form create or update a post or a user, as the "Editing" tab of Advanced Forms Pro did.
 */
final class Editing {

	const LATE = 20;

	const EARLY = 1;

	public static function init(): void {
		add_filter( 'af/form/valid_form', [ Config::class, 'defaults' ] );
		add_filter( 'af/form/from_post', [ Config::class, 'load' ], self::LATE, 2 );

		add_filter( 'af/form/args', [ TargetResolver::class, 'resolve' ], 10, 2 );
		add_filter( 'af/form/restriction', [ Access::class, 'restrict' ], 10, 3 );
		add_filter( 'af/field/prefill_value', [ Prefill::class, 'fill' ], 10, 4 );

		add_action( 'af/form/validate', [ UserValidation::class, 'validate' ], 10, 2 );
		add_action( 'af/form/before_submission', [ Access::class, 'guard' ], self::EARLY, 3 );
		add_action( 'af/form/submission', [ self::class, 'save' ], 10, 3 );

		add_filter( 'af/merge_tags/custom', [ Results::class, 'tags' ], 10, 2 );
		add_filter( 'af/merge_tags/resolve', [ Results::class, 'resolveTag' ], 10, 2 );
		add_filter( 'tomorrow/forms/submission_array', [ Results::class, 'expose' ], 10, 2 );

		add_filter( 'af/form/settings_fields', [ Fields::class, 'add' ] );
		add_action( 'acf/include_field_types', [ self::class, 'registerPicker' ] );

		Choices::init();
	}

	/**
	 * The user is saved first so a post_data filter can make them the author of the post.
	 */
	public static function save( mixed $form, mixed $fields = [], mixed $args = [] ): void {
		$submission = Forms::submission();
		$form       = is_array( $form ) ? Form::fromArray( $form ) : null;

		if ( ! $submission || ! $form ) {
			return;
		}

		UserWriter::write( $form, (array) $args, $submission );

		if ( $submission->failed() ) {
			return;
		}

		PostWriter::write( $form, (array) $args, $submission );
	}

	public static function registerPicker(): void {
		acf_register_field_type( FieldPicker::class );
	}
}
