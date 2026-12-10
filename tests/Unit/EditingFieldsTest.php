<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Editing\Fields;
use Tomorrow\Tests\TestCase;

class EditingFieldsTest extends TestCase {

	const LEGACY_EDITING_FIELDS = [
		'field_form_editing_tab'                    => '',
		'field_form_editing_posts_enabled'          => 'form_editing_posts_enabled',
		'field_form_editing_post_type'              => 'form_editing_post_type',
		'field_form_editing_post_status'            => 'form_editing_post_status',
		'field_form_editing_post_title'             => 'form_editing_post_title',
		'field_form_editing_post_content'           => 'form_editing_post_content',
		'field_form_editing_posts_map_all_fields'   => 'form_editing_posts_map_all_fields',
		'field_form_editing_posts_custom_fields'    => 'form_editing_posts_custom_fields',
		'field_form_editing_divider'                => 'Editing divider',
		'field_form_editing_users_enabled'          => 'form_editing_users_enabled',
		'field_form_editing_user_role'              => 'form_editing_user_role',
		'field_form_editing_user_email'             => 'form_editing_user_email',
		'field_form_editing_user_username'          => 'form_editing_user_username',
		'field_form_editing_user_first_name'        => 'form_editing_user_first_name',
		'field_form_editing_user_last_name'         => 'form_editing_user_last_name',
		'field_form_editing_user_password'          => 'form_editing_user_password',
		'field_form_editing_user_send_notification' => 'form_editing_user_send_notification',
		'field_form_editing_users_map_all_fields'   => 'form_editing_users_map_all_fields',
		'field_form_editing_users_custom_fields'    => 'form_editing_users_custom_fields',
	];

	const LEGACY_RESTRICTION_FIELDS = [
		'field_form_restriction_edit_own_posts'         => 'form_restriction_edit_own_posts',
		'field_form_restriction_edit_own_posts_message' => 'form_restriction_edit_own_posts_message',
	];

	const LEGACY_TYPES = [
		'field_form_editing_posts_enabled'          => 'true_false',
		'field_form_editing_post_type'              => 'select',
		'field_form_editing_post_status'            => 'select',
		'field_form_editing_post_title'             => 'field_picker',
		'field_form_editing_post_content'           => 'field_picker',
		'field_form_editing_posts_custom_fields'    => 'checkbox',
		'field_form_editing_user_role'              => 'select',
		'field_form_editing_user_email'             => 'field_picker',
		'field_form_editing_user_username'          => 'field_picker',
		'field_form_editing_user_first_name'        => 'field_picker',
		'field_form_editing_user_last_name'         => 'field_picker',
		'field_form_editing_user_password'          => 'field_picker',
		'field_form_editing_user_send_notification' => 'true_false',
		'field_form_editing_users_custom_fields'    => 'checkbox',
		'field_form_restriction_edit_own_posts'     => 'true_false',
	];

	const CORE = [
		[ 'key' => 'field_form_display_tab', 'name' => '', 'type' => 'tab' ],
		[ 'key' => 'field_form_restrictions_tab', 'name' => '', 'type' => 'tab' ],
		[ 'key' => 'field_form_require_login', 'name' => 'form_require_login', 'type' => 'true_false' ],
		[ 'key' => 'field_form_entries_tab', 'name' => '', 'type' => 'tab' ],
		[ 'key' => 'field_form_create_entries', 'name' => 'form_create_entries', 'type' => 'true_false' ],
	];

	protected function setUp(): void {
		parent::setUp();
		Functions\stubTranslationFunctions();
	}

	public function test_the_editing_tab_keeps_every_legacy_key_and_name_in_order(): void {
		$fields = Fields::add( [ 'fields' => self::CORE ] )['fields'];
		$added  = array_slice( array_column( $fields, 'name', 'key' ), -count( self::LEGACY_EDITING_FIELDS ), null, true );

		$this->assertSame( self::LEGACY_EDITING_FIELDS, $added );
	}

	public function test_field_types_match_the_saved_data(): void {
		$types = array_column( Fields::add( [ 'fields' => self::CORE ] )['fields'], 'type', 'key' );

		$this->assertEquals( self::LEGACY_TYPES, array_intersect_key( $types, self::LEGACY_TYPES ) );
	}

	public function test_the_author_restriction_sits_at_the_end_of_the_restrictions_tab(): void {
		$keys = array_column( Fields::add( [ 'fields' => self::CORE ] )['fields'], 'key' );

		$this->assertSame(
			[ 'field_form_require_login', ...array_keys( self::LEGACY_RESTRICTION_FIELDS ), 'field_form_entries_tab' ],
			array_slice( $keys, 2, 4 )
		);

		$names = array_column( Fields::add( [ 'fields' => self::CORE ] )['fields'], 'name', 'key' );

		$this->assertSame( self::LEGACY_RESTRICTION_FIELDS, array_intersect_key( $names, self::LEGACY_RESTRICTION_FIELDS ) );
	}

	public function test_no_key_is_registered_twice(): void {
		$keys = array_column( Fields::add( [ 'fields' => self::CORE ] )['fields'], 'key' );

		$this->assertSame( $keys, array_unique( $keys ) );
	}

	public function test_restriction_fields_are_appended_when_the_tab_is_missing(): void {
		$keys = array_column( Fields::add( [ 'fields' => [] ] )['fields'], 'key' );

		$this->assertSame( array_keys( self::LEGACY_RESTRICTION_FIELDS ), array_slice( $keys, 0, 2 ) );
	}

	public function test_username_and_password_default_to_the_legacy_choices(): void {
		$fields = array_column( Fields::add( [ 'fields' => self::CORE ] )['fields'], null, 'key' );

		$this->assertSame( [ 'field' => 'same_as_email' ], $fields['field_form_editing_user_username']['default_value'] );
		$this->assertSame( [ 'field' => 'generate' ], $fields['field_form_editing_user_password']['default_value'] );
		$this->assertArrayHasKey( 'same_as_email', $fields['field_form_editing_user_username']['choices'] );
		$this->assertArrayHasKey( 'generate', $fields['field_form_editing_user_password']['choices'] );
	}

	public function test_only_password_fields_can_be_picked_as_the_password(): void {
		$fields = array_column( Fields::add( [ 'fields' => self::CORE ] )['fields'], null, 'key' );

		$this->assertSame( 'password', $fields['field_form_editing_user_password']['field_type'] );
		$this->assertArrayNotHasKey( 'field_type', $fields['field_form_editing_user_email'] );
	}

	public function test_custom_fields_only_show_when_not_mapping_all(): void {
		$fields = array_column( Fields::add( [ 'fields' => self::CORE ] )['fields'], null, 'key' );

		$this->assertSame(
			[
				[
					[ 'field' => 'field_form_editing_posts_enabled', 'operator' => '==', 'value' => '1' ],
					[ 'field' => 'field_form_editing_posts_map_all_fields', 'operator' => '==', 'value' => '0' ],
				],
			],
			$fields['field_form_editing_posts_custom_fields']['conditional_logic']
		);
	}

	public function test_a_malformed_group_is_left_alone(): void {
		$this->assertNull( Fields::add( null ) );
	}
}
