<?php

namespace Tomorrow\Forms\Integrations;

use Tomorrow\Forms\FieldType;
use Tomorrow\Forms\Groups;
use Tomorrow\Forms\Repeaters;
use Tomorrow\Forms\Submission;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The JSON a webhook is sent for a submission: its form, entry, time, page and values by field name.
 */
final class WebhookPayload {

	const STORED_DATE = '/^(\d{4})(\d{2})(\d{2})$/';

	public static function build( Submission $submission ): array {
		return [
			'form'         => [
				'key'   => $submission->form->key,
				'title' => $submission->form->title,
			],
			'entry_id'     => $submission->entryId,
			'submitted_at' => gmdate( DATE_ATOM ),
			'page_url'     => self::withoutQuery( $submission->originUrl ),
			'fields'       => self::values( $submission->fields ),
		];
	}

	/**
	 * A page address can carry a personal token in its query, which a receiver and its logs have no need of.
	 */
	private static function withoutQuery( string $url ): string {
		return (string) strtok( $url, '?#' );
	}

	/**
	 * Values by field name, an empty set kept as a JSON object; passwords are never sent.
	 */
	private static function values( array $fields ): array|object {
		$values = [];

		foreach ( $fields as $field ) {
			$type = FieldType::of( (string) ( $field['type'] ?? '' ) );

			if ( ! $type?->isSubmitted() || FieldType::Password === $type ) {
				continue;
			}

			$values[ (string) ( ( $field['name'] ?? '' ) ?: $field['key'] ) ] = self::value( $field, $type );
		}

		return $values ?: (object) [];
	}

	private static function value( array $field, FieldType $type ): mixed {
		$input = $field['_input'] ?? '';

		return match ( $type ) {
			FieldType::Group      => self::values( Groups::submitted( $field ) ),
			FieldType::Repeater   => array_map( self::values( ... ), Repeaters::submitted( $field ) ),
			FieldType::File,
			FieldType::Image      => self::fileUrl( $input ),
			FieldType::TrueFalse  => (bool) $input,
			FieldType::Checkbox   => self::list( $input ),
			FieldType::Select     => empty( $field['multiple'] ) ? $input : self::list( $input ),
			FieldType::Number,
			FieldType::Range      => is_numeric( $input ) ? $input + 0 : null,
			FieldType::DatePicker => self::date( $input ),
			default               => $input,
		};
	}

	private static function fileUrl( mixed $attachment_id ): ?string {
		$url = is_numeric( $attachment_id ) && $attachment_id > 0 ? wp_get_attachment_url( (int) $attachment_id ) : false;

		return is_string( $url ) && '' !== $url ? $url : null;
	}

	private static function list( mixed $input ): array {
		return is_array( $input ) ? array_values( $input ) : [];
	}

	/**
	 * A date in ISO 8601 form rather than the Ymd ACF stores.
	 */
	private static function date( mixed $input ): string {
		$date = is_scalar( $input ) ? (string) $input : '';

		return (string) preg_replace( self::STORED_DATE, '$1-$2-$3', $date );
	}
}
