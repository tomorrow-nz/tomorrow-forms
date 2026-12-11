<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Tomorrow\Forms\Emails;
use Tomorrow\Forms\EntrySubmission;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Resender;
use Tomorrow\Forms\ResendOutcome;

class ResenderTest extends DeliveryTestCase {

	protected function setUp(): void {
		parent::setUp();

		Actions\expectDone( Emails::SEND )->zeroOrMoreTimes()->whenHappen( Emails::send( ... ) );
	}

	public function test_the_entry_is_rebuilt_from_its_stored_values(): void {
		$submission = EntrySubmission::fromEntry( self::ENTRY_ID );

		$this->assertSame( self::FORM_KEY, $submission->form->key );
		$this->assertSame( self::ENTRY_ID, $submission->entryId );
		$this->assertSame( [], $submission->args );
		$this->assertSame( [ 'name', 'email' ], array_column( $submission->fields, 'name' ) );
		$this->assertSame( 'Ada', $submission->value( 'name' ) );
		$this->assertSame( 'ada@example.com', $submission->field( 'email' )['_input'] );
	}

	public function test_a_post_that_is_not_an_entry_is_not_rebuilt(): void {
		$this->entryType = 'page';

		$this->assertNull( EntrySubmission::fromEntry( self::ENTRY_ID ) );
		$this->assertSame( ResendOutcome::Unavailable, Resender::resend( self::ENTRY_ID, Resender::ALL ) );
		$this->assertSame( [], $this->sent );
	}

	public function test_one_notification_is_sent_again_and_logged(): void {
		$outcome = Resender::resend( self::ENTRY_ID, $this->token( 0 ) );

		$this->assertSame( ResendOutcome::Sent, $outcome );
		$this->assertSame( [ 'office@example.com', 'Enquiry from Ada' ], array_slice( $this->sent[0], 0, 2 ) );
		$this->assertCount( 1, $this->sent );
		$this->assertSame( [ 'Admin', 'office@example.com', 'Enquiry from Ada', true ], [ $this->log[0]['email'], $this->log[0]['recipient'], $this->log[0]['subject'], $this->log[0]['sent'] ] );
		$this->assertSame( self::ENTRY_ID, Forms::submission()->entryId );
	}

	public function test_resend_all_sends_every_active_notification(): void {
		$outcome = Resender::resend( self::ENTRY_ID, Resender::ALL );

		$this->assertSame( ResendOutcome::Sent, $outcome );
		$this->assertSame( [ 'office@example.com', 'ada@example.com' ], array_column( $this->sent, 0 ) );
		$this->assertCount( 2, $this->log );
	}

	public function test_only_the_rows_this_resend_added_decide_the_outcome(): void {
		$this->log[] = [ 'email' => 'Admin', 'recipient' => 'office@example.com', 'sent' => false, 'error' => 'SMTP down', 'date' => '2026-12-01 10:00:00' ];

		$this->assertSame( ResendOutcome::Sent, Resender::resend( self::ENTRY_ID, $this->token( 0 ) ) );
	}

	public function test_a_failed_resend_is_reported_and_logged(): void {
		$error_log = ini_set( 'error_log', '/dev/null' );

		Functions\when( 'wp_mail' )->justReturn( false );

		$outcome = Resender::resend( self::ENTRY_ID, $this->token( 1 ) );

		ini_set( 'error_log', (string) $error_log );

		$this->assertSame( ResendOutcome::Failed, $outcome );
		$this->assertFalse( $this->log[0]['sent'] );
	}

	public function test_a_switched_off_notification_sends_nothing(): void {
		$this->assertSame( ResendOutcome::Nothing, Resender::resend( self::ENTRY_ID, $this->token( 2 ) ) );
		$this->assertSame( [], $this->sent );
	}

	public function test_an_unknown_notification_is_unavailable(): void {
		foreach ( [ '9', '0', '0-deadbeef', '', 'admin', '-1' ] as $notification ) {
			$this->assertSame( ResendOutcome::Unavailable, Resender::resend( self::ENTRY_ID, $notification ) );
		}

		$this->assertSame( [], $this->sent );
	}

	public function test_only_active_named_notifications_are_offered(): void {
		$form = Form::fromArray( [
			'key'    => 'form_offer',
			'emails' => [ self::ADMIN_EMAIL, [ 'active' => false ] + self::USER_EMAIL, [ 'name' => '' ] + self::USER_EMAIL, self::USER_EMAIL, self::ADMIN_EMAIL ],
		] );

		$this->assertSame( [ 'Admin' => Resender::token( $form, 0 ), 'User' => Resender::token( $form, 3 ) ], Resender::notifications( $form ) );
	}

	public function test_a_button_from_before_the_notifications_were_reordered_is_refused(): void {
		$stale = $this->token( 0 );

		FormRepository::register( [ 'key' => self::FORM_KEY, 'create_entries' => true, 'emails' => [ self::USER_EMAIL, self::ADMIN_EMAIL ] ] );

		$this->assertSame( ResendOutcome::Unavailable, Resender::resend( self::ENTRY_ID, $stale ) );
		$this->assertSame( [], $this->sent );
	}

	private function token( int $index ): string {
		return Resender::token( FormRepository::find( self::FORM_KEY ), $index );
	}
}
