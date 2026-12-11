<?php

namespace Tomorrow\Forms\Admin;

use DateTimeImmutable;
use Tomorrow\Forms\Entries;
use Tomorrow\Forms\FieldType;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An entry as a CSV row: a column per field, per group sub-field, and per repeater sub-field with a line per row.
 */
final class EntryCsv {

	const LABEL_SEPARATOR = ': ';

	const ROW_SEPARATOR = "\n";

	const LIST_SEPARATOR = ', ';

	const STORED_DATE = 'Ymd';

	const DATE_FORMAT = 'Y-m-d';

	const DATE_TIME_FORMAT = 'Y-m-d H:i:s';

	const CHOICE_TYPES = [ FieldType::Select, FieldType::Checkbox, FieldType::Radio, FieldType::ButtonGroup ];

	/**
	 * The form's top-level fields that hold a value worth exporting.
	 */
	public static function fields( Form $form ): array {
		return self::exported( FormRepository::fields( $form ) );
	}

	public static function header( array $fields ): array {
		return [ __( 'Entry ID', 'tomorrow-forms' ), __( 'Submitted', 'tomorrow-forms' ), ...self::labels( $fields, '' ) ];
	}

	public static function row( object $entry, array $fields ): array {
		$cells = [ (string) $entry->ID, self::submitted( $entry ) ];

		foreach ( $fields as $field ) {
			array_push( $cells, ...self::cells( $field, self::stored( $entry->ID, $field ) ) );
		}

		return $cells;
	}

	/**
	 * A field added after the entry was saved has nothing stored, and must not export its default as an answer.
	 */
	private static function stored( int $entry_id, array $field ): mixed {
		return metadata_exists( 'post', $entry_id, (string) ( $field['name'] ?? '' ) ) ? acf_get_value( $entry_id, $field ) : null;
	}

	private static function exported( array $fields ): array {
		return array_values( array_filter( $fields, self::isExported( ... ) ) );
	}

	private static function isExported( array $field ): bool {
		$type = FieldType::of( $field['type'] ?? '' );

		return null !== $type && $type->isSubmitted() && FieldType::Password !== $type;
	}

	private static function labels( array $fields, string $prefix ): array {
		$labels = [];

		foreach ( $fields as $field ) {
			$label = $prefix . ( ( $field['label'] ?? '' ) ?: ( $field['name'] ?? '' ) );

			if ( FieldType::nests( $field['type'] ) ) {
				array_push( $labels, ...self::labels( self::subFields( $field ), $label . self::LABEL_SEPARATOR ) );

				continue;
			}

			$labels[] = $label;
		}

		return $labels;
	}

	/**
	 * The cells of one field from its stored value, as many as labels() gives it columns.
	 */
	private static function cells( array $field, mixed $value ): array {
		return match ( FieldType::of( $field['type'] ) ) {
			FieldType::Group    => self::groupCells( $field, $value ),
			FieldType::Repeater => self::repeaterCells( $field, $value ),
			default             => [ self::text( $field, $value ) ],
		};
	}

	private static function groupCells( array $group, mixed $value ): array {
		$cells = [];

		foreach ( self::subFields( $group ) as $field ) {
			array_push( $cells, ...self::cells( $field, self::subValue( $field, $value ) ) );
		}

		return $cells;
	}

	/**
	 * Each sub-field column lists its value from every row on its own line, so the rows line up across columns.
	 */
	private static function repeaterCells( array $repeater, mixed $value ): array {
		$rows  = array_values( array_filter( is_array( $value ) ? $value : [], 'is_array' ) );
		$cells = [];

		foreach ( self::subFields( $repeater ) as $field ) {
			$row_cells = array_map( fn ( array $row ): array => self::cells( $field, self::subValue( $field, $row ) ), $rows );
			$width     = count( self::labels( [ $field ], '' ) );

			for ( $column = 0; $column < $width; $column++ ) {
				$cells[] = $rows ? implode( self::ROW_SEPARATOR, array_column( $row_cells, $column ) ) : '';
			}
		}

		return $cells;
	}

	private static function subFields( array $field ): array {
		return self::exported( (array) ( $field['sub_fields'] ?? [] ) );
	}

	/**
	 * ACF loads a group or row keyed by sub-field key; a value saved some other way may be keyed by name.
	 */
	private static function subValue( array $field, mixed $values ): mixed {
		if ( ! is_array( $values ) ) {
			return null;
		}

		return $values[ $field['key'] ] ?? $values[ $field['name'] ?? '' ] ?? null;
	}

	private static function text( array $field, mixed $value ): string {
		if ( null === $value || false === $value ) {
			return '';
		}

		$type = FieldType::of( $field['type'] );

		if ( in_array( $type, self::CHOICE_TYPES, true ) ) {
			return self::choices( $field, $value );
		}

		return match ( $type ) {
			FieldType::TrueFalse  => self::toggle( $field, $value ),
			FieldType::File,
			FieldType::Image      => self::fileUrl( $value ),
			FieldType::DatePicker => self::date( $value ),
			FieldType::Calculated,
			FieldType::Custom     => self::plain( self::join( $value ) ),
			default               => self::join( $value ),
		};
	}

	private static function choices( array $field, mixed $value ): string {
		$choices = (array) ( $field['choices'] ?? [] );
		$labels  = array_map(
			fn ( mixed $choice ): string => is_scalar( $choice ) ? (string) ( $choices[ $choice ] ?? $choice ) : '',
			is_array( $value ) ? $value : [ $value ]
		);

		return implode( self::LIST_SEPARATOR, array_filter( $labels, 'strlen' ) );
	}

	private static function toggle( array $field, mixed $value ): string {
		if ( '' === $value ) {
			return '';
		}

		if ( $value ) {
			return ( $field['ui_on_text'] ?? '' ) ?: __( 'Yes', 'tomorrow-forms' );
		}

		return ( $field['ui_off_text'] ?? '' ) ?: __( 'No', 'tomorrow-forms' );
	}

	private static function fileUrl( mixed $value ): string {
		if ( is_array( $value ) ) {
			return (string) ( $value['url'] ?? '' );
		}

		if ( is_numeric( $value ) ) {
			return (string) wp_get_attachment_url( (int) $value );
		}

		return is_string( $value ) ? $value : '';
	}

	private static function date( mixed $value ): string {
		$value = self::join( $value );
		$date  = DateTimeImmutable::createFromFormat( '!' . self::STORED_DATE, $value );

		return $date && $date->format( self::STORED_DATE ) === $value ? $date->format( self::DATE_FORMAT ) : $value;
	}

	private static function plain( string $html ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
	}

	private static function join( mixed $value ): string {
		if ( ! is_array( $value ) ) {
			return is_scalar( $value ) ? (string) $value : '';
		}

		return implode( self::LIST_SEPARATOR, array_filter( array_map( self::join( ... ), $value ), 'strlen' ) );
	}

	/**
	 * When the entry was submitted, in the site's timezone.
	 */
	private static function submitted( object $entry ): string {
		$submitted = (string) get_post_meta( $entry->ID, Entries::DATE_META, true );

		if ( '' === $submitted ) {
			return (string) $entry->post_date;
		}

		return get_date_from_gmt( $submitted, self::DATE_TIME_FORMAT );
	}
}
