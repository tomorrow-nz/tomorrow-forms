<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\FieldResolver;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Reply;
use Tomorrow\Forms\SignedArgs;
use Tomorrow\Forms\SubmissionController;
use Tomorrow\Tests\TestCase;
use WP_REST_Request;

class SubmissionControllerTest extends TestCase {

	const FIELDS = [
		[ 'key' => 'field_name', 'name' => 'name', 'label' => 'Name', 'type' => 'text' ],
		[ 'key' => 'field_consent', 'name' => 'consent', 'label' => 'Consent', 'type' => 'gallery', 'required' => 1 ],
	];

	public static function setUpBeforeClass(): void {
		require_once dirname( __DIR__ ) . '/stubs/rest.php';
	}

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\when( 'wp_parse_args' )->alias( fn( array $args, array $defaults ) => array_merge( $defaults, $args ) );
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'wp_salt' )->justReturn( 'salt' );
		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'get_posts' )->justReturn( [] );
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'acf_get_field_groups' )->justReturn( [
			[ 'key' => 'group_a', 'location' => [ [ [ 'param' => 'af_form', 'operator' => '==', 'value' => 'form_route' ] ] ] ],
		] );
		Functions\when( 'acf_get_fields' )->justReturn( self::FIELDS );

		FormRepository::register( [ 'key' => 'form_route' ] );
	}

	public function test_the_form_key_comes_from_the_route_not_the_body(): void {
		$token   = SignedArgs::encode( 'form_route', [] );
		$request = new WP_REST_Request( [ 'key' => 'form_gone' ], [ 'key' => 'form_route', '_args' => $token ] );

		$this->assertSame( Reply::NOT_FOUND, SubmissionController::submit( $request )->status );
	}

	public function test_the_route_takes_one_key_grammar_and_no_post_ids(): void {
		$route = '#^' . SubmissionController::ROUTE . '$#';

		$this->assertSame( 1, preg_match( $route, '/forms/form_contact-us_2', $matches ) );
		$this->assertSame( 'form_contact-us_2', $matches['key'] );
		$this->assertSame( 0, preg_match( $route, '/forms/12' ) );
		$this->assertSame( 0, preg_match( $route, '/forms/form_a.b' ) );
	}

	public function test_a_form_with_a_required_unsupported_field_accepts_nothing(): void {
		$token   = SignedArgs::encode( 'form_route', [ 'honeypot' => true, FieldResolver::SIGNED_KEYS => [ 'field_consent', 'field_name' ] ] );
		$request = new WP_REST_Request( [ 'key' => 'form_route' ], [ '_args' => $token, 'acf' => [ 'field_name' => 'Ada' ] ] );

		$response = SubmissionController::submit( $request );

		$this->assertSame( Reply::FORBIDDEN, $response->status );
		$this->assertSame( [ 'This form is not available.' ], $response->data['errors']['form'] );
	}

	public function test_a_token_that_does_not_list_the_rendered_fields_is_refused(): void {
		$token   = SignedArgs::encode( 'form_route', [ 'honeypot' => true ] );
		$request = new WP_REST_Request( [ 'key' => 'form_route' ], [ '_args' => $token, 'acf' => [ 'field_name' => 'Ada' ] ] );

		$response = SubmissionController::submit( $request );

		$this->assertSame( Reply::BAD_REQUEST, $response->status );
		$this->assertSame( [ 'Your submission failed. Please reload the page and try again.' ], $response->data['errors']['form'] );
	}
}
