<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\FieldScope;
use Tomorrow\Forms\FieldType;
use Tomorrow\Forms\FormRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The settings screen of an af_form post: its field group, its generated key and its emails.
 */
final class FormSettings {

	const POST_TYPE = 'af_form';

	const KEY_META = 'form_key';

	const KEY_PREFIX = 'form_';

	const EMAILS_FIELD = 'field_form_emails';

	const SETTINGS_FILTER = 'af/form/settings_fields';

	public static function init(): void {
		add_action( 'acf/init', [ self::class, 'registerFields' ] );
		add_action( 'save_post_' . self::POST_TYPE, [ self::class, 'addFormKey' ] );
		add_filter( 'add_post_metadata', [ self::class, 'keepFormKey' ], 10, 3 );
		add_filter( 'af/form/from_post', [ self::class, 'loadEmails' ], 10, 2 );

		add_action( 'edit_form_after_title', [ self::class, 'showKey' ] );
		add_filter( 'acf/prepare_field/key=field_form_shortcode_message', [ self::class, 'showShortcode' ] );
		add_filter( 'acf/prepare_field/key=field_form_email_recipient_field', [ self::class, 'recipientChoices' ] );
		add_filter( 'acf/prepare_field/key=field_form_create_entries', [ self::class, 'linkEntries' ] );

		MergeTagMenu::init();
		FieldsBox::init();
		Hint::init();
		UnsupportedNotice::init();
	}

	public static function registerFields(): void {
		$group = apply_filters( self::SETTINGS_FILTER, SettingsFields::group() );

		if ( is_array( $group['fields'] ?? null ) ) {
			$group['fields'] = Hint::forNarrow( $group['fields'] );
		}

		acf_add_local_field_group( $group );
	}

	public static function addFormKey( int $post_id ): void {
		if ( metadata_exists( 'post', $post_id, self::KEY_META ) ) {
			return;
		}

		add_post_meta( $post_id, self::KEY_META, uniqid( self::KEY_PREFIX ), true );
	}

	/**
	 * Stops post duplicators giving a form a second key.
	 */
	public static function keepFormKey( ?bool $check, int $post_id, string $meta_key ): ?bool {
		if ( self::KEY_META !== $meta_key || self::POST_TYPE !== get_post_type( $post_id ) ) {
			return $check;
		}

		return metadata_exists( 'post', $post_id, self::KEY_META ) ? false : $check;
	}

	public static function loadEmails( array $form, object $post ): array {
		$emails = get_field( self::EMAILS_FIELD, $post->ID );

		if ( is_array( $emails ) && $emails ) {
			$form['emails'] = $emails;
		}

		return $form;
	}

	public static function showShortcode( array $field ): array {
		$form_key = self::currentKey();

		if ( '' === $form_key ) {
			$field['message'] = esc_html__( 'Save the form to get its shortcode.', 'tomorrow-forms' );

			return $field;
		}

		$field['message'] = sprintf(
			'<span class="af-shortcode"><code>%s</code><button type="button" class="button af-copy" data-copied="%s">%s</button></span>',
			esc_html( sprintf( '[tomorrow_form form="%s"]', $form_key ) ),
			esc_attr__( 'Copied!', 'tomorrow-forms' ),
			esc_html__( 'Copy', 'tomorrow-forms' )
		);

		return $field;
	}

	/**
	 * Print the form key under the title, where Advanced Forms showed it.
	 */
	public static function showKey(): void {
		$form_key = self::currentKey();

		if ( '' === $form_key ) {
			return;
		}

		printf( '<p class="af-form-key"><strong>%s</strong> %s</p>', esc_html__( 'Form key:', 'tomorrow-forms' ), esc_html( $form_key ) );
	}

	public static function recipientChoices( array $field ): array {
		$form_key = self::currentKey();

		if ( '' === $form_key ) {
			return $field;
		}

		$field['choices'] = [];

		foreach ( array_filter( FormRepository::fields( $form_key, FieldScope::Stringable ), self::canHoldAddress( ... ) ) as $form_field ) {
			$field['choices'][ $form_field['key'] ] = $form_field['label'];
		}

		return $field;
	}

	private static function canHoldAddress( array $form_field ): bool {
		return FieldType::of( (string) $form_field['type'] )?->takesInput() ?? true;
	}

	public static function linkEntries( array $field ): array {
		$form_key = self::currentKey();

		if ( '' === $form_key ) {
			return $field;
		}

		$field['instructions'] .= sprintf(
			' <a href="%s">%s</a>',
			esc_url( EntriesList::url( $form_key ) ),
			esc_html__( 'View entries for this form', 'tomorrow-forms' )
		);

		$export = EntriesExport::url( $form_key );

		if ( '' !== $export ) {
			$field['instructions'] .= sprintf( ' · <a href="%s">%s</a>', esc_url( $export ), esc_html__( 'Export entries as CSV', 'tomorrow-forms' ) );
		}

		return $field;
	}

	/**
	 * The key of the form being edited, or an empty string away from a saved form's edit screen.
	 */
	public static function currentKey(): string {
		$post = get_post();

		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return '';
		}

		return (string) get_post_meta( $post->ID, self::KEY_META, true );
	}
}
