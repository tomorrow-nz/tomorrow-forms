<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Admin\EntryCsv;
use Tomorrow\Forms\Form;
use Tomorrow\Tests\TestCase;

class EntryCsvTest extends TestCase {

	const NAME = [ 'key' => 'field_name', 'name' => 'name', 'label' => 'Name', 'type' => 'text' ];

	const ADDRESS = [
		'key'        => 'field_address',
		'name'       => 'address',
		'label'      => 'Address',
		'type'       => 'group',
		'sub_fields' => [
			[ 'key' => 'field_street', 'name' => 'street', 'label' => 'Street', 'type' => 'text' ],
			[ 'key' => 'field_city', 'name' => 'city', 'label' => 'City', 'type' => 'text' ],
		],
	];

	const GUESTS = [
		'key'        => 'field_guests',
		'name'       => 'guests',
		'label'      => 'Guests',
		'type'       => 'repeater',
		'sub_fields' => [
			[ 'key' => 'field_guest_name', 'name' => 'guest_name', 'label' => 'Guest', 'type' => 'text' ],
			[ 'key' => 'field_guest_note', 'name' => 'guest_note', 'label' => '', 'type' => 'text' ],
			[ 'key' => 'field_guest_intro', 'name' => 'guest_intro', 'label' => 'Intro', 'type' => 'message' ],
		],
	];

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'metadata_exists' )->justReturn( true );

		Functions\stubTranslationFunctions();
		Functions\when( 'get_post_meta' )->justReturn( '2026-03-04 05:06:07' );
		Functions\when( 'get_date_from_gmt' )->alias( fn ( string $date, string $format ) => "local {$date}" );
		Functions\when( 'wp_strip_all_tags' )->alias( fn ( string $text ) => strip_tags( $text ) );
	}

	public function test_header_names_nested_columns_after_their_parent(): void {
		$fields = [
			self::NAME,
			[ 'key' => 'field_intro', 'name' => 'intro', 'label' => 'Intro', 'type' => 'message' ],
			[ 'key' => 'field_secret', 'name' => 'secret', 'label' => 'Secret', 'type' => 'password' ],
			[ 'key' => 'field_step', 'name' => 'step', 'label' => 'Step', 'type' => 'page' ],
			[ 'key' => 'field_wysiwyg', 'name' => 'body', 'label' => 'Body', 'type' => 'wysiwyg' ],
			self::ADDRESS,
			self::GUESTS,
		];

		$this->assertSame(
			[ 'Entry ID', 'Submitted', 'Name', 'Address: Street', 'Address: City', 'Guests: Guest', 'Guests: guest_note' ],
			EntryCsv::header( $this->exported( $fields ) )
		);
	}

	public function test_row_has_a_cell_under_each_header_column(): void {
		$fields = [ self::NAME, self::ADDRESS, self::GUESTS ];
		$values = [
			'field_name'    => 'Ada',
			'field_address' => [ 'field_street' => '1 Main St', 'field_city' => 'Wellington' ],
			'field_guests'  => [
				[ 'field_guest_name' => 'Grace', 'field_guest_note' => '' ],
				[ 'field_guest_name' => 'Alan', 'field_guest_note' => 'Vegan' ],
			],
		];

		$this->values( $values );

		$row = EntryCsv::row( $this->entry(), $this->exported( $fields ) );

		$this->assertSame( [ '9', 'local 2026-03-04 05:06:07', 'Ada', '1 Main St', 'Wellington', "Grace\nAlan", "\nVegan" ], $row );
		$this->assertCount( count( EntryCsv::header( $this->exported( $fields ) ) ), $row );
	}

	public function test_empty_repeater_and_missing_values_keep_their_columns(): void {
		$this->values( [ 'field_address' => null, 'field_guests' => false ] );

		$this->assertSame( [ '9', 'local 2026-03-04 05:06:07', '', '', '', '' ], EntryCsv::row( $this->entry(), [ self::ADDRESS, self::GUESTS ] ) );
	}

	public function test_values_are_written_as_people_read_them(): void {
		$fields = [
			[ 'key' => 'field_colour', 'name' => 'colour', 'type' => 'select', 'choices' => [ 'red' => 'Red', 'blue' => 'Blue' ] ],
			[ 'key' => 'field_tags', 'name' => 'tags', 'type' => 'checkbox', 'choices' => [ 'a' => 'Apple', 'b' => 'Banana' ] ],
			[ 'key' => 'field_agree', 'name' => 'agree', 'type' => 'true_false', 'ui_on_text' => 'Agreed' ],
			[ 'key' => 'field_news', 'name' => 'news', 'type' => 'true_false' ],
			[ 'key' => 'field_date', 'name' => 'date', 'type' => 'date_picker' ],
			[ 'key' => 'field_cv', 'name' => 'cv', 'type' => 'file' ],
			[ 'key' => 'field_photo', 'name' => 'photo', 'type' => 'image' ],
			[ 'key' => 'field_total', 'name' => 'total', 'type' => 'calculated' ],
			[ 'key' => 'field_amount', 'name' => 'amount', 'type' => 'number' ],
		];

		$this->values( [
			'field_colour' => 'blue',
			'field_tags'   => [ 'a', 'b', 'other' ],
			'field_agree'  => '1',
			'field_news'   => '0',
			'field_date'   => '20260102',
			'field_cv'     => '55',
			'field_photo'  => 'https://site.test/photo.jpg',
			'field_total'  => '<strong>$25 &amp; up</strong>',
			'field_amount' => '-5',
		] );

		Functions\expect( 'wp_get_attachment_url' )->once()->with( 55 )->andReturn( 'https://site.test/cv.pdf' );

		$this->assertSame(
			[ 'Blue', 'Apple, Banana, other', 'Agreed', 'No', '2026-01-02', 'https://site.test/cv.pdf', 'https://site.test/photo.jpg', '$25 & up', '-5' ],
			array_slice( EntryCsv::row( $this->entry(), $fields ), 2 )
		);
	}

	public function test_entry_without_a_stored_date_uses_its_post_date(): void {
		Functions\when( 'get_post_meta' )->justReturn( '' );

		$this->assertSame( [ '9', '2026-01-01 10:00:00' ], EntryCsv::row( $this->entry(), [] ) );
	}

	private function exported( array $fields ): array {
		Functions\when( 'acf_get_field_groups' )->justReturn( [ [ 'key' => 'group_a', 'location' => [ [ [ 'param' => 'af_form', 'operator' => '==', 'value' => 'form_a' ] ] ] ] ] );
		Functions\when( 'acf_get_fields' )->justReturn( $fields );

		return EntryCsv::fields( new Form( 'form_a' ) );
	}

	private function values( array $values ): void {
		Functions\when( 'acf_get_value' )->alias( fn ( int $entry_id, array $field ) => $values[ $field['key'] ] ?? null );
	}

	private function entry(): object {
		return (object) [
			'ID'        => 9,
			'post_date' => '2026-01-01 10:00:00',
		];
	}
}
