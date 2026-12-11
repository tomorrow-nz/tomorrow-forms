<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\UnsupportedFields;
use Tomorrow\Tests\TestCase;

class UnsupportedFieldsTest extends TestCase {

	const FIELDS = [
		[ 'key' => 'field_name', 'name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => 1 ],
		[ 'key' => 'field_rows', 'name' => 'rows', 'label' => 'Rows', 'type' => 'flexible_content' ],
		[ 'key' => 'field_consent', 'name' => 'consent', 'label' => 'Consent', 'type' => 'gallery', 'required' => 1 ],
	];

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
	}

	public function test_unsupported_fields_are_found_and_described(): void {
		$unsupported = UnsupportedFields::in( self::FIELDS );

		$this->assertSame( [ 'field_rows', 'field_consent' ], array_column( $unsupported, 'key' ) );
		$this->assertSame( 'Rows (field_rows, flexible_content)', UnsupportedFields::describe( $unsupported[0] ) );
	}

	public function test_an_optional_unsupported_field_leaves_the_form_open(): void {
		$this->assertNull( UnsupportedFields::closure( array_slice( self::FIELDS, 0, 2 ) ) );
	}

	public function test_a_required_unsupported_field_closes_the_form_without_telling_visitors_why(): void {
		Functions\when( 'current_user_can' )->justReturn( false );

		$this->assertSame( 'This form is not available.', UnsupportedFields::closure( self::FIELDS ) );
	}

	public function test_editors_are_told_which_field_closed_the_form(): void {
		Functions\when( 'current_user_can' )->justReturn( true );

		$message = UnsupportedFields::closure( self::FIELDS );

		$this->assertStringContainsString( 'Consent (field_consent, gallery)', $message );
		$this->assertStringNotContainsString( 'field_rows', $message );
	}
}
