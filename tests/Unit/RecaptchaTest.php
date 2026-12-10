<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Integrations\Recaptcha;
use Tomorrow\Forms\Integrations\RecaptchaFields;
use Tomorrow\Forms\Integrations\RecaptchaVerifier;
use Tomorrow\Forms\Submission;
use Tomorrow\Tests\TestCase;

class RecaptchaTest extends TestCase {

	const PROTECTED_FORM = [ 'key' => 'form_contact', 'recaptcha' => true ];

	const OPEN_FORM = [ 'key' => 'form_contact', 'recaptcha' => false ];

	private array $keys = [];

	protected function setUp(): void {
		parent::setUp();

		$this->keys = [
			RecaptchaFields::SITE_KEY   => 'site-key',
			RecaptchaFields::SECRET_KEY => 'secret-key',
		];

		Functions\stubTranslationFunctions();
		Functions\when( 'get_field' )->alias( fn( string $selector, mixed $post_id = false ) => 'options' === $post_id ? ( $this->keys[ $selector ] ?? null ) : null );
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_text_field' )->alias( fn( string $value ) => trim( strip_tags( $value ) ) );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->alias( fn( array $response ) => $response['response']['code'] );
		Functions\when( 'wp_remote_retrieve_body' )->alias( fn( array $response ) => $response['body'] );
	}

	protected function tearDown(): void {
		unset( $_POST[ Recaptcha::TOKEN_NAME ] );

		parent::tearDown();
	}

	public function test_init_registers_every_hook(): void {
		Recaptcha::init();

		$this->assertNotFalse( has_filter( 'af/settings_fields', [ RecaptchaFields::class, 'addKeyFields' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/settings_fields', [ RecaptchaFields::class, 'addFormToggle' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/valid_form', [ Recaptcha::class, 'defaultOff' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/from_post', [ Recaptcha::class, 'load' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/restriction', [ Recaptcha::class, 'closeWithoutKeys' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/attributes', [ Recaptcha::class, 'addSiteKey' ] ) );
		$this->assertNotFalse( has_action( 'af/form/enqueue', [ Recaptcha::class, 'enqueue' ] ) );
		$this->assertNotFalse( has_action( 'af/form/before_submission', [ Recaptcha::class, 'check' ] ) );
	}

	public function test_forms_are_unprotected_by_default(): void {
		$this->assertSame( [ 'title' => '', 'recaptcha' => false ], Recaptcha::defaultOff( [ 'title' => '' ] ) );
	}

	public function test_the_toggle_is_loaded_from_the_form_post(): void {
		Functions\when( 'get_field' )->alias( fn( string $selector, mixed $post_id = false ) => 'form_integrations_recaptcha' === $selector && 12 === $post_id ? '1' : null );

		$this->assertTrue( Recaptcha::load( [ 'key' => 'form_contact' ], (object) [ 'ID' => 12 ] )['recaptcha'] );
		$this->assertFalse( Recaptcha::load( [ 'key' => 'form_contact' ], (object) [ 'ID' => 13 ] )['recaptcha'] );
	}

	public function test_a_protected_form_carries_the_site_key(): void {
		$attributes = Recaptcha::addSiteKey( [ 'class' => 'af-form' ], self::PROTECTED_FORM );

		$this->assertSame( 'site-key', $attributes['data-recaptcha-site-key'] );
		$this->assertArrayHasKey( 'data-recaptcha-error', $attributes );
		$this->assertStringNotContainsString( 'secret-key', implode( ' ', $attributes ) );
	}

	public function test_an_unprotected_form_carries_no_site_key(): void {
		$this->assertSame( [ 'class' => 'af-form' ], Recaptcha::addSiteKey( [ 'class' => 'af-form' ], self::OPEN_FORM ) );
		$this->assertSame( [ 'class' => 'af-form' ], Recaptcha::addSiteKey( [ 'class' => 'af-form' ], [ 'key' => 'form_contact' ] ) );
	}

	public function test_the_script_is_enqueued_only_for_a_protected_form(): void {
		Functions\when( 'plugins_url' )->alias( fn( string $path ) => 'https://example.test/wp-content/plugins/tomorrow-forms/' . $path );
		Functions\expect( 'wp_enqueue_script_module' )
			->once()
			->with( 'tomorrow-forms-recaptcha', 'https://example.test/wp-content/plugins/tomorrow-forms/assets/recaptcha.js', [], \Mockery::type( 'string' ) );

		Recaptcha::enqueue( self::OPEN_FORM );
		Recaptcha::enqueue( self::PROTECTED_FORM );
	}

	public function test_the_script_is_not_enqueued_without_keys(): void {
		$this->keys[ RecaptchaFields::SITE_KEY ] = '';

		Functions\expect( 'wp_enqueue_script_module' )->never();

		Recaptcha::enqueue( self::PROTECTED_FORM );
	}

	public function test_missing_keys_close_a_protected_form_to_visitors(): void {
		Functions\when( 'current_user_can' )->justReturn( false );

		foreach ( [ RecaptchaFields::SITE_KEY, RecaptchaFields::SECRET_KEY ] as $missing ) {
			$this->keys = [ $missing => '  ' ] + $this->keys;

			$this->assertSame( 'This form is not available.', Recaptcha::closeWithoutKeys( false, self::PROTECTED_FORM ) );
			$this->assertSame( [ 'class' => 'af-form' ], Recaptcha::addSiteKey( [ 'class' => 'af-form' ], self::PROTECTED_FORM ) );

			$this->keys[ $missing ] = 'restored';
		}
	}

	public function test_missing_keys_are_explained_to_administrators(): void {
		$this->keys = [];

		Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( true );

		$this->assertStringContainsString( 'secret key is missing', Recaptcha::closeWithoutKeys( false, self::PROTECTED_FORM ) );
	}

	public function test_a_configured_or_unprotected_form_stays_open(): void {
		$this->assertFalse( Recaptcha::closeWithoutKeys( false, self::PROTECTED_FORM ) );

		$this->keys = [];

		$this->assertFalse( Recaptcha::closeWithoutKeys( false, self::OPEN_FORM ) );
		$this->assertSame( 'Closed', Recaptcha::closeWithoutKeys( 'Closed', self::PROTECTED_FORM ) );
	}

	public function test_the_missing_keys_warning_shows_only_while_keys_are_missing(): void {
		$field = [ 'key' => RecaptchaFields::MISSING_KEYS ];

		$this->assertFalse( Recaptcha::warnOfMissingKeys( $field ) );

		$this->keys = [];

		$this->assertSame( $field, Recaptcha::warnOfMissingKeys( $field ) );
	}

	public function test_an_unprotected_form_is_not_verified(): void {
		Functions\expect( 'wp_remote_post' )->never();

		$submission = $this->submit( self::OPEN_FORM );

		$this->assertFalse( $submission->failed() );
	}

	public function test_a_missing_token_fails_without_calling_google(): void {
		Functions\expect( 'wp_remote_post' )->never();

		$this->assertSame( [ 'Please complete the captcha.' ], $this->submit( self::PROTECTED_FORM )->errors );
		$this->assertTrue( $this->submit( self::PROTECTED_FORM, [ 'not', 'a', 'string' ] )->failed() );
		$this->assertTrue( $this->submit( self::PROTECTED_FORM, str_repeat( 'a', Recaptcha::TOKEN_MAX_LENGTH + 1 ) )->failed() );
	}

	public function test_a_missing_secret_key_fails_without_calling_google(): void {
		$this->keys[ RecaptchaFields::SECRET_KEY ] = '';

		Functions\expect( 'wp_remote_post' )->never();

		$this->assertTrue( $this->submit( self::PROTECTED_FORM, 'token' )->failed() );
	}

	public function test_a_confirmed_token_passes(): void {
		Functions\expect( 'wp_remote_post' )
			->once()
			->with(
				'https://www.google.com/recaptcha/api/siteverify',
				[
					'timeout' => RecaptchaVerifier::TIMEOUT_SECONDS,
					'body'    => [
						'secret'   => 'secret-key',
						'response' => 'token',
					],
				]
			)
			->andReturn( $this->googleSays( '{"success":true}' ) );

		$this->assertFalse( $this->submit( self::PROTECTED_FORM, 'token' )->failed() );
	}

	public function test_a_refused_token_fails(): void {
		Functions\when( 'wp_remote_post' )->justReturn( $this->googleSays( '{"success":false,"error-codes":["invalid-input-response"]}' ) );

		$this->assertSame( [ 'Captcha verification failed. Please try again.' ], $this->submit( self::PROTECTED_FORM, 'token' )->errors );
	}

	public function test_anything_but_a_clear_yes_fails(): void {
		$replies = [
			$this->googleSays( '{"success":"true"}' ),
			$this->googleSays( '{"success":1}' ),
			$this->googleSays( 'not json' ),
			$this->googleSays( '' ),
			$this->googleSays( '{"success":true}', 500 ),
		];

		foreach ( $replies as $reply ) {
			Functions\when( 'wp_remote_post' )->justReturn( $reply );

			$this->captureLog( fn() => $this->assertFalse( RecaptchaVerifier::passes( 'token', 'secret-key' ) ) );
		}
	}

	public function test_a_network_error_fails(): void {
		$error = \Mockery::mock( 'WP_Error' );
		$error->shouldReceive( 'get_error_message' )->andReturn( 'cURL error 28: timed out' );

		Functions\when( 'wp_remote_post' )->justReturn( $error );
		Functions\when( 'is_wp_error' )->justReturn( true );

		$logged = $this->captureLog( fn() => $this->assertTrue( $this->submit( self::PROTECTED_FORM, 'token' )->failed() ) );

		$this->assertStringContainsString( 'timed out', $logged );
		$this->assertStringNotContainsString( 'secret-key', $logged );
	}

	public function test_the_key_fields_keep_their_legacy_keys_and_names(): void {
		$group  = RecaptchaFields::addKeyFields( [ 'fields' => [ [ 'key' => 'field_af_mailchimp_api_key' ] ] ] );
		$fields = array_column( $group['fields'], null, 'key' );

		$this->assertSame( 'field_af_mailchimp_api_key', $group['fields'][0]['key'] );
		$this->assertSame( 'field_af_recaptcha_site_key', $fields['field_af_recaptcha_site_key']['name'] );
		$this->assertSame( 'field_af_recaptcha_secret_key', $fields['field_af_recaptcha_secret_key']['name'] );
		$this->assertSame( 'password', $fields['field_af_recaptcha_secret_key']['type'] );
	}

	public function test_the_toggle_joins_an_existing_integrations_tab(): void {
		$group = RecaptchaFields::addFormToggle( [
			'fields' => [
				[ 'key' => 'field_form_display_tab', 'type' => 'tab' ],
				[ 'key' => 'field_form_integrations_tab', 'type' => 'tab' ],
				[ 'key' => 'field_form_mailchimp', 'type' => 'true_false' ],
				[ 'key' => 'field_form_editing_tab', 'type' => 'tab' ],
				[ 'key' => 'field_form_editing_post', 'type' => 'true_false' ],
			],
		] );

		$this->assertSame(
			[
				'field_form_display_tab',
				'field_form_integrations_tab',
				'field_form_mailchimp',
				'field_form_integrations_recaptcha',
				'field_form_recaptcha_missing_keys',
				'field_form_editing_tab',
				'field_form_editing_post',
			],
			array_column( $group['fields'], 'key' )
		);
	}

	public function test_the_toggle_adds_the_integrations_tab_when_absent(): void {
		$group  = RecaptchaFields::addFormToggle( [ 'fields' => [ [ 'key' => 'field_form_display_tab', 'type' => 'tab' ] ] ] );
		$fields = array_column( $group['fields'], null, 'key' );

		$this->assertSame(
			[ 'field_form_display_tab', 'field_form_integrations_tab', 'field_form_integrations_recaptcha', 'field_form_recaptcha_missing_keys' ],
			array_column( $group['fields'], 'key' )
		);
		$this->assertSame( 'tab', $fields['field_form_integrations_tab']['type'] );
		$this->assertSame( 'form_integrations_recaptcha', $fields['field_form_integrations_recaptcha']['name'] );
		$this->assertSame( 'true_false', $fields['field_form_integrations_recaptcha']['type'] );
	}

	private function submit( array $form, mixed $token = null ): Submission {
		$submission = new Submission( Form::fromArray( $form ), [], [] );

		unset( $_POST[ Recaptcha::TOKEN_NAME ] );

		if ( null !== $token ) {
			$_POST[ Recaptcha::TOKEN_NAME ] = $token;
		}

		Forms::begin( $submission );
		Recaptcha::check( $form );

		return $submission;
	}

	private function googleSays( string $body, int $status = 200 ): array {
		return [
			'response' => [ 'code' => $status ],
			'body'     => $body,
		];
	}

	private function captureLog( callable $run ): string {
		$file     = tempnam( sys_get_temp_dir(), 'recaptcha-log' );
		$previous = ini_set( 'error_log', $file );

		$run();

		ini_set( 'error_log', (string) $previous );

		$logged = (string) file_get_contents( $file );
		unlink( $file );

		return $logged;
	}
}
