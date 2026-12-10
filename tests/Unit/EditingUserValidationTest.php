<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Editing\UserValidation;
use Tomorrow\Forms\Submission;

class EditingUserValidationTest extends EditingTestCase {

	private array $emails = [ 'author@example.com' => self::AUTHOR ];

	private array $usernames = [ 'ada' ];

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'is_email' )->alias( fn( string $email ) => (bool) filter_var( $email, FILTER_VALIDATE_EMAIL ) );
		Functions\when( 'email_exists' )->alias( fn( string $email ) => $this->emails[ $email ] ?? false );
		Functions\when( 'username_exists' )->alias( fn( string $username ) => in_array( $username, $this->usernames, true ) );
	}

	public function test_a_free_email_and_username_pass(): void {
		$this->assertSame( [], $this->validate( [ 'user' => 'new' ], 'new@example.com' )->fieldErrors );
	}

	public function test_a_new_user_cannot_take_a_used_email(): void {
		$this->assertSame(
			[ 'field_email' => 'This email has already been used' ],
			$this->validate( [ 'user' => 'new' ], 'author@example.com' )->fieldErrors
		);
	}

	public function test_a_new_user_needs_a_valid_email(): void {
		$this->assertSame(
			[ 'field_email' => 'Please enter a valid email address' ],
			$this->validate( [ 'user' => 'new' ], 'not-an-email' )->fieldErrors
		);
	}

	public function test_a_new_user_cannot_take_a_used_username(): void {
		$settings = $this->userSettings( [ 'username' => [ 'field' => 'field_login', 'format' => false ] ] );

		$this->assertSame(
			[ 'field_login' => 'This username has already been used' ],
			$this->validate( [ 'user' => 'new' ], 'new@example.com', $settings )->fieldErrors
		);
	}

	public function test_an_email_used_as_the_username_must_be_free_as_a_username(): void {
		$this->usernames[] = 'new@example.com';

		$this->assertSame(
			[ 'field_email' => 'This username has already been used' ],
			$this->validate( [ 'user' => 'new' ], 'new@example.com' )->fieldErrors
		);
	}

	public function test_a_user_keeps_their_own_email_but_cannot_take_anothers(): void {
		$this->assertSame( [], $this->validate( [ 'user' => self::AUTHOR ], 'author@example.com' )->fieldErrors );
		$this->assertSame( [], $this->validate( [ 'user' => self::AUTHOR ], '' )->fieldErrors );

		$this->assertSame(
			[ 'field_email' => 'This email has already been used' ],
			$this->validate( [ 'user' => self::STRANGER ], 'author@example.com' )->fieldErrors
		);
	}

	public function test_an_earlier_error_on_the_field_is_kept(): void {
		$submission = $this->submit( [ 'user' => 'new' ], 'author@example.com', $this->userSettings() );
		$submission->addFieldError( 'field_email', 'Email is required' );

		UserValidation::validate( $submission->form->toArray(), $submission->args );

		$this->assertSame( [ 'field_email' => 'Email is required' ], $submission->fieldErrors );
	}

	public function test_forms_that_do_not_edit_users_are_skipped(): void {
		$this->assertSame( [], $this->validate( [ 'user' => 'new' ], 'author@example.com', false )->fieldErrors );
		$this->assertSame( [], $this->validate( [ 'user' => 'current' ], 'author@example.com' )->fieldErrors );
	}

	private function validate( array $args, string $email, array|false|null $settings = null ): Submission {
		$submission = $this->submit( $args, $email, $settings ?? $this->userSettings() );

		UserValidation::validate( $submission->form->toArray(), $args );

		return $submission;
	}

	private function submit( array $args, string $email, array|false $settings ): Submission {
		return $this->begin( $this->form( false, $settings ), $args, [
			$this->field( 'field_email', $email, 'email' ),
			$this->field( 'field_login', 'ada' ),
		] );
	}
}
