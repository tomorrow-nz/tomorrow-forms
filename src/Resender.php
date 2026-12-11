<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends an entry's notifications again from its stored values, through the same email path a submission takes.
 */
final class Resender {

	const ALL = 'all';

	const MARK_LENGTH = 8;

	/**
	 * Send one notification, named by its token, or all of them.
	 */
	public static function resend( int $entry_id, string $notification ): ResendOutcome {
		$submission = EntrySubmission::fromEntry( $entry_id );

		if ( ! $submission || ! self::exists( $submission->form, $notification ) ) {
			return ResendOutcome::Unavailable;
		}

		$logged = count( DeliveryLog::rows( $entry_id ) );

		Forms::begin( $submission );

		self::send( $submission, $notification );

		$rows = DeliveryLog::rows( $entry_id );

		return ResendOutcome::of( array_slice( $rows, 0, count( $rows ) - $logged ) );
	}

	/**
	 * The form's switched-on notifications that can be sent again, as name => token.
	 */
	public static function notifications( Form $form ): array {
		$notifications = [];

		foreach ( $form->emails as $index => $email ) {
			$name = (string) ( $email['name'] ?? '' );

			if ( empty( $email['active'] ) || '' === $name ) {
				continue;
			}

			$notifications[ $name ] ??= self::token( $form, (int) $index );
		}

		return $notifications;
	}

	/**
	 * What a Send again button submits: the notification's place in the form and a mark of its name, so a list that was reordered or renamed since the screen loaded is not sent from.
	 */
	public static function token( Form $form, int $index ): string {
		return $index . '-' . substr( md5( (string) ( $form->emails[ $index ]['name'] ?? '' ) ), 0, self::MARK_LENGTH );
	}

	private static function exists( Form $form, string $notification ): bool {
		if ( self::ALL === $notification ) {
			return (bool) $form->emails;
		}

		$index = self::index( $notification );

		return null !== $index && is_array( $form->emails[ $index ] ?? null ) && hash_equals( self::token( $form, $index ), $notification );
	}

	private static function index( string $notification ): ?int {
		$index = strstr( $notification, '-', true );

		return false !== $index && ctype_digit( $index ) ? (int) $index : null;
	}

	private static function send( Submission $submission, string $notification ): void {
		if ( self::ALL === $notification ) {
			Emails::sendAll( $submission );

			return;
		}

		$email = $submission->form->emails[ self::index( $notification ) ];

		do_action( Emails::SEND, $email, $submission->form->toArray(), $submission->fields, $submission->args );
	}
}
