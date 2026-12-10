<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use ReflectionProperty;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Integrations\Mailchimp;
use Tomorrow\Forms\Integrations\MailchimpLegacy;
use Tomorrow\Forms\Submission;
use Tomorrow\Tests\TestCase;

class MailchimpTest extends TestCase {

	const API_KEY = 'testkey-us21';

	const MEMBERS_URL = 'https://us21.api.mailchimp.com/3.0/lists/a1b2c3/members';

	const FIELDS = [
		[ 'key' => 'field_first', 'name' => 'first_name', 'label' => 'First name', 'type' => 'text', 'value' => 'Ada', '_input' => 'Ada' ],
		[ 'key' => 'field_last', 'name' => 'last_name', 'label' => 'Last name', 'type' => 'text', 'value' => '', '_input' => '' ],
		[ 'key' => 'field_email', 'name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => 'Ada@Example.com', '_input' => 'Ada@Example.com' ],
	];

	const SETTINGS = [
		'list'       => 'a1b2c3',
		'email'      => [ 'field' => 'field_email', 'format' => '' ],
		'first_name' => [ 'field' => 'field_first', 'format' => '' ],
		'last_name'  => [ 'field' => 'field_last', 'format' => '' ],
	];

	const FORM = [
		'key'       => 'form_newsletter',
		'post_id'   => 12,
		'title'     => 'Newsletter',
		'mailchimp' => self::SETTINGS,
	];

	private array $meta = [];

	private array $requests = [];

	private mixed $response = null;

	private bool $inAdmin = true;

	protected function setUp(): void {
		parent::setUp();

		$this->requests = [];
		$this->response = [ 'code' => 200, 'body' => '{}' ];
		$this->inAdmin  = true;
		$this->meta     = [
			'af_mailchimp_api_key|options'  => self::API_KEY,
			'form_mailchimp|12'             => true,
			'form_mailchimp_list|12'        => 'a1b2c3',
			'form_mailchimp_email_field|12' => [ 'field' => 'field_email', 'format' => '' ],
			'form_mailchimp_first_name|12'  => [ 'field' => 'custom', 'format' => '{field:first_name}' ],
			'form_mailchimp_last_name|12'   => '',
		];

		$this->setStatic( Forms::class, 'submission', null );
		$this->setStatic( Mailchimp::class, 'waiting', [] );

		Functions\when( 'get_field' )->alias( fn( string $selector, mixed $post_id ) => $this->meta[ "{$selector}|{$post_id}" ] ?? null );
		Functions\when( 'sanitize_email' )->returnArg();
		Functions\when( 'sanitize_text_field' )->alias( 'trim' );
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'is_email' )->alias( fn( mixed $email ) => false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) );
		Functions\when( 'is_wp_error' )->alias( fn( mixed $thing ) => is_object( $thing ) );
		Functions\when( 'wp_remote_retrieve_response_code' )->alias( fn( array $response ) => $response['code'] );
		Functions\when( 'wp_remote_retrieve_body' )->alias( fn( array $response ) => $response['body'] );
		Functions\when( 'wp_remote_request' )->alias( function ( string $url, array $request ) {
			$this->requests[] = [ $url, $request ];

			return $this->response;
		} );

		Functions\when( 'is_admin' )->alias( fn() => $this->inAdmin );
		Functions\when( 'wp_doing_ajax' )->justReturn( false );
		Functions\when( 'absint' )->alias( fn( mixed $number ) => abs( (int) $number ) );
		Functions\when( 'sanitize_key' )->returnArg();
		Functions\when( 'get_post_type' )->alias( fn( int $post_id ) => 12 === $post_id ? 'af_form' : 'page' );
		Functions\when( 'get_transient' )->justReturn( [ [ 'id' => 'a1b2c3', 'name' => 'Newsletter' ] ] );

		Mailchimp::init();
	}

	protected function tearDown(): void {
		unset( $GLOBALS['pagenow'], $_GET['post'], $_GET['post_type'] );

		parent::tearDown();
	}

	public function test_form_settings_load_in_the_legacy_shape(): void {
		$form = Mailchimp::loadSettings( [ 'key' => 'form_newsletter', 'mailchimp' => false ], (object) [ 'ID' => 12 ] );

		$this->assertSame(
			[
				'list'       => 'a1b2c3',
				'email'      => [ 'field' => 'field_email', 'format' => '' ],
				'first_name' => [ 'field' => 'custom', 'format' => '{field:first_name}' ],
				'last_name'  => [ 'field' => '', 'format' => '' ],
			],
			$form['mailchimp']
		);
		$this->assertSame( [], $this->requests );
	}

	public function test_a_form_without_mailchimp_keeps_the_false_default(): void {
		$this->meta['form_mailchimp|12'] = false;

		$form = Mailchimp::loadSettings( Mailchimp::addDefault( [ 'key' => 'form_newsletter' ] ), (object) [ 'ID' => 12 ] );

		$this->assertFalse( $form['mailchimp'] );
	}

	public function test_subscribe_adds_a_member_and_never_addresses_an_existing_one(): void {
		Mailchimp::subscribe( self::FORM, self::FIELDS );

		[ $url, $request ] = $this->requests[0];

		$this->assertSame( self::MEMBERS_URL, $url );
		$this->assertSame( 'POST', $request['method'] );
		$this->assertSame(
			[ 'email_address' => 'Ada@Example.com', 'status' => 'subscribed', 'merge_fields' => [ 'FNAME' => 'Ada' ] ],
			json_decode( $request['body'], true )
		);
	}

	public function test_an_existing_member_is_left_alone_and_is_not_a_failure(): void {
		$submission          = $this->submission( self::FORM );
		$submission->entryId = 77;
		$this->response      = [ 'code' => 400, 'body' => json_encode( [ 'title' => 'Member Exists', 'detail' => 'Ada@Example.com is already a list member.' ] ) ];

		Functions\expect( 'add_post_meta' )->once()->with( 77, 'entry_integration_log', Mockery::on(
			fn( array $row ) => true === $row['sent'] && '' === $row['error']
		) );

		$log = $this->logged( function () use ( $submission ) {
			$this->dispatchSubmission( $submission );

			Mailchimp::afterResponse();
		} );

		$this->assertSame( '', $log );
		$this->assertCount( 1, $this->requests );
	}

	public function test_pickers_may_name_fields_instead_of_keys(): void {
		$form = [
			'mailchimp' => [
				'list'       => 'a1b2c3',
				'email'      => [ 'field' => 'email' ],
				'first_name' => [ 'field' => 'first_name' ],
				'last_name'  => [ 'field' => 'last_name' ],
			],
		] + self::FORM;

		MailchimpLegacy::instance()->add_subscriber_to_list( $form, self::FIELDS, [] );

		$this->assertSame( self::MEMBERS_URL, $this->requests[0][0] );
		$this->assertSame( 'Ada@Example.com', json_decode( $this->requests[0][1]['body'], true )['email_address'] );
		$this->assertSame( [ 'FNAME' => 'Ada' ], json_decode( $this->requests[0][1]['body'], true )['merge_fields'] );
	}

	public function test_nothing_is_sent_without_a_list_an_email_or_an_api_key(): void {
		Mailchimp::subscribe( [ 'mailchimp' => false ] + self::FORM, self::FIELDS );
		Mailchimp::subscribe( [ 'mailchimp' => [ 'list' => '' ] + self::SETTINGS ] + self::FORM, self::FIELDS );
		Mailchimp::subscribe( [ 'mailchimp' => [ 'email' => [ 'field' => 'field_first' ] ] + self::SETTINGS ] + self::FORM, self::FIELDS );

		$this->meta['af_mailchimp_api_key|options'] = '';

		Mailchimp::subscribe( self::FORM, self::FIELDS );

		$this->assertSame( [], $this->requests );
	}

	public function test_request_passes_through_the_legacy_filters(): void {
		$args = [ 'source' => 'footer' ];

		foreach ( [ 'af/form/mailchimp/request', 'af/form/mailchimp/request/id=12' ] as $filter ) {
			Filters\expectApplied( $filter )->once()->with( Mockery::type( 'array' ), self::FORM, $args );
		}

		Filters\expectApplied( 'af/form/mailchimp/request/key=form_newsletter' )
			->once()
			->with( Mockery::type( 'array' ), self::FORM, $args )
			->andReturnUsing( function ( array $request ) {
				$body                  = json_decode( $request['body'], true );
				$body['email_address'] = 'grace@example.com';
				$body['tags']          = [ 'Website' ];
				$request['body']       = json_encode( $body );

				return $request;
			} );

		Mailchimp::subscribe( self::FORM, self::FIELDS, $args );

		$this->assertSame( self::MEMBERS_URL, $this->requests[0][0] );
		$this->assertSame( 'grace@example.com', json_decode( $this->requests[0][1]['body'], true )['email_address'] );
		$this->assertSame( [ 'Website' ], json_decode( $this->requests[0][1]['body'], true )['tags'] );
	}

	public function test_a_filter_can_cancel_the_request(): void {
		Filters\expectApplied( 'af/form/mailchimp/request' )->once()->andReturn( false );

		Mailchimp::subscribe( self::FORM, self::FIELDS );

		$this->assertSame( [], $this->requests );
	}

	public function test_the_form_is_subscribed_after_the_response_and_logged_on_the_entry(): void {
		$submission          = $this->submission( self::FORM );
		$submission->entryId = 77;

		Functions\expect( 'add_post_meta' )->once()->with( 77, 'entry_integration_log', Mockery::on( function ( array $row ) {
			$this->assertSame( [ 'integration', 'target', 'sent', 'error', 'date' ], array_keys( $row ) );
			$this->assertSame( [ 'mailchimp', 'a1b2c3', true, '' ], array_slice( array_values( $row ), 0, 4 ) );

			return true;
		} ) );

		$this->dispatchSubmission( $submission );

		$this->assertSame( [], $this->requests );

		Mailchimp::afterResponse();
		Mailchimp::afterResponse();

		$this->assertCount( 1, $this->requests );
	}

	public function test_the_subscription_is_a_legacy_callback_a_theme_can_remove(): void {
		$legacy = Mailchimp::addLegacyClasses( [] )['pro_core_mailchimp'];

		$this->assertSame( 10, has_action( 'af/form/submission', [ $legacy, 'add_subscriber_to_list' ] ) );

		remove_action( 'af/form/submission', [ $legacy, 'add_subscriber_to_list' ], 10 );

		$this->dispatchSubmission( $this->submission( self::FORM ) );

		Mailchimp::afterResponse();

		$this->assertSame( [], $this->requests );
	}

	public function test_a_failure_is_logged_without_the_api_key_or_the_email(): void {
		$submission          = $this->submission( self::FORM );
		$submission->entryId = 77;
		$this->response      = [ 'code' => 400, 'body' => json_encode( [ 'title' => 'Invalid Resource', 'detail' => 'Ada@Example.com looks fake or invalid.' ] ) ];

		Functions\expect( 'add_post_meta' )->once()->with( 77, 'entry_integration_log', Mockery::on(
			fn( array $row ) => false === $row['sent'] && 'HTTP 400 Invalid Resource' === $row['error']
		) );

		$log = $this->logged( function () use ( $submission ) {
			$this->dispatchSubmission( $submission );

			Mailchimp::afterResponse();
		} );

		$this->assertStringContainsString( 'form_newsletter', $log );
		$this->assertStringContainsString( 'HTTP 400 Invalid Resource', $log );
		$this->assertStringNotContainsStringIgnoringCase( 'ada@example.com', $log );
		$this->assertStringNotContainsString( self::API_KEY, $log );
		$this->assertStringNotContainsString( base64_encode( 'mailchimp:' . self::API_KEY ), $log );
	}

	public function test_a_theme_subscription_made_during_a_submission_waits_for_the_response(): void {
		$submission = $this->submission( [ 'key' => 'form_quote', 'mailchimp' => false ] + self::FORM );

		MailchimpLegacy::instance()->add_subscriber_to_list( self::FORM, self::FIELDS, [] );

		$this->assertSame( [], $this->requests );

		$this->dispatchSubmission( $submission );

		Mailchimp::afterResponse();
		Mailchimp::afterResponse();

		$this->assertCount( 1, $this->requests );
	}

	public function test_audiences_fill_the_select_on_the_form_edit_screen(): void {
		$GLOBALS['pagenow'] = 'post.php';
		$_GET['post']       = '12';

		$field = MailchimpLegacy::instance()->populate_mailchimp_list_choices( [ 'name' => 'form_mailchimp_list', 'choices' => [] ] );

		$this->assertSame( [ 'a1b2c3' => 'Newsletter' ], $field['choices'] );
	}

	public function test_audiences_are_never_looked_up_away_from_the_form_editor(): void {
		Functions\expect( 'get_transient' )->never();

		$field = [ 'name' => 'form_mailchimp_list', 'choices' => [] ];

		$GLOBALS['pagenow'] = 'post.php';
		$_GET['post']       = '5';

		$this->assertSame( $field, Mailchimp::audienceChoices( $field ) );

		$GLOBALS['pagenow'] = 'edit.php';
		$_GET['post_type']  = 'af_form';

		$this->assertSame( $field, Mailchimp::audienceChoices( $field ) );

		$GLOBALS['pagenow'] = 'index.php';
		$this->inAdmin      = false;

		$this->assertSame( $field, Mailchimp::audienceChoices( $field ) );
		$this->assertSame( [], $this->requests );
	}

	public function test_legacy_objects_are_exposed_and_hooked_where_the_theme_looks(): void {
		Functions\when( 'acf_register_field_type' )->justReturn( true );

		$classes = Mailchimp::addLegacyClasses( [ 'other' => 'kept' ] );

		$this->assertSame( 'kept', $classes['other'] );
		$this->assertTrue( method_exists( $classes['pro_core_mailchimp'], 'add_subscriber_to_list' ) );
		$this->assertTrue( method_exists( $classes['pro_admin_integrations'], 'populate_mailchimp_list_choices' ) );

		Mailchimp::init();

		$this->assertNotFalse( has_filter(
			'acf/load_field/name=form_mailchimp_list',
			[ $classes['pro_admin_integrations'], 'populate_mailchimp_list_choices' ]
		) );
		$this->assertNotFalse( has_action( 'tomorrow/forms/after_response', [ Mailchimp::class, 'afterResponse' ] ) );
		$this->assertNotFalse( has_filter( 'tomorrow/forms/legacy_classes', [ Mailchimp::class, 'addLegacyClasses' ] ) );
		$this->assertTrue( function_exists( '_af_mailchimp_lists' ) );
	}

	public function test_saving_a_new_api_key_forgets_the_cached_audiences(): void {
		Functions\expect( 'delete_transient' )->once()->with( 'tomorrow_forms_mailchimp_lists' );

		$this->assertSame( 'new-us1', Mailchimp::forgetAudiences( 'new-us1' ) );
	}

	private function submission( array $form ): Submission {
		$submission = new Submission( Form::fromArray( $form ), [], self::FIELDS );

		Forms::begin( $submission );

		return $submission;
	}

	/**
	 * Run af/form/submission as WordPress would: the subscription only when its callback is still hooked.
	 */
	private function dispatchSubmission( Submission $submission ): void {
		$callback = [ MailchimpLegacy::instance(), 'add_subscriber_to_list' ];

		if ( false === has_action( 'af/form/submission', $callback ) ) {
			return;
		}

		$callback( $submission->form->toArray(), $submission->fields, $submission->args );
	}

	private function setStatic( string $class, string $property, mixed $value ): void {
		new ReflectionProperty( $class, $property )->setValue( null, $value );
	}

	private function logged( callable $work ): string {
		$file     = tempnam( sys_get_temp_dir(), 'log' );
		$previous = ini_set( 'error_log', $file );

		$work();

		ini_set( 'error_log', (string) $previous );

		$log = (string) file_get_contents( $file );

		unlink( $file );

		return $log;
	}
}
