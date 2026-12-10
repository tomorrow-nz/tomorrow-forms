<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\Entries;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The forms list table: key, field count and entry count for each form.
 */
final class FormsList {

	const POST_TYPE = 'af_form';

	const LEADING_COLUMNS = 2;

	public static function init(): void {
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', [ self::class, 'columns' ] );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', [ self::class, 'renderColumn' ], 10, 2 );
		add_filter( 'disable_months_dropdown', [ self::class, 'hideMonths' ], 10, 2 );
	}

	public static function columns( array $columns ): array {
		unset( $columns['date'] );

		$added = [
			'key'     => __( 'Key', 'tomorrow-forms' ),
			'fields'  => __( 'Fields', 'tomorrow-forms' ),
			'entries' => __( 'Entries', 'tomorrow-forms' ),
		];

		return array_slice( $columns, 0, self::LEADING_COLUMNS, true ) + $added + $columns;
	}

	public static function renderColumn( string $column, int $post_id ): void {
		if ( ! in_array( $column, [ 'key', 'fields', 'entries' ], true ) ) {
			return;
		}

		$form = FormRepository::find( $post_id );

		if ( ! $form ) {
			return;
		}

		echo match ( $column ) {
			'key'     => esc_html( $form->key ),
			'fields'  => count( FormRepository::fields( $form ) ),
			'entries' => self::entriesLink( $form ),
		};
	}

	public static function hideMonths( bool $disabled, string $post_type ): bool {
		return self::POST_TYPE === $post_type ? true : $disabled;
	}

	private static function entriesLink( Form $form ): string {
		return sprintf(
			'<a href="%s">%d</a>',
			esc_url( EntriesList::url( $form->key ) ),
			Entries::count( $form->key )
		);
	}
}
