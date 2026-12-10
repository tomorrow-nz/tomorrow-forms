<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores each submission of a form that keeps entries as an af_entry post.
 */
final class Entries {

	const FORM_META = 'entry_form';

	const DATE_META = 'entry_submission_date';

	const DATE_FORMAT = 'Y-m-d H:i:s';

	const STATUS = 'publish';

	const ID_TAG = 'entry_id';

	const SHOULD_CREATE = 'af/form/entry/should_create';

	const INTEGRATION_LOG_META = 'entry_integration_log';

	const OWN_META = [ self::FORM_META, self::DATE_META, Emails::LOG_META, self::INTEGRATION_LOG_META ];

	public static function init(): void {
		add_action( 'af/form/submission', [ self::class, 'create' ], 1, 3 );
		add_action( 'save_post_' . PostTypes::ENTRY, [ self::class, 'titleFromId' ], 10, 2 );

		add_filter( 'af/merge_tags/custom', [ self::class, 'listIdTag' ] );
		add_filter( MergeTags::RESOLVE, [ self::class, 'resolveIdTag' ], 10, 2 );
	}

	public static function create( array $legacy_form, array $fields, array $args ): void {
		$form = Form::fromArray( $legacy_form );

		if ( ! $form?->createEntries || ! self::shouldCreate( $form, $args ) ) {
			return;
		}

		$entry_id = AcfWriter::guarded( fn (): int => self::insert( $form ) );

		if ( ! $entry_id ) {
			Forms::submission()?->addError( __( 'Your submission could not be saved. Please try again.', 'tomorrow-forms' ) );

			return;
		}

		foreach ( array_filter( $fields, self::isStorable( ... ) ) as $field ) {
			AcfWriter::save( $field, $entry_id );
		}

		self::attach( $entry_id );

		Hooks::action( 'af/form/entry_created', $form, $entry_id, $form->toArray() );
	}

	/**
	 * An entry is titled by its ID, including one added by hand in the admin.
	 */
	public static function titleFromId( int $post_id, object $post ): void {
		if ( '' !== (string) $post->post_title ) {
			return;
		}

		wp_update_post( [
			'ID'         => $post_id,
			'post_title' => "#{$post_id}",
		] );
	}

	public static function listIdTag( array $tags ): array {
		$tags[] = [
			'value' => self::ID_TAG,
			'label' => __( 'Entry ID', 'tomorrow-forms' ),
		];

		return $tags;
	}

	public static function resolveIdTag( mixed $output, string $tag ): mixed {
		if ( ! empty( $output ) || self::ID_TAG !== $tag ) {
			return $output;
		}

		return (string) Forms::submission()?->entryId;
	}

	public static function count( string $form_key ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT posts.ID) FROM {$wpdb->posts} posts
			INNER JOIN {$wpdb->postmeta} meta ON meta.post_id = posts.ID
			WHERE posts.post_type = %s AND posts.post_status = %s AND meta.meta_key = %s AND meta.meta_value = %s",
			PostTypes::ENTRY,
			self::STATUS,
			self::FORM_META,
			$form_key
		) );
	}

	public static function forForm( string $form_key ): array {
		return get_posts( [
			'post_type'      => PostTypes::ENTRY,
			'post_status'    => self::STATUS,
			'posts_per_page' => -1,
			'meta_key'       => self::FORM_META,
			'meta_value'     => $form_key,
		] );
	}

	private static function shouldCreate( Form $form, array $args ): bool {
		return (bool) Hooks::postFilter( self::SHOULD_CREATE, $form, true, $form->toArray(), $args );
	}

	/**
	 * Passwords are never kept, and a field named like the entry's own meta would overwrite it.
	 */
	private static function isStorable( array $field ): bool {
		return FieldType::Password->value !== $field['type'] && ! in_array( $field['name'], self::OWN_META, true );
	}

	private static function insert( Form $form ): int {
		$entry_id = (int) wp_insert_post( [
			'post_type'   => PostTypes::ENTRY,
			'post_status' => self::STATUS,
			'post_title'  => '',
		] );

		if ( ! $entry_id ) {
			return 0;
		}

		update_post_meta( $entry_id, self::FORM_META, $form->key );
		update_post_meta( $entry_id, self::DATE_META, gmdate( self::DATE_FORMAT ) );

		return $entry_id;
	}

	private static function attach( int $entry_id ): void {
		$submission = Forms::submission();

		if ( $submission ) {
			$submission->entryId = $entry_id;
		}
	}
}
