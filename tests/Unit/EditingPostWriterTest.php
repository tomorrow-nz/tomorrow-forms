<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Exception;
use Mockery;
use Tomorrow\Forms\Editing\PostWriter;
use Tomorrow\Forms\Editing\Results;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\MergeTags;
use Tomorrow\Forms\Submission;

class EditingPostWriterTest extends EditingTestCase {

	const NEW_ID = 55;

	private array $written = [];

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'wp_insert_post' )->alias( fn( array $data ) => $this->store( 'insert', $data, self::NEW_ID ) );
		Functions\when( 'wp_update_post' )->alias( fn( array $data ) => $this->store( 'update', $data, $data['ID'] ) );
	}

	public function test_a_new_post_uses_the_forms_type_and_status(): void {
		$submission = $this->write( $this->postSettings(), [ 'post' => 'new' ] );

		$this->assertSame(
			[
				'insert' => [
					'post_type'    => 'listing',
					'post_title'   => 'Bob\\\'s \\"place\\"',
					'post_content' => "Line one\nLine two",
					'post_status'  => 'pending',
				],
			],
			$this->written
		);

		$this->assertSame( self::NEW_ID, Results::postId( $submission ) );
		$this->assertFalse( $submission->failed() );
	}

	public function test_a_new_post_without_mapped_content_gets_blank_content(): void {
		$this->write( $this->postSettings( [ 'post_title' => self::NO_PICK, 'post_content' => self::NO_PICK, 'post_status' => '' ] ), [ 'post' => 'new' ] );

		$this->assertSame( [ 'post_type' => 'listing', 'post_content' => ' ', 'post_status' => 'publish' ], $this->written['insert'] );
	}

	public function test_scripts_are_stripped_from_content(): void {
		$this->write( $this->postSettings(), [ 'post' => 'new' ], [ $this->field( 'field_body', 'Hi<script>alert(1)</script>' ) ] );

		$this->assertSame( 'Hi', $this->written['insert']['post_content'] );
	}

	public function test_an_editor_of_the_post_updates_it_without_touching_type_or_status(): void {
		$this->logIn( self::AUTHOR, [ 'edit_post:' . self::POST_ID ] );

		$submission = $this->write( $this->postSettings(), [ 'post' => self::POST_ID ] );

		$this->assertSame( [ 'ID', 'post_title', 'post_content' ], array_keys( $this->written['update'] ) );
		$this->assertSame( self::POST_ID, $this->written['update']['ID'] );
		$this->assertSame( self::POST_ID, Results::postId( $submission ) );
	}

	public function test_post_type_and_target_never_change_on_update_whatever_a_filter_returns(): void {
		$this->logIn( self::AUTHOR, [ 'edit_post:' . self::POST_ID ] );

		Filters\expectApplied( 'af/form/editing/post_data' )->once()->andReturnUsing(
			fn( array $data ) => [ 'ID' => 1, 'post_type' => 'page', 'import_id' => 2 ] + $data
		);

		$this->write( $this->postSettings(), [ 'post' => self::POST_ID ] );

		$this->assertSame( self::POST_ID, $this->written['update']['ID'] );
		$this->assertArrayNotHasKey( 'post_type', $this->written['update'] );
		$this->assertArrayNotHasKey( 'import_id', $this->written['update'] );
	}

	public function test_a_filter_cannot_turn_a_new_post_into_an_update_or_another_type(): void {
		Filters\expectApplied( 'af/form/editing/post_data' )->once()->andReturnUsing(
			fn( array $data ) => [ 'ID' => self::POST_ID, 'post_type' => 'page' ] + $data
		);

		$this->write( $this->postSettings(), [ 'post' => 'new' ] );

		$this->assertArrayNotHasKey( 'ID', $this->written['insert'] );
		$this->assertSame( 'listing', $this->written['insert']['post_type'] );
		$this->assertArrayNotHasKey( 'update', $this->written );
	}

	public function test_an_author_who_lost_the_right_to_edit_cannot_update_their_post(): void {
		$this->logIn( self::AUTHOR );

		$submission = $this->write( $this->postSettings(), [ 'post' => self::POST_ID ] );

		$this->assertSame( [], $this->written );
		$this->assertSame( [ 'You are not allowed to edit this content.' ], $submission->errors );
	}

	public function test_an_author_only_form_lets_the_author_update_their_post(): void {
		$this->logIn( self::AUTHOR );

		$form       = $this->form( $this->postSettings(), false, [ 'edit_own_posts' => [ 'message' => '' ] ] );
		$submission = $this->begin( $form, [ 'post' => self::POST_ID ], [ $this->field( 'field_title', 'Mine' ) ] );

		PostWriter::write( Form::fromArray( $form ), [ 'post' => self::POST_ID ], $submission );

		$this->assertSame( 'Mine', $this->written['update']['post_title'] );
	}

	public function test_a_stranger_cannot_update_someone_elses_post(): void {
		$this->logIn( self::STRANGER );

		$submission = $this->write( $this->postSettings(), [ 'post' => self::POST_ID ] );

		$this->assertSame( [], $this->written );
		$this->assertSame( [], $this->savedValues );
		$this->assertSame( [ 'You are not allowed to edit this content.' ], $submission->errors );
		$this->assertNull( Results::postId( $submission ) );
	}

	public function test_a_post_of_another_type_is_not_updated(): void {
		$this->logIn( self::AUTHOR, [ 'edit_post:' . self::POST_ID ] );

		$submission = $this->write( $this->postSettings( [ 'post_type' => 'page' ] ), [ 'post' => self::POST_ID ] );

		$this->assertSame( [], $this->written );
		$this->assertTrue( $submission->failed() );
	}

	public function test_an_unresolved_target_fails_the_submission(): void {
		$this->logIn( self::AUTHOR, [ 'edit_post:' . self::POST_ID ] );

		foreach ( [ [ 'post' => 'param' ], [] ] as $args ) {
			$this->assertSame( [ 'This form is not available.' ], $this->write( $this->postSettings(), $args )->errors );
		}

		$this->assertSame( [], $this->written );
	}

	public function test_nothing_is_written_without_settings(): void {
		$this->logIn( self::AUTHOR, [ 'edit_post:' . self::POST_ID ] );

		$this->write( false, [ 'post' => self::POST_ID ] );
		$this->write( $this->postSettings( [ 'post_type' => '' ] ), [ 'post' => 'new' ] );

		$this->assertSame( [], $this->written );
	}

	public function test_mapped_fields_are_saved_slashed_and_passwords_never(): void {
		$this->write( $this->postSettings(), [ 'post' => 'new' ], [
			$this->field( 'field_title', 'A' ),
			$this->field( 'field_notes', 'It\'s "fine" \\o/' ),
			$this->field( 'field_tags', [ "o'k" ], 'checkbox' ),
			$this->field( 'field_pass', 'hunter2', 'password' ),
		] );

		$this->assertSame(
			[
				self::NEW_ID => [
					'field_title' => 'A',
					'field_notes' => 'It\\\'s \\"fine\\" \\\\o/',
					'field_tags'  => [ "o\\'k" ],
				],
			],
			$this->savedValues
		);
	}

	public function test_a_password_field_never_becomes_the_title_or_content(): void {
		$settings = $this->postSettings( [
			'post_title'   => [ 'field' => 'custom', 'format' => 'By {field:pass}' ],
			'post_content' => [ 'field' => 'field_pass', 'format' => false ],
		] );

		Filters\expectApplied( 'af/merge_tags/resolve' )->andReturnUsing( fn( mixed $output, string $tag, array $fields ) => MergeTags::field( $output, $tag, $fields ) );

		$this->write( $settings, [ 'post' => 'new' ], [ $this->field( 'field_pass', 'hunter2', 'password' ) ] );

		$this->assertSame( [ 'post_type' => 'listing', 'post_title' => 'By', 'post_content' => ' ', 'post_status' => 'pending' ], $this->written['insert'] );
	}

	public function test_only_chosen_custom_fields_are_saved(): void {
		$settings = $this->postSettings( [ 'map_all_fields' => false, 'custom_fields' => [ 'field_notes' ] ] );

		$this->write( $settings, [ 'post' => 'new' ], [ $this->field( 'field_title', 'A' ), $this->field( 'field_notes', 'B' ) ] );

		$this->assertSame( [ self::NEW_ID => [ 'field_notes' => 'B' ] ], $this->savedValues );
	}

	public function test_hooks_fire_with_the_legacy_arguments(): void {
		$form = $this->form( $this->postSettings() );
		$args = [ 'post' => 'new' ];

		Filters\expectApplied( 'af/form/editing/post_data' )->once()->with( Mockery::type( 'array' ), $form, $args )->andReturnFirstArg();
		Filters\expectApplied( 'af/form/editing/post_data/id=3' )->once()->with( Mockery::type( 'array' ), $form, $args )->andReturnFirstArg();
		Filters\expectApplied( 'af/form/editing/post_data/key=form_edit' )->once()->with( Mockery::type( 'array' ), $form, $args )->andReturnFirstArg();

		foreach ( [ '', '/id=3', '/key=form_edit' ] as $variant ) {
			Actions\expectDone( 'af/form/editing/post_created' . $variant )->once()->with( Mockery::type( 'object' ), $form, $args );
		}

		Actions\expectDone( 'af/form/editing/post_updated' )->never();

		$this->write( $this->postSettings(), $args );
	}

	public function test_an_update_fires_post_updated(): void {
		$this->logIn( self::AUTHOR, [ 'edit_post:' . self::POST_ID ] );

		Actions\expectDone( 'af/form/editing/post_updated' )->once()->with( $this->posts[ self::POST_ID ], Mockery::type( 'array' ), [ 'post' => self::POST_ID ] );
		Actions\expectDone( 'af/form/editing/post_created' )->never();

		$this->write( $this->postSettings(), [ 'post' => self::POST_ID ] );
	}

	public function test_a_failed_save_is_reported(): void {
		Functions\when( 'wp_insert_post' )->justReturn( new Exception( 'db' ) );

		$submission = $this->write( $this->postSettings(), [ 'post' => 'new' ] );

		$this->assertSame( [ 'Your submission could not be saved. Please try again.' ], $submission->errors );
		$this->assertSame( [], $this->savedValues );
	}

	private function write( array|false $settings, array $args, ?array $fields = null ): Submission {
		$form   = $this->form( $settings );
		$fields ??= [
			$this->field( 'field_title', 'Bob\'s "place"' ),
			$this->field( 'field_body', "Line one\nLine two", 'textarea' ),
		];

		$submission = $this->begin( $form, $args, $fields );

		PostWriter::write( Form::fromArray( $form ), $args, $submission );

		return $submission;
	}

	private function store( string $operation, array $data, int $id ): int {
		$this->written[ $operation ] = $data;
		$this->posts[ $id ]        ??= $this->post( $id, $this->currentUser );

		return $id;
	}
}
