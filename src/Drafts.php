<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets a form keep the visitor's unsent answers in their own browser, so a reload does not lose them.
 */
final class Drafts {

	const FORM_KEY = 'save_progress';

	const FIELD_NAME = 'form_save_progress';

	const FIELD_KEY = 'field_form_save_progress';

	const DISPLAY_TAB = 'field_form_display_tab';

	const DAYS_FILTER = 'tomorrow/forms/draft_days';

	const DEFAULT_DAYS = 14;

	const SCRIPT_HANDLE = 'tomorrow-forms-drafts';

	const SCRIPT_PATH = 'assets/drafts.js';

	const SCOPE_LENGTH = 12;

	public static function init(): void {
		add_filter( 'af/form/settings_fields', [ self::class, 'addFormField' ] );
		add_filter( 'af/form/from_post', [ self::class, 'load' ], 10, 2 );
		add_filter( 'af/form/attributes', [ self::class, 'addAttributes' ], 10, 3 );
		add_action( 'af/form/enqueue', [ self::class, 'enqueue' ] );
	}

	/**
	 * Add the toggle at the end of the form's Display tab.
	 */
	public static function addFormField( mixed $field_group ): mixed {
		if ( ! is_array( $field_group ) ) {
			return $field_group;
		}

		$fields = is_array( $field_group['fields'] ?? null ) ? array_values( $field_group['fields'] ) : [];

		array_splice( $fields, self::endOfDisplayTab( $fields ), 0, [ self::formField() ] );

		$field_group['fields'] = $fields;

		return $field_group;
	}

	public static function load( array $form, object $post ): array {
		$form[ self::FORM_KEY ] = (bool) get_field( self::FIELD_NAME, $post->ID );

		return $form;
	}

	/**
	 * The form attributes the script reads to keep and restore a draft.
	 */
	public static function addAttributes( mixed $attributes, mixed $form, mixed $args = [] ): mixed {
		if ( ! is_array( $attributes ) || ! self::isOn( $form ) ) {
			return $attributes;
		}

		$attributes['data-drafts-module'] = self::moduleUrl();
		$attributes['data-draft-days']    = (string) self::days( $form );
		$attributes['data-draft-scope']   = self::scope( is_array( $args ) ? $args : [] );
		$attributes['data-draft-labels']  = [
			'restored'  => __( 'We restored what you had entered.', 'tomorrow-forms' ),
			'startOver' => __( 'Start over', 'tomorrow-forms' ),
		];

		return $attributes;
	}

	/**
	 * Keeps one person's draft, or the draft of one edited post or user, from filling the form for another.
	 */
	private static function scope( array $args ): string {
		$target = array_map( fn ( string $name ): string => is_scalar( $args[ $name ] ?? null ) ? (string) $args[ $name ] : '', [ 'post', 'user' ] );

		return substr( md5( implode( '|', [ get_current_user_id(), ...$target ] ) ), 0, self::SCOPE_LENGTH );
	}

	public static function enqueue( mixed $form ): void {
		if ( ! self::isOn( $form ) ) {
			return;
		}

		wp_enqueue_script_module( self::SCRIPT_HANDLE, Forms::url( self::SCRIPT_PATH ), [], self::version() );
	}

	private static function isOn( mixed $form ): bool {
		return is_array( $form ) && ! empty( $form[ self::FORM_KEY ] );
	}

	private static function days( array $form ): int {
		return max( 1, (int) apply_filters( self::DAYS_FILTER, self::DEFAULT_DAYS, $form ) );
	}

	/**
	 * The address WordPress prints for the enqueued module, so forms.js importing it loads it once.
	 */
	private static function moduleUrl(): string {
		return add_query_arg( 'ver', self::version(), Forms::url( self::SCRIPT_PATH ) );
	}

	private static function version(): string {
		return (string) filemtime( Forms::path( self::SCRIPT_PATH ) );
	}

	private static function endOfDisplayTab( array $fields ): int {
		$in_display = false;

		foreach ( $fields as $index => $field ) {
			if ( $in_display && 'tab' === ( $field['type'] ?? '' ) ) {
				return $index;
			}

			$in_display = $in_display || self::DISPLAY_TAB === ( $field['key'] ?? '' );
		}

		return count( $fields );
	}

	private static function formField(): array {
		return [
			'key'           => self::FIELD_KEY,
			'label'         => __( 'Save progress in the visitor\'s browser', 'tomorrow-forms' ),
			'name'          => self::FIELD_NAME,
			'type'          => 'true_false',
			'instructions'  => sprintf( __( 'Keeps what a visitor has entered on their own device for up to %d days, so a reload or a closed tab does not lose it. Nothing is sent until they submit, and files and passwords are never kept.', 'tomorrow-forms' ), self::DEFAULT_DAYS ),
			'default_value' => 0,
			'ui'            => 1,
		];
	}
}
