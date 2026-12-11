<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\FillTime;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\SignedArgs;
use Tomorrow\Forms\Submission;
use Tomorrow\Forms\SubmissionPipeline;
use Tomorrow\Tests\TestCase;

class FillTimeTest extends TestCase {

	const TIMED_FORM = [ 'key' => 'form_contact', 'min_fill_seconds' => 5 ];

	const UNTIMED_FORM = [ 'key' => 'form_contact', 'min_fill_seconds' => 0 ];

	const ERROR = 'Your submission could not be sent. Please try again.';

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
	}

	public function test_init_registers_every_hook(): void {
		FillTime::init();

		$this->assertNotFalse( has_filter( 'af/form/settings_fields', [ FillTime::class, 'addFormField' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/from_post', [ FillTime::class, 'load' ] ) );
		$this->assertNotFalse( has_filter( 'tomorrow/forms/signed_args', [ FillTime::class, 'signRenderTime' ] ) );
		$this->assertSame( FillTime::BEFORE_CAPTCHAS, has_action( SubmissionPipeline::VERIFY_HOOK, [ FillTime::class, 'check' ] ) );
	}

	public function test_the_setting_is_loaded_from_the_form_post(): void {
		Functions\when( 'get_field' )->alias( fn( string $selector, mixed $post_id ) => 'form_min_fill_seconds' === $selector && 12 === $post_id ? '4' : '' );

		$this->assertSame( 4, FillTime::load( [ 'key' => 'form_contact' ], (object) [ 'ID' => 12 ] )['min_fill_seconds'] );
		$this->assertSame( 0, FillTime::load( [ 'key' => 'form_contact' ], (object) [ 'ID' => 13 ] )['min_fill_seconds'] );
	}

	public function test_a_negative_setting_counts_as_off(): void {
		Functions\when( 'get_field' )->justReturn( '-3' );

		$this->assertSame( 0, FillTime::load( [ 'key' => 'form_contact' ], (object) [ 'ID' => 12 ] )['min_fill_seconds'] );
	}

	public function test_a_timed_render_signs_its_render_time(): void {
		$signed = FillTime::signRenderTime( [ 'id' => 'a' ], self::TIMED_FORM );

		$this->assertEqualsWithDelta( time(), $signed[ FillTime::SIGNED_ARG ], 1 );
	}

	public function test_an_untimed_render_signs_no_time_and_drops_a_planted_one(): void {
		$this->assertSame( [ 'id' => 'a' ], FillTime::signRenderTime( [ 'id' => 'a' ], self::UNTIMED_FORM ) );
		$this->assertSame( [ 'id' => 'a' ], FillTime::signRenderTime( [ 'id' => 'a', FillTime::SIGNED_ARG => 1 ], [ 'key' => 'form_contact' ] ) );
	}

	public function test_the_render_time_survives_the_signed_token(): void {
		Functions\when( 'wp_salt' )->justReturn( 'secret-salt' );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );

		$token = SignedArgs::encode( 'form_contact', FillTime::signRenderTime( [ 'id' => 'a' ], self::TIMED_FORM ) );

		$this->assertIsInt( SignedArgs::decode( 'form_contact', $token )[ FillTime::SIGNED_ARG ] );
	}

	public function test_a_submission_faster_than_the_minimum_fails_without_saying_why(): void {
		$this->assertSame( [ self::ERROR ], $this->submit( self::TIMED_FORM, time() - 2 )->errors );
		$this->assertSame( [ self::ERROR ], $this->submit( self::TIMED_FORM, time() )->errors );
	}

	public function test_a_submission_after_the_minimum_passes(): void {
		$this->assertFalse( $this->submit( self::TIMED_FORM, time() - 5 )->failed() );
		$this->assertFalse( $this->submit( self::TIMED_FORM, time() - 60 )->failed() );
	}

	public function test_a_render_older_than_the_maximum_age_passes(): void {
		$form = [ 'key' => 'form_contact', 'min_fill_seconds' => FillTime::MAX_AGE_SECONDS * 2 ];

		$this->assertFalse( $this->submit( $form, time() - FillTime::MAX_AGE_SECONDS - 1 )->failed() );
		$this->assertTrue( $this->submit( $form, time() - FillTime::MAX_AGE_SECONDS + 60 )->failed() );
	}

	public function test_a_render_time_ahead_of_this_server_passes(): void {
		$this->assertFalse( $this->submit( self::TIMED_FORM, time() + 30 )->failed() );
	}

	public function test_a_token_issued_without_a_time_is_refused_once_a_limit_is_set(): void {
		$this->assertTrue( $this->submit( self::TIMED_FORM, null )->failed() );
		$this->assertTrue( $this->submit( self::TIMED_FORM, (string) time() )->failed() );
	}

	public function test_turning_the_setting_off_lets_earlier_renders_through(): void {
		$this->assertFalse( $this->submit( self::UNTIMED_FORM, time() )->failed() );
	}

	public function test_a_filter_overrides_the_setting(): void {
		Filters\expectApplied( FillTime::FILTER )
			->with( 0, \Mockery::type( 'array' ) )
			->andReturn( 10 );

		$this->assertArrayHasKey( FillTime::SIGNED_ARG, FillTime::signRenderTime( [], self::UNTIMED_FORM ) );
		$this->assertTrue( $this->submit( self::UNTIMED_FORM, time() - 8 )->failed() );
	}

	public function test_a_filter_can_turn_the_check_off(): void {
		Filters\expectApplied( FillTime::FILTER )->andReturn( 0 );

		$this->assertFalse( $this->submit( self::TIMED_FORM, time() )->failed() );
	}

	public function test_the_setting_joins_the_end_of_the_integrations_tab(): void {
		$group = FillTime::addFormField( [
			'fields' => [
				[ 'key' => 'field_form_integrations_tab', 'type' => 'tab' ],
				[ 'key' => 'field_form_integrations_turnstile', 'type' => 'true_false' ],
				[ 'key' => 'field_form_editing_tab', 'type' => 'tab' ],
			],
		] );

		$this->assertSame(
			[ 'field_form_integrations_tab', 'field_form_integrations_turnstile', FillTime::FIELD_KEY, 'field_form_editing_tab' ],
			array_column( $group['fields'], 'key' )
		);
		$this->assertSame( 'number', $group['fields'][2]['type'] );
		$this->assertSame( FillTime::FIELD_NAME, $group['fields'][2]['name'] );
	}

	private function submit( array $form, mixed $rendered ): Submission {
		$args       = null === $rendered ? [] : [ FillTime::SIGNED_ARG => $rendered ];
		$submission = new Submission( Form::fromArray( $form ), $args, [] );

		Forms::begin( $submission );
		FillTime::check( Form::fromArray( $form )->toArray() );

		return $submission;
	}
}
