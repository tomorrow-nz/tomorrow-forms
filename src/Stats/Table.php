<?php

namespace Tomorrow\Forms\Stats;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The stats table: one counter per form, day, metric and subject (a page index or a field key). Nothing about visitors.
 */
final class Table {

	const NAME = 'tomorrow_forms_stats';

	const SCHEMA_VERSION = '1';

	const VERSION_OPTION = 'tomorrow_forms_stats_schema';

	const DAY_FORMAT = 'Y-m-d';

	const KEY_LENGTH = 100;

	/**
	 * Create or upgrade the table once the stored schema version is behind this one.
	 */
	public static function upgrade(): void {
		if ( self::SCHEMA_VERSION === get_option( self::VERSION_OPTION ) ) {
			return;
		}

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		dbDelta( self::schema() );
		update_option( self::VERSION_OPTION, self::SCHEMA_VERSION, true );
	}

	/**
	 * Add one to today's counter for each subject.
	 */
	public static function add( string $form_key, Metric $metric, array $subjects = [ '' ] ): void {
		global $wpdb;

		$subjects = array_values( array_unique( array_filter( $subjects, self::fits( ... ) ) ) );

		if ( ! $subjects ) {
			return;
		}

		$day    = wp_date( self::DAY_FORMAT );
		$rows   = implode( ', ', array_fill( 0, count( $subjects ), '(%s, %s, %s, %s, 1)' ) );
		$values = [];

		foreach ( $subjects as $subject ) {
			array_push( $values, $form_key, $day, $metric->value, $subject );
		}

		$wpdb->query( $wpdb->prepare(
			'INSERT INTO ' . self::name() . " (form_key, day, metric, subject, total) VALUES {$rows} ON DUPLICATE KEY UPDATE total = total + 1",
			...$values
		) );
	}

	/**
	 * One form's counters for the longest period, each summed into a column per period.
	 */
	public static function forForm( string $form_key ): array {
		global $wpdb;

		$periods = Period::cases();
		$sums    = array_map( fn ( Period $period ): string => "SUM( IF( day >= %s, total, 0 ) ) AS {$period->column()}", $periods );
		$since   = array_map( fn ( Period $period ): string => $period->since(), $periods );

		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT metric, subject, ' . implode( ', ', $sums ) . ' FROM ' . self::name() . ' WHERE form_key = %s AND day >= %s GROUP BY metric, subject',
			...[ ...$since, $form_key, Period::Quarter->since() ]
		), ARRAY_A );

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Every form's total of one metric over a period, by form key.
	 */
	public static function totals( Metric $metric, Period $period ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT form_key, SUM( total ) AS total FROM ' . self::name() . ' WHERE metric = %s AND day >= %s GROUP BY form_key',
			$metric->value,
			$period->since()
		), ARRAY_A );

		return is_array( $rows ) ? array_map( intval( ... ), array_column( $rows, 'total', 'form_key' ) ) : [];
	}

	public static function forget( string $form_key ): void {
		global $wpdb;

		$wpdb->delete( self::name(), [ 'form_key' => $form_key ], [ '%s' ] );
	}

	private static function name(): string {
		global $wpdb;

		return $wpdb->prefix . self::NAME;
	}

	private static function fits( mixed $subject ): bool {
		return is_string( $subject ) && strlen( $subject ) <= self::KEY_LENGTH;
	}

	private static function schema(): string {
		global $wpdb;

		$table   = self::name();
		$length  = self::KEY_LENGTH;
		$charset = $wpdb->get_charset_collate();

		return "CREATE TABLE {$table} (
			form_key varchar({$length}) NOT NULL,
			day date NOT NULL,
			metric varchar(20) NOT NULL,
			subject varchar({$length}) NOT NULL DEFAULT '',
			total bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (form_key,day,metric,subject),
			KEY day (day)
		) {$charset};";
	}
}
