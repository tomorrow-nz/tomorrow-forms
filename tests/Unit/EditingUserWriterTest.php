<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Exception;
use Mockery;
use Tomorrow\Forms\Editing\Results;
use Tomorrow\Forms\Editing\UserWriter;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Submission;

class EditingUserWriterTest extends EditingTestCase {

	const NEW_ID = 77;

	private array $written = [];

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'wp_generate_password' )->justReturn( 'generated-pass' );
		Functions\when( 'wp_insert_user' )->alias( fn( array $data ) => $this->store( 'insert', $data, self::NEW_ID ) );
		Functions\when( 'wp_update_user' )->alias( fn( array $data ) => $this->store( 'update', $data, $data['ID'] ) );
	}

	public function test_a_visitor_registers_with_the_forms_role_and_their_password(): void {
		Functions\expect( 'wp_new_user_notification' )->never();

		$submission = $this->write( $this->userSettings(), [ 'user' => 'new' ] );

		$this->assertSame(
			[
				'insert' => [
					'first_name' => 'Grace',
					'user_email' => 'grace@example.com',
					'user_login' => 'grace@example.com',
					'user_pass'  => 'p"ss w\\ord',
					'role'       => 'subscriber',
				],
			],
			$this->written
		);

		$this->assertSame( self::NEW_ID, Results::userId( $submission ) );
	}

	public function test_the_password_is_never_saved_as_a_custom_field(): void {
		$this->write( $this->userSettings(), [ 'user' => 'new' ] );

		$this->assertSame( [ 'field_email', 'field_first', 'field_phone' ], array_keys( $this->savedValues[ 'user_' . self::NEW_ID ] ) );
	}

	public function test_a_text_field_picked_as_the_password_is_neither_saved_nor_used(): void {
		$fields = $this->fields();

		$fields[3]['type'] = 'text';

		$this->write( $this->userSettings(), [ 'user' => 'new' ], $fields );

		$this->assertArrayNotHasKey( 'field_pass', $this->savedValues[ 'user_' . self::NEW_ID ] );
		$this->assertSame( 'generated-pass', $this->written['insert']['user_pass'] );
	}

	public function test_a_password_is_generated_when_none_is_given(): void {
		$this->write( $this->userSettings( [ 'password' => [ 'field' => 'generate', 'format' => false ] ] ), [ 'user' => 'new' ] );
		$this->assertSame( 'generated-pass', $this->written['insert']['user_pass'] );

		$fields = $this->fields();

		$fields[3]['_input'] = '  ';

		$this->write( $this->userSettings(), [ 'user' => 'new' ], $fields );
		$this->assertSame( 'generated-pass', $this->written['insert']['user_pass'] );
	}

	public function test_a_picked_username_is_used(): void {
		$this->write( $this->userSettings( [ 'username' => [ 'field' => 'field_first', 'format' => false ] ] ), [ 'user' => 'new' ] );

		$this->assertSame( 'Grace', $this->written['insert']['user_login'] );
	}

	public function test_a_privileged_role_cannot_be_self_registered(): void {
		$submission = $this->write( $this->userSettings( [ 'role' => 'administrator' ] ), [ 'user' => 'new' ] );

		$this->assertSame( [], $this->written );
		$this->assertSame( [ 'This form cannot create accounts.' ], $submission->errors );
		$this->assertNull( Results::userId( $submission ) );
	}

	public function test_a_filter_cannot_raise_the_role_of_a_self_registration(): void {
		Filters\expectApplied( 'af/form/editing/user_data' )->once()->andReturnUsing( fn( array $data ) => [ 'role' => 'administrator', 'ID' => self::AUTHOR ] + $data );

		$submission = $this->write( $this->userSettings(), [ 'user' => 'new' ] );

		$this->assertSame( [], $this->written );
		$this->assertTrue( $submission->failed() );
	}

	public function test_creating_users_alone_does_not_create_a_privileged_one(): void {
		$this->logIn( self::EDITOR, [ 'create_users' ] );

		$submission = $this->write( $this->userSettings( [ 'role' => 'administrator' ] ), [ 'user' => 'new' ] );

		$this->assertSame( [], $this->written );
		$this->assertSame( [ 'This form cannot create accounts.' ], $submission->errors );
	}

	public function test_someone_who_can_create_and_promote_users_may_create_a_privileged_one(): void {
		$this->logIn( self::EDITOR, [ 'create_users', 'promote_users' ] );

		$this->write( $this->userSettings( [ 'role' => 'administrator' ] ), [ 'user' => 'new' ] );

		$this->assertSame( 'administrator', $this->written['insert']['role'] );
	}

	public function test_a_filter_cannot_assign_a_role_outside_the_submitters_editable_roles(): void {
		$this->logIn( self::EDITOR, [ 'create_users', 'promote_users', 'edit_user:' . self::AUTHOR ] );

		Filters\expectApplied( 'editable_roles' )->andReturnUsing( fn( array $roles ) => array_diff_key( $roles, [ 'administrator' => true ] ) );
		Filters\expectApplied( 'af/form/editing/user_data' )->twice()->andReturnUsing( fn( array $data ) => [ 'role' => 'administrator' ] + $data );

		$submission = $this->write( $this->userSettings(), [ 'user' => 'new' ] );

		$this->assertSame( [], $this->written );
		$this->assertTrue( $submission->failed() );

		$this->write( $this->userSettings(), [ 'user' => self::AUTHOR ] );

		$this->assertArrayNotHasKey( 'role', $this->written['update'] );
	}

	public function test_no_account_is_created_without_a_valid_email(): void {
		Filters\expectApplied( 'af/form/editing/user_data' )->once()->andReturnUsing( fn( array $data ) => [ 'user_email' => 'nope' ] + $data );

		$submission = $this->write( $this->userSettings(), [ 'user' => 'new' ] );

		$this->assertSame( [], $this->written );
		$this->assertSame( [ 'An account needs a valid email address.' ], $submission->errors );
	}

	public function test_a_user_updates_their_own_details_but_not_login_password_or_role(): void {
		$this->logIn( self::AUTHOR );

		$submission = $this->write( $this->userSettings(), [ 'user' => self::AUTHOR ] );

		$this->assertSame(
			[
				'update' => [
					'ID'         => self::AUTHOR,
					'first_name' => 'Grace',
					'user_email' => 'grace@example.com',
				],
			],
			$this->written
		);

		$this->assertSame( self::AUTHOR, Results::userId( $submission ) );
	}

	public function test_a_user_cannot_update_another_user(): void {
		$this->logIn( self::STRANGER );

		Filters\expectApplied( 'af/form/editing/user_data' )->never();

		$submission = $this->write( $this->userSettings(), [ 'user' => self::AUTHOR ] );

		$this->assertSame( [], $this->written );
		$this->assertSame( [], $this->savedValues );
		$this->assertSame( [ 'You are not allowed to edit this account.' ], $submission->errors );
	}

	public function test_a_visitor_cannot_update_a_user(): void {
		$submission = $this->write( $this->userSettings(), [ 'user' => self::AUTHOR ] );

		$this->assertSame( [], $this->written );
		$this->assertTrue( $submission->failed() );
	}

	public function test_an_update_keeps_its_target_and_role_whatever_a_filter_returns(): void {
		$this->logIn( self::AUTHOR );

		Filters\expectApplied( 'af/form/editing/user_data' )->once()->andReturnUsing( fn( array $data ) => [ 'ID' => 1, 'role' => 'administrator' ] + $data );

		$this->write( $this->userSettings(), [ 'user' => self::AUTHOR ] );

		$this->assertSame( self::AUTHOR, $this->written['update']['ID'] );
		$this->assertArrayNotHasKey( 'role', $this->written['update'] );
	}

	public function test_a_custom_email_format_does_not_change_an_existing_users_email(): void {
		$this->logIn( self::AUTHOR );

		Filters\expectApplied( 'af/merge_tags/resolve' )->andReturn( 'other@example.com' );

		$this->write( $this->userSettings( [ 'email' => [ 'field' => 'custom', 'format' => '{field:email}' ] ] ), [ 'user' => self::AUTHOR ] );

		$this->assertArrayNotHasKey( 'user_email', $this->written['update'] );
	}

	public function test_writing_a_user_does_not_notify_them_yet(): void {
		Functions\expect( 'wp_new_user_notification' )->never();

		$this->write( $this->userSettings( [ 'send_notification' => true ] ), [ 'user' => 'new' ] );
	}

	public function test_new_users_are_notified_when_the_form_asks(): void {
		Functions\expect( 'wp_new_user_notification' )->once()->with( self::NEW_ID, null, 'both' );

		$this->notify( $this->userSettings( [ 'send_notification' => true ] ), [ 'user' => 'new' ] );
		$this->notify( $this->userSettings(), [ 'user' => 'new' ] );
	}

	public function test_updated_users_are_not_notified(): void {
		$this->logIn( self::AUTHOR );

		Functions\expect( 'wp_new_user_notification' )->never();

		$this->notify( $this->userSettings( [ 'send_notification' => true ] ), [ 'user' => self::AUTHOR ] );
	}

	public function test_a_user_created_by_a_failed_submission_is_removed(): void {
		Functions\expect( 'wp_delete_user' )->once()->with( self::NEW_ID );

		$args       = [ 'user' => 'new' ];
		$submission = $this->write( $this->userSettings(), $args );

		UserWriter::discard( $args, $submission );
		UserWriter::discard( $args, $submission );

		$this->assertNull( Results::userId( $submission ) );
	}

	public function test_an_updated_user_is_never_removed(): void {
		$this->logIn( self::AUTHOR );

		Functions\expect( 'wp_delete_user' )->never();

		$args = [ 'user' => self::AUTHOR ];

		UserWriter::discard( $args, $this->write( $this->userSettings(), $args ) );
	}

	public function test_hooks_fire_with_the_legacy_arguments(): void {
		$form = $this->form( false, $this->userSettings() );
		$args = [ 'user' => 'new' ];

		foreach ( [ '', '/id=3', '/key=form_edit' ] as $variant ) {
			Filters\expectApplied( 'af/form/editing/user_data' . $variant )->once()->with( Mockery::type( 'array' ), $form, $args )->andReturnFirstArg();
			Actions\expectDone( 'af/form/editing/user_created' . $variant )->once()->with( Mockery::type( 'object' ), $form, $args );
		}

		Actions\expectDone( 'af/form/editing/user_updated' )->never();

		$this->write( $this->userSettings(), $args );
	}

	public function test_an_update_fires_user_updated(): void {
		$this->logIn( self::AUTHOR );

		Actions\expectDone( 'af/form/editing/user_updated' )->once()->with( $this->users[ self::AUTHOR ], Mockery::type( 'array' ), [ 'user' => self::AUTHOR ] );

		$this->write( $this->userSettings(), [ 'user' => self::AUTHOR ] );
	}

	public function test_a_failed_save_is_reported(): void {
		Functions\when( 'wp_insert_user' )->justReturn( new Exception( 'existing_user_login' ) );

		$submission = $this->write( $this->userSettings(), [ 'user' => 'new' ] );

		$this->assertSame( [ 'The account could not be saved. Please try again.' ], $submission->errors );
	}

	public function test_an_unresolved_target_fails_the_submission(): void {
		foreach ( [ [ 'user' => 'current' ], [] ] as $args ) {
			$this->assertSame( [ 'This form is not available.' ], $this->write( $this->userSettings(), $args )->errors );
		}

		$this->assertSame( [], $this->written );
	}

	public function test_nothing_is_written_without_settings(): void {
		$submission = $this->write( false, [ 'user' => 'new' ] );

		$this->assertSame( [], $this->written );
		$this->assertFalse( $submission->failed() );
	}

	public function test_the_password_typed_is_the_password_that_logs_in(): void {
		Functions\when( 'wp_insert_user' )->alias( fn( array $data ) => $this->store( 'insert', [ 'hash' => password_hash( $data['user_pass'], PASSWORD_BCRYPT ) ] + $data, self::NEW_ID ) );

		$fields = $this->fields();

		$fields[1]['_input'] = "O'Brien";
		$fields[1]['value']  = "O'Brien";
		$fields[3]['_input'] = 'it\'s "my" pa\\ss';

		$this->write( $this->userSettings(), [ 'user' => 'new' ], $fields );

		$this->assertTrue( password_verify( 'it\'s "my" pa\\ss', $this->written['insert']['hash'] ) );
		$this->assertSame( "O\\'Brien", $this->written['insert']['first_name'] );
	}

	private function fields(): array {
		return [
			$this->field( 'field_email', 'grace@example.com', 'email' ),
			$this->field( 'field_first', 'Grace' ),
			$this->field( 'field_phone', '021' ),
			$this->field( 'field_pass', ' p"ss w\\ord ', 'password' ),
		];
	}

	private function write( array|false $settings, array $args, ?array $fields = null ): Submission {
		$form       = $this->form( false, $settings );
		$submission = $this->begin( $form, $args, $fields ?? $this->fields() );

		UserWriter::write( Form::fromArray( $form ), $args, $submission );

		return $submission;
	}

	private function notify( array $settings, array $args ): void {
		$submission = $this->write( $settings, $args );

		UserWriter::notify( $submission->form, $args, $submission );
	}

	private function store( string $operation, array $data, int $id ): int {
		$this->written[ $operation ] = $data;
		$this->users[ $id ]        ??= $this->user( $id, 'grace@example.com' );

		return $id;
	}
}
