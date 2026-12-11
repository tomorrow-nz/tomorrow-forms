<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use Tomorrow\Forms\Admin\SettingsFields;
use Tomorrow\Forms\Drafts;
use Tomorrow\Forms\Forms;
use Tomorrow\Tests\TestCase;

class DraftsTest extends TestCase {

	const SAVING_FORM = [ 'key' => 'form_enrol', 'save_progress' => true ];

	const PLAIN_FORM = [ 'key' => 'form_enrol' ];

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'get_current_user_id' )->justReturn( 3 );

		Functions\stubTranslationFunctions();
		Functions\when( 'plugins_url' )->alias( fn( string $path ) => 'https://example.test/wp-content/plugins/tomorrow-forms/' . $path );
		Functions\when( 'add_query_arg' )->alias( fn( string $key, string $value, string $url ) => "{$url}?{$key}={$value}" );
	}

	public function test_init_registers_every_hook(): void {
		Drafts::init();

		$this->assertNotFalse( has_filter( 'af/form/settings_fields', [ Drafts::class, 'addFormField' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/from_post', [ Drafts::class, 'load' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/attributes', [ Drafts::class, 'addAttributes' ] ) );
		$this->assertNotFalse( has_action( 'af/form/enqueue', [ Drafts::class, 'enqueue' ] ) );
	}

	public function test_the_toggle_goes_at_the_end_of_the_display_tab(): void {
		$keys = array_column( Drafts::addFormField( SettingsFields::group() )['fields'], 'key' );

		$this->assertSame( array_search( 'field_form_restrictions_tab', $keys, true ) - 1, array_search( Drafts::FIELD_KEY, $keys, true ) );
		$this->assertSame( 'field_form_success_message', $keys[ array_search( Drafts::FIELD_KEY, $keys, true ) - 1 ] );
	}

	public function test_the_toggle_is_off_by_default(): void {
		$fields = Drafts::addFormField( SettingsFields::group() )['fields'];
		$toggle = $fields[ array_search( Drafts::FIELD_KEY, array_column( $fields, 'key' ), true ) ];

		$this->assertSame( 'true_false', $toggle['type'] );
		$this->assertSame( Drafts::FIELD_NAME, $toggle['name'] );
		$this->assertSame( 0, $toggle['default_value'] );
	}

	public function test_the_toggle_is_appended_when_there_is_no_display_tab(): void {
		$group = Drafts::addFormField( [ 'fields' => [ [ 'key' => 'field_other', 'type' => 'text' ] ] ] );

		$this->assertSame( [ 'field_other', Drafts::FIELD_KEY ], array_column( $group['fields'], 'key' ) );
	}

	public function test_a_field_group_that_is_not_an_array_is_left_alone(): void {
		$this->assertFalse( Drafts::addFormField( false ) );
	}

	public function test_the_setting_is_loaded_from_the_form_post(): void {
		Functions\when( 'get_field' )->alias( fn( string $selector, mixed $post_id = false ) => Drafts::FIELD_NAME === $selector && 12 === $post_id ? '1' : null );

		$this->assertTrue( Drafts::load( [ 'key' => 'form_enrol' ], (object) [ 'ID' => 12 ] )['save_progress'] );
		$this->assertFalse( Drafts::load( [ 'key' => 'form_enrol' ], (object) [ 'ID' => 13 ] )['save_progress'] );
	}

	public function test_a_form_without_the_setting_gets_no_draft_attributes(): void {
		$this->assertSame( [ 'class' => 'af-form' ], Drafts::addAttributes( [ 'class' => 'af-form' ], self::PLAIN_FORM ) );
		$this->assertSame( [ 'class' => 'af-form' ], Drafts::addAttributes( [ 'class' => 'af-form' ], [ 'key' => 'form_enrol', 'save_progress' => false ] ) );
	}

	public function test_a_saving_form_tells_the_script_where_the_module_is_and_how_long_drafts_last(): void {
		$attributes = Drafts::addAttributes( [ 'class' => 'af-form' ], self::SAVING_FORM );
		$version    = filemtime( Forms::path( Drafts::SCRIPT_PATH ) );

		$this->assertSame( "https://example.test/wp-content/plugins/tomorrow-forms/assets/drafts.js?ver={$version}", $attributes['data-drafts-module'] );
		$this->assertSame( '14', $attributes['data-draft-days'] );
		$this->assertSame( [ 'restored' => 'We restored what you had entered.', 'startOver' => 'Start over' ], $attributes['data-draft-labels'] );
	}

	public function test_the_days_a_draft_lasts_can_be_filtered(): void {
		Filters\expectApplied( Drafts::DAYS_FILTER )->with( 14, self::SAVING_FORM )->andReturn( 3 );

		$this->assertSame( '3', Drafts::addAttributes( [], self::SAVING_FORM )['data-draft-days'] );
	}

	public function test_a_draft_lasts_at_least_a_day(): void {
		Filters\expectApplied( Drafts::DAYS_FILTER )->andReturn( 0 );

		$this->assertSame( '1', Drafts::addAttributes( [], self::SAVING_FORM )['data-draft-days'] );
	}

	public function test_a_draft_is_scoped_to_the_person_and_what_they_are_editing(): void {
		$scope = fn ( array $args ): string => Drafts::addAttributes( [], self::SAVING_FORM, $args )['data-draft-scope'];

		$this->assertSame( $scope( [ 'post' => 41 ] ), $scope( [ 'post' => 41 ] ) );
		$this->assertNotSame( $scope( [ 'post' => 41 ] ), $scope( [ 'post' => 42 ] ) );
		$this->assertNotSame( $scope( [] ), $scope( [ 'user' => 'current' ] ) );

		Functions\when( 'get_current_user_id' )->justReturn( 8 );

		$this->assertNotSame( substr( md5( '3|41|' ), 0, 12 ), $scope( [ 'post' => 41 ] ) );
	}

	public function test_attributes_that_are_not_an_array_are_left_alone(): void {
		$this->assertNull( Drafts::addAttributes( null, self::SAVING_FORM ) );
	}

	public function test_the_module_is_enqueued_only_for_a_saving_form(): void {
		Functions\expect( 'wp_enqueue_script_module' )->once()->with( Drafts::SCRIPT_HANDLE, Mockery::type( 'string' ), [], Mockery::type( 'string' ) );

		Drafts::enqueue( self::PLAIN_FORM );
		Drafts::enqueue( self::SAVING_FORM );
	}
}
