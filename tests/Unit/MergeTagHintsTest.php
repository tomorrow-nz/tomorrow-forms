<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Admin\MergeTagHints;
use Tomorrow\Forms\FieldScope;
use Tomorrow\Tests\TestCase;

class MergeTagHintsTest extends TestCase {

	const FIELDS = [ [ 'name' => 'email' ], [ 'name' => 'message' ] ];

	const CUSTOM = [ [ 'value' => 'entry_id', 'label' => 'Entry ID' ] ];

	public function test_rich_fields_offer_all_fields(): void {
		$this->assertSame(
			[ '{entry_id}', '{all_fields}', '{field:email}', '{field:message}' ],
			MergeTagHints::tags( self::CUSTOM, self::FIELDS, FieldScope::All )
		);
	}

	public function test_single_line_fields_do_not_offer_all_fields(): void {
		$this->assertSame(
			[ '{entry_id}', '{field:email}', '{field:message}' ],
			MergeTagHints::tags( self::CUSTOM, self::FIELDS, FieldScope::Stringable )
		);
	}

	public function test_fields_outside_a_form_screen_get_no_hint(): void {
		Functions\when( 'get_post' )->justReturn( null );

		$field = [ 'key' => 'field_form_email_subject', 'instructions' => '' ];

		$this->assertSame( $field, MergeTagHints::addHint( $field ) );
	}

	public function test_every_hinted_field_is_a_settings_field(): void {
		Functions\stubTranslationFunctions();

		$this->assertSame(
			[],
			array_diff( array_keys( MergeTagHints::FIELDS ), array_keys( SettingsFieldsTest::LEGACY_FIELDS + SettingsFieldsTest::LEGACY_EMAIL_FIELDS ) )
		);
	}
}
