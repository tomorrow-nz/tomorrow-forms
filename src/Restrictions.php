<?php

namespace Tomorrow\Forms;

use DateTimeImmutable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Closes a form to visitors by entry limit, login or schedule, showing a message in its place.
 */
final class Restrictions {

	const HOOK = 'af/form/restriction';

	public static function init(): void {
		add_filter( self::HOOK, [ self::class, 'limitEntries' ], 10, 2 );
		add_filter( self::HOOK, [ self::class, 'requireLogin' ], 10, 2 );
		add_filter( self::HOOK, [ self::class, 'keepSchedule' ], 10, 2 );

		add_filter( 'af/form/from_post', [ self::class, 'load' ], 10, 2 );
	}

	/**
	 * The message to show instead of the form, or null when the form is open.
	 */
	public static function message( Form $form, array $args ): ?string {
		$restriction = Hooks::filter( self::HOOK, $form, false, $form->toArray(), $args );

		return $restriction ? (string) $restriction : null;
	}

	public static function limitEntries( mixed $restriction, array $form ): mixed {
		$limit = $form['restrictions']['entries'] ?? false;

		if ( $restriction || ! $limit ) {
			return $restriction;
		}

		if ( Entries::count( $form['key'] ) < (int) ( $limit['max_entries'] ?? 0 ) ) {
			return false;
		}

		return self::text( $limit['message'] ?? '' );
	}

	public static function requireLogin( mixed $restriction, array $form ): mixed {
		$login = $form['restrictions']['user'] ?? false;

		if ( $restriction || ! $login || is_user_logged_in() ) {
			return $restriction;
		}

		return self::text( $login['message'] ?? '' );
	}

	public static function keepSchedule( mixed $restriction, array $form ): mixed {
		$schedule = $form['restrictions']['schedule'] ?? false;

		if ( $restriction || ! $schedule ) {
			return $restriction;
		}

		$now = current_datetime();

		if ( self::isBefore( $now, $schedule['start'] ?? '' ) ) {
			return self::text( $schedule['message_before'] ?? '' );
		}

		if ( self::isBefore( $schedule['end'] ?? '', $now ) ) {
			return self::text( $schedule['message_after'] ?? '' );
		}

		return false;
	}

	/**
	 * Read the restriction settings saved on a form post into its legacy array.
	 */
	public static function load( array $form, object $post ): array {
		$form['restrictions'] = [
			'entries'  => self::entriesLimit( $post->ID ),
			'user'     => self::loginRule( $post->ID ),
			'schedule' => self::schedule( $post->ID ),
		];

		return $form;
	}

	private static function entriesLimit( int $post_id ): array|false {
		if ( ! get_field( 'form_restrict_entries', $post_id ) ) {
			return false;
		}

		return [
			'max_entries' => get_field( 'form_max_entries', $post_id ),
			'message'     => get_field( 'form_entry_restriction_message', $post_id ),
		];
	}

	private static function loginRule( int $post_id ): array|false {
		if ( ! get_field( 'form_require_login', $post_id ) ) {
			return false;
		}

		return [ 'message' => get_field( 'form_login_restriction_message', $post_id ) ];
	}

	private static function schedule( int $post_id ): array|false {
		if ( ! get_field( 'form_schedule_form', $post_id ) ) {
			return false;
		}

		return [
			'start'          => get_field( 'form_schedule_start', $post_id ),
			'end'            => get_field( 'form_schedule_end', $post_id ),
			'message_before' => get_field( 'form_before_schedule_message', $post_id ),
			'message_after'  => get_field( 'form_after_schedule_message', $post_id ),
		];
	}

	/**
	 * Compares two moments, each a DateTimeImmutable or a site-local date string; a blank one never bounds the other.
	 */
	private static function isBefore( DateTimeImmutable|string|null $earlier, DateTimeImmutable|string|null $later ): bool {
		$earlier = self::moment( $earlier );
		$later   = self::moment( $later );

		return $earlier && $later && $earlier < $later;
	}

	private static function moment( DateTimeImmutable|string|null $time ): ?DateTimeImmutable {
		if ( $time instanceof DateTimeImmutable ) {
			return $time;
		}

		if ( ! $time ) {
			return null;
		}

		return date_create_immutable( $time, wp_timezone() ) ?: null;
	}

	/**
	 * A restriction with no message saved must still close the form.
	 */
	private static function text( mixed $message ): string {
		return trim( (string) $message ) ?: __( 'This form is not available.', 'tomorrow-forms' );
	}
}
