<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use ReflectionProperty;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Submission;
use Tomorrow\Tests\TestCase;

class CompatTest extends TestCase {

	const FIELDS = [
		[ 'key' => 'field_email', 'name' => 'email', 'type' => 'email', 'value' => 'ada@example.com', '_input' => 'ada@example.com' ],
		[ 'key' => 'field_region', 'name' => 'region', 'type' => 'select', 'value' => 'north', '_input' => 'north' ],
	];

	public static function setUpBeforeClass(): void {
		require_once dirname( __DIR__, 2 ) . '/src/functions.php';
		require_once dirname( __DIR__, 2 ) . '/src/compat.php';
	}

	protected function setUp(): void {
		parent::setUp();

		new ReflectionProperty( Forms::class, 'submission' )->setValue( null, null );
	}

	public function test_nothing_is_submitted_until_a_submission_begins(): void {
		$this->assertFalse( af_has_submission() );
		$this->assertFalse( af_submission_failed() );
		$this->assertFalse( af_get_field( 'email' ) );
		$this->assertNull( AF()->submission );
		$this->assertTrue( empty( AF()->submission['args']['licensee'] ) );
		$this->assertSame( [], AF()->classes );
	}

	public function test_submitted_values_read_by_name_or_key(): void {
		$this->begin();

		$this->assertTrue( af_has_submission() );
		$this->assertSame( 'ada@example.com', af_get_field( 'email' ) );
		$this->assertSame( 'north', af_get_field( 'field_region' ) );
		$this->assertSame( self::FIELDS[1], af_get_field_object( 'region' ) );
		$this->assertFalse( af_get_field( 'missing' ) );
	}

	public function test_fields_can_be_passed_in(): void {
		$this->assertSame( 'north', af_get_field( 'region', self::FIELDS ) );
	}

	public function test_the_shim_reads_as_the_legacy_submission_array(): void {
		$this->begin( [ 'licensee' => 4 ] );

		$this->assertSame( 4, AF()->submission['args']['licensee'] );
		$this->assertFalse( empty( AF()->submission['args']['licensee'] ) );
		$this->assertSame( 'form_contact', AF()->submission['form']['key'] );
		$this->assertSame( self::FIELDS, AF()->submission['fields'] );
	}

	public function test_the_shim_takes_writes_that_later_reads_see(): void {
		$submission = $this->begin( [ 'licensee' => 4 ] );

		AF()->submission['origin_url'] = 'https://example.test/apply/';
		AF()->submission['args']['licensee'] = 5;
		$submission->addError( 'Try again later' );

		$this->assertSame( 'https://example.test/apply/', AF()->submission['origin_url'] );
		$this->assertSame( 5, AF()->submission['args']['licensee'] );
		$this->assertSame( [ 'Try again later' ], AF()->submission['errors'] );
		$this->assertSame( self::FIELDS, AF()->submission['fields'] );

		AF()->submission['origin_url'] = '';

		$this->assertSame( '', AF()->submission['origin_url'] );
	}

	public function test_writes_to_the_shim_end_with_their_submission(): void {
		AF()->submission['origin_url'] = 'https://example.test/nowhere/';

		$this->assertNull( AF()->submission );

		$this->begin();
		AF()->submission['origin_url'] = 'https://example.test/apply/';
		$this->begin();

		$this->assertSame( '', AF()->submission['origin_url'] );
	}

	public function test_errors_fail_the_submission(): void {
		$submission = $this->begin();

		Functions\expect( 'acf_add_validation_error' )->once()->with( 'acf[field_email]', 'Bad address' );

		af_add_error( 'email', 'Bad address' );
		$this->assertFalse( af_submission_failed() );

		af_add_submission_error( 'Try again later' );

		$this->assertTrue( af_submission_failed( 'form_contact' ) );
		$this->assertFalse( af_submission_failed( 'form_other' ) );
		$this->assertSame( [ 'Try again later' ], $submission->errors );
	}

	public function test_the_legacy_classes_come_from_the_filter(): void {
		$mailchimp = new \stdClass();

		Filters\expectApplied( 'tomorrow/forms/legacy_classes' )->with( [] )->andReturn( [ 'pro_core_mailchimp' => $mailchimp ] );

		$this->assertSame( $mailchimp, AF()->classes['pro_core_mailchimp'] );
	}

	public function test_the_submission_array_can_be_extended(): void {
		$submission = $this->begin();

		Filters\expectApplied( 'tomorrow/forms/submission_array' )
			->with( \Mockery::type( 'array' ), $submission )
			->andReturnUsing( fn( array $legacy ) => $legacy + [ 'post' => 44 ] );

		$this->assertSame( 44, AF()->submission['post'] );
		$this->assertSame( 'form_contact', AF()->submission['form']['key'] );
	}

	public function test_a_submission_is_matched_to_its_form_instance(): void {
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );

		$this->begin( [ 'redirect' => '/thanks', 'id' => 'sidebar' ] );

		$hash = af_form_instance_hash( 'form_contact', [ 'id' => 'sidebar', 'redirect' => '/thanks' ] );

		$this->assertSame( md5( '{"form":"form_contact","id":"sidebar","redirect":"\/thanks"}' ), $hash );
		$this->assertTrue( af_has_submission( $hash ) );
		$this->assertTrue( af_has_submission() );
		$this->assertFalse( af_has_submission( af_form_instance_hash( 'form_contact', [ 'id' => 'footer' ] ) ) );
	}

	public function test_tomorrow_form_renders_and_advanced_form_is_its_alias(): void {
		Actions\expectDone( 'af/form/render' )->twice()->with( 'form_contact', [ 'echo' => false ] )->whenHappen( function (): void {
			echo '<form>';
		} );

		$this->assertSame( '<form>', tomorrow_form( 'form_contact', [ 'echo' => false ] ) );
		$this->assertSame( '<form>', advanced_form( 'form_contact', [ 'echo' => false ] ) );
	}

	public function test_advanced_form_goes_through_the_render_action(): void {
		Actions\expectDone( 'af/form/render' )->twice()->with( 'form_contact', [ 'echo' => false ] )->whenHappen( function (): void {
			echo '<form>';
		} );

		$this->assertSame( '<form>', advanced_form( 'form_contact', [ 'echo' => false ] ) );

		Actions\expectDone( 'af/form/render' )->once()->with( 12, [] )->whenHappen( function (): void {
			echo '<form id="12">';
		} );

		ob_start();
		advanced_form( 'form_contact', [ 'echo' => false ] );
		advanced_form( 12 );

		$this->assertSame( '<form id="12">', ob_get_clean() );
	}

	public function test_sub_fields_are_picked_by_a_selector(): void {
		$city  = [ 'key' => 'field_city', 'name' => 'city' ];
		$field = [
			'name'       => 'address',
			'value'      => [ 'place' => [ 'city' => 'Napier' ] ],
			'sub_fields' => [ [ 'key' => 'field_place', 'name' => 'place', 'sub_fields' => [ $city ] ] ],
		];

		Functions\when( 'acf_search_fields' )->alias( fn( string $name, array $fields ) => array_column( $fields, null, 'name' )[ $name ] ?? false );

		$this->assertSame( $city, af_pick_sub_field( $field, [ 'place', 'city' ] ) );
		$this->assertSame( 'Napier', af_pick_sub_field_value( $field, [ 'place', 'city' ] ) );
		$this->assertFalse( af_pick_sub_field_value( $field, [ 'place', 'street' ] ) );
	}

	public function test_the_form_lookups_the_plugin_exposed_still_exist(): void {
		Functions\when( 'wp_parse_args' )->alias( fn( array $args, array $defaults ) => array_merge( $defaults, $args ) );
		Functions\when( 'plugins_url' )->alias( fn( string $path ) => 'https://example.test/wp-content/plugins/tomorrow-forms/' . $path );
		Functions\when( 'get_post' )->justReturn( null );
		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'get_posts' )->justReturn( [] );

		af_register_form( [ 'key' => 'form_lookup', 'title' => 'Lookup' ] );

		$this->assertSame( 'Lookup', af_form_from_key( 'form_lookup' )['title'] );
		$this->assertFalse( af_form_from_key( 'form_nowhere-registered' ) );
		$this->assertFalse( af_form_from_post( 99 ) );
		$this->assertFalse( af_get_valid_form( [ 'title' => 'No key' ] ) );
		$this->assertSame( false, af_get_valid_form( [ 'key' => 'form_x' ] )['create_entries'] );
		$this->assertSame( 'https://example.test/wp-content/plugins/tomorrow-forms/assets/forms.js', af_assets_url( 'forms.js' ) );

		foreach ( [ 'af_enqueue', 'af_form_post_from_key', 'af_save_field_to_post' ] as $function ) {
			$this->assertTrue( function_exists( $function ), $function );
		}
	}

	public function test_saved_values_are_slashed_for_wordpress_and_passwords_are_left_out_of_save_all(): void {
		$fields = [
			[ 'key' => 'field_path', 'name' => 'path', 'type' => 'text', 'value' => 'C:\\CV', '_input' => 'C:\\CV' ],
			[ 'key' => 'field_pass', 'name' => 'pass', 'type' => 'password', 'value' => 'pw', '_input' => 'pw' ],
		];
		$saved  = [];

		Forms::begin( new Submission( Form::fromArray( [ 'key' => 'form_contact' ] ), [], $fields ) );

		Functions\when( 'wp_slash' )->alias( 'addslashes' );
		Functions\when( 'acf_update_value' )->alias( function ( mixed $value, int $id, array $field ) use ( &$saved ): bool {
			$saved[] = [ $field['name'], stripslashes( $value ) ];

			return true;
		} );

		af_save_all_fields( 9 );
		af_save_field( 'path', 9 );
		af_save_field( 'pass', 9 );

		$this->assertSame( [ [ 'path', 'C:\\CV' ], [ 'path', 'C:\\CV' ], [ 'pass', 'pw' ] ], $saved );
	}

	public function test_fields_save_to_an_object(): void {
		$this->begin();

		Functions\when( 'wp_slash' )->returnArg();
		Functions\expect( 'acf_update_value' )->once()->with( 'north', 9, self::FIELDS[1] );

		$this->assertTrue( af_save_all_fields( 9, [ 'field_email' ] ) );
		$this->assertFalse( af_save_field( 'missing', 9 ) );
	}

	public function test_forms_register_and_read_back_as_arrays(): void {
		Functions\when( 'wp_parse_args' )->alias( fn( array $args, array $defaults ) => array_merge( $defaults, $args ) );

		$form = af_register_form( [ 'key' => 'form_compat', 'title' => 'Compat' ] );

		$this->assertSame( 'Compat', $form['title'] );
		$this->assertSame( $form, af_get_form( 'form_compat' ) );
		$this->assertFalse( af_register_form( [ 'title' => 'No key' ] ) );
		$this->assertTrue( af_is_valid_form_key( 'form_compat' ) );
	}

	private function begin( array $args = [] ): Submission {
		$submission = new Submission( Form::fromArray( [ 'key' => 'form_contact' ] ), $args, self::FIELDS );

		Forms::begin( $submission );

		return $submission;
	}
}
