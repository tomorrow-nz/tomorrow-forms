<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use Tomorrow\Forms\AcfWriter;
use Tomorrow\Forms\Entries;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Submission;
use Tomorrow\Tests\TestCase;

class EntriesTest extends TestCase {

	const FIELDS = [
		[ 'key' => 'field_name', 'name' => 'name', 'type' => 'text', 'value' => 'Ada', '_input' => 'Ada' ],
		[ 'key' => 'field_email', 'name' => 'email', 'type' => 'email', 'value' => 'ada@example.com', '_input' => 'ada@example.com' ],
	];

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\when( 'wp_slash' )->alias( fn ( mixed $value ): mixed => is_string( $value ) ? addslashes( $value ) : $value );
	}

	protected function tearDown(): void {
		unset( $_POST['acf'] );

		parent::tearDown();
	}

	public function test_acf_gets_no_second_write_path_while_the_entry_post_is_saved(): void {
		$this->submit( [ 'key' => 'form_contact', 'create_entries' => true ] );

		$_POST['acf'] = [ 'field_user_role' => 'administrator' ];
		$during       = [];

		Functions\when( 'update_post_meta' )->justReturn( true );
		Functions\when( 'acf_update_value' )->justReturn( true );
		Functions\expect( 'wp_insert_post' )->once()->andReturnUsing( function () use ( &$during ): int {
			$during = [ AcfWriter::skipsAcfSave( false ), $_POST['acf'] ?? null ];

			return 31;
		} );

		$this->assertFalse( AcfWriter::skipsAcfSave( false ) );

		Entries::create( Forms::submission()->form->toArray(), self::FIELDS, [] );

		$this->assertSame( [ true, null ], $during );
		$this->assertFalse( AcfWriter::skipsAcfSave( false ) );
		$this->assertSame( [ 'field_user_role' => 'administrator' ], $_POST['acf'] );
		$this->assertNotFalse( has_filter( 'acf/form-post/skip_save', [ AcfWriter::class, 'skipsAcfSave' ] ) );
	}

	public function test_backslashes_survive_the_unslash_wordpress_applies_when_saving_meta(): void {
		$this->submit( [ 'key' => 'form_contact', 'create_entries' => true ] );

		$field = [ 'key' => 'field_path', 'name' => 'path', 'type' => 'text', '_input' => 'C:\\Forms\\CV' ];
		$saved = null;

		Functions\when( 'wp_insert_post' )->justReturn( 31 );
		Functions\when( 'update_post_meta' )->justReturn( true );
		Functions\expect( 'acf_update_value' )->once()->andReturnUsing( function ( mixed $value ) use ( &$saved ): bool {
			$saved = stripslashes( $value );

			return true;
		} );

		Entries::create( Forms::submission()->form->toArray(), [ $field ], [] );

		$this->assertSame( 'C:\\Forms\\CV', $saved );
	}

	public function test_passwords_and_fields_named_like_entry_meta_are_not_stored(): void {
		$this->submit( [ 'key' => 'form_contact', 'create_entries' => true ] );

		$fields = [
			[ 'key' => 'field_pass', 'name' => 'pass', 'type' => 'password', '_input' => 'hunter2' ],
			[ 'key' => 'field_hijack', 'name' => 'entry_form', 'type' => 'text', '_input' => 'form_other' ],
			[ 'key' => 'field_date', 'name' => 'entry_submission_date', 'type' => 'text', '_input' => '1999' ],
			[ 'key' => 'field_mail', 'name' => 'entry_email_log', 'type' => 'text', '_input' => 'x' ],
			[ 'key' => 'field_integration', 'name' => 'entry_integration_log', 'type' => 'text', '_input' => 'x' ],
			self::FIELDS[0],
		];
		$saved  = [];

		Functions\when( 'wp_insert_post' )->justReturn( 31 );
		Functions\when( 'update_post_meta' )->justReturn( true );
		Functions\when( 'acf_update_value' )->alias( function ( mixed $value, int $post_id, array $field ) use ( &$saved ): bool {
			$saved[] = $field['name'];

			return true;
		} );

		Entries::create( Forms::submission()->form->toArray(), $fields, [] );

		$this->assertSame( [ 'name' ], $saved );
	}

	public function test_an_entry_that_cannot_be_created_fails_the_submission(): void {
		$submission = $this->submit( [ 'key' => 'form_contact', 'create_entries' => true ] );

		Functions\when( 'wp_insert_post' )->justReturn( 0 );
		Functions\expect( 'acf_update_value' )->never();
		Actions\expectDone( 'af/form/entry_created' )->never();

		Entries::create( $submission->form->toArray(), self::FIELDS, [] );

		$this->assertTrue( $submission->failed() );
		$this->assertCount( 1, $submission->errors );
		$this->assertNull( $submission->entryId );
	}

	public function test_the_post_filter_runs_before_the_key_filter_as_in_the_plugin(): void {
		$submission = $this->submit( [ 'key' => 'form_contact', 'post_id' => 7, 'create_entries' => true ] );

		Filters\expectApplied( 'af/form/entry/should_create/post=7' )->once()->andReturn( false );
		Filters\expectApplied( 'af/form/entry/should_create/key=form_contact' )->once()->with( false, Mockery::type( 'array' ), [] )->andReturn( true );
		Functions\when( 'update_post_meta' )->justReturn( true );
		Functions\when( 'acf_update_value' )->justReturn( true );
		Functions\expect( 'wp_insert_post' )->once()->andReturn( 31 );

		Entries::create( $submission->form->toArray(), self::FIELDS, [] );
	}

	public function test_an_entry_is_created_with_every_submitted_field(): void {
		$submission = $this->submit( [ 'key' => 'form_contact', 'post_id' => 7, 'create_entries' => true ] );
		$meta       = [];

		Functions\expect( 'wp_insert_post' )->once()->andReturn( 31 );
		Functions\when( 'update_post_meta' )->alias( function ( int $id, string $key, string $value ) use ( &$meta ) {
			$meta[ $key ] = $value;
		} );
		Functions\expect( 'acf_update_value' )->once()->with( 'Ada', 31, self::FIELDS[0] );
		Functions\expect( 'acf_update_value' )->once()->with( 'ada@example.com', 31, self::FIELDS[1] );
		Actions\expectDone( 'af/form/entry_created/key=form_contact' )->once()->with( 31, Mockery::type( 'array' ) );

		Entries::create( $submission->form->toArray(), self::FIELDS, [] );

		$this->assertSame( 31, $submission->entryId );
		$this->assertSame( 'form_contact', $meta['entry_form'] );
		$this->assertEqualsWithDelta( time(), strtotime( $meta['entry_submission_date'] . ' UTC' ), 5 );
	}

	public function test_no_entry_when_the_form_does_not_keep_them(): void {
		$submission = $this->submit( [ 'key' => 'form_contact' ] );

		Functions\expect( 'wp_insert_post' )->never();

		Entries::create( $submission->form->toArray(), self::FIELDS, [] );

		$this->assertNull( $submission->entryId );
	}

	public function test_a_filter_can_stop_the_entry(): void {
		$submission = $this->submit( [ 'key' => 'form_contact', 'post_id' => 7, 'create_entries' => true ] );

		Filters\expectApplied( 'af/form/entry/should_create/post=7' )->once()->andReturn( false );
		Functions\expect( 'wp_insert_post' )->never();

		Entries::create( $submission->form->toArray(), self::FIELDS, [] );

		$this->assertNull( $submission->entryId );
	}

	public function test_count_runs_one_count_query(): void {
		$wpdb           = Mockery::mock();
		$wpdb->posts    = 'wp_posts';
		$wpdb->postmeta = 'wp_postmeta';

		$wpdb->shouldReceive( 'prepare' )->once()->andReturnUsing( function ( string $sql, string ...$values ) {
			$this->assertStringContainsString( 'SELECT COUNT(', $sql );
			$this->assertSame( [ 'af_entry', 'publish', 'entry_form', 'form_contact' ], $values );

			return 'prepared';
		} );
		$wpdb->shouldReceive( 'get_var' )->once()->with( 'prepared' )->andReturn( '4' );

		$GLOBALS['wpdb'] = $wpdb;

		$this->assertSame( 4, Entries::count( 'form_contact' ) );

		unset( $GLOBALS['wpdb'] );
	}

	public function test_entry_id_tag_resolves_to_the_created_entry(): void {
		$submission          = $this->submit( [ 'key' => 'form_contact' ] );
		$submission->entryId = 31;

		$this->assertSame( '31', Entries::resolveIdTag( '', 'entry_id' ) );
		$this->assertSame( '', Entries::resolveIdTag( '', 'other' ) );
		$this->assertSame( 'kept', Entries::resolveIdTag( 'kept', 'entry_id' ) );
	}

	public function test_an_untitled_entry_is_titled_by_its_id(): void {
		Functions\expect( 'wp_update_post' )->once()->with( [ 'ID' => 31, 'post_title' => '#31' ] );

		Entries::titleFromId( 31, (object) [ 'post_title' => '' ] );
		Entries::titleFromId( 31, (object) [ 'post_title' => '#31' ] );
	}

	private function submit( array $form ): Submission {
		$submission = new Submission( Form::fromArray( $form ), [], self::FIELDS );

		Forms::begin( $submission );

		return $submission;
	}
}
