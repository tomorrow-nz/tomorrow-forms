<?php

namespace Tomorrow\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tomorrow\Forms\Groups;

final class GroupsTest extends TestCase {

	public function test_sub_fields_post_under_the_group_and_take_its_values(): void {
		$fields = Groups::subFields( $this->group( [ 'value' => [ 'phone' => '021', 'field_email' => 'a@b.test' ] ] ) );

		$this->assertSame( [ 'field_phone', 'field_email', 'field_other', 'field_file' ], array_column( $fields, 'key' ) );
		$this->assertSame( 'acf[field_contact][field_phone]', $fields[0]['_input_name'] );
		$this->assertSame( 'field_contact-field_phone', $fields[0]['_id_path'] );
		$this->assertSame( [ '021', 'a@b.test', '', '' ], array_column( $fields, 'value' ) );
	}

	public function test_sub_fields_that_cannot_be_shown_are_reported_at_any_depth(): void {
		$group = $this->group();

		$group['sub_fields'][] = [ 'key' => 'field_inner', 'name' => 'inner', 'type' => 'group', 'sub_fields' => [ [ 'key' => 'field_rows', 'name' => 'rows', 'type' => 'flexible_content' ] ] ];

		$this->assertSame( [ 'field_rows' ], array_column( Groups::unsupported( $group ), 'key' ) );
	}

	public function test_a_file_can_sit_in_a_group_but_not_in_a_repeater_row(): void {
		$repeater = [ 'type' => 'repeater', 'sub_fields' => [ $this->group() ] ] + $this->group();

		$this->assertSame( [], array_column( Groups::unsupported( $this->group() ), 'key' ) );
		$this->assertSame( [ 'field_file' ], array_column( Groups::unsupported( $repeater ), 'key' ) );
	}

	public function test_posted_values_are_stored_by_sub_field_key_with_hidden_ones_emptied(): void {
		$stored = Groups::storable( $this->group(), [ 'field_phone' => '021', 'field_email' => [ 'x' ], 'field_other' => 'hidden', 'field_unknown' => 'x' ] );

		$this->assertSame( [ 'field_phone' => '021', 'field_email' => '', 'field_other' => '', 'field_file' => '' ], $stored );
		$this->assertSame( 'shown', Groups::storable( $this->group(), [ 'field_email' => 'a@b.test', 'field_other' => 'shown' ] )['field_other'] );
	}

	public function test_only_shown_sub_fields_are_submitted(): void {
		$group = $this->group( [ '_input' => [ 'field_phone' => '021', 'field_email' => '', 'field_other' => '' ] ] );

		$this->assertSame( [ 'field_phone' => '021', 'field_email' => '', 'field_file' => '' ], array_column( Groups::submitted( $group ), '_input', 'key' ) );
	}

	private function group( array $extra = [] ): array {
		return $extra + [
			'key'        => 'field_contact',
			'name'       => 'contact',
			'type'       => 'group',
			'sub_fields' => [
				[ 'key' => 'field_phone', 'name' => 'phone', 'type' => 'text' ],
				[ 'key' => 'field_email', 'name' => 'email', 'type' => 'email' ],
				[ 'key' => 'field_other', 'name' => 'other', 'type' => 'text', 'conditional_logic' => [ [ [ 'field' => 'field_email', 'operator' => '!=empty' ] ] ] ],
				[ 'key' => 'field_file', 'name' => 'file', 'type' => 'file' ],
			],
		];
	}
}
