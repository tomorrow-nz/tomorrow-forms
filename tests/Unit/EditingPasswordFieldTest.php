<?php

namespace Tomorrow\Tests\Unit;

use Tomorrow\Forms\Editing\PasswordField;
use Tomorrow\Forms\FieldPresenter;

class EditingPasswordFieldTest extends EditingTestCase {

	public function test_only_a_password_type_field_is_read_as_the_password(): void {
		$settings = $this->userSettings();

		$typed = $this->begin( $this->form( false, $settings ), [], [ $this->field( 'field_pass', 'hunter2', 'password' ) ] );
		$text  = $this->begin( $this->form( false, $settings ), [], [ $this->field( 'field_pass', 'hunter2' ) ] );

		$this->assertSame( 'hunter2', PasswordField::input( $settings, $typed ) );
		$this->assertSame( '', PasswordField::input( $settings, $text ) );
		$this->assertSame( '', PasswordField::input( $this->userSettings( [ 'password' => [ 'field' => 'generate', 'format' => false ] ] ), $typed ) );
	}

	public function test_a_text_field_picked_as_the_password_is_blanked_before_anything_is_stored_or_sent(): void {
		$form       = $this->form( $this->postSettings(), $this->userSettings() );
		$submission = $this->begin( $form, [], [ $this->field( 'field_email', 'grace@example.com' ), $this->field( 'field_pass', 'hunter2' ) ] );

		PasswordField::redact( $form );

		$this->assertSame( '', $submission->field( 'field_pass' )['_input'] );
		$this->assertSame( '', $submission->field( 'field_pass' )['value'] );
		$this->assertSame( 'grace@example.com', $submission->value( 'field_email' ) );
		$this->assertStringNotContainsString( 'hunter2', FieldPresenter::table( $submission->fields ) );
	}

	public function test_a_real_password_field_keeps_its_input_for_the_account(): void {
		$form       = $this->form( false, $this->userSettings() );
		$submission = $this->begin( $form, [], [ $this->field( 'field_pass', 'hunter2', 'password' ) ] );

		PasswordField::redact( $form );

		$this->assertSame( 'hunter2', $submission->field( 'field_pass' )['_input'] );
	}

	public function test_forms_that_do_not_edit_users_are_left_alone(): void {
		$form       = $this->form();
		$submission = $this->begin( $form, [], [ $this->field( 'field_pass', 'not a password' ) ] );

		PasswordField::redact( $form );
		PasswordField::redact( null );

		$this->assertSame( 'not a password', $submission->field( 'field_pass' )['_input'] );
	}
}
