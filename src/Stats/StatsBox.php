<?php

namespace Tomorrow\Forms\Stats;

use Tomorrow\Forms\Admin\FormSettings;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Pages;
use Tomorrow\Forms\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Stats box on a form's edit screen: views, starts, completions, the page funnel and the fields that fail most.
 */
final class StatsBox {

	const ID = 'af-stats';

	const PERIOD_INPUT = 'af_stats_period';

	const SHOWN_FIRST = Period::Month;

	const FULL_BAR = 100;

	public static function init(): void {
		add_action( 'add_meta_boxes_' . PostTypes::FORM, [ self::class, 'add' ] );
	}

	public static function add(): void {
		if ( '' === FormSettings::currentKey() ) {
			return;
		}

		add_meta_box( self::ID, __( 'Stats', 'tomorrow-forms' ), [ self::class, 'render' ], PostTypes::FORM, 'normal', 'low' );
	}

	public static function render(): void {
		echo self::html( FormSettings::currentKey() );
	}

	private static function html( string $form_key ): string {
		$rows   = Table::forForm( $form_key );
		$pages  = self::pageLabels( $form_key );
		$panels = array_map( fn ( Period $period ): string => self::panel( Report::from( $rows, $period ), $period, $pages ), Period::cases() );

		return sprintf(
			'<div class="af-stats">%s%s<p class="description">%s</p></div>',
			self::periodPicker(),
			implode( '', $panels ),
			esc_html__( 'Daily totals only: no cookies, IP addresses or other visitor details are stored. Visits from people who can edit forms are not counted.', 'tomorrow-forms' )
		);
	}

	private static function periodPicker(): string {
		$options = array_map( self::periodOption( ... ), Period::cases() );

		return sprintf(
			'<fieldset class="af-stats-periods"><legend class="screen-reader-text">%s</legend>%s</fieldset>',
			esc_html__( 'Period', 'tomorrow-forms' ),
			implode( '', $options )
		);
	}

	private static function periodOption( Period $period ): string {
		return sprintf(
			'<label><input type="radio" name="%s" value="%d"%s> <span>%s</span></label>',
			esc_attr( self::PERIOD_INPUT ),
			$period->value,
			self::SHOWN_FIRST === $period ? ' checked' : '',
			esc_html( $period->label() )
		);
	}

	private static function panel( Report $report, Period $period, array $pages ): string {
		$content = $report->isEmpty()
			? sprintf( '<p>%s</p>', esc_html__( 'Nothing counted in this period yet.', 'tomorrow-forms' ) )
			: self::summary( $report ) . self::funnel( $report, $pages ) . self::failures( $report );

		return sprintf(
			'<section class="af-stats-panel" data-period="%d" aria-label="%s">%s</section>',
			$period->value,
			esc_attr( $period->label() ),
			$content
		);
	}

	private static function summary( Report $report ): string {
		$figures = [
			__( 'Views', 'tomorrow-forms' )       => self::number( $report->views ),
			__( 'Starts', 'tomorrow-forms' )      => self::number( $report->starts ),
			__( 'Completions', 'tomorrow-forms' ) => self::number( $report->completions ),
			__( 'Conversion', 'tomorrow-forms' )  => self::percent( $report->conversion() ),
		];

		$items = array_map(
			fn ( string $label, string $value ): string => sprintf( '<div><dt>%s</dt><dd>%s</dd></div>', esc_html( $label ), esc_html( $value ) ),
			array_keys( $figures ),
			$figures
		);

		return '<dl class="af-stats-summary">' . implode( '', $items ) . '</dl>';
	}

	/**
	 * Views, starts, each later page of a multi-page form, then completions, each as a share of the views.
	 */
	private static function funnel( Report $report, array $pages ): string {
		$steps = [ __( 'Viewed', 'tomorrow-forms' ) => $report->views, __( 'Started', 'tomorrow-forms' ) => $report->starts ];

		foreach ( array_slice( $pages, 1, null, true ) as $index => $label ) {
			$steps[ sprintf( __( 'Reached page %1$d: %2$s', 'tomorrow-forms' ), $index + 1, $label ) ] = (int) ( $report->pages[ $index ] ?? 0 );
		}

		$steps[ __( 'Completed', 'tomorrow-forms' ) ] = $report->completions;

		$rows = array_map(
			fn ( string $label, int $count ): string => self::funnelRow( $label, $count, $report->share( $count ) ),
			array_keys( $steps ),
			$steps
		);

		return self::table(
			__( 'Funnel', 'tomorrow-forms' ),
			[ __( 'Step', 'tomorrow-forms' ), __( 'Visitors', 'tomorrow-forms' ), __( 'Of views', 'tomorrow-forms' ) ],
			implode( '', $rows )
		);
	}

	private static function funnelRow( string $label, int $count, ?float $share ): string {
		return sprintf(
			'<tr><th scope="row">%s</th><td>%s</td><td><span class="af-stats-share"><span class="af-stats-track" aria-hidden="true"><span class="af-stats-bar" style="width: %s%%"></span></span><span>%s</span></span></td></tr>',
			esc_html( $label ),
			esc_html( self::number( $count ) ),
			esc_attr( (string) round( min( self::FULL_BAR, $share ?? 0 ), 1 ) ),
			esc_html( self::percent( $share ) )
		);
	}

	private static function failures( Report $report ): string {
		if ( ! $report->failures ) {
			return sprintf( '<p>%s</p>', esc_html__( 'No field failed validation in this period.', 'tomorrow-forms' ) );
		}

		$rows = array_map(
			fn ( int|string $key, int $count ): string => sprintf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html( self::fieldLabel( (string) $key ) ), esc_html( self::number( $count ) ) ),
			array_keys( $report->failures ),
			$report->failures
		);

		return self::table(
			__( 'Fields that fail validation most', 'tomorrow-forms' ),
			[ __( 'Field', 'tomorrow-forms' ), __( 'Failures', 'tomorrow-forms' ) ],
			implode( '', $rows )
		);
	}

	private static function table( string $caption, array $headings, string $rows ): string {
		$cells = array_map( fn ( string $heading ): string => sprintf( '<th scope="col">%s</th>', esc_html( $heading ) ), $headings );

		return sprintf(
			'<table class="widefat striped af-stats-table"><caption>%s</caption><thead><tr>%s</tr></thead><tbody>%s</tbody></table>',
			esc_html( $caption ),
			implode( '', $cells ),
			$rows
		);
	}

	/**
	 * Each page's label by its index, for a form of more than one page.
	 */
	private static function pageLabels( string $form_key ): array {
		$pages = Pages::of( FormRepository::fields( $form_key ) );

		if ( count( $pages ) < 2 ) {
			return [];
		}

		return array_map( fn ( array $page ): string => wp_strip_all_tags( (string) ( $page['field']['label'] ?? '' ) ), $pages );
	}

	private static function fieldLabel( string $key ): string {
		$field = acf_get_field( $key );
		$label = is_array( $field ) ? wp_strip_all_tags( (string) ( $field['label'] ?? '' ) ) : '';

		return '' === $label ? $key : $label;
	}

	private static function number( int $count ): string {
		return number_format_i18n( $count );
	}

	private static function percent( ?float $share ): string {
		return null === $share ? '–' : number_format_i18n( $share, 1 ) . '%';
	}
}
