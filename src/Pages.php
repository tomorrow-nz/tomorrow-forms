<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Splits a form's fields into the pages its Page fields start, the same way for rendering and for validating one page.
 */
final class Pages {

	const PREVIOUS_FILTER = 'af/form/previous_button_atts';

	const NEXT_FILTER = 'af/form/next_button_atts';

	/**
	 * Each page as its Page field and the keys of the fields on it. Fields before the first Page field are on no page
	 * and a page nothing renders on is left out.
	 */
	public static function of( array $fields ): array {
		$pages   = [];
		$current = null;

		foreach ( $fields as $field ) {
			if ( FieldType::Page->value === $field['type'] ) {
				$current = count( $pages );
				$pages[] = [
					'field' => $field,
					'keys'  => [],
				];

				continue;
			}

			if ( null !== $current && FieldType::supports( (string) $field['type'] ) ) {
				$pages[ $current ]['keys'][] = $field['key'];
			}
		}

		return array_values( array_filter( $pages, fn ( array $page ): bool => (bool) $page['keys'] ) );
	}

	/**
	 * The index of the page each field is on, by field key.
	 */
	public static function indexes( array $pages ): array {
		$indexes = [];

		foreach ( $pages as $index => $page ) {
			$indexes += array_fill_keys( $page['keys'], $index );
		}

		return $indexes;
	}

	/**
	 * The step buttons views/forms/pages.twig prints; the first Page field decides whether they are numbered.
	 */
	public static function steps( array $pages ): array {
		return [
			'label'    => __( 'Form pages', 'tomorrow-forms' ),
			'numbered' => ! empty( $pages[0]['field']['show_numbering'] ),
			'pages'    => array_map(
				fn ( array $page ): array => [
					'key'   => $page['field']['key'],
					'label' => wp_kses_post( (string) ( $page['field']['label'] ?? '' ) ),
				],
				$pages
			),
		];
	}

	/**
	 * The Previous and Next buttons, labelled by the first Page field, or nothing for a form without pages.
	 */
	public static function buttons( array $pages ): array {
		$field = $pages[0]['field'] ?? null;

		if ( null === $field ) {
			return [];
		}

		return [
			'previous'      => self::button( self::PREVIOUS_FILTER, 'af-previous-button', $field ),
			'previous_text' => (string) ( ( $field['previous_text'] ?? '' ) ?: __( 'Previous', 'tomorrow-forms' ) ),
			'next'          => self::button( self::NEXT_FILTER, 'af-next-button', $field ),
			'next_text'     => (string) ( ( $field['next_text'] ?? '' ) ?: __( 'Next', 'tomorrow-forms' ) ),
		];
	}

	/**
	 * Hidden until the form script takes over: without it every page shows and the form submits as one.
	 */
	private static function button( string $filter, string $class, array $field ): array {
		$attributes = (array) apply_filters( $filter, [ 'class' => $class ], $field );

		return Attributes::clean( [
			'type'   => 'button',
			'hidden' => true,
		] + $attributes );
	}
}
