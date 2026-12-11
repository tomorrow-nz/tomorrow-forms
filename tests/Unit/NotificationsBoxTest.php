<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Admin\NotificationsBox;

class NotificationsBoxTest extends DeliveryTestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'get_option' )->alias( fn ( string $name ) => 'date_format' === $name ? 'j F Y' : 'g:i a' );
		Functions\when( 'get_date_from_gmt' )->alias( fn ( string $date, string $format ) => "{$date} as {$format}" );
		Functions\when( 'admin_url' )->alias( fn ( string $path ) => "https://example.test/wp-admin/{$path}" );
	}

	public function test_the_log_is_listed_newest_first_with_one_send_again_per_notification(): void {
		$this->log = [
			$this->row( 'Admin', 'office@example.com', true, '2026-12-01 09:00:00' ),
			$this->row( 'User', 'ada@example.com', true, '2026-12-01 09:00:01' ),
			$this->row( 'Admin', 'office@example.com', false, '2026-12-01 10:00:00', 'Could not <b>connect</b>' ),
		];

		$html = $this->render();

		$this->assertMatchesRegularExpression( '/10:00:00.*User.*09:00:00/s', $html );
		$this->assertSame( 1, preg_match_all( '/value="0-[a-f0-9]{8}">Send again/', $html ) );
		$this->assertSame( 1, preg_match_all( '/value="1-[a-f0-9]{8}">Send again/', $html ) );
		$this->assertMatchesRegularExpression( '/10:00:00 as j F Y g:i a.*Failed.*Could not &lt;b&gt;connect&lt;\/b&gt;.*value="0-[a-f0-9]{8}">Send again/s', $html );
		$this->assertStringContainsString( '<button type="submit" class="button" form="tomorrow-forms-resend" name="notification" value="all">Resend all</button>', $html );
	}

	public function test_a_notification_no_longer_on_the_form_has_no_button(): void {
		$this->log = [ $this->row( 'Old <script>', 'office@example.com', false, '2026-12-01 09:00:00' ) ];

		$html = $this->render();

		$this->assertStringContainsString( 'Old &lt;script&gt;', $html );
		$this->assertStringNotContainsString( 'Send again', $html );
	}

	public function test_an_entry_without_attempts_says_so_and_offers_resend_all(): void {
		$html = $this->render();

		$this->assertStringContainsString( 'No notifications have been sent for this entry.', $html );
		$this->assertStringNotContainsString( '<table', $html );
		$this->assertStringContainsString( 'value="all">Resend all', $html );
	}

	public function test_an_entry_whose_form_is_gone_offers_no_buttons(): void {
		Functions\when( 'get_post_meta' )->justReturn( 'form_gone' );
		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'get_posts' )->justReturn( [] );

		$html = $this->render();

		$this->assertStringContainsString( 'no longer exists', $html );
		$this->assertStringNotContainsString( '<button', $html );
	}

	public function test_the_box_is_added_to_saved_entries_only(): void {
		Functions\expect( 'add_meta_box' )->once()->with( 'tomorrow-forms-notifications', 'Notifications', [ NotificationsBox::class, 'render' ], 'af_entry', 'normal' );

		NotificationsBox::add( (object) [ 'ID' => self::ENTRY_ID, 'post_status' => 'publish' ] );
		NotificationsBox::add( (object) [ 'ID' => 32, 'post_status' => 'auto-draft' ] );
	}

	public function test_the_buttons_form_carries_the_entry_and_its_nonce(): void {
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => self::ENTRY_ID, 'post_type' => 'af_entry' ] );
		Functions\expect( 'wp_nonce_field' )->once()->with( 'tomorrow_forms_resend_31', 'tomorrow_forms_resend_nonce', false );

		$this->expectOutputString(
			'<form id="tomorrow-forms-resend" method="post" action="https://example.test/wp-admin/admin-post.php">'
			. '<input type="hidden" name="action" value="tomorrow_forms_resend">'
			. '<input type="hidden" name="entry_id" value="31">'
			. '</form>'
		);

		NotificationsBox::renderForm();
	}

	public function test_no_form_is_printed_on_other_edit_screens(): void {
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 5, 'post_type' => 'page' ] );

		$this->expectOutputString( '' );

		NotificationsBox::renderForm();
	}

	public function test_entries_whose_latest_attempt_failed_are_flagged_in_the_list(): void {
		$entry = (object) [ 'ID' => self::ENTRY_ID, 'post_type' => 'af_entry' ];

		$this->assertSame( [], NotificationsBox::flagFailure( [], $entry ) );

		$this->log = [ $this->row( 'Admin', 'office@example.com', false, '2026-12-01 09:00:00' ) ];

		$this->assertSame( [ 'tomorrow_forms_failed' => 'Notification failed' ], NotificationsBox::flagFailure( [], $entry ) );
		$this->assertSame( [], NotificationsBox::flagFailure( [], (object) [ 'ID' => self::ENTRY_ID, 'post_type' => 'page' ] ) );
	}

	private function render(): string {
		ob_start();

		NotificationsBox::render( (object) [ 'ID' => self::ENTRY_ID ] );

		return (string) ob_get_clean();
	}

	private function row( string $email, string $recipient, bool $sent, string $date, string $error = '' ): array {
		return [ 'email' => $email, 'recipient' => $recipient, 'subject' => "To {$recipient}", 'sent' => $sent, 'error' => $error, 'date' => $date ];
	}
}
