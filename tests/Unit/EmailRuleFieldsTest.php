<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Admin\EmailRuleFields;
use Tomorrow\Forms\Admin\SettingsFields;
use Tomorrow\Tests\TestCase;

class EmailRuleFieldsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
	}

	public function test_the_rules_close_each_email(): void {
		$group  = EmailRuleFields::add( SettingsFields::group() );
		$emails = array_column( $group['fields'], null, 'key' )['field_form_emails'];
		$keys   = array_column( $emails['sub_fields'], 'key' );

		$this->assertSame( [ 'field_form_email_content', EmailRuleFields::RULES_KEY, EmailRuleFields::MATCH_KEY ], array_slice( $keys, -3 ) );
		$this->assertSame( [ 'conditions', 'conditions_match' ], array_slice( array_column( $emails['sub_fields'], 'name' ), -2 ) );
		$this->assertSame( count( SettingsFields::group()['fields'] ), count( $group['fields'] ) );
	}

	public function test_the_value_is_hidden_for_the_empty_operators(): void {
		$group = EmailRuleFields::add( SettingsFields::group() );
		$rules = array_column( array_column( $group['fields'], null, 'key' )['field_form_emails']['sub_fields'], null, 'key' )[ EmailRuleFields::RULES_KEY ];
		$value = array_column( $rules['sub_fields'], null, 'key' )[ EmailRuleFields::VALUE_KEY ];

		$this->assertSame( [ 'empty', 'not_empty' ], array_column( $value['conditional_logic'][0], 'value' ) );
		$this->assertSame( 'is', array_column( $rules['sub_fields'], null, 'key' )[ EmailRuleFields::OPERATOR_KEY ]['default_value'] );
	}

	public function test_a_group_without_fields_is_left_alone(): void {
		$this->assertSame( 'x', EmailRuleFields::add( 'x' ) );
		$this->assertSame( [ 'title' => 'x' ], EmailRuleFields::add( [ 'title' => 'x' ] ) );
	}

	public function test_choices_list_submitted_fields_and_group_sub_fields(): void {
		$fields = [
			[ 'key' => 'field_name', 'name' => 'name', 'label' => 'Name', 'type' => 'text' ],
			[ 'key' => 'field_secret', 'name' => 'secret', 'label' => 'Password', 'type' => 'password' ],
			[ 'key' => 'field_intro', 'name' => 'intro', 'label' => 'Intro', 'type' => 'message' ],
			[ 'key' => 'field_total', 'name' => 'total', 'label' => '', 'type' => 'calculated' ],
			[ 'key' => 'field_rows', 'name' => 'rows', 'label' => 'People', 'type' => 'repeater', 'sub_fields' => [ [ 'key' => 'field_person', 'name' => 'person', 'type' => 'text' ] ] ],
			[ 'key' => 'field_map', 'name' => 'map', 'label' => 'Map', 'type' => 'google_map' ],
			[
				'key'        => 'field_contact',
				'name'       => 'contact',
				'label'      => 'Contact <em>details</em>',
				'type'       => 'group',
				'sub_fields' => [ [ 'key' => 'field_city', 'name' => 'city', 'label' => 'City', 'type' => 'text' ] ],
			],
		];

		$this->assertSame(
			[
				'field_name'  => 'Name',
				'field_total' => 'total',
				'field_rows'  => 'People',
				'field_city'  => 'Contact details → City',
			],
			EmailRuleFields::choices( $fields )
		);
	}

	public function test_choices_wait_for_a_saved_form(): void {
		Functions\when( 'get_post' )->justReturn( null );

		$this->assertSame( [ 'choices' => [] ], EmailRuleFields::fieldChoices( [ 'choices' => [] ] ) );
	}
}
