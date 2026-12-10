<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Integrations\MailchimpClient;
use Tomorrow\Tests\TestCase;

class MailchimpClientTest extends TestCase {

	const API_KEY = 'testkey-us21';

	const LISTS = [
		[ 'id' => 'a1b2c3', 'name' => 'Newsletter' ],
	];

	private string $apiKey = self::API_KEY;

	private mixed $cached = false;

	private mixed $response = null;

	private array $requests = [];

	protected function setUp(): void {
		parent::setUp();

		$this->apiKey   = self::API_KEY;
		$this->cached   = false;
		$this->requests = [];
		$this->response = [ 'code' => 200, 'body' => json_encode( [ 'lists' => self::LISTS ] ) ];

		Functions\when( 'get_field' )->alias( fn( string $selector, mixed $post_id ) => [ 'af_mailchimp_api_key|options' => $this->apiKey ][ "{$selector}|{$post_id}" ] ?? null );
		Functions\when( 'get_transient' )->alias( fn() => $this->cached );
		Functions\when( 'is_wp_error' )->alias( fn( mixed $thing ) => is_object( $thing ) );
		Functions\when( 'wp_remote_retrieve_response_code' )->alias( fn( array $response ) => $response['code'] );
		Functions\when( 'wp_remote_retrieve_body' )->alias( fn( array $response ) => $response['body'] );
		Functions\when( 'wp_remote_request' )->alias( function ( string $url, array $request ) {
			$this->requests[] = [ $url, $request ];

			return $this->response;
		} );

		require_once dirname( __DIR__, 2 ) . '/src/Integrations/mailchimp-compat.php';
	}

	public function test_api_key_is_read_from_the_legacy_option(): void {
		$this->assertSame( self::API_KEY, MailchimpClient::apiKey() );
		$this->assertSame( self::API_KEY, _af_mailchimp_api_key() );
	}

	public function test_data_center_is_the_key_suffix(): void {
		$this->assertSame( 'us21', MailchimpClient::dataCenter() );
		$this->assertSame( 'us21', _af_mailchimp_data_center() );
		$this->assertTrue( MailchimpClient::connected() );
	}

	public function test_a_suffix_that_is_not_a_data_center_never_becomes_a_host(): void {
		foreach ( [ '', 'no-suffix-here', 'abc-evil.example/x', 'abc-us21.evil' ] as $api_key ) {
			$this->apiKey = $api_key;

			$this->assertSame( '', MailchimpClient::dataCenter() );
			$this->assertFalse( _af_mailchimp_data_center() );
			$this->assertFalse( _af_mailchimp_lists() );
		}

		$this->assertSame( [], $this->requests );
	}

	public function test_audiences_are_fetched_once_and_cached(): void {
		Functions\expect( 'set_transient' )->once()->with( MailchimpClient::LISTS_TRANSIENT, self::LISTS, MailchimpClient::LISTS_TTL );

		$this->assertSame( self::LISTS, _af_mailchimp_lists() );

		[ $url, $request ] = $this->requests[0];

		$this->assertSame( 'https://us21.api.mailchimp.com/3.0/lists?count=1000&fields=lists.id,lists.name', $url );
		$this->assertSame( 'GET', $request['method'] );
		$this->assertSame( 'Basic ' . base64_encode( 'mailchimp:' . self::API_KEY ), $request['headers']['Authorization'] );
		$this->assertArrayNotHasKey( 'body', $request );
	}

	public function test_cached_audiences_skip_the_request(): void {
		$this->cached = self::LISTS;

		$this->assertSame( self::LISTS, MailchimpClient::lists() );
		$this->assertSame( [], $this->requests );
	}

	public function test_a_failed_lookup_is_not_cached_and_is_logged_without_the_key(): void {
		$this->response = [ 'code' => 401, 'body' => json_encode( [ 'title' => 'API Key Invalid', 'detail' => 'Your API key may be invalid.' ] ) ];

		Functions\expect( 'set_transient' )->never();

		$log = $this->logged( function () {
			$this->assertNull( MailchimpClient::lists() );
			$this->assertFalse( _af_mailchimp_lists() );
		} );

		$this->assertStringContainsString( 'HTTP 401 API Key Invalid', $log );
		$this->assertStringNotContainsString( self::API_KEY, $log );
	}

	public function test_send_reports_a_transport_error_by_code_as_its_message_may_hold_the_key(): void {
		Functions\when( 'sanitize_key' )->alias( fn( mixed $key ) => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ) );

		$this->response = new class() {
			public function get_error_code(): string {
				return 'http_request_failed';
			}

			public function get_error_message(): string {
				return 'cURL error 28: timed out for Authorization: Basic ' . base64_encode( 'mailchimp:' . MailchimpClientTest::API_KEY );
			}
		};

		$this->assertSame( 'Request failed: http_request_failed', MailchimpClient::send( 'lists/a1b2c3/members', MailchimpClient::request( 'POST', [ 'a' => 'b' ] ) ) );
	}

	public function test_send_leaves_the_member_detail_out_of_a_failure(): void {
		$this->response = [ 'code' => 400, 'body' => json_encode( [ 'title' => 'Invalid Resource', 'detail' => 'ada@example.com looks fake or invalid.' ] ) ];

		$this->assertSame( 'HTTP 400 Invalid Resource', MailchimpClient::send( 'lists/a1b2c3/members/x', [] ) );
	}

	public function test_a_request_with_a_body_is_json(): void {
		$request = MailchimpClient::request( 'PUT', [ 'email_address' => 'ada@example.com', 'merge_fields' => [] ] );

		$this->assertSame( 'application/json', $request['headers']['Content-Type'] );
		$this->assertSame( '{"email_address":"ada@example.com","merge_fields":{}}', $request['body'] );
		$this->assertSame( MailchimpClient::TIMEOUT, $request['timeout'] );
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
