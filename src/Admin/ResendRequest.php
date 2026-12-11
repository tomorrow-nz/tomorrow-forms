<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\PostTypes;
use Tomorrow\Forms\Resender;
use Tomorrow\Forms\ResendOutcome;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the Send again and Resend all buttons on an entry, then reports what happened.
 */
final class ResendRequest {

	const ACTION = 'tomorrow_forms_resend';

	const ENTRY = 'entry_id';

	const NOTIFICATION = 'notification';

	const NONCE = 'tomorrow_forms_resend_nonce';

	const RESULT_ARG = 'tomorrow_forms_resent';

	const METHOD = 'POST';

	const NOT_ALLOWED = 405;

	const FORBIDDEN = 403;

	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, [ self::class, 'handle' ] );
		add_action( 'admin_notices', [ self::class, 'renderNotice' ] );
		add_filter( 'removable_query_args', [ self::class, 'removableArgs' ] );
	}

	public static function nonceAction( int $entry_id ): string {
		return self::ACTION . '_' . $entry_id;
	}

	/**
	 * Send the chosen notification again and return to the entry with the outcome.
	 */
	public static function handle(): void {
		if ( self::METHOD !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Notifications can only be sent again from the entry screen.', 'tomorrow-forms' ), '', [ 'response' => self::NOT_ALLOWED ] );
		}

		$entry_id = absint( $_POST[ self::ENTRY ] ?? 0 );

		check_admin_referer( self::nonceAction( $entry_id ), self::NONCE );

		if ( ! $entry_id || ! current_user_can( 'edit_post', $entry_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to send this entry\'s notifications.', 'tomorrow-forms' ), '', [ 'response' => self::FORBIDDEN ] );
		}

		$outcome = Resender::resend( $entry_id, self::notification() );

		wp_safe_redirect( add_query_arg( self::RESULT_ARG, $outcome->value, get_edit_post_link( $entry_id, 'url' ) ) );
		exit;
	}

	public static function renderNotice(): void {
		$outcome = self::outcome();

		if ( ! $outcome || PostTypes::ENTRY !== ( get_current_screen()?->post_type ?? '' ) ) {
			return;
		}

		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( self::level( $outcome ) ), esc_html( self::message( $outcome ) ) );
	}

	public static function removableArgs( array $args ): array {
		return [ ...$args, self::RESULT_ARG ];
	}

	private static function notification(): string {
		$notification = $_POST[ self::NOTIFICATION ] ?? '';

		return is_string( $notification ) ? sanitize_key( wp_unslash( $notification ) ) : '';
	}

	private static function outcome(): ?ResendOutcome {
		$outcome = $_GET[ self::RESULT_ARG ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return is_string( $outcome ) ? ResendOutcome::tryFrom( $outcome ) : null;
	}

	private static function level( ResendOutcome $outcome ): string {
		return match ( $outcome ) {
			ResendOutcome::Sent                               => 'success',
			ResendOutcome::Partial, ResendOutcome::Nothing    => 'warning',
			ResendOutcome::Failed, ResendOutcome::Unavailable => 'error',
		};
	}

	private static function message( ResendOutcome $outcome ): string {
		return match ( $outcome ) {
			ResendOutcome::Sent        => __( 'Sent again.', 'tomorrow-forms' ),
			ResendOutcome::Failed      => __( 'Sending failed. The Notifications box shows why.', 'tomorrow-forms' ),
			ResendOutcome::Partial     => __( 'Some emails failed to send. The Notifications box shows which.', 'tomorrow-forms' ),
			ResendOutcome::Nothing     => __( 'Nothing was sent: the notification is switched off or has no recipient.', 'tomorrow-forms' ),
			ResendOutcome::Unavailable => __( 'That notification is no longer on the entry\'s form.', 'tomorrow-forms' ),
		};
	}
}
