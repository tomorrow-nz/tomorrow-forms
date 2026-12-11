<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The entries list table and edit screen: which form an entry belongs to, and filtering by form.
 */
final class EntriesList {

	const POST_TYPE = 'af_entry';

	const FORM_META = 'entry_form';

	const DATE_META = 'entry_submission_date';

	const QUERY_VAR = 'entry_form';

	const LEADING_COLUMNS = 2;

	const HALF = [ 'width' => '50' ];

	public static function init(): void {
		add_action( 'acf/init', [ self::class, 'registerFields' ] );

		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', [ self::class, 'columns' ] );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', [ self::class, 'renderColumn' ], 10, 2 );
		add_action( 'restrict_manage_posts', [ self::class, 'renderFilter' ] );
		add_action( 'pre_get_posts', [ self::class, 'filterByForm' ] );

		add_filter( 'acf/prepare_field/key=field_entry_form', [ self::class, 'formChoices' ] );
		add_filter( 'acf/prepare_field/key=field_entry_submission_info', [ self::class, 'submissionInfo' ] );

		EntriesSearch::init();
		EntriesExport::init();
		ReadStatus::init();
	}

	/**
	 * The admin URL of the entries list filtered to one form.
	 */
	public static function url( string $form_key ): string {
		$query = [
			'post_type'     => self::POST_TYPE,
			self::QUERY_VAR => rawurlencode( $form_key ),
		];

		return add_query_arg( $query, admin_url( 'edit.php' ) );
	}

	public static function registerFields(): void {
		acf_add_local_field_group(
			[
				'key'                   => 'group_entry_data',
				'title'                 => __( 'Entry data', 'tomorrow-forms' ),
				'fields'                => [
					[
						'key'     => 'field_entry_submission_info',
						'label'   => __( 'Submission info', 'tomorrow-forms' ),
						'name'    => 'entry_submission_info',
						'type'    => 'message',
						'wrapper' => self::HALF,
					],
					[
						'key'     => 'field_entry_form',
						'label'   => __( 'Form', 'tomorrow-forms' ),
						'name'    => self::FORM_META,
						'type'    => 'select',
						'wrapper' => self::HALF,
					],
				],
				'location'              => [
					[
						[
							'param'    => 'post_type',
							'operator' => '==',
							'value'    => self::POST_TYPE,
						],
					],
				],
				'position'              => 'acf_after_title',
				'style'                 => 'default',
				'label_placement'       => 'top',
				'instruction_placement' => 'label',
				'active'                => true,
			]
		);
	}

	public static function columns( array $columns ): array {
		$added = [ 'form' => __( 'Form', 'tomorrow-forms' ) ];

		return array_slice( $columns, 0, self::LEADING_COLUMNS, true ) + $added + $columns;
	}

	public static function renderColumn( string $column, int $post_id ): void {
		if ( 'form' !== $column ) {
			return;
		}

		$form_key = self::entryForm( $post_id );
		$form     = '' === $form_key ? null : FormRepository::find( $form_key );

		if ( ! $form ) {
			echo esc_html( $form_key );

			return;
		}

		$edit_link = $form->postId ? get_edit_post_link( $form->postId ) : null;

		if ( ! $edit_link ) {
			echo esc_html( $form->title );

			return;
		}

		printf( '<a href="%s">%s</a>', esc_url( $edit_link ), esc_html( $form->title ) );
	}

	public static function renderFilter( string $post_type ): void {
		if ( self::POST_TYPE !== $post_type ) {
			return;
		}

		$current = self::requestedForm();

		printf(
			'<label class="screen-reader-text" for="filter-by-form">%s</label>',
			esc_html__( 'Filter by form', 'tomorrow-forms' )
		);

		printf( '<select name="%s" id="filter-by-form">', esc_attr( self::QUERY_VAR ) );
		printf( '<option value="">%s</option>', esc_html__( 'All forms', 'tomorrow-forms' ) );

		foreach ( FormRepository::all() as $form ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $form->key ),
				selected( $current, $form->key, false ),
				esc_html( $form->title )
			);
		}

		echo '</select>';
	}

	public static function filterByForm( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || self::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}

		$form_key = self::requestedForm();

		if ( '' === $form_key ) {
			return;
		}

		$meta_query   = $query->get( 'meta_query' );
		$meta_query   = is_array( $meta_query ) ? $meta_query : [];
		$meta_query[] = self::formClause( $form_key );

		$query->set( 'meta_query', $meta_query );
	}

	/**
	 * The meta query clause that keeps only one form's entries.
	 */
	public static function formClause( string $form_key ): array {
		return [
			'key'     => self::FORM_META,
			'value'   => $form_key,
			'compare' => '=',
		];
	}

	/**
	 * The form key asked for in the list filter, or an empty string unless it is a plain, well-formed key.
	 */
	public static function requestedForm(): string {
		$requested = $_GET[ self::QUERY_VAR ] ?? '';

		if ( ! is_string( $requested ) ) {
			return '';
		}

		$requested = sanitize_text_field( wp_unslash( $requested ) );

		return FormRepository::isKey( $requested ) ? $requested : '';
	}

	public static function formChoices( array $field ): array {
		$entry = self::currentEntry();

		if ( ! $entry ) {
			return $field;
		}

		$field['choices'] = [];

		foreach ( FormRepository::all() as $form ) {
			$field['choices'][ $form->key ] = self::choiceLabel( $form );
		}

		$form_key = self::entryForm( $entry->ID );

		if ( '' === $form_key ) {
			return $field;
		}

		$form = FormRepository::find( $form_key );

		// Keeps the entry attached to a form that no longer exists when the entry is re-saved.
		$field['choices'][ $form_key ] ??= $form ? self::choiceLabel( $form ) : $form_key;

		$edit_link = $form?->postId ? get_edit_post_link( $form->postId ) : null;

		if ( $edit_link ) {
			$field['instructions'] = sprintf( '<a href="%s">%s</a>', esc_url( $edit_link ), esc_html__( 'Edit form', 'tomorrow-forms' ) );
		}

		return $field;
	}

	public static function submissionInfo( array $field ): array {
		$entry = self::currentEntry();

		if ( ! $entry ) {
			return $field;
		}

		$lines     = [ self::infoLine( __( 'Entry ID', 'tomorrow-forms' ), '#' . (int) $entry->ID ) ];
		$submitted = (string) get_post_meta( $entry->ID, self::DATE_META, true );

		if ( '' !== $submitted ) {
			$lines[] = self::infoLine( __( 'Date', 'tomorrow-forms' ), get_date_from_gmt( $submitted, (string) get_option( 'date_format' ) ) );
			$lines[] = self::infoLine( __( 'Time', 'tomorrow-forms' ), get_date_from_gmt( $submitted, (string) get_option( 'time_format' ) ) );
		}

		$field['message'] = implode( '<br>', $lines );

		return $field;
	}

	private static function infoLine( string $label, string $value ): string {
		return sprintf( '<strong>%s:</strong> %s', esc_html( $label ), esc_html( $value ) );
	}

	private static function choiceLabel( Form $form ): string {
		return sprintf( '%s (%s)', $form->title, $form->key );
	}

	private static function entryForm( int $post_id ): string {
		$form_key = get_post_meta( $post_id, self::FORM_META, true );

		return is_string( $form_key ) ? $form_key : '';
	}

	private static function currentEntry(): ?object {
		$post = get_post();

		return $post && self::POST_TYPE === $post->post_type ? $post : null;
	}
}
