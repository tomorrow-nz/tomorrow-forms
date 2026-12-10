<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Admin\MergeTagMenu;
use Tomorrow\Forms\FieldScope;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Tests\TestCase;

class MergeTagMenuTest extends TestCase {

	const FIELDS = [
		[ 'name' => '', 'label' => 'Step one', 'type' => 'page' ],
		[ 'name' => 'email', 'label' => 'Email', 'type' => 'email' ],
		[ 'name' => 'address', 'label' => 'Address', 'type' => 'group', 'sub_fields' => [ [ 'name' => 'city', 'label' => 'City', 'type' => 'text' ] ] ],
		[ 'name' => 'note', 'label' => 'Note', 'type' => 'message' ],
	];

	const CUSTOM = [ [ 'value' => 'entry_id', 'label' => 'Entry ID' ] ];

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
	}

	public function test_rich_fields_offer_all_fields_and_sub_fields(): void {
		$this->assertSame(
			[ '{entry_id}', '{all_fields}', '{field:email}', '{field:address}', '{field:address[city]}' ],
			array_column( MergeTagMenu::options( self::CUSTOM, self::FIELDS, FieldScope::All ), 'tag' )
		);
	}

	public function test_single_line_fields_do_not_offer_all_fields(): void {
		$options = MergeTagMenu::options( self::CUSTOM, self::FIELDS, FieldScope::Stringable );

		$this->assertNotContains( '{all_fields}', array_column( $options, 'tag' ) );
		$this->assertSame( [ 'tag' => '{entry_id}', 'label' => 'Entry ID', 'type' => '', 'depth' => 0 ], $options[0] );
		$this->assertSame( 1, end( $options )['depth'] );
	}

	public function test_fields_outside_a_form_screen_get_no_menu(): void {
		Functions\when( 'get_post' )->justReturn( null );

		ob_start();
		MergeTagMenu::render( [ 'key' => 'field_form_email_subject' ] );
		MergeTagMenu::render( [ 'key' => 'field_other', 'merge_tags' => FieldScope::All ] );

		$this->assertSame( '', ob_get_clean() );
	}

	public function test_a_setting_on_a_form_screen_gets_a_menu_of_escaped_tags(): void {
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 12, 'post_type' => 'af_form' ] );
		Functions\when( 'get_post_meta' )->justReturn( 'form_menu' );
		Functions\when( 'wp_parse_args' )->alias( fn( array $args, array $defaults ) => array_merge( $defaults, $args ) );
		Functions\when( 'acf_get_field_groups' )->justReturn( [ [ 'key' => 'group_a', 'location' => [ [ [ 'param' => 'af_form', 'operator' => '==', 'value' => 'form_menu' ] ] ] ] ] );
		Functions\when( 'acf_get_fields' )->justReturn( [ [ 'key' => 'field_a', 'name' => 'a"b', 'label' => 'A <b>label</b>', 'type' => 'date_picker' ] ] );

		FormRepository::register( [ 'key' => 'form_menu' ] );

		ob_start();
		MergeTagMenu::render( [ 'key' => 'field_form_email_subject' ] );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'aria-expanded="false">Insert field</button>', $html );
		$this->assertStringContainsString( 'data-tag="{field:a&quot;b}" data-depth="0"><span>A label</span><span class="af-merge-tags-type">date picker</span>', $html );
		$this->assertStringNotContainsString( '{all_fields}', $html );
	}

	public function test_every_field_with_a_menu_is_a_settings_field(): void {
		$this->assertSame(
			[],
			array_diff( array_keys( MergeTagMenu::FIELDS ), array_keys( SettingsFieldsTest::LEGACY_FIELDS + SettingsFieldsTest::LEGACY_EMAIL_FIELDS ) )
		);
	}
}
