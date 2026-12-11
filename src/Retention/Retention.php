<?php

namespace Tomorrow\Forms\Retention;

use Tomorrow\Forms\Admin\SettingsPage;
use Tomorrow\Forms\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Permanently deletes entries, and the files uploaded with them, once they are older than their form's retention period.
 */
final class Retention {

	const CRON_HOOK = 'tomorrow/forms/expire_entries';

	const EXPIRING_HOOK = 'tomorrow/forms/entry/expiring';

	const EXPIRED_HOOK = 'tomorrow/forms/entries/expired';

	const RECURRENCE = 'daily';

	const BATCH = 200;

	const FOLLOW_UP_DELAY = 60;

	const AFTER_OTHER_TABS = 100;

	public static function init(): void {
		add_filter( SettingsPage::FIELDS_FILTER, [ Fields::class, 'addSiteFields' ], self::AFTER_OTHER_TABS );
		add_filter( 'af/form/settings_fields', [ Fields::class, 'addFormField' ] );
		add_filter( 'acf/prepare_field/key=' . Fields::STATUS, [ Fields::class, 'describeStatus' ] );
		add_filter( 'af/form/from_post', [ self::class, 'load' ], 10, 2 );

		add_action( 'af/form/entry_created', [ EntryFiles::class, 'record' ] );

		add_action( 'init', [ self::class, 'schedule' ] );
		add_action( self::CRON_HOOK, [ self::class, 'run' ] );
	}

	public static function load( array $form, object $post ): array {
		$form[ Period::FORM_KEY ] = Period::parse( get_field( Fields::FORM_DAYS_NAME, $post->ID ) );

		return $form;
	}

	public static function schedule(): void {
		if ( wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}

		wp_schedule_event( time(), self::RECURRENCE, self::CRON_HOOK );
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Delete one batch of expired entries, coming back a minute later while a full batch made progress.
	 */
	public static function run(): void {
		$expired = ExpiredEntries::find( self::BATCH );
		$files   = EntryFiles::deletable( array_keys( $expired ) );
		$deleted = 0;

		foreach ( $expired as $entry_id => $form_key ) {
			$deleted += (int) self::delete( $entry_id, $form_key, $files[ $entry_id ] ?? [] );
		}

		if ( $deleted && count( $expired ) >= self::BATCH ) {
			wp_schedule_single_event( time() + self::FOLLOW_UP_DELAY, self::CRON_HOOK );
		}

		do_action( self::EXPIRED_HOOK, $deleted );
	}

	private static function delete( int $entry_id, string $form_key, array $attachment_ids ): bool {
		if ( PostTypes::ENTRY !== get_post_type( $entry_id ) ) {
			return false;
		}

		do_action( self::EXPIRING_HOOK, $entry_id, $form_key );

		// The entry goes first: when something vetoes its deletion, its files stay with it.
		if ( ! wp_delete_post( $entry_id, true ) ) {
			return false;
		}

		foreach ( $attachment_ids as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}

		return true;
	}
}
