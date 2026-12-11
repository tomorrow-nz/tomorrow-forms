<?php

namespace Tomorrow\Forms\Retention;

use Tomorrow\Forms\Admin\Hint;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The retention period on the Privacy tab of Forms → Settings and on each form's Entries tab.
 */
final class Fields {

	const TAB = 'field_af_privacy_tab';

	const SITE_DAYS = 'field_af_entry_retention_days';

	const STATUS = 'field_af_entry_retention_status';

	const FORM_DAYS = 'field_form_entry_retention_days';

	const FORM_DAYS_NAME = 'form_entry_retention_days';

	const ENTRIES_TAB = 'field_form_entries_tab';

	const TAB_TYPE = 'tab';

	/**
	 * Add the Privacy tab after every other tab of the Forms settings page.
	 */
	public static function addSiteFields( mixed $field_group ): mixed {
		if ( ! is_array( $field_group ) ) {
			return $field_group;
		}

		$fields = is_array( $field_group['fields'] ?? null ) ? $field_group['fields'] : [];

		$field_group['fields'] = [ ...$fields, ...self::siteFields() ];

		return $field_group;
	}

	/**
	 * Add the form's own period at the end of its Entries tab.
	 */
	public static function addFormField( mixed $field_group ): mixed {
		if ( ! is_array( $field_group ) ) {
			return $field_group;
		}

		$fields = is_array( $field_group['fields'] ?? null ) ? array_values( $field_group['fields'] ) : [];

		array_splice( $fields, self::endOfEntriesTab( $fields ), 0, [ self::formField() ] );

		$field_group['fields'] = $fields;

		return $field_group;
	}

	/**
	 * Fill the read-only status line with what the saved period means right now.
	 */
	public static function describeStatus( mixed $field ): mixed {
		if ( ! is_array( $field ) ) {
			return $field;
		}

		$field['message'] = esc_html( self::dueLine() ) . '<br>' . esc_html( self::nextRunLine() );

		return $field;
	}

	private static function dueLine(): string {
		$count = ExpiredEntries::count();

		if ( ! $count ) {
			return __( 'No entries are older than their retention period.', 'tomorrow-forms' );
		}

		return sprintf(
			_n( '%s entry is older than its retention period.', '%s entries are older than their retention period.', $count, 'tomorrow-forms' ),
			number_format_i18n( $count )
		);
	}

	private static function nextRunLine(): string {
		$next = wp_next_scheduled( Retention::CRON_HOOK );

		if ( ! $next ) {
			return __( 'The clean-up is not scheduled yet.', 'tomorrow-forms' );
		}

		return sprintf( __( 'Next clean-up: %s.', 'tomorrow-forms' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next ) );
	}

	private static function endOfEntriesTab( array $fields ): int {
		$in_tab = false;

		foreach ( $fields as $index => $field ) {
			$is_tab = self::TAB_TYPE === ( $field['type'] ?? '' );

			if ( $in_tab && $is_tab ) {
				return $index;
			}

			$in_tab = $in_tab || self::ENTRIES_TAB === ( $field['key'] ?? '' );
		}

		return count( $fields );
	}

	private static function siteFields(): array {
		return [
			[
				'key'       => self::TAB,
				'label'     => __( 'Privacy', 'tomorrow-forms' ),
				'name'      => '',
				'type'      => self::TAB_TYPE,
				'placement' => 'left',
			],
			[
				'key'          => self::SITE_DAYS,
				'label'        => __( 'Delete entries after', 'tomorrow-forms' ),
				'name'         => Period::SITE_FIELD,
				'type'         => 'number',
				'instructions' => __( 'Leave blank or 0 to keep entries forever.', 'tomorrow-forms' ),
				Hint::KEY      => __( 'Entries older than this are deleted permanently, together with the files uploaded with them unless a file is also used elsewhere on the site. Deleted entries cannot be recovered. A form can set its own period on its Entries tab.', 'tomorrow-forms' ),
				'min'          => 0,
				'step'         => 1,
				'append'       => __( 'days', 'tomorrow-forms' ),
			],
			[
				'key'       => self::STATUS,
				'label'     => __( 'Clean-up', 'tomorrow-forms' ),
				'name'      => 'af_entry_retention_status',
				'type'      => 'message',
				'new_lines' => '',
			],
		];
	}

	private static function formField(): array {
		return [
			'key'          => self::FORM_DAYS,
			'label'        => __( "Keep this form's entries for", 'tomorrow-forms' ),
			'name'         => self::FORM_DAYS_NAME,
			'type'         => 'number',
			'instructions' => __( 'Leave blank to use the site setting, or enter 0 to keep them forever.', 'tomorrow-forms' ),
			Hint::KEY      => __( 'The site setting is under Forms → Settings → Privacy. Older entries and the files uploaded with them are deleted permanently.', 'tomorrow-forms' ),
			'min'          => 0,
			'step'         => 1,
			'append'       => __( 'days', 'tomorrow-forms' ),
		];
	}
}
