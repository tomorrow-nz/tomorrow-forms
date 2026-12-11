<?php

namespace Tomorrow\Forms;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends a form's notification emails once the visitor has their response.
 */
final class Emails {

	const AFTER_RESPONSE = 'tomorrow/forms/after_response';

	const SEND = 'af/emails/send_form_email';

	const LOG_META = 'entry_email_log';

	const CONTENT_TYPE = 'text/html; charset=UTF-8';

	const STYLES = 'body{font-family:sans-serif}'
		. 'table{border-collapse:collapse;max-width:500px;text-align:left;width:100%}'
		. 'th,td{border:1px solid #ccc}'
		. 'th{background-color:#fafafa;padding:10px}'
		. 'td{padding:15px 20px}';

	private static string $failure = '';

	public static function init(): void {
		add_action( self::AFTER_RESPONSE, [ self::class, 'sendAll' ] );
		add_action( self::SEND, [ self::class, 'send' ], 10, 4 );
		add_action( 'wp_mail_failed', [ self::class, 'noteFailure' ] );
	}

	public static function sendAll( Submission $submission ): void {
		foreach ( $submission->form->emails as $email ) {
			do_action( self::SEND, $email, $submission->form->toArray(), $submission->fields, $submission->args );
		}
	}

	public static function send( array $email, array $legacy_form, array $fields, array $args ): void {
		$form = Form::fromArray( $legacy_form );

		if ( ! $form || empty( $email['active'] ) ) {
			return;
		}

		if ( ! EmailRules::allow( $email, $form, $fields ) ) {
			return;
		}

		$recipients = self::recipients( $email, $form, $fields );

		if ( ! $recipients ) {
			return;
		}

		$subject     = self::subject( $email, $form, $fields );
		$content     = self::content( $email, $form, $fields, $args, $subject );
		$headers     = self::headers( $email, $form, $fields, $args );
		$attachments = (array) Hooks::filter( 'af/form/email/attachments', $form, [], $email, $legacy_form, $fields );

		Hooks::action( 'af/email/before_send', $form, $email, $legacy_form );

		foreach ( $recipients as $recipient ) {
			self::$failure = '';

			$sent = (bool) wp_mail( $recipient, $subject, $content, $headers, $attachments );

			self::record( $email, $form, $recipient, $subject, $sent );
		}

		Hooks::action( 'af/email/after_send', $form, $email, $legacy_form );
	}

	public static function noteFailure( WP_Error $error ): void {
		self::$failure = $error->get_error_message();
	}

	private static function recipients( array $email, Form $form, array $fields ): array {
		$recipient = Hooks::filter( 'af/form/email/recipient', $form, self::configured( $email, $fields ), $email, $form->toArray(), $fields );

		if ( false === $recipient ) {
			return [];
		}

		if ( ! is_array( $recipient ) ) {
			$recipient = [ self::oneLine( MergeTags::resolveWith( (string) $recipient, $fields, self::mailbox( ... ) ) ) ];
		}

		return array_values( array_unique( array_filter( $recipient ) ) );
	}

	private static function configured( array $email, array $fields ): string {
		$type = $email['recipient_type'] ?? '';

		if ( 'custom' === $type ) {
			return (string) ( $email['recipient_custom'] ?? '' );
		}

		if ( 'field' !== $type ) {
			return '';
		}

		foreach ( $fields as $field ) {
			if ( $field['key'] === ( $email['recipient_field'] ?? '' ) && is_string( $field['_input'] ?? null ) ) {
				return self::mailbox( $field['_input'] );
			}
		}

		return '';
	}

	/**
	 * A visitor's value fills one address slot: exactly one valid mailbox, or nothing.
	 */
	private static function mailbox( string $value ): string {
		$address = self::plain( $value );

		return is_email( $address ) ? $address : '';
	}

	private static function subject( array $email, Form $form, array $fields ): string {
		$subject = Hooks::filter( 'af/form/email/subject', $form, (string) ( $email['subject'] ?? '' ), $email, $form->toArray(), $fields );

		return self::plain( MergeTags::resolveWith( (string) $subject, $fields ) );
	}

	private static function content( array $email, Form $form, array $fields, array $args, string $subject ): string {
		$content = apply_filters( 'the_content', (string) ( $email['content'] ?? '' ) );
		$content = Hooks::filter( 'af/form/email/content', $form, $content, $email, $form->toArray(), $fields );
		$content = MergeTags::resolveWith( (string) $content, $fields );

		if ( ! Hooks::filter( 'af/form/email/use_template', $form, true, $email, $form->toArray(), $args ) ) {
			return $content;
		}

		$styles = Hooks::filter( 'af/form/email/styles', $form, self::STYLES, $email, $form->toArray() );

		return sprintf(
			'<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>%s</title><style>%s</style></head><body>%s</body></html>',
			esc_html( $subject ),
			$styles,
			$content
		);
	}

	private static function headers( array $email, Form $form, array $fields, array $args ): array {
		$content_type = Hooks::filter( 'af/form/email/content_type', $form, self::CONTENT_TYPE, $email, $form->toArray(), $args );
		$headers      = [ "Content-type: {$content_type}" ];
		$from         = self::oneLine( MergeTags::resolveWith( (string) ( $email['from'] ?? '' ), $fields ) );

		$reply_to     = self::oneLine( MergeTags::resolveWith( (string) ( $email['reply_to'] ?? '' ), $fields ) );

		if ( '' !== $from ) {
			$headers[] = "From: {$from}";
		}

		if ( '' !== $reply_to ) {
			$headers[] = "Reply-To: {$reply_to}";
		}

		return (array) Hooks::filter( 'af/form/email/headers', $form, $headers, $email, $form->toArray(), $fields );
	}

	/**
	 * Merge tags resolve to escaped HTML, which a subject line or an address must not carry.
	 */
	private static function plain( string $html ): string {
		return self::oneLine( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
	}

	private static function oneLine( string $text ): string {
		return trim( (string) preg_replace( '/[\r\n]+/', ' ', $text ) );
	}

	private static function record( array $email, Form $form, string $recipient, string $subject, bool $sent ): void {
		$name = (string) ( $email['name'] ?? '' );

		if ( ! $sent ) {
			error_log( sprintf( 'Tomorrow Forms: email "%s" for form %s was not sent. %s', $name, $form->key, self::$failure ) );
		}

		$entry_id = Forms::submission()?->entryId;

		if ( ! $entry_id ) {
			return;
		}

		add_post_meta( $entry_id, self::LOG_META, [
			'email'     => $name,
			'recipient' => $recipient,
			'subject'   => $subject,
			'sent'      => $sent,
			'error'     => $sent ? '' : self::$failure,
			'date'      => gmdate( Entries::DATE_FORMAT ),
		] );
	}
}
