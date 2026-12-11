<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Integrations\Recaptcha;
use Tomorrow\Forms\Integrations\Turnstile;
use Tomorrow\Forms\Integrations\TurnstileFields;
use Tomorrow\Forms\Integrations\TurnstileVerifier;
use Tomorrow\Forms\Submission;
use Tomorrow\Forms\SubmissionPipeline;
use Tomorrow\Tests\TestCase;

class TurnstileTest extends TestCase {

	const PROTECTED_FORM = [ 'key' => 'form_contact', 'turnstile' => true ];

	const OPEN_FORM = [ 'key' => 'form_contact', 'turnstile' => false ];

	private array $keys = [];

	protected function setUp(): void {
		parent::setUp();

		$this->keys = [
			TurnstileFields::SITE_KEY   => 'site-key',
			TurnstileFields::SECRET_KEY => 'secret-key',
		];

		Functions\stubTranslationFunctions();
		Functions\when( 'get_field' )->alias( fn( string $selector, mixed $post_id = false ) => 'options' === $post_id ? ( $this->keys[ $selector ] ?? null ) : null );
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_text_field' )->alias( fn( string $value ) => trim( strip_tags( $value ) ) );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->alias( fn( array $response ) => $response['response']['code'] );
		Functions\when( 'wp_remote_retrieve_body' )->alias( fn( array $response ) => $response['body'] );
		Functions\when( 'plugins_url' )->alias( fn( string $path ) => 'https://example.test/wp-content/plugins/tomorrow-forms/' . $path );
		Functions\when( 'add_query_arg' )->alias( fn( string $key, string $value, string $url ) => "{$url}?{$key}={$value}" );
		Functions\when( 'home_url' )->justReturn( 'https://Example.test/shop' );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'sanitize_key' )->alias( fn( mixed $key ) => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ) );
	}

	protected function tearDown(): void {
		unset( $_POST[ Turnstile::TOKEN_NAME ], $_POST[ Recaptcha::TOKEN_NAME ] );

		parent::tearDown();
	}

	public function test_init_registers_every_hook(): void {
		Turnstile::init();

		$this->assertNotFalse( has_filter( 'af/settings_fields', [ TurnstileFields::class, 'addKeyFields' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/settings_fields', [ TurnstileFields::class, 'addFormToggle' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/valid_form', [ Turnstile::class, 'defaultOff' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/from_post', [ Turnstile::class, 'load' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/restriction', [ Turnstile::class, 'closeWithoutKeys' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/attributes', [ Turnstile::class, 'addSiteKey' ] ) );
		$this->assertNotFalse( has_action( 'af/form/enqueue', [ Turnstile::class, 'enqueue' ] ) );
		$this->assertNotFalse( has_filter( 'tomorrow/forms/signed_args', [ Turnstile::class, 'signRequirement' ] ) );
		$this->assertNotFalse( has_action( SubmissionPipeline::VERIFY_HOOK, [ Turnstile::class, 'check' ] ) );
		$this->assertFalse( has_action( 'af/form/before_submission', [ Turnstile::class, 'check' ] ) );
	}

	public function test_forms_are_unprotected_by_default(): void {
		$this->assertSame( [ 'title' => '', 'turnstile' => false ], Turnstile::defaultOff( [ 'title' => '' ] ) );
	}

	public function test_the_toggle_is_loaded_from_the_form_post(): void {
		Functions\when( 'get_field' )->alias( fn( string $selector, mixed $post_id = false ) => 'form_integrations_turnstile' === $selector && 12 === $post_id ? '1' : null );

		$this->assertTrue( Turnstile::load( [ 'key' => 'form_contact' ], (object) [ 'ID' => 12 ] )['turnstile'] );
		$this->assertFalse( Turnstile::load( [ 'key' => 'form_contact' ], (object) [ 'ID' => 13 ] )['turnstile'] );
	}

	public function test_a_protected_form_carries_the_site_key(): void {
		$attributes = Turnstile::addSiteKey( [ 'class' => 'af-form' ], self::PROTECTED_FORM );

		$this->assertSame( 'site-key', $attributes['data-turnstile-site-key'] );
		$this->assertMatchesRegularExpression( '#^https://example\.test/wp-content/plugins/tomorrow-forms/assets/turnstile\.js\?ver=\d+$#', $attributes['data-turnstile-module'] );
		$this->assertArrayHasKey( 'data-turnstile-error', $attributes );
		$this->assertStringNotContainsString( 'secret-key', implode( ' ', $attributes ) );
	}

	public function test_an_unprotected_form_carries_no_site_key(): void {
		$this->assertSame( [ 'class' => 'af-form' ], Turnstile::addSiteKey( [ 'class' => 'af-form' ], self::OPEN_FORM ) );
		$this->assertSame( [ 'class' => 'af-form' ], Turnstile::addSiteKey( [ 'class' => 'af-form' ], [ 'key' => 'form_contact' ] ) );
	}

	public function test_the_script_is_enqueued_only_for_a_protected_form(): void {
		Functions\expect( 'wp_enqueue_script_module' )
			->once()
			->with( 'tomorrow-forms-turnstile', 'https://example.test/wp-content/plugins/tomorrow-forms/assets/turnstile.js', [], \Mockery::type( 'string' ) );

		Turnstile::enqueue( self::OPEN_FORM );
		Turnstile::enqueue( self::PROTECTED_FORM );
	}

	public function test_the_script_is_not_enqueued_without_keys(): void {
		$this->keys[ TurnstileFields::SITE_KEY ] = '';

		Functions\expect( 'wp_enqueue_script_module' )->never();

		Turnstile::enqueue( self::PROTECTED_FORM );
	}

	public function test_missing_keys_close_a_protected_form_to_visitors(): void {
		Functions\when( 'current_user_can' )->justReturn( false );

		foreach ( [ TurnstileFields::SITE_KEY, TurnstileFields::SECRET_KEY ] as $missing ) {
			$this->keys = [ $missing => '  ' ] + $this->keys;

			$this->assertSame( 'This form is not available.', Turnstile::closeWithoutKeys( false, self::PROTECTED_FORM ) );
			$this->assertSame( [ 'class' => 'af-form' ], Turnstile::addSiteKey( [ 'class' => 'af-form' ], self::PROTECTED_FORM ) );

			$this->keys[ $missing ] = 'restored';
		}
	}

	public function test_missing_keys_are_explained_to_administrators(): void {
		$this->keys = [];

		Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( true );

		$this->assertStringContainsString( 'secret key is missing', Turnstile::closeWithoutKeys( false, self::PROTECTED_FORM ) );
	}

	public function test_a_configured_or_unprotected_form_stays_open(): void {
		$this->assertFalse( Turnstile::closeWithoutKeys( false, self::PROTECTED_FORM ) );

		$this->keys = [];

		$this->assertFalse( Turnstile::closeWithoutKeys( false, self::OPEN_FORM ) );
		$this->assertSame( 'Closed', Turnstile::closeWithoutKeys( 'Closed', self::PROTECTED_FORM ) );
	}

	public function test_the_missing_keys_warning_shows_only_while_keys_are_missing(): void {
		$field = [ 'key' => TurnstileFields::MISSING_KEYS ];

		$this->assertFalse( Turnstile::warnOfMissingKeys( $field ) );

		$this->keys = [];

		$this->assertSame( $field, Turnstile::warnOfMissingKeys( $field ) );
	}

	public function test_an_unprotected_form_is_not_verified(): void {
		Functions\expect( 'wp_remote_post' )->never();

		$submission = $this->submit( self::OPEN_FORM );

		$this->assertFalse( $submission->failed() );
	}

	public function test_a_protected_render_signs_that_it_requires_the_challenge(): void {
		$this->assertSame( [ 'id' => 'a', Turnstile::SIGNED_ARG => true ], Turnstile::signRequirement( [ 'id' => 'a' ], self::PROTECTED_FORM ) );
		$this->assertSame( [ 'id' => 'a' ], Turnstile::signRequirement( [ 'id' => 'a', Turnstile::SIGNED_ARG => true ], self::OPEN_FORM ) );
	}

	public function test_a_render_protected_by_a_theme_is_verified_though_the_stored_form_is_not(): void {
		Functions\expect( 'wp_remote_post' )->never();

		$this->assertSame( [ 'Please complete the security check.' ], $this->submit( self::OPEN_FORM, null, [ Turnstile::SIGNED_ARG => true ] )->errors );
		$this->assertFalse( $this->submit( self::OPEN_FORM, null, [ Turnstile::SIGNED_ARG => false ] )->failed() );
	}

	public function test_a_missing_token_fails_without_calling_cloudflare(): void {
		Functions\expect( 'wp_remote_post' )->never();

		$this->assertSame( [ 'Please complete the security check.' ], $this->submit( self::PROTECTED_FORM )->errors );
		$this->assertTrue( $this->submit( self::PROTECTED_FORM, [ 'not', 'a', 'string' ] )->failed() );
		$this->assertTrue( $this->submit( self::PROTECTED_FORM, str_repeat( 'a', Turnstile::TOKEN_MAX_LENGTH + 1 ) )->failed() );
	}

	public function test_a_missing_secret_key_fails_without_calling_cloudflare(): void {
		$this->keys[ TurnstileFields::SECRET_KEY ] = '';

		Functions\expect( 'wp_remote_post' )->never();

		$this->assertTrue( $this->submit( self::PROTECTED_FORM, 'token' )->failed() );
	}

	public function test_a_confirmed_token_passes(): void {
		Functions\expect( 'wp_remote_post' )
			->once()
			->with(
				'https://challenges.cloudflare.com/turnstile/v0/siteverify',
				[
					'timeout' => TurnstileVerifier::TIMEOUT_SECONDS,
					'body'    => [
						'secret'   => 'secret-key',
						'response' => 'token',
					],
				]
			)
			->andReturn( $this->cloudflareSays( '{"success":true,"hostname":"example.test"}' ) );

		$this->assertFalse( $this->submit( self::PROTECTED_FORM, 'token' )->failed() );
	}

	public function test_a_refused_token_fails(): void {
		Functions\when( 'wp_remote_post' )->justReturn( $this->cloudflareSays( '{"success":false,"error-codes":["invalid-input-response"]}' ) );

		$this->assertSame( [ 'The security check failed. Please try again.' ], $this->submit( self::PROTECTED_FORM, 'token' )->errors );
	}

	public function test_anything_but_a_clear_yes_fails(): void {
		$replies = [
			$this->cloudflareSays( '{"success":"true"}' ),
			$this->cloudflareSays( '{"success":1}' ),
			$this->cloudflareSays( 'not json' ),
			$this->cloudflareSays( '' ),
			$this->cloudflareSays( '{"success":true}', 500 ),
		];

		foreach ( $replies as $reply ) {
			Functions\when( 'wp_remote_post' )->justReturn( $reply );

			$this->captureLog( fn() => $this->assertFalse( TurnstileVerifier::passes( 'token', 'secret-key' ) ) );
		}
	}

	public function test_a_token_issued_for_another_host_fails(): void {
		$replies = [
			$this->cloudflareSays( '{"success":true}' ),
			$this->cloudflareSays( '{"success":true,"hostname":"staging.example.test"}' ),
			$this->cloudflareSays( '{"success":true,"hostname":["example.test"]}' ),
		];

		foreach ( $replies as $reply ) {
			Functions\when( 'wp_remote_post' )->justReturn( $reply );

			$this->captureLog( fn() => $this->assertFalse( TurnstileVerifier::passes( 'token', 'secret-key' ) ) );
		}
	}

	public function test_the_site_host_passes_whatever_its_case(): void {
		Functions\when( 'wp_remote_post' )->justReturn( $this->cloudflareSays( '{"success":true,"hostname":"EXAMPLE.test"}' ) );

		$this->assertTrue( TurnstileVerifier::passes( 'token', 'secret-key' ) );
	}

	public function test_a_filter_allows_further_hosts(): void {
		Functions\when( 'wp_remote_post' )->justReturn( $this->cloudflareSays( '{"success":true,"hostname":"shop.example.com"}' ) );

		Filters\expectApplied( TurnstileVerifier::HOSTS_FILTER )
			->once()
			->with( [ 'example.test' ] )
			->andReturn( [ 'example.test', 'Shop.Example.com' ] );

		$this->assertTrue( TurnstileVerifier::passes( 'token', 'secret-key' ) );
	}

	public function test_a_network_error_fails(): void {
		$error = \Mockery::mock( 'WP_Error' );
		$error->shouldReceive( 'get_error_message' )->andReturn( 'cURL error 28: timed out sending secret=secret-key' );
		$error->shouldReceive( 'get_error_code' )->andReturn( 'http_request_failed' );

		Functions\when( 'wp_remote_post' )->justReturn( $error );
		Functions\when( 'is_wp_error' )->justReturn( true );

		$logged = $this->captureLog( fn() => $this->assertTrue( $this->submit( self::PROTECTED_FORM, 'token' )->failed() ) );

		$this->assertStringContainsString( 'http_request_failed', $logged );
		$this->assertStringNotContainsString( 'secret-key', $logged );
	}

	public function test_the_key_fields_follow_the_existing_settings(): void {
		$group  = TurnstileFields::addKeyFields( [ 'fields' => [ [ 'key' => 'field_af_recaptcha_secret_key' ] ] ] );
		$fields = array_column( $group['fields'], null, 'key' );

		$this->assertSame(
			[ 'field_af_recaptcha_secret_key', 'field_af_turnstile', 'field_af_turnstile_site_key', 'field_af_turnstile_secret_key' ],
			array_column( $group['fields'], 'key' )
		);
		$this->assertSame( 'message', $fields['field_af_turnstile']['type'] );
		$this->assertSame( 'text', $fields['field_af_turnstile_site_key']['type'] );
		$this->assertSame( 'password', $fields['field_af_turnstile_secret_key']['type'] );
	}

	public function test_the_toggle_follows_recaptcha_on_the_integrations_tab(): void {
		$group = TurnstileFields::addFormToggle( [
			'fields' => [
				[ 'key' => 'field_form_display_tab', 'type' => 'tab' ],
				[ 'key' => 'field_form_integrations_tab', 'type' => 'tab' ],
				[ 'key' => 'field_form_integrations_recaptcha', 'type' => 'true_false' ],
				[ 'key' => 'field_form_recaptcha_missing_keys', 'type' => 'message' ],
				[ 'key' => 'field_form_editing_tab', 'type' => 'tab' ],
				[ 'key' => 'field_form_editing_post', 'type' => 'true_false' ],
			],
		] );

		$this->assertSame(
			[
				'field_form_display_tab',
				'field_form_integrations_tab',
				'field_form_integrations_recaptcha',
				'field_form_recaptcha_missing_keys',
				'field_form_integrations_turnstile',
				'field_form_turnstile_missing_keys',
				'field_form_editing_tab',
				'field_form_editing_post',
			],
			array_column( $group['fields'], 'key' )
		);
	}

	public function test_the_toggle_adds_the_integrations_tab_when_absent(): void {
		$group  = TurnstileFields::addFormToggle( [ 'fields' => [ [ 'key' => 'field_form_display_tab', 'type' => 'tab' ] ] ] );
		$fields = array_column( $group['fields'], null, 'key' );

		$this->assertSame(
			[ 'field_form_display_tab', 'field_form_integrations_tab', 'field_form_integrations_turnstile', 'field_form_turnstile_missing_keys' ],
			array_column( $group['fields'], 'key' )
		);
		$this->assertSame( 'tab', $fields['field_form_integrations_tab']['type'] );
		$this->assertSame( 'form_integrations_turnstile', $fields['field_form_integrations_turnstile']['name'] );
		$this->assertSame( 'true_false', $fields['field_form_integrations_turnstile']['type'] );
	}

	public function test_a_form_with_both_captchas_needs_both_to_pass(): void {
		$form = [ 'key' => 'form_contact', 'recaptcha' => true, 'turnstile' => true ];

		Functions\when( 'get_field' )->alias( fn( string $selector, mixed $post_id = false ) => 'options' === $post_id ? 'key' : null );
		Functions\when( 'wp_remote_post' )->alias(
			fn( string $url ) => $this->cloudflareSays( str_contains( $url, 'google' ) ? '{"success":true,"hostname":"example.test"}' : '{"success":false}' )
		);

		$_POST[ Recaptcha::TOKEN_NAME ] = 'google-token';

		$submission = $this->submit( $form, 'cloudflare-token' );

		Recaptcha::check( $form );

		$this->assertSame( [ 'The security check failed. Please try again.' ], $submission->errors );
	}

	private function submit( array $form, mixed $token = null, array $args = [] ): Submission {
		$submission = new Submission( Form::fromArray( $form ), $args, [] );

		unset( $_POST[ Turnstile::TOKEN_NAME ] );

		if ( null !== $token ) {
			$_POST[ Turnstile::TOKEN_NAME ] = $token;
		}

		Forms::begin( $submission );
		Turnstile::check( $form );

		return $submission;
	}

	private function cloudflareSays( string $body, int $status = 200 ): array {
		return [
			'response' => [ 'code' => $status ],
			'body'     => $body,
		];
	}

	private function captureLog( callable $run ): string {
		$file     = tempnam( sys_get_temp_dir(), 'turnstile-log' );
		$previous = ini_set( 'error_log', $file );

		$run();

		ini_set( 'error_log', (string) $previous );

		$logged = (string) file_get_contents( $file );
		unlink( $file );

		return $logged;
	}
}
