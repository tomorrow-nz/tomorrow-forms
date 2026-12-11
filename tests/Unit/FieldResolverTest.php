<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\FieldResolver;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Tests\TestCase;

class FieldResolverTest extends TestCase {

	const FIELDS = [
		[ 'key' => 'field_name', 'name' => 'name', 'type' => 'text', 'default_value' => 'Ada' ],
		[ 'key' => 'field_staff', 'name' => 'staff_notes', 'type' => 'textarea' ],
		[ 'key' => 'field_region', 'name' => 'region', 'type' => 'select', 'choices' => [ 'north' => 'North', 'south' => 'South' ] ],
		[ 'key' => 'field_intro', 'name' => 'intro', 'type' => 'message' ],
		[ 'key' => 'field_rows', 'name' => 'rows', 'type' => 'flexible_content', 'required' => 1 ],
		[ 'key' => 'field_secret', 'name' => 'secret', 'type' => 'password' ],
	];

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'acf_get_field_groups' )->justReturn( [
			[ 'key' => 'group_a', 'location' => [ [ [ 'param' => 'af_form', 'operator' => '==', 'value' => 'form_contact' ] ] ] ],
		] );
		Functions\when( 'acf_get_fields' )->justReturn( self::FIELDS );
	}

	public function test_a_field_removed_at_render_is_not_accepted_at_submit(): void {
		$on_the_page = true;

		Filters\expectApplied( 'af/field/before_render/name=staff_notes' )->andReturnUsing( function ( array $field ) use ( &$on_the_page ): array|false {
			return $on_the_page ? false : $field;
		} );

		$signed = [ FieldResolver::SIGNED_KEYS => FieldResolver::keys( FieldResolver::fields( self::form(), [] ) ) ];

		$this->assertNotContains( 'field_staff', $signed[ FieldResolver::SIGNED_KEYS ] );

		$on_the_page = false;

		$this->assertContains( 'staff_notes', array_column( FieldResolver::fields( self::form(), $signed ), 'name' ) );
		$this->assertSame( [ 'name', 'region', 'intro', 'rows', 'secret' ], array_column( FieldResolver::offered( self::form(), $signed ), 'name' ) );
	}

	public function test_a_field_removed_since_the_render_is_not_accepted_at_submit(): void {
		$signed = [ FieldResolver::SIGNED_KEYS => [ 'field_name', 'field_staff' ] ];

		Filters\expectApplied( 'af/field/before_render/name=staff_notes' )->andReturn( false );

		$this->assertNotContains( 'staff_notes', array_column( FormRepository::inputFields( self::form(), [] ), 'name' ) );
		$this->assertSame( [ 'name' ], array_column( FieldResolver::offered( self::form(), $signed ), 'name' ) );
	}

	public function test_arguments_without_the_rendered_fields_offer_nothing(): void {
		$this->assertNull( FieldResolver::offered( self::form(), [] ) );
		$this->assertNull( FieldResolver::offered( self::form(), [ FieldResolver::SIGNED_KEYS => 'field_name' ] ) );
		$this->assertSame( [], FieldResolver::offered( self::form(), [ FieldResolver::SIGNED_KEYS => [] ] ) );
	}

	public function test_signed_keys_are_sorted_and_unique(): void {
		$this->assertSame( [ 'field_a', 'field_b' ], FieldResolver::keys( [ [ 'key' => 'field_b' ], [ 'key' => 'field_a' ], [ 'key' => 'field_b' ] ] ) );
	}

	public function test_changes_made_at_render_are_the_contract_at_submit(): void {
		Filters\expectApplied( 'af/field/before_render/key=field_region' )->andReturnUsing( function ( array $field, array $form, array $args ): array {
			$this->assertSame( 'form_contact', $form['key'] );
			$this->assertSame( [ 'licensee' => 4 ], $args );

			unset( $field['choices']['south'] );

			return [ 'required' => 1 ] + $field;
		} );

		$region = array_column( FormRepository::inputFields( self::form(), [ 'licensee' => 4 ] ), null, 'key' )['field_region'];

		$this->assertSame( [ 'north' => 'North' ], $region['choices'] );
		$this->assertSame( 1, $region['required'] );
	}

	public function test_the_filter_sees_the_prefilled_value(): void {
		Filters\expectApplied( 'af/field/before_render/key=field_name' )->once()->andReturnUsing( function ( array $field ): array {
			$this->assertSame( 'By key', $field['value'] );
			$this->assertFalse( $field['hide_admin'] );

			return $field;
		} );

		FieldResolver::fields( self::form(), [ 'values' => [ 'name' => 'By name', 'field_name' => 'By key' ] ] );
	}

	public function test_excluded_fields_never_reach_the_filter(): void {
		Filters\expectApplied( 'af/field/before_render/key=field_name' )->never();

		$fields = FieldResolver::fields( self::form(), [ 'exclude_fields' => 'field_name, staff_notes' ] );

		$this->assertSame( [ 'region', 'intro', 'rows', 'secret' ], array_column( $fields, 'name' ) );
	}

	public function test_fields_stay_in_their_groups_for_the_renderer(): void {
		$groups = FieldResolver::groups( self::form(), [] );

		$this->assertSame( 'group_a', $groups[0]['group']['key'] );
		$this->assertCount( 6, $groups[0]['fields'] );
	}

	public function test_inputs_are_the_supported_fields_that_take_input(): void {
		$this->assertSame(
			[ 'name', 'staff_notes', 'region', 'secret' ],
			array_column( FieldResolver::inputs( FieldResolver::fields( self::form(), [] ) ), 'name' )
		);
	}

	public function test_password_fields_are_named_by_key_and_name(): void {
		$this->assertSame( [ 'field_secret', 'secret' ], FieldResolver::secretNames( self::form() ) );
	}

	private static function form(): Form {
		return Form::fromArray( [ 'key' => 'form_contact' ] );
	}
}
