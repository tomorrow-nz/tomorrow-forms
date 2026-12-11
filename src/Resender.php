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

	/**
	 * Send one notification, by its index in the form's Emails repeater, or all of them.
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
	 * The form's switched-on notifications that can be sent again, as name => index.
	 */
	public static function notifications( Form $form ): array {
		$notifications = [];

		foreach ( $form->emails as $index => $email ) {
			$name = (string) ( $email['name'] ?? '' );

			if ( empty( $email['active'] ) || '' === $name ) {
				continue;
			}

			$notifications[ $name ] ??= $index;
		}

		return $notifications;
	}

	private static function exists( Form $form, string $notification ): bool {
		if ( self::ALL === $notification ) {
			return (bool) $form->emails;
		}

		return ctype_digit( $notification ) && is_array( $form->emails[ (int) $notification ] ?? null );
	}

	private static function send( Submission $submission, string $notification ): void {
		if ( self::ALL === $notification ) {
			Emails::sendAll( $submission );

			return;
		}

		$email = $submission->form->emails[ (int) $notification ];

		do_action( Emails::SEND, $email, $submission->form->toArray(), $submission->fields, $submission->args );
	}
}
