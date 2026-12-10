<?php

namespace Tomorrow\Forms\Editing;

use Tomorrow\Forms\AcfWriter;
use Tomorrow\Forms\FieldType;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Hooks;
use Tomorrow\Forms\Submission;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates or updates the post a submission edits, re-checking the visitor's right to do so.
 */
final class PostWriter {

	const DATA_HOOK = 'af/form/editing/post_data';

	const CREATED_HOOK = 'af/form/editing/post_created';

	const UPDATED_HOOK = 'af/form/editing/post_updated';

	const BLANK_CONTENT = ' ';

	public static function write( Form $form, array $args, Submission $submission ): void {
		$legacy   = $form->toArray();
		$settings = Config::post( $legacy );
		$target   = Target::fromArg( $args['post'] ?? null );

		if ( ! $settings || empty( $settings['post_type'] ) ) {
			return;
		}

		$denial = match ( $target->kind ) {
			TargetKind::None     => Access::unresolved(),
			TargetKind::Existing => Access::postDenial( $legacy, $target->id ),
			TargetKind::Create   => null,
		};

		if ( null !== $denial ) {
			$submission->addError( $denial );

			return;
		}

		$data    = Hooks::filter( self::DATA_HOOK, $form, self::data( $settings, $target, $submission ), $legacy, $args );
		$post_id = self::save( self::pinned( (array) $data, $settings, $target ), $target );
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post ) {
			$submission->addError( __( 'Your submission could not be saved. Please try again.', 'tomorrow-forms' ) );

			return;
		}

		CustomFields::save( $settings, $post->ID, $submission );
		Results::record( $submission, Results::POST, $post->ID );

		Hooks::action( $target->creates() ? self::CREATED_HOOK : self::UPDATED_HOOK, $form, $post, $legacy, $args );
	}

	private static function data( array $settings, Target $target, Submission $submission ): array {
		$data    = [ 'post_type' => $settings['post_type'] ];
		$title   = Picker::text( $settings['post_title'] ?? null, $submission );
		$content = self::content( $settings['post_content'] ?? null, $submission );

		if ( null !== $title ) {
			$data['post_title'] = sanitize_text_field( $title );
		}

		if ( null !== $content ) {
			$data['post_content'] = wp_kses_post( $content );
		}

		if ( $target->exists() ) {
			return $data + [ 'ID' => $target->id ];
		}

		return $data + [
			'post_content' => self::BLANK_CONTENT,
			'post_status'  => ( $settings['post_status'] ?? '' ) ?: Config::DEFAULT_STATUS,
		];
	}

	/**
	 * A picked text field is stored as typed so it reads back unchanged when the post is edited again.
	 */
	private static function content( mixed $picker, Submission $submission ): ?string {
		$field = Picker::field( $picker, $submission );
		$input = $field['_input'] ?? null;

		if ( FieldType::Password->value === ( $field['type'] ?? '' ) ) {
			return null;
		}

		return is_string( $input ) ? $input : Picker::html( $picker, $submission );
	}

	/**
	 * Whatever a post_data filter returned, an update keeps its target and type and a new post gets the form's type.
	 */
	private static function pinned( array $data, array $settings, Target $target ): array {
		unset( $data['ID'], $data['post_type'], $data['import_id'] );

		if ( $target->exists() ) {
			return [ 'ID' => $target->id ] + $data;
		}

		return [ 'post_type' => $settings['post_type'] ] + $data;
	}

	private static function save( array $data, Target $target ): int {
		$data    = wp_slash( $data );
		$post_id = AcfWriter::guarded( fn() => $target->creates() ? wp_insert_post( $data, true ) : wp_update_post( $data, true ) );

		return is_wp_error( $post_id ) ? 0 : (int) $post_id;
	}
}
