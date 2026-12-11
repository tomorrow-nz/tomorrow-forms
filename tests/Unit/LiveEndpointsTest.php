<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\AfterResponse;
use Tomorrow\Forms\CalculationController;
use Tomorrow\Forms\FieldResolver;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\MergeTags;
use Tomorrow\Forms\PageController;
use Tomorrow\Forms\Reply;
use Tomorrow\Forms\SignedArgs;
use Tomorrow\Tests\TestCase;
use WP_REST_Request;

class LiveEndpointsTest extends TestCase {

	const FORM_KEY = 'form_quote';

	const FIELDS = [
		[ 'key' => 'field_page_a', 'name' => '', 'label' => 'You', 'type' => 'page' ],
		[ 'key' => 'field_name', 'name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => 1 ],
		[ 'key' => 'field_plan', 'name' => 'plan', 'label' => 'Plan', 'type' => 'file', 'required' => 1 ],
		[ 'key' => 'field_page_b', 'name' => '', 'label' => 'Contact', 'type' => 'page' ],
		[ 'key' => 'field_email', 'name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => 1 ],
		[ 'key' => 'field_total', 'name' => 'total', 'label' => 'Total', 'type' => 'calculated' ],
		[ 'key' => 'field_page_c', 'name' => '', 'label' => 'Family', 'type' => 'page' ],
		[
			'key'        => 'field_who',
			'name'       => 'who',
			'label'      => 'Who',
			'type'       => 'group',
			'sub_fields' => [
				[ 'key' => 'field_first', 'name' => 'first', 'label' => 'First name', 'type' => 'text', 'required' => 1 ],
				[ 'key' => 'field_doc', 'name' => 'doc', 'label' => 'Document', 'type' => 'file', 'required' => 1 ],
			],
		],
		[
			'key'        => 'field_kids',
			'name'       => 'kids',
			'label'      => 'Children',
			'type'       => 'repeater',
			'sub_fields' => [ [ 'key' => 'field_kid', 'name' => 'kid', 'label' => 'Child', 'type' => 'text', 'required' => 1 ] ],
		],
	];

	public static function setUpBeforeClass(): void {
		require_once dirname( __DIR__ ) . '/stubs/rest.php';
	}

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\when( 'esc_html' )->alias( 'htmlspecialchars' );
		Functions\when( 'wp_kses_post' )->returnArg();
		Functions\when( 'wp_parse_args' )->alias( fn( array $args, array $defaults ) => array_merge( $defaults, $args ) );
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'wp_salt' )->justReturn( 'salt' );
		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'get_posts' )->justReturn( [] );
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'acf_format_value' )->returnArg();
		Functions\when( 'acf_flush_value_cache' )->justReturn();
		Functions\when( 'acf_reset_validation_errors' )->justReturn();
		Functions\when( 'acf_get_validation_errors' )->justReturn( false );
		Functions\when( 'acf_validate_value' )->justReturn( true );
		Functions\when( 'acf_get_field_groups' )->justReturn( [
			[ 'key' => 'group_a', 'location' => [ [ [ 'param' => 'af_form', 'operator' => '==', 'value' => self::FORM_KEY ] ] ] ],
		] );
		Functions\when( 'acf_get_fields' )->justReturn( self::FIELDS );

		Filters\expectApplied( MergeTags::RESOLVE )->andReturnUsing( fn ( mixed $output, string $tag, array $fields ): mixed => MergeTags::field( $output, $tag, $fields ) );

		FormRepository::register( [ 'key' => self::FORM_KEY, 'calculated' => [ 'field_total' => 'Quote for {field:name}' ] ] );
	}

	public function test_a_page_with_a_missing_required_field_reports_only_its_own_fields(): void {
		$response = PageController::validate( self::request( [ '_page' => '0' ] ) );

		$this->assertSame( Reply::INVALID, $response->status );
		$this->assertSame( [ 'field_name' => 'Name is required' ], (array) $response->data['errors']['fields'] );
		$this->assertSame( [], $response->data['errors']['form'] );
	}

	public function test_a_page_check_reports_the_sub_fields_of_its_groups_and_rows_but_not_their_files(): void {
		$response = PageController::validate( self::request( [ '_page' => '2', 'acf' => [ 'field_kids' => [ 'row-0' => [ 'field_kid' => '' ] ] ] ] ) );

		$this->assertSame( Reply::INVALID, $response->status );
		$this->assertSame(
			[ 'field_first' => 'First name is required', 'field_kids/0/field_kid' => 'Child is required' ],
			(array) $response->data['errors']['fields']
		);
	}

	public function test_a_filled_in_page_passes_while_later_pages_are_still_empty(): void {
		$response = PageController::validate( self::request( [ '_page' => '0', 'acf' => [ 'field_name' => 'Ada' ] ] ) );

		$this->assertSame( Reply::OK, $response->status );
		$this->assertSame( [ 'valid' => true ], $response->data );
	}

	public function test_checking_a_page_saves_and_sends_nothing(): void {
		Actions\expectDone( 'af/form/before_submission' )->never();
		Actions\expectDone( 'af/form/submission' )->never();
		Actions\expectDone( AfterResponse::HOOK )->never();
		Actions\expectDone( 'af/form/validate' )->once();

		PageController::validate( self::request( [ '_page' => '1', 'acf' => [ 'field_name' => 'Ada', 'field_email' => 'ada@example.test' ] ] ) );

		AfterResponse::dispatch();
	}

	public function test_a_page_the_form_does_not_have_is_refused(): void {
		foreach ( [ '3', '-1', 'x', [ '0' ] ] as $page ) {
			$this->assertSame( Reply::BAD_REQUEST, PageController::validate( self::request( [ '_page' => $page ] ) )->status );
		}
	}

	public function test_both_endpoints_need_the_token_of_a_render(): void {
		$request = new WP_REST_Request( [ 'key' => self::FORM_KEY ], [ '_page' => '0', '_args' => 'forged' ] );

		$this->assertSame( Reply::BAD_REQUEST, PageController::validate( $request )->status );
		$this->assertSame( Reply::BAD_REQUEST, CalculationController::calculate( $request )->status );
	}

	public function test_calculated_content_comes_from_the_posted_values_not_a_posted_result(): void {
		$response = CalculationController::calculate( self::request( [ 'acf' => [ 'field_name' => 'Ada', 'field_total' => 'Free' ] ] ) );

		$this->assertSame( Reply::OK, $response->status );
		$this->assertSame( [ 'field_total' => 'Quote for Ada' ], (array) $response->data['values'] );
	}

	public function test_the_routes_sit_under_the_form(): void {
		$this->assertSame( 1, preg_match( '#^' . PageController::ROUTE . '$#', '/forms/form_quote/validate' ) );
		$this->assertSame( 1, preg_match( '#^' . CalculationController::ROUTE . '$#', '/forms/form_quote/calculate' ) );
	}

	private static function request( array $body ): WP_REST_Request {
		$token = SignedArgs::encode( self::FORM_KEY, [ FieldResolver::SIGNED_KEYS => array_column( self::FIELDS, 'key' ) ] );

		return new WP_REST_Request( [ 'key' => self::FORM_KEY ], [ '_args' => $token ] + $body );
	}
}
