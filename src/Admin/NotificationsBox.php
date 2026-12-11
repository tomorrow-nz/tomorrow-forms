<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\DeliveryLog;
use Tomorrow\Forms\EntrySubmission;
use Tomorrow\Forms\PostTypes;
use Tomorrow\Forms\Resender;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Notifications box on an entry, listing each delivery attempt with buttons to send again, and the list's failed flag.
 */
final class NotificationsBox {

	const ID = 'tomorrow-forms-notifications';

	const FORM_ID = 'tomorrow-forms-resend';

	const FAILED_STATE = 'tomorrow_forms_failed';

	const NEW_STATUS = 'auto-draft';

	public static function init(): void {
		add_action( 'add_meta_boxes_' . PostTypes::ENTRY, [ self::class, 'add' ] );
		add_action( 'admin_footer-post.php', [ self::class, 'renderForm' ] );
		add_filter( 'display_post_states', [ self::class, 'flagFailure' ], 10, 2 );
	}

	public static function add( object $post ): void {
		if ( self::NEW_STATUS === $post->post_status ) {
			return;
		}

		add_meta_box( self::ID, __( 'Notifications', 'tomorrow-forms' ), [ self::class, 'render' ], PostTypes::ENTRY, 'normal' );
	}

	public static function render( object $post ): void {
		$form          = EntrySubmission::form( $post->ID );
		$notifications = $form ? Resender::notifications( $form ) : [];
		$rows          = DeliveryLog::rows( $post->ID );

		if ( ! $form ) {
			printf( '<p>%s</p>', esc_html__( 'The form this entry came from no longer exists, so its notifications cannot be sent again.', 'tomorrow-forms' ) );
		}

		if ( ! $rows ) {
			printf( '<p>%s</p>', esc_html__( 'No notifications have been sent for this entry.', 'tomorrow-forms' ) );
		}

		if ( $rows ) {
			self::renderTable( $rows, $notifications );
		}

		if ( $notifications ) {
			printf( '<p>%s</p>', self::button( Resender::ALL, __( 'Resend all', 'tomorrow-forms' ) ) );
		}
	}

	/**
	 * The form the buttons submit, kept outside the post form it would otherwise be nested in.
	 */
	public static function renderForm(): void {
		$post = get_post();

		if ( ! $post || PostTypes::ENTRY !== $post->post_type ) {
			return;
		}

		printf( '<form id="%s" method="post" action="%s">', esc_attr( self::FORM_ID ), esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( ResendRequest::ACTION ) );
		printf( '<input type="hidden" name="%s" value="%d">', esc_attr( ResendRequest::ENTRY ), (int) $post->ID );
		wp_nonce_field( ResendRequest::nonceAction( (int) $post->ID ), ResendRequest::NONCE, false );
		echo '</form>';
	}

	public static function flagFailure( array $states, object $post ): array {
		if ( PostTypes::ENTRY !== $post->post_type || ! DeliveryLog::failing( $post->ID ) ) {
			return $states;
		}

		$states[ self::FAILED_STATE ] = esc_html__( 'Notification failed', 'tomorrow-forms' );

		return $states;
	}

	private static function renderTable( array $rows, array $notifications ): void {
		echo '<table class="widefat striped"><thead><tr>';

		foreach ( self::headings() as $heading ) {
			printf( '<th scope="col">%s</th>', esc_html( $heading ) );
		}

		printf( '<th scope="col"><span class="screen-reader-text">%s</span></th>', esc_html__( 'Actions', 'tomorrow-forms' ) );
		echo '</tr></thead><tbody>';

		// Only the newest row of each notification carries its Send again button.
		foreach ( $rows as $row ) {
			self::renderRow( $row, $notifications[ $row['email'] ] ?? null );

			unset( $notifications[ $row['email'] ] );
		}

		echo '</tbody></table>';
	}

	private static function headings(): array {
		return [
			__( 'Notification', 'tomorrow-forms' ),
			__( 'Recipient', 'tomorrow-forms' ),
			__( 'Subject', 'tomorrow-forms' ),
			__( 'Time', 'tomorrow-forms' ),
			__( 'Status', 'tomorrow-forms' ),
		];
	}

	private static function renderRow( array $row, ?int $index ): void {
		printf(
			'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
			esc_html( $row['email'] ),
			esc_html( $row['recipient'] ),
			esc_html( $row['subject'] ?: '—' ),
			esc_html( self::time( $row['date'] ) ),
			self::status( $row ),
			null === $index ? '' : self::button( (string) $index, __( 'Send again', 'tomorrow-forms' ) )
		);
	}

	private static function status( array $row ): string {
		if ( $row['sent'] ) {
			return esc_html__( 'Sent', 'tomorrow-forms' );
		}

		$status = sprintf( '<strong>%s</strong>', esc_html__( 'Failed', 'tomorrow-forms' ) );

		return '' === $row['error'] ? $status : sprintf( '%s<br>%s', $status, esc_html( $row['error'] ) );
	}

	private static function time( string $date ): string {
		if ( '' === $date ) {
			return '';
		}

		return get_date_from_gmt( $date, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
	}

	private static function button( string $notification, string $label ): string {
		return sprintf(
			'<button type="submit" class="button" form="%s" name="%s" value="%s">%s</button>',
			esc_attr( self::FORM_ID ),
			esc_attr( ResendRequest::NOTIFICATION ),
			esc_attr( $notification ),
			esc_html( $label )
		);
	}
}
