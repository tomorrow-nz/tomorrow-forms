<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\SubmissionFactory;
use Tomorrow\Tests\TestCase;

class SubmissionFactoryTest extends TestCase {

	private array $formatted = [];

	protected function setUp(): void {
		parent::setUp();

		$this->formatted = [];

		Functions\when( 'acf_format_value' )->alias( fn ( mixed $value, int $post_id, array $field ): string => $this->formatted[ "{$post_id}:{$field['name']}" ] ??= 'formatted:' . json_encode( $value ) );
		Functions\when( 'acf_flush_value_cache' )->alias( function ( int $post_id, string $name ): void {
			unset( $this->formatted[ "{$post_id}:{$name}" ] );
		} );
	}

	public function test_fields_sharing_a_name_do_not_share_a_formatted_value(): void {
		$fields = [
			[ 'key' => 'field_first', 'name' => 'contact', 'type' => 'text' ],
			[ 'key' => 'field_second', 'name' => 'contact', 'type' => 'text' ],
		];

		$submission = SubmissionFactory::create( self::form(), [], $fields, [ 'field_first' => 'one', 'field_second' => 'two' ] );

		$this->assertSame( [ 'formatted:"one"', 'formatted:"two"' ], array_column( $submission->fields, 'value' ) );
	}

	public function test_a_hidden_controller_counts_as_empty_for_its_dependents(): void {
		$fields = [
			self::field( 'field_gate', 'true_false' ),
			self::field( 'field_selector', 'select' ) + [
				'conditional_logic' => [ [ [ 'field' => 'field_gate', 'operator' => '==', 'value' => '1' ] ] ],
			],
			self::field( 'field_explain', 'text' ) + [
				'conditional_logic' => [ [ [ 'field' => 'field_selector', 'operator' => '==empty' ] ] ],
			],
		];

		$submission = SubmissionFactory::create( self::form(), [], $fields, [ 'field_selector' => 'smuggled', 'field_explain' => '' ] );

		$this->assertSame( [ 'field_gate', 'field_explain' ], array_column( $submission->fields, 'key' ) );
	}

	public function test_only_allow_listed_fields_are_read(): void {
		$posted = [
			'field_name'   => 'Nick',
			'field_secret' => 'injected',
		];

		$submission = SubmissionFactory::create( self::form(), [], [ self::field( 'field_name', 'text' ) ], $posted );

		$this->assertCount( 1, $submission->fields );
		$this->assertSame( 'Nick', $submission->fields[0]['_input'] );
		$this->assertSame( 'formatted:"Nick"', $submission->value( 'field_name' ) );
		$this->assertNull( $submission->field( 'field_secret' ) );
	}

	public function test_fields_hidden_by_conditional_logic_are_dropped(): void {
		$dependent = self::field( 'field_details', 'text' ) + [
			'conditional_logic' => [ [ [ 'field' => 'field_more', 'operator' => '==', 'value' => '1' ] ] ],
		];
		$fields    = [ self::field( 'field_more', 'true_false' ), $dependent ];

		$hidden = SubmissionFactory::create( self::form(), [], $fields, [ 'field_details' => 'sneaky' ] );
		$shown  = SubmissionFactory::create( self::form(), [], $fields, [ 'field_more' => '1', 'field_details' => 'hello' ] );

		$this->assertNull( $hidden->field( 'field_details' ) );
		$this->assertSame( 'hello', $shown->field( 'field_details' )['_input'] );
	}

	public function test_values_take_the_shape_acf_stores(): void {
		$this->assertSame( 1, SubmissionFactory::storable( self::field( 'f', 'true_false' ), 'on' ) );
		$this->assertSame( 0, SubmissionFactory::storable( self::field( 'f', 'true_false' ), null ) );
		$this->assertSame( 0, SubmissionFactory::storable( self::field( 'f', 'true_false' ), '0' ) );
		$this->assertSame( '20261211', SubmissionFactory::storable( self::field( 'f', 'date_picker' ), '2026-12-11' ) );
		$this->assertSame( '20261211', SubmissionFactory::storable( self::field( 'f', 'date_picker' ), '20261211' ) );
		$this->assertSame( [ 'a', '2' ], SubmissionFactory::storable( self::field( 'f', 'checkbox' ), [ 'a', 2, '', [ 'x' ] ] ) );
		$this->assertSame( [ 'a' ], SubmissionFactory::storable( self::field( 'f', 'checkbox' ), 'a' ) );
		$this->assertSame( '', SubmissionFactory::storable( self::field( 'f', 'checkbox' ), null ) );
		$this->assertSame( 'a', SubmissionFactory::storable( self::field( 'f', 'select' ), 'a' ) );
		$this->assertSame( '', SubmissionFactory::storable( self::field( 'f', 'select' ), [ 'a' ] ) );
		$this->assertSame( [ 'a' ], SubmissionFactory::storable( self::field( 'f', 'select' ) + [ 'multiple' => 1 ], [ 'a' ] ) );
		$this->assertSame( '', SubmissionFactory::storable( self::field( 'f', 'text' ), [ 'array' => 'attack' ] ) );
	}

	public function test_a_posted_value_never_becomes_a_file(): void {
		$submission = SubmissionFactory::create( self::form(), [], [ self::field( 'field_cv', 'file' ) ], [ 'field_cv' => '42' ] );

		$this->assertSame( '', $submission->fields[0]['_input'] );
	}

	public function test_a_file_being_edited_is_kept_when_no_replacement_is_uploaded(): void {
		$fields = [
			self::field( 'field_cv', 'file' ) + [ 'value' => '42', 'required' => 1 ],
			self::field( 'field_photo', 'file' ) + [ 'value' => [ 'ID' => 43, 'url' => 'https://example.test/a.jpg' ] ],
			self::field( 'field_other', 'file' ) + [ 'value' => 'https://example.test/b.pdf' ],
			self::field( 'field_none', 'file' ) + [ 'value' => 0 ],
		];

		$submission = SubmissionFactory::create( self::form(), [], $fields, [ 'field_other' => '44' ] );

		$this->assertSame( [ 42, 43, '', '' ], array_column( $submission->fields, '_input' ) );
	}

	public function test_a_kept_file_can_be_removed_explicitly(): void {
		$field      = self::field( 'field_cv', 'file' ) + [ 'value' => '42' ];
		$submission = SubmissionFactory::create( self::form(), [], [ $field ], [ 'field_cv' => SubmissionFactory::REMOVE_FILE ] );

		$this->assertSame( '', $submission->fields[0]['_input'] );
	}

	public function test_a_field_with_an_upload_waits_for_its_attachment(): void {
		$uploads    = [ 'field_cv' => [ 'name' => 'cv.pdf', 'tmp_name' => '/tmp/x', 'error' => 0 ] ];
		$submission = SubmissionFactory::create( self::form(), [], [ self::field( 'field_cv', 'file' ) ], [], $uploads );

		$this->assertSame( '', $submission->fields[0]['_input'] );
		$this->assertFalse( $submission->fields[0]['value'] );
	}

	public function test_the_value_filter_runs_before_formatting(): void {
		Filters\expectApplied( 'af/form/submission/value' )
			->once()
			->with( 'Nick', \Mockery::type( 'array' ), \Mockery::type( 'array' ), [ 'redirect' => '/thanks' ] )
			->andReturn( 'NICK' );

		$submission = SubmissionFactory::create( self::form(), [ 'redirect' => '/thanks' ], [ self::field( 'field_name', 'text' ) ], [ 'field_name' => 'Nick' ], [], 'https://example.test/contact' );

		$this->assertSame( 'NICK', $submission->fields[0]['_input'] );
		$this->assertSame( 'formatted:"NICK"', $submission->fields[0]['value'] );
		$this->assertSame( 'https://example.test/contact', $submission->originUrl );
	}

	private static function form(): Form {
		return new Form( key: 'form_contact', postId: 7 );
	}

	private static function field( string $key, string $type ): array {
		return [
			'key'  => $key,
			'name' => substr( $key, 6 ),
			'type' => $type,
		];
	}
}
