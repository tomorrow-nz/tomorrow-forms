<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Exception;
use Tomorrow\Forms\Editing\Access;
use Tomorrow\Forms\Editing\Config;
use Tomorrow\Forms\Editing\Editing;
use Tomorrow\Forms\Editing\Fields;
use Tomorrow\Forms\Editing\PasswordField;
use Tomorrow\Forms\Editing\Prefill;
use Tomorrow\Forms\Editing\Results;
use Tomorrow\Forms\Editing\TargetResolver;
use Tomorrow\Forms\Editing\UserValidation;
use Tomorrow\Forms\Submission;

class EditingTest extends EditingTestCase {

	public function test_it_hooks_into_the_form_lifecycle(): void {
		Editing::init();

		$this->assertSame( 10, has_filter( 'af/form/valid_form', [ Config::class, 'defaults' ] ) );
		$this->assertSame( 10, has_filter( 'af/form/args', [ TargetResolver::class, 'resolve' ] ) );
		$this->assertSame( 10, has_filter( 'af/form/restriction', [ Access::class, 'restrict' ] ) );
		$this->assertSame( 10, has_filter( 'af/field/prefill_value', [ Prefill::class, 'fill' ] ) );
		$this->assertSame( 10, has_action( 'af/form/validate', [ UserValidation::class, 'validate' ] ) );
		$this->assertSame( 1, has_action( 'af/form/before_submission', [ Access::class, 'guard' ] ) );
		$this->assertSame( 1, has_action( 'af/form/before_submission', [ PasswordField::class, 'redact' ] ) );
		$this->assertSame( 10, has_action( 'af/form/submission', [ Editing::class, 'save' ] ) );
		$this->assertSame( 10, has_filter( 'af/merge_tags/custom', [ Results::class, 'tags' ] ) );
		$this->assertSame( 10, has_filter( 'af/merge_tags/resolve', [ Results::class, 'resolveTag' ] ) );
		$this->assertSame( 10, has_filter( 'af/form/settings_fields', [ Fields::class, 'add' ] ) );
	}

	public function test_settings_load_after_the_core_restrictions_replace_the_array(): void {
		Editing::init();

		$this->assertSame( 20, has_filter( 'af/form/from_post', [ Config::class, 'load' ] ) );
	}

	public function test_the_user_is_saved_before_the_post(): void {
		$order = [];

		Functions\when( 'wp_generate_password' )->justReturn( 'generated' );
		Functions\when( 'wp_insert_user' )->alias( function () use ( &$order ) {
			$order[]         = 'user';
			$this->users[77] = $this->user( 77, 'new@example.com' );

			return 77;
		} );
		Functions\when( 'wp_insert_post' )->alias( function () use ( &$order ) {
			$order[]         = 'post:' . Results::userId();
			$this->posts[55] = $this->post( 55, 77 );

			return 55;
		} );

		$form = $this->form( $this->postSettings(), $this->userSettings() );
		$args = [ 'post' => 'new', 'user' => 'new' ];

		$submission = $this->begin( $form, $args, [ $this->field( 'field_email', 'new@example.com' ) ] );

		Editing::save( $form, $submission->fields, $args );

		$this->assertSame( [ 'user', 'post:77' ], $order );
		$this->assertSame( 55, Results::postId() );
	}

	public function test_the_post_is_not_saved_when_the_user_was_refused(): void {
		Functions\expect( 'wp_insert_post' )->never();
		Functions\expect( 'wp_insert_user' )->never();

		$form = $this->form( $this->postSettings(), $this->userSettings( [ 'role' => 'administrator' ] ) );
		$args = [ 'post' => 'new', 'user' => 'new' ];

		$submission = $this->begin( $form, $args, [] );

		Functions\when( 'wp_generate_password' )->justReturn( 'generated' );

		Editing::save( $form, [], $args );

		$this->assertTrue( $submission->failed() );
	}

	public function test_nothing_is_saved_for_a_submission_that_already_failed(): void {
		Functions\expect( 'wp_insert_post' )->never();
		Functions\expect( 'wp_insert_user' )->never();
		Functions\expect( 'wp_delete_post' )->never();

		$form = $this->form( $this->postSettings(), $this->userSettings() );
		$args = [ 'post' => 'new', 'user' => 'new' ];

		$submission = $this->begin( $form, $args, [ $this->field( 'field_email', 'new@example.com' ) ] );
		$submission->addError( 'Your submission could not be saved. Please try again.' );

		Editing::save( $form, $submission->fields, $args );

		$this->assertCount( 1, $submission->errors );
	}

	public function test_the_new_user_is_notified_once_the_post_is_saved(): void {
		$order = [];

		$this->registering( $order, 55 );

		Functions\expect( 'wp_delete_user' )->never();
		Functions\when( 'wp_new_user_notification' )->alias( function () use ( &$order ) {
			$order[] = 'notified';
		} );

		$this->saveBoth( [ 'send_notification' => true ] );

		$this->assertSame( [ 'user', 'post', 'notified' ], $order );
	}

	public function test_a_failed_post_leaves_no_account_notification_or_entry_behind(): void {
		$order = [];

		$this->registering( $order, new Exception( 'db' ) );

		Functions\expect( 'wp_new_user_notification' )->never();
		Functions\expect( 'wp_delete_user' )->once()->with( 77 );
		Functions\expect( 'wp_delete_post' )->once()->with( 12, true );

		$submission = $this->saveBoth( [ 'send_notification' => true ], 12 );

		$this->assertTrue( $submission->failed() );
		$this->assertNull( $submission->entryId );
		$this->assertNull( Results::userId( $submission ) );
	}

	public function test_a_replayed_token_writes_nothing_even_if_the_restriction_was_lifted(): void {
		Functions\expect( 'wp_update_post' )->never();
		Functions\expect( 'wp_update_user' )->never();

		$this->logIn( self::STRANGER );

		$form = $this->form( $this->postSettings(), $this->userSettings() );
		$args = [ 'post' => self::POST_ID, 'user' => self::AUTHOR ];

		$submission = $this->begin( $form, $args, [ $this->field( 'field_title', 'Defaced' ) ] );

		Editing::save( $form, $submission->fields, $args );

		$this->assertTrue( $submission->failed() );
		$this->assertSame( [], $this->savedValues );
	}

	private function registering( array &$order, int|Exception $post_result ): void {
		Functions\when( 'wp_generate_password' )->justReturn( 'generated' );
		Functions\when( 'wp_insert_user' )->alias( function () use ( &$order ) {
			$order[]         = 'user';
			$this->users[77] = $this->user( 77, 'new@example.com' );

			return 77;
		} );
		Functions\when( 'wp_insert_post' )->alias( function () use ( &$order, $post_result ) {
			$order[]         = 'post';
			$this->posts[55] = $this->post( 55, 77 );

			return $post_result;
		} );
	}

	private function saveBoth( array $user_settings, ?int $entry_id = null ): Submission {
		$form = $this->form( $this->postSettings(), $this->userSettings( $user_settings ) );
		$args = [ 'post' => 'new', 'user' => 'new' ];

		$submission          = $this->begin( $form, $args, [ $this->field( 'field_email', 'new@example.com' ) ] );
		$submission->entryId = $entry_id;

		Editing::save( $form, $submission->fields, $args );

		return $submission;
	}
}
