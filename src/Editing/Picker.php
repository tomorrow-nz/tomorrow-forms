<?php

namespace Tomorrow\Forms\Editing;

use Tomorrow\Forms\FieldPresenter;
use Tomorrow\Forms\MergeTags;
use Tomorrow\Forms\Submission;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads a "field picker" setting: one of the form's fields, a fixed choice, or a custom merge tag format.
 */
final class Picker {

	const CUSTOM = 'custom';

	const FIELD_PREFIX = 'field_';

	const EMPTY = [
		'field'  => false,
		'format' => false,
	];

	public static function normalise( mixed $picker ): array {
		if ( ! is_array( $picker ) ) {
			return self::EMPTY;
		}

		return [
			'field'  => is_string( $picker['field'] ?? null ) && '' !== $picker['field'] ? $picker['field'] : false,
			'format' => is_string( $picker['format'] ?? null ) && '' !== $picker['format'] ? $picker['format'] : false,
		];
	}

	/**
	 * The fixed choice or field key picked, or an empty string.
	 */
	public static function choice( mixed $picker ): string {
		return (string) self::normalise( $picker )['field'];
	}

	/**
	 * The key of the form field picked, or an empty string when the setting is not a form field.
	 */
	public static function fieldKey( mixed $picker ): string {
		$choice = self::choice( $picker );

		return str_starts_with( $choice, self::FIELD_PREFIX ) ? $choice : '';
	}

	/**
	 * The picked value as escaped HTML, or null when nothing is picked or the field was not submitted.
	 */
	public static function html( mixed $picker, Submission $submission ): ?string {
		$picker = self::normalise( $picker );

		if ( self::CUSTOM === $picker['field'] ) {
			return MergeTags::resolve( (string) $picker['format'], $submission );
		}

		$field = self::field( $picker, $submission );

		return $field ? FieldPresenter::render( $field ) : null;
	}

	public static function text( mixed $picker, Submission $submission ): ?string {
		$html = self::html( $picker, $submission );

		if ( null === $html ) {
			return null;
		}

		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * The submitted field a setting points at, carrying its raw `_input`.
	 */
	public static function field( mixed $picker, Submission $submission ): ?array {
		$key = self::fieldKey( $picker );

		return '' === $key ? null : $submission->field( $key );
	}
}
