<?php

namespace Tomorrow\Forms\Stats;

use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The forms list's Conversion column: completions as a share of views over the last 30 days.
 */
final class ConversionColumn {

	const COLUMN = 'conversion';

	const AFTER_COLUMN = 'entries';

	const AFTER_FORMS_LIST = 20;

	const PERIOD = Period::Month;

	private static ?array $totals = null;

	public static function init(): void {
		add_filter( 'manage_' . PostTypes::FORM . '_posts_columns', [ self::class, 'addColumn' ], self::AFTER_FORMS_LIST );
		add_action( 'manage_' . PostTypes::FORM . '_posts_custom_column', [ self::class, 'render' ], 10, 2 );
	}

	public static function addColumn( array $columns ): array {
		$position = array_search( self::AFTER_COLUMN, array_keys( $columns ), true );
		$added    = [ self::COLUMN => sprintf( __( 'Conversion (%d days)', 'tomorrow-forms' ), self::PERIOD->value ) ];

		if ( false === $position ) {
			return $columns + $added;
		}

		return array_slice( $columns, 0, $position + 1, true ) + $added + $columns;
	}

	public static function render( string $column, int $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}

		$key         = (string) get_post_meta( $post_id, FormRepository::KEY_META, true );
		$totals      = self::totals();
		$views       = $totals[ Metric::View->value ][ $key ] ?? 0;
		$completions = $totals[ Metric::Completion->value ][ $key ] ?? 0;

		if ( 0 === $views ) {
			printf( '<span aria-hidden="true">–</span><span class="screen-reader-text">%s</span>', esc_html__( 'No views', 'tomorrow-forms' ) );

			return;
		}

		printf(
			'%s<br><span class="description">%s</span>',
			esc_html( number_format_i18n( $completions / $views * 100, 1 ) . '%' ),
			esc_html( sprintf( __( '%1$s of %2$s views', 'tomorrow-forms' ), number_format_i18n( $completions ), number_format_i18n( $views ) ) )
		);
	}

	/**
	 * Views and completions of every form, read once for the whole list.
	 */
	private static function totals(): array {
		self::$totals ??= [
			Metric::View->value       => Table::totals( Metric::View, self::PERIOD ),
			Metric::Completion->value => Table::totals( Metric::Completion, self::PERIOD ),
		];

		return self::$totals;
	}
}
