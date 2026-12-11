<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Export CSV button on the entries list: streams one form's entries matching the list's filters.
 */
final class EntriesExport {

	const BUTTON = 'af_export';

	const FORMAT = 'csv';

	const BULK_NONCE = 'bulk-posts';

	const BATCH = 200;

	const ANY_STATUS = 'any';

	const FILE_DATE = 'Y-m-d';

	const HTTP_FORBIDDEN = 403;

	const HTTP_BAD_REQUEST = 400;

	public static function init(): void {
		add_action( 'manage_posts_extra_tablenav', [ self::class, 'renderButton' ] );
		add_action( 'load-edit.php', [ self::class, 'maybeExport' ] );
		add_filter( 'post_row_actions', [ self::class, 'rowAction' ], 10, 2 );
	}

	/**
	 * The button submits the list's own filter form, so the export gets the filters as they are set.
	 */
	public static function renderButton( string $which ): void {
		if ( 'top' !== $which || ! self::onList() || ! self::canExport() ) {
			return;
		}

		printf(
			'<div class="alignleft actions"><button type="submit" name="%s" value="%s" class="button" title="%s">%s</button></div>',
			esc_attr( self::BUTTON ),
			esc_attr( self::FORMAT ),
			esc_attr__( 'Download the entries matching these filters for the chosen form', 'tomorrow-forms' ),
			esc_html__( 'Export CSV', 'tomorrow-forms' )
		);
	}

	/**
	 * The address that downloads every entry of a form, or an empty string for someone who may not export.
	 */
	public static function url( string $form_key ): string {
		if ( ! self::canExport() ) {
			return '';
		}

		return add_query_arg(
			[
				self::BUTTON => self::FORMAT,
				'_wpnonce'   => wp_create_nonce( self::BULK_NONCE ),
			],
			EntriesList::url( $form_key )
		);
	}

	/**
	 * Offer the export beside each form in the forms list.
	 */
	public static function rowAction( array $actions, object $post ): array {
		$form_key = PostTypes::FORM === $post->post_type ? (string) get_post_meta( $post->ID, FormRepository::KEY_META, true ) : '';
		$url      = '' === $form_key ? '' : self::url( $form_key );

		if ( '' !== $url ) {
			$actions[ self::BUTTON ] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Export entries', 'tomorrow-forms' ) );
		}

		return $actions;
	}

	public static function maybeExport(): void {
		if ( self::FORMAT !== ( $_GET[ self::BUTTON ] ?? '' ) || ! self::onList() ) {
			return;
		}

		self::send( self::requestedForm() );

		exit;
	}

	/**
	 * Check the request and find the form to export, stopping with a message when either fails.
	 */
	public static function requestedForm(): Form {
		check_admin_referer( self::BULK_NONCE );

		if ( ! self::canExport() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to export entries.', 'tomorrow-forms' ), '', [ 'response' => self::HTTP_FORBIDDEN ] );
		}

		$form_key = EntriesList::requestedForm();
		$form     = '' === $form_key ? null : FormRepository::findStored( $form_key );

		if ( ! $form ) {
			wp_die(
				esc_html__( 'Choose a form to export: each form has its own columns.', 'tomorrow-forms' ),
				'',
				[
					'response'  => self::HTTP_BAD_REQUEST,
					'back_link' => true,
				]
			);
		}

		return $form;
	}

	/**
	 * Write the header and every matching entry, a batch at a time so a large export never sits in memory.
	 */
	public static function write( $stream, Form $form, array $query ): void {
		$fields = EntryCsv::fields( $form );
		$page   = 1;

		Csv::start( $stream );
		Csv::write( $stream, EntryCsv::header( $fields ) );

		do {
			$entries = get_posts( [ 'paged' => $page++ ] + $query );

			foreach ( array_filter( $entries, self::mayRead( ... ) ) as $entry ) {
				Csv::write( $stream, EntryCsv::row( $entry, $fields ) );
			}

			self::forget( $entries );
		} while ( self::BATCH === count( $entries ) );
	}

	/**
	 * The entries query matching the list's form, search, month, status and read filters.
	 */
	public static function query( Form $form ): array {
		$meta_query = [ EntriesList::formClause( $form->key ) ];
		$state      = ReadState::requested();

		if ( $state ) {
			$meta_query[] = $state->clause();
		}

		return [
			'post_type'              => PostTypes::ENTRY,
			'post_status'            => self::requestedStatus(),
			's'                      => self::requestedText( 's' ),
			'm'                      => preg_replace( '/\D/', '', self::requestedText( 'm' ) ),
			'meta_query'             => $meta_query,
			'orderby'                => [
				'date' => 'DESC',
				'ID'   => 'DESC',
			],
			'posts_per_page'         => self::BATCH,
			'suppress_filters'       => false,
			'update_post_term_cache' => false,
		];
	}

	private static function send( Form $form ): void {
		self::discardBuffers();

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . self::filename( $form ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		$stream = fopen( 'php://output', 'w' );

		self::write( $stream, $form, self::query( $form ) );

		fclose( $stream );
	}

	private static function mayRead( object $entry ): bool {
		return current_user_can( 'read_post', $entry->ID );
	}

	private static function filename( Form $form ): string {
		$name = sanitize_title( $form->title ) ?: $form->key;

		return sanitize_file_name( "{$name}-entries-" . wp_date( self::FILE_DATE ) . '.csv' );
	}

	/**
	 * Drop each batch from the object and ACF value caches once written.
	 */
	private static function forget( array $entries ): void {
		foreach ( $entries as $entry ) {
			wp_cache_delete( $entry->ID, 'posts' );
			wp_cache_delete( $entry->ID, 'post_meta' );
		}

		$values = function_exists( 'acf_get_store' ) ? acf_get_store( 'values' ) : null;

		if ( $values ) {
			$values->reset();
		}
	}

	private static function discardBuffers(): void {
		while ( ob_get_level() > 0 ) {
			if ( ! ob_end_clean() ) {
				return;
			}
		}
	}

	private static function requestedStatus(): string {
		$status = sanitize_key( self::requestedText( 'post_status' ) );

		return '' !== $status && in_array( $status, get_post_stati(), true ) ? $status : self::ANY_STATUS;
	}

	private static function requestedText( string $name ): string {
		$value = $_GET[ $name ] ?? '';

		return is_string( $value ) ? sanitize_text_field( wp_unslash( $value ) ) : '';
	}

	/**
	 * Exporting hands over every entry at once, so it takes the right to edit other people's entries.
	 */
	private static function canExport(): bool {
		$type = get_post_type_object( PostTypes::ENTRY );

		return $type && current_user_can( $type->cap->edit_others_posts );
	}

	private static function onList(): bool {
		return ReadStatus::LIST_SCREEN === ( get_current_screen()?->id ?? '' );
	}
}
