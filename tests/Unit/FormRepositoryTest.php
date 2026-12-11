<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\FieldScope;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Tests\TestCase;

class FormRepositoryTest extends TestCase {

	const FIELDS = [
		[ 'key' => 'field_name', 'name' => 'name', 'type' => 'text' ],
		[ 'key' => 'field_email', 'name' => 'email', 'type' => 'email' ],
		[ 'key' => 'field_intro', 'name' => 'intro', 'type' => 'message' ],
		[ 'key' => 'field_rows', 'name' => 'rows', 'type' => 'flexible_content' ],
		[ 'key' => 'field_map', 'name' => 'map', 'type' => 'google_map' ],
	];

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'wp_parse_args' )->alias( fn( array $args, array $defaults ) => array_merge( $defaults, $args ) );
	}

	public function test_a_registered_form_is_found_without_a_query(): void {
		Functions\expect( 'get_posts' )->never();

		$registered = FormRepository::register( [ 'key' => 'form_registered', 'title' => 'In code' ] );

		$this->assertSame( $registered, FormRepository::find( 'form_registered' ) );
		$this->assertSame( 'In code', $registered->title );
	}

	public function test_a_form_without_a_key_is_not_registered(): void {
		$this->assertNull( FormRepository::register( [ 'title' => 'No key' ] ) );
	}

	public function test_a_saved_form_is_looked_up_by_key_then_cached(): void {
		$this->stubFormPost( 12, 'form_saved' );

		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\expect( 'get_posts' )->once()->andReturnUsing( function ( array $query ) {
			$this->assertSame( 'form_key', $query['meta_key'] );
			$this->assertSame( 'form_saved', $query['meta_value'] );
			$this->assertSame( 'ids', $query['fields'] );

			return [ 12 ];
		} );
		Functions\expect( 'wp_cache_set' )->once()->with( 'form_saved', 12, FormRepository::CACHE_GROUP );

		$form = FormRepository::find( 'form_saved' );

		$this->assertSame( 12, $form->postId );
		$this->assertSame( 'Saved', $form->title );
		$this->assertSame( 'Thanks', $form->successMessage );
		$this->assertTrue( $form->createEntries );
	}

	public function test_a_cached_lookup_skips_the_query(): void {
		$this->stubFormPost( 12, 'form_saved' );

		Functions\when( 'wp_cache_get' )->justReturn( 12 );
		Functions\when( 'get_post_status' )->justReturn( 'publish' );
		Functions\expect( 'get_posts' )->never();

		$this->assertSame( 'form_saved', FormRepository::find( 'form_saved' )->key );
	}

	public function test_a_stale_cached_lookup_is_queried_again(): void {
		$this->stubFormPost( 12, 'form_other' );

		Functions\when( 'wp_cache_get' )->justReturn( 12 );
		Functions\when( 'get_post_status' )->justReturn( 'publish' );
		Functions\expect( 'get_posts' )->once()->andReturn( [] );
		Functions\expect( 'wp_cache_set' )->never();

		$this->assertNull( FormRepository::find( 'form_saved' ) );
	}

	public function test_a_form_is_found_by_post_id_and_filtered(): void {
		$this->stubFormPost( 12, 'form_saved' );

		Filters\expectApplied( 'af/form/from_post/key=form_saved' )->once()->andReturnUsing( fn( array $form ) => [ 'title' => 'Filtered' ] + $form );

		$this->assertSame( 'Filtered', FormRepository::find( 12 )->title );
	}

	public function test_a_post_of_another_type_is_not_a_form(): void {
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 5, 'post_type' => 'page', 'post_title' => 'About' ] );

		$this->assertNull( FormRepository::find( 5 ) );
		$this->assertNull( FormRepository::find( 'not-a-key' ) );
	}

	public function test_a_group_belongs_to_a_form_only_through_its_own_form_rule(): void {
		$role_rule = [ 'param' => 'current_user_role', 'operator' => '!=', 'value' => 'administrator' ];

		Functions\when( 'acf_get_field_groups' )->justReturn( [
			[ 'key' => 'group_assigned', 'location' => [ [ $role_rule ], [ self::formRule( 'form_contact' ) ] ] ],
			[ 'key' => 'group_role_only', 'location' => [ [ $role_rule ] ] ],
			[ 'key' => 'group_other_form', 'location' => [ [ self::formRule( 'form_other' ) ], [ $role_rule ] ] ],
			[ 'key' => 'group_not_this_form', 'location' => [ [ [ 'operator' => '!=' ] + self::formRule( 'form_contact' ) ] ] ],
		] );

		$this->assertSame( [ 'group_assigned' ], array_column( FormRepository::fieldGroups( 'form_contact' ), 'key' ) );
	}

	public function test_a_theme_can_still_add_a_group_through_the_filter(): void {
		Functions\when( 'acf_get_field_groups' )->justReturn( [] );
		Filters\expectApplied( 'af/form/field_groups' )->once()->andReturn( [ [ 'key' => 'group_shared' ] ] );

		$this->assertSame( [ [ 'key' => 'group_shared' ] ], FormRepository::fieldGroups( 'form_contact' ) );
	}

	public function test_the_public_lookup_takes_keys_only(): void {
		$this->stubFormPost( 12, 'form_saved' );

		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'get_posts' )->justReturn( [] );

		$registered = FormRepository::register( [ 'key' => 'form_in-code' ] );

		$this->assertNotNull( FormRepository::find( 12 ) );
		$this->assertNull( FormRepository::findPublic( '12' ) );
		$this->assertNull( FormRepository::findPublic( 'form_saved' ) );
		$this->assertSame( $registered, FormRepository::findPublic( 'form_in-code' ) );
	}

	public function test_a_published_form_is_found_by_the_public_lookup(): void {
		$this->stubFormPost( 12, 'form_saved' );

		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'wp_cache_set' )->justReturn( true );
		Functions\expect( 'get_posts' )->once()->andReturnUsing( function ( array $query ) {
			$this->assertSame( 'publish', $query['post_status'] );

			return [ 12 ];
		} );

		$this->assertSame( 12, FormRepository::findPublic( 'form_saved' )->postId );
	}

	public function test_a_malformed_key_is_not_registered(): void {
		$this->assertNull( FormRepository::register( [ 'key' => 'form_contact us' ] ) );
		$this->assertNull( FormRepository::register( [ 'key' => 'contact' ] ) );
	}

	public function test_field_groups_are_filtered_per_key(): void {
		Functions\expect( 'acf_get_field_groups' )->once()->with( [ 'af_form' => 'form_contact' ] )->andReturn( [ [ 'key' => 'group_a' ] ] );
		Filters\expectApplied( 'af/form/field_groups/key=form_contact' )->once()->andReturn( [ [ 'key' => 'group_b' ] ] );

		$this->assertSame( [ [ 'key' => 'group_b' ] ], FormRepository::fieldGroups( 'form_contact' ) );
	}

	public function test_stringable_scope_drops_composite_fields(): void {
		$this->stubFields();

		$this->assertCount( 5, FormRepository::fields( 'form_contact' ) );
		$this->assertSame(
			[ 'name', 'email', 'intro', 'map' ],
			array_column( FormRepository::fields( 'form_contact', FieldScope::Stringable ), 'name' )
		);
	}

	public function test_input_fields_are_the_supported_fields_that_take_input(): void {
		$this->stubFields();

		$form = Form::fromArray( [ 'key' => 'form_contact' ] );

		$this->assertSame( [ 'name', 'email' ], array_column( FormRepository::inputFields( $form, [] ), 'name' ) );
	}

	public function test_input_fields_honour_exclusions_by_key_or_name(): void {
		$this->stubFields();

		$form = Form::fromArray( [ 'key' => 'form_contact' ] );

		$this->assertSame( [ 'email' ], array_column( FormRepository::inputFields( $form, [ 'exclude_fields' => 'field_name, intro' ] ), 'name' ) );
		$this->assertSame( [ 'name' ], array_column( FormRepository::inputFields( $form, [ 'exclude_fields' => [ 'email' ] ] ), 'name' ) );
	}

	public function test_form_keys_start_with_the_prefix(): void {
		$this->assertTrue( FormRepository::isKey( 'form_abc' ) );
		$this->assertTrue( FormRepository::isKey( 'form_contact-us_2' ) );
		$this->assertFalse( FormRepository::isKey( 'form_' ) );
		$this->assertFalse( FormRepository::isKey( 'form_a b' ) );
		$this->assertFalse( FormRepository::isKey( "form_a\n" ) );
		$this->assertFalse( FormRepository::isKey( 'form_a/../b' ) );
		$this->assertFalse( FormRepository::isKey( 'abc' ) );
		$this->assertFalse( FormRepository::isKey( 12 ) );
	}

	private function stubFormPost( int $post_id, string $key ): void {
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => $post_id, 'post_type' => 'af_form', 'post_title' => 'Saved' ] );
		Functions\when( 'get_post_meta' )->justReturn( $key );
		Functions\when( 'get_field' )->alias( fn( string $name ) => [
			'form_description'     => 'About this form',
			'form_success_message' => 'Thanks',
			'form_create_entries'  => 1,
		][ $name ] );
	}

	private function stubFields(): void {
		Functions\when( 'acf_get_field_groups' )->justReturn( [ [ 'key' => 'group_a', 'location' => [ [ self::formRule( 'form_contact' ) ] ] ] ] );
		Functions\when( 'acf_get_fields' )->justReturn( self::FIELDS );
	}

	private static function formRule( string $form_key ): array {
		return [
			'param'    => 'af_form',
			'operator' => '==',
			'value'    => $form_key,
		];
	}
}
