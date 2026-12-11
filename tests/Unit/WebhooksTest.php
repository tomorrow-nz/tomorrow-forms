<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tomorrow\Forms\AfterResponse;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Integrations\WebhookFields;
use Tomorrow\Forms\Integrations\WebhookPayload;
use Tomorrow\Forms\Integrations\Webhooks;
use Tomorrow\Forms\Submission;
use Tomorrow\Tests\TestCase;

class WebhooksTest extends TestCase {

	const URL = 'https://hooks.example.com/forms?token=abc';

	const FIELDS = [
		[ 'key' => 'field_name', 'name' => 'name', 'type' => 'text', '_input' => 'Ada' ],
		[ 'key' => 'field_password', 'name' => 'password', 'type' => 'password', '_input' => 'hunter2' ],
		[ 'key' => 'field_intro', 'name' => 'intro', 'type' => 'message', '_input' => '' ],
		[ 'key' => 'field_topics', 'name' => 'topics', 'type' => 'checkbox', '_input' => [ 'Pricing', 'Support' ] ],
		[ 'key' => 'field_none', 'name' => 'none', 'type' => 'checkbox', '_input' => '' ],
		[ 'key' => 'field_agree', 'name' => 'agree', 'type' => 'true_false', '_input' => 1 ],
		[ 'key' => 'field_budget', 'name' => 'budget', 'type' => 'number', '_input' => '1500.5' ],
		[ 'key' => 'field_date', 'name' => 'date', 'type' => 'date_picker', '_input' => '20261211' ],
		[ 'key' => 'field_cv', 'name' => 'cv', 'type' => 'file', '_input' => 41 ],
		[ 'key' => 'field_photo', 'name' => 'photo', 'type' => 'image', '_input' => '' ],
		[
			'key'        => 'field_contact',
			'name'       => 'contact',
			'type'       => 'group',
			'_input'     => [ 'field_city' => 'Wellington', 'field_letter' => 42, 'field_address' => [ 'field_street' => '1 Main St' ] ],
			'sub_fields' => [
				[ 'key' => 'field_city', 'name' => 'city', 'type' => 'text' ],
				[ 'key' => 'field_letter', 'name' => 'letter', 'type' => 'file' ],
				[ 'key' => 'field_pin', 'name' => 'pin', 'type' => 'password' ],
				[ 'key' => 'field_address', 'name' => 'address', 'type' => 'group', 'sub_fields' => [ [ 'key' => 'field_street', 'name' => 'street', 'type' => 'text' ] ] ],
			],
		],
		[
			'key'        => 'field_people',
			'name'       => 'people',
			'type'       => 'repeater',
			'_input'     => [ [ 'field_person' => 'Ada', 'field_role' => [ 'lead' ] ], [ 'field_person' => 'Grace', 'field_role' => '' ] ],
			'sub_fields' => [
				[ 'key' => 'field_person', 'name' => 'person', 'type' => 'text' ],
				[ 'key' => 'field_role', 'name' => 'role', 'type' => 'select', 'multiple' => 1 ],
			],
		],
	];

	private array $posts = [];

	private mixed $response = null;

	protected function setUp(): void {
		parent::setUp();

		$this->posts    = [];
		$this->response = [ 'response' => [ 'code' => 200 ] ];

		Functions\stubTranslationFunctions();
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'get_file_data' )->justReturn( [ 'version' => '0.17.1' ] );
		Functions\when( 'wp_get_attachment_url' )->alias( fn( int $id ) => "https://example.test/uploads/{$id}.pdf" );
		Functions\when( 'is_wp_error' )->alias( fn( mixed $thing ) => is_object( $thing ) );
		Functions\when( 'wp_remote_retrieve_response_code' )->alias( fn( mixed $response ) => is_array( $response ) ? $response['response']['code'] : '' );
		Functions\when( 'wp_safe_remote_post' )->alias( function ( string $url, array $args ) {
			$this->posts[] = [ $url, $args ];

			return $this->response;
		} );
	}

	public function test_init_registers_every_hook(): void {
		Webhooks::init();

		$this->assertSame( 30, has_filter( 'af/form/settings_fields', [ WebhookFields::class, 'add' ] ) );
		$this->assertNotFalse( has_filter( 'acf/validate_value/key=field_form_webhook_url', [ Webhooks::class, 'validateUrl' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/from_post', [ Webhooks::class, 'load' ] ) );
		$this->assertSame( 20, has_action( AfterResponse::HOOK, [ Webhooks::class, 'sendAll' ] ) );
	}

	public function test_webhooks_are_loaded_from_the_form_post(): void {
		$rows = [ [ 'name' => 'CRM', 'url' => self::URL, 'active' => true, 'secret' => '' ] ];

		Functions\when( 'get_field' )->alias( fn( string $selector, int $post_id ) => 'form_webhooks' === $selector && 12 === $post_id ? $rows : false );

		$this->assertSame( $rows, Webhooks::load( [ 'key' => 'form_contact' ], (object) [ 'ID' => 12 ] )['webhooks'] );
		$this->assertSame( [], Webhooks::load( [ 'key' => 'form_contact' ], (object) [ 'ID' => 13 ] )['webhooks'] );
	}

	public function test_the_url_must_be_https(): void {
		$this->assertTrue( Webhooks::validateUrl( true, self::URL ) );
		$this->assertTrue( Webhooks::validateUrl( true, '' ) );
		$this->assertSame( 'Required', Webhooks::validateUrl( 'Required', 'http://hooks.example.com' ) );
		$this->assertSame( 'Enter an address starting with https://.', Webhooks::validateUrl( true, 'http://hooks.example.com' ) );
		$this->assertSame( 'Enter an address starting with https://.', Webhooks::validateUrl( true, 'https://' ) );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_plain_http_is_allowed_while_debugging(): void {
		define( 'WP_DEBUG', true );

		$this->assertTrue( Webhooks::validateUrl( true, 'http://hooks.example.com' ) );
		$this->assertSame( 'Enter an address starting with https://.', Webhooks::validateUrl( true, 'ftp://hooks.example.com' ) );
	}

	public function test_the_payload_describes_the_submission(): void {
		$submission = $this->submission( [] );

		$submission->entryId = 31;

		$payload = WebhookPayload::build( $submission );

		$this->assertSame( [ 'key' => 'form_contact', 'title' => 'Contact' ], $payload['form'] );
		$this->assertSame( 31, $payload['entry_id'] );
		$this->assertSame( 'https://example.test/contact/', $payload['page_url'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $payload['submitted_at'] );
	}

	public function test_the_payload_nests_values_by_name_without_passwords(): void {
		$fields = WebhookPayload::build( $this->submission( [] ) )['fields'];

		$this->assertSame(
			[
				'name'    => 'Ada',
				'topics'  => [ 'Pricing', 'Support' ],
				'none'    => [],
				'agree'   => true,
				'budget'  => 1500.5,
				'date'    => '2026-12-11',
				'cv'      => 'https://example.test/uploads/41.pdf',
				'photo'   => null,
				'contact' => [
					'city'    => 'Wellington',
					'letter'  => 'https://example.test/uploads/42.pdf',
					'address' => [ 'street' => '1 Main St' ],
				],
				'people'  => [
					[ 'person' => 'Ada', 'role' => [ 'lead' ] ],
					[ 'person' => 'Grace', 'role' => [] ],
				],
			],
			$fields
		);
	}

	public function test_an_empty_group_is_sent_as_an_object(): void {
		$submission = new Submission( Form::fromArray( [ 'key' => 'form_contact' ] ), [], [] );

		$this->assertSame( '{}', json_encode( WebhookPayload::build( $submission )['fields'] ) );
	}

	public function test_each_active_webhook_is_posted_once_the_visitor_has_their_response(): void {
		$submission = $this->submission( [
			[ 'name' => 'CRM', 'url' => self::URL, 'active' => true ],
			[ 'name' => 'Off', 'url' => 'https://off.example.com', 'active' => false ],
			[ 'url' => 'https://code.example.com' ],
		] );

		Actions\expectDone( Webhooks::SENT )->twice();
		Actions\expectDone( Webhooks::FAILED )->never();

		Webhooks::sendAll( $submission );

		[ $url, $args ] = $this->posts[0];

		$this->assertSame( [ self::URL, 'https://code.example.com' ], array_column( $this->posts, 0 ) );
		$this->assertSame( 5, $args['timeout'] );
		$this->assertSame( 'Tomorrow Forms/0.17.1', $args['user-agent'] );
		$this->assertSame( 'submission', $args['headers']['X-Tomorrow-Forms-Event'] );
		$this->assertSame( 'application/json; charset=utf-8', $args['headers']['Content-Type'] );
		$this->assertArrayNotHasKey( 'X-Tomorrow-Forms-Signature', $args['headers'] );
		$this->assertSame( 'Ada', json_decode( $args['body'], true )['fields']['name'] );
		$this->assertArrayNotHasKey( 'password', json_decode( $args['body'], true )['fields'] );
	}

	public function test_a_secret_signs_the_raw_body(): void {
		Webhooks::sendAll( $this->submission( [ [ 'name' => 'CRM', 'url' => self::URL, 'secret' => 's3cret' ] ] ) );

		$args = $this->posts[0][1];

		$this->assertSame( 'sha256=' . hash_hmac( 'sha256', $args['body'], 's3cret' ), $args['headers']['X-Tomorrow-Forms-Signature'] );
		$this->assertSame( 'sha256=f7bc83f430538424b13298e6aa6fb143ef4d59a14946175997479dbc2d1a3cd8', Webhooks::signature( 'The quick brown fox jumps over the lazy dog', 'key' ) );
	}

	public function test_hooks_never_see_the_secret(): void {
		Filters\expectApplied( Webhooks::PAYLOAD_FILTER )->once()->andReturnUsing( function ( array $payload, array $webhook ) {
			$this->assertSame( [ 'name' => 'CRM', 'url' => self::URL ], $webhook );

			return [ 'only' => 'this' ] + $payload;
		} );

		Actions\expectDone( Webhooks::SENT )->once()->with( [ 'name' => 'CRM', 'url' => self::URL ], Mockery::type( Submission::class ), $this->response );

		Webhooks::sendAll( $this->submission( [ [ 'name' => 'CRM', 'url' => self::URL, 'secret' => 's3cret' ] ] ) );

		$this->assertSame( 'this', json_decode( $this->posts[0][1]['body'], true )['only'] );
	}

	public function test_the_args_can_be_filtered_and_the_payload_filter_can_cancel(): void {
		Filters\expectApplied( Webhooks::ARGS_FILTER )->once()->andReturnUsing( fn( array $args ) => [ 'timeout' => 9 ] + $args );

		Webhooks::sendAll( $this->submission( [ [ 'name' => 'CRM', 'url' => self::URL ] ] ) );

		$this->assertSame( 9, $this->posts[0][1]['timeout'] );

		Filters\expectApplied( Webhooks::PAYLOAD_FILTER )->once()->andReturn( false );

		Webhooks::sendAll( $this->submission( [ [ 'name' => 'CRM', 'url' => self::URL ] ] ) );

		$this->assertCount( 1, $this->posts );
	}

	public function test_an_error_response_is_logged_recorded_and_announced(): void {
		$this->response = [ 'response' => [ 'code' => 500 ] ];
		$submission     = $this->submission( [ [ 'name' => 'CRM', 'url' => self::URL ] ] );

		$submission->entryId = 31;

		Functions\expect( 'add_post_meta' )->once()->andReturnUsing( function ( int $id, string $key, array $log ) {
			$this->assertSame( [ 31, 'entry_integration_log' ], [ $id, $key ] );
			$this->assertSame( [ 'webhook', 'CRM', false, 'HTTP 500' ], [ $log['integration'], $log['target'], $log['sent'], $log['error'] ] );
		} );

		Actions\expectDone( Webhooks::FAILED )->once()->with( [ 'name' => 'CRM', 'url' => self::URL ], $submission, 'HTTP 500', $this->response );
		Actions\expectDone( Webhooks::SENT )->never();

		$log = $this->captureLog( fn() => Webhooks::sendAll( $submission ) );

		$this->assertStringContainsString( 'Tomorrow Forms: webhook "CRM" for form form_contact failed. HTTP 500', $log );
		$this->assertStringNotContainsString( 'token=abc', $log );
	}

	public function test_a_transport_error_fails_the_webhook(): void {
		$this->response = new class() {
			public function get_error_message(): string {
				return 'cURL error 28: Operation timed out';
			}
		};

		Actions\expectDone( Webhooks::FAILED )->once()->with( Mockery::type( 'array' ), Mockery::type( Submission::class ), 'Request failed: cURL error 28: Operation timed out', $this->response );

		$log = $this->captureLog( fn() => Webhooks::sendAll( $this->submission( [ [ 'name' => 'CRM', 'url' => self::URL ] ] ) ) );

		$this->assertStringContainsString( 'Operation timed out', $log );
	}

	public function test_a_plain_http_webhook_is_refused_without_a_request(): void {
		Actions\expectDone( Webhooks::FAILED )->once()->with( Mockery::type( 'array' ), Mockery::type( Submission::class ), 'The URL is not an https address.', null );

		$this->captureLog( fn() => Webhooks::sendAll( $this->submission( [ [ 'name' => 'CRM', 'url' => 'http://hooks.example.com' ] ] ) ) );

		$this->assertSame( [], $this->posts );
	}

	public function test_a_form_without_webhooks_builds_nothing(): void {
		Functions\expect( 'wp_safe_remote_post' )->never();

		Webhooks::sendAll( $this->submission( [] ) );
		Webhooks::sendAll( $this->submission( [ [ 'url' => self::URL, 'active' => 0 ] ] ) );
		Webhooks::sendAll( new Submission( Form::fromArray( [ 'key' => 'form_contact', 'webhooks' => 'junk' ] ), [], [] ) );

		$this->assertSame( [], $this->posts );
	}

	public function test_the_repeater_closes_an_existing_integrations_tab(): void {
		$group = [
			'fields' => [
				[ 'key' => 'field_form_display_tab', 'type' => 'tab' ],
				[ 'key' => 'field_form_integrations_tab', 'type' => 'tab' ],
				[ 'key' => 'field_form_integrations_recaptcha', 'type' => 'true_false' ],
				[ 'key' => 'field_form_calculated_tab', 'type' => 'tab' ],
			],
		];

		$keys = array_column( WebhookFields::add( $group )['fields'], 'key' );

		$this->assertSame( [ 'field_form_display_tab', 'field_form_integrations_tab', 'field_form_integrations_recaptcha', 'field_form_webhooks', 'field_form_calculated_tab' ], $keys );
	}

	public function test_the_repeater_adds_the_integrations_tab_when_missing(): void {
		$group = WebhookFields::add( [ 'fields' => [ [ 'key' => 'field_form_display_tab', 'type' => 'tab' ] ] ] );

		$this->assertSame( [ 'field_form_display_tab', 'field_form_integrations_tab', 'field_form_webhooks' ], array_column( $group['fields'], 'key' ) );
		$this->assertSame( [ 'name', 'active', 'url', 'secret' ], array_column( $group['fields'][2]['sub_fields'], 'name' ) );
	}

	private function submission( array $webhooks ): Submission {
		$form = Form::fromArray( [ 'key' => 'form_contact', 'title' => 'Contact', 'webhooks' => $webhooks ] );

		return new Submission( $form, [], self::FIELDS, 'https://example.test/contact/?invite=secret-token#form' );
	}

	private function captureLog( callable $work ): string {
		$file     = tempnam( sys_get_temp_dir(), 'forms' );
		$previous = ini_set( 'error_log', $file );

		$work();

		ini_set( 'error_log', (string) $previous );

		$log = (string) file_get_contents( $file );

		unlink( $file );

		return $log;
	}
}
