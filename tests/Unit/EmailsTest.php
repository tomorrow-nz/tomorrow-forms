<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use Tomorrow\Forms\Emails;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\MergeTags;
use Tomorrow\Forms\Submission;
use Tomorrow\Tests\TestCase;

class EmailsTest extends TestCase {

	const FIELDS = [
		[ 'key' => 'field_name', 'name' => 'name', 'label' => 'Name', 'type' => 'text', 'value' => "Ada O'Neil", '_input' => "Ada O'Neil" ],
		[ 'key' => 'field_email', 'name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => 'ada@example.com', '_input' => 'ada@example.com' ],
	];

	const EMAIL = [
		'name'             => 'Admin',
		'active'           => true,
		'recipient_type'   => 'custom',
		'recipient_custom' => 'office@example.com',
		'from'             => 'Site <site@example.com>',
		'subject'          => "Enquiry from {field:name}\r\nBcc: x@example.com",
		'content'          => 'Hello {field:name}',
	];

	private array $sent = [];

	protected function setUp(): void {
		parent::setUp();

		$this->sent = [];

		Functions\stubEscapeFunctions();
		Functions\stubTranslationFunctions();
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'sanitize_email' )->returnArg();
		Functions\when( 'is_email' )->alias( fn ( string $email ): string|false => preg_match( '/^[\w.+-]+@[\w-]+(\.[\w-]+)+$/', $email ) ? $email : false );
		Functions\when( 'wp_mail' )->alias( function ( ...$mail ) {
			$this->sent[] = $mail;

			return true;
		} );

		Filters\expectApplied( MergeTags::RESOLVE )->andReturnUsing( fn( $output, $tag, $fields ) => MergeTags::field( $output, $tag, $fields ) );
	}

	public function test_an_active_email_is_sent_with_resolved_tags(): void {
		$this->send( self::EMAIL );

		[ $recipient, $subject, $content, $headers, $attachments ] = $this->sent[0];

		$this->assertSame( 'office@example.com', $recipient );
		$this->assertSame( "Enquiry from Ada O'Neil Bcc: x@example.com", $subject );
		$this->assertStringContainsString( '<body>Hello Ada O&#039;Neil</body>', $content );
		$this->assertSame( [ 'Content-type: text/html; charset=UTF-8', 'From: Site <site@example.com>' ], $headers );
		$this->assertSame( [], $attachments );
	}

	public function test_an_inactive_email_is_skipped(): void {
		$this->send( [ 'active' => false ] + self::EMAIL );

		$this->assertSame( [], $this->sent );
	}

	public function test_a_reply_to_address_is_resolved_and_kept_to_one_line(): void {
		$this->send( [ 'reply_to' => "{field:email}\r\nBcc: x@example.com" ] + self::EMAIL );

		$this->assertSame( 'Reply-To: ada@example.com Bcc: x@example.com', $this->sent[0][3][2] );
	}

	public function test_the_recipient_can_come_from_a_field(): void {
		$this->send( [ 'recipient_type' => 'field', 'recipient_field' => 'field_email' ] + self::EMAIL );

		$this->assertSame( 'ada@example.com', $this->sent[0][0] );
	}

	public function test_a_tag_in_the_recipient_yields_one_mailbox_or_nothing(): void {
		$fields = [
			[ 'key' => 'field_cc', 'name' => 'cc', 'type' => 'text', 'value' => 'a@evil.test, b@evil.test', '_input' => 'a@evil.test, b@evil.test' ],
			[ 'key' => 'field_named', 'name' => 'named', 'type' => 'text', 'value' => 'Eve <eve@evil.test>', '_input' => 'Eve <eve@evil.test>' ],
			self::FIELDS[1],
		];

		$email = [ 'recipient_custom' => 'office@example.com, {field:cc}{field:named}, {field:email}' ] + self::EMAIL;
		$form  = Form::fromArray( [ 'key' => 'form_contact', 'post_id' => 7 ] );

		Emails::send( $email, $form->toArray(), $fields, [] );

		$this->assertSame( 'office@example.com, , ada@example.com', $this->sent[0][0] );
	}

	public function test_a_recipient_field_must_hold_one_mailbox(): void {
		$fields = [ [ 'key' => 'field_email', 'name' => 'email', 'type' => 'text', 'value' => 'a@evil.test,b@evil.test', '_input' => 'a@evil.test,b@evil.test' ] ];
		$form   = Form::fromArray( [ 'key' => 'form_contact', 'post_id' => 7 ] );

		Emails::send( [ 'recipient_type' => 'field', 'recipient_field' => 'field_email' ] + self::EMAIL, $form->toArray(), $fields, [] );

		$this->assertSame( [], $this->sent );
	}

	public function test_a_false_recipient_stops_the_email(): void {
		Filters\expectApplied( 'af/form/email/recipient/key=form_contact' )->once()->andReturn( false );
		Actions\expectDone( 'af/email/before_send' )->never();

		$this->send( self::EMAIL );

		$this->assertSame( [], $this->sent );
	}

	public function test_an_array_of_recipients_each_get_their_own_email(): void {
		Filters\expectApplied( 'af/form/email/recipient' )->once()->andReturn( [ 'a@example.com', 'b@example.com', 'a@example.com' ] );

		$this->send( self::EMAIL );

		$this->assertSame( [ 'a@example.com', 'b@example.com' ], array_column( $this->sent, 0 ) );
	}

	public function test_the_template_can_be_switched_off(): void {
		Filters\expectApplied( 'af/form/email/use_template' )->once()->andReturn( false );

		$this->send( self::EMAIL );

		$this->assertSame( 'Hello Ada O&#039;Neil', $this->sent[0][2] );
	}

	public function test_headers_filter_receives_email_form_and_fields(): void {
		Filters\expectApplied( 'af/form/email/headers' )->once()->andReturnUsing( function ( array $headers, array $email, array $form, array $fields ) {
			$this->assertSame( 'Admin', $email['name'] );
			$this->assertSame( 'form_contact', $form['key'] );
			$this->assertSame( self::FIELDS, $fields );

			return [ ...$headers, 'Reply-To: ada@example.com' ];
		} );

		$this->send( self::EMAIL );

		$this->assertContains( 'Reply-To: ada@example.com', $this->sent[0][3] );
	}

	public function test_the_outcome_is_recorded_on_the_entry(): void {
		$submission = $this->send( self::EMAIL, entry_id: 31, expect_log: true );

		$this->assertSame( 31, $submission->entryId );
	}

	public function test_a_failed_send_is_logged_and_recorded(): void {
		$log = tempnam( sys_get_temp_dir(), 'forms' );
		$ini = ini_set( 'error_log', $log );

		Functions\when( 'wp_mail' )->justReturn( false );
		Functions\expect( 'add_post_meta' )->once()->andReturnUsing( fn( int $id, string $key, array $entry ) => $this->assertFalse( $entry['sent'] ) );

		$this->send( self::EMAIL, entry_id: 31 );

		ini_set( 'error_log', (string) $ini );

		$this->assertStringContainsString( 'email "Admin" for form form_contact was not sent', (string) file_get_contents( $log ) );

		unlink( $log );
	}

	public function test_every_form_email_goes_through_the_send_action(): void {
		$form       = Form::fromArray( [ 'key' => 'form_contact', 'emails' => [ self::EMAIL, [ 'name' => 'User' ] + self::EMAIL ] ] );
		$submission = new Submission( $form, [ 'licensee' => 4 ], self::FIELDS );

		Actions\expectDone( Emails::SEND )->twice()->with( Mockery::type( 'array' ), $form->toArray(), self::FIELDS, [ 'licensee' => 4 ] );

		Emails::sendAll( $submission );
	}

	private function send( array $email, ?int $entry_id = null, bool $expect_log = false ): Submission {
		$form       = Form::fromArray( [ 'key' => 'form_contact', 'post_id' => 7, 'emails' => [ $email ] ] );
		$submission = new Submission( $form, [], self::FIELDS );

		$submission->entryId = $entry_id;

		Forms::begin( $submission );

		if ( $expect_log ) {
			Functions\expect( 'add_post_meta' )->once()->andReturnUsing( function ( int $id, string $key, array $log ) {
				$this->assertSame( 31, $id );
				$this->assertSame( 'entry_email_log', $key );
				$this->assertSame( [ 'Admin', 'office@example.com', "Enquiry from Ada O'Neil Bcc: x@example.com", true, '' ], [ $log['email'], $log['recipient'], $log['subject'], $log['sent'], $log['error'] ] );
				$this->assertArrayNotHasKey( 'content', $log );
			} );
		}

		Emails::send( $email, $form->toArray(), self::FIELDS, [] );

		return $submission;
	}
}
