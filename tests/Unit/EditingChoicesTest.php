<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Editing\Choices;
use Tomorrow\Tests\TestCase;

class EditingChoicesTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 3, 'post_type' => 'af_form' ] );
		Functions\when( 'get_post_meta' )->justReturn( 'form_edit' );
		Functions\when( 'acf_get_field_groups' )->justReturn( [
			[
				'key'      => 'group_a',
				'location' => [ [ [ 'param' => 'af_form', 'operator' => '==', 'value' => 'form_edit' ] ] ],
			],
		] );
		Functions\when( 'acf_get_fields' )->justReturn( [
			[ 'key' => 'field_title', 'label' => 'Title', 'name' => 'title', 'type' => 'text' ],
			[ 'key' => 'field_rows', 'label' => 'Rows', 'name' => 'rows', 'type' => 'flexible_content' ],
		] );
	}

	public function test_a_picker_offers_none_fixed_choices_custom_and_the_forms_fields(): void {
		$choices = Choices::picker( [
			'allow_null'   => 1,
			'allow_custom' => 1,
			'placeholder'  => 'None',
			'choices'      => [ 'same_as_email' => 'Same as email' ],
		] );

		$this->assertSame(
			[
				''              => '- None -',
				'same_as_email' => 'Same as email',
				'custom'        => 'Custom format',
				'Fields'        => [ 'field_title' => 'Title' ],
			],
			$choices
		);
	}

	public function test_a_picker_without_null_or_custom_offers_only_its_choices_and_fields(): void {
		$this->assertSame(
			[ 'generate', 'Fields' ],
			array_keys( Choices::picker( [ 'choices' => [ 'generate' => 'Auto-generate' ] ] ) )
		);
	}

	public function test_a_picker_limited_to_a_field_type_offers_only_fields_of_that_type(): void {
		Functions\when( 'acf_get_fields' )->justReturn( [
			[ 'key' => 'field_title', 'label' => 'Title', 'name' => 'title', 'type' => 'text' ],
			[ 'key' => 'field_pass', 'label' => 'Password', 'name' => 'pass', 'type' => 'password' ],
		] );

		$choices = Choices::picker( [ 'choices' => [ 'generate' => 'Auto-generate' ], 'field_type' => 'password' ] );

		$this->assertSame( [ 'generate' => 'Auto-generate', 'Fields' => [ 'field_pass' => 'Password' ] ], $choices );
	}

	public function test_custom_field_mapping_lists_every_form_field(): void {
		$field = Choices::formFields( [ 'choices' => [] ] );

		$this->assertSame( [ 'field_title' => 'Title', 'field_rows' => 'Rows' ], $field['choices'] );
	}

	public function test_statuses_and_roles_become_choices(): void {
		Functions\when( 'get_post_stati' )->justReturn( [ 'draft' => (object) [ 'label' => 'Draft' ] ] );
		Functions\when( 'wp_roles' )->justReturn( (object) [ 'roles' => [ 'subscriber' => [ 'name' => 'Subscriber' ] ] ] );

		$this->assertSame( [ 'draft' => 'Draft' ], Choices::postStatuses( [] )['choices'] );
		$this->assertSame( [ 'subscriber' => 'Subscriber' ], Choices::roles( [] )['choices'] );
	}
}
