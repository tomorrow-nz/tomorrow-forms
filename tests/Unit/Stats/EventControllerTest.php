<?php

namespace Tomorrow\Tests\Unit\Stats;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Stats\EventController;
use Tomorrow\Forms\Stats\Metric;
use Tomorrow\Tests\TestCase;
use WP_REST_Request;

class EventControllerTest extends TestCase {

	const FIELDS = [
		[ 'key' => 'field_page_one', 'name' => 'one', 'label' => 'About you', 'type' => 'page' ],
		[ 'key' => 'field_name', 'name' => 'name', 'label' => 'Name', 'type' => 'text' ],
		[ 'key' => 'field_page_two', 'name' => 'two', 'label' => 'Your order', 'type' => 'page' ],
		[ 'key' => 'field_qty', 'name' => 'qty', 'label' => 'Quantity', 'type' => 'number' ],
	];

	private FakeWpdb $wpdb;

	public static function setUpBeforeClass(): void {
		require_once dirname( __DIR__, 2 ) . '/stubs/rest.php';
	}

	protected function setUp(): void {
		parent::setUp();

		$this->wpdb = FakeWpdb::install();

		Functions\stubTranslationFunctions();
		Functions\when( 'wp_parse_args' )->alias( fn( array $args, array $defaults ) => array_merge( $defaults, $args ) );
		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'get_posts' )->justReturn( [] );
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'wp_date' )->justReturn( '2026-12-11' );
		Functions\when( 'acf_get_field_groups' )->justReturn( [
			[ 'key' => 'group_a', 'location' => [ [ [ 'param' => 'af_form', 'operator' => '==', 'value' => 'form_stats' ] ] ] ],
		] );
		Functions\when( 'acf_get_fields' )->justReturn( self::FIELDS );

		FormRepository::register( [ 'key' => 'form_stats' ] );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );

		parent::tearDown();
	}

	public function test_the_route_takes_the_form_key_grammar(): void {
		$route = '#^' . EventController::ROUTE . '$#';

		$this->assertSame( 1, preg_match( $route, '/forms/form_contact-us_2/stats', $matches ) );
		$this->assertSame( 'form_contact-us_2', $matches['key'] );
		$this->assertSame( 0, preg_match( $route, '/forms/12/stats' ) );
	}

	public function test_a_view_is_counted(): void {
		$response = EventController::record( $this->request( [ 'metric' => 'view' ] ) );

		$this->assertSame( EventController::NO_CONTENT, $response->status );
		$this->assertStringContainsString( "VALUES ('form_stats', '2026-12-11', 'view', '', 1)", $this->wpdb->queries[0] );
	}

	public function test_a_later_page_is_counted_under_its_index(): void {
		EventController::record( $this->request( [ 'metric' => 'page', 'page' => '1' ] ) );

		$this->assertStringContainsString( "'page', '1', 1)", $this->wpdb->queries[0] );
	}

	public function test_a_page_the_form_does_not_have_is_refused(): void {
		foreach ( [ '0', '2', '-1', '1.5', 'one', null ] as $page ) {
			$this->assertSame( 400, EventController::record( $this->request( [ 'metric' => 'page', 'page' => $page ] ) )->status );
		}

		$this->assertSame( [], $this->wpdb->queries );
	}

	public function test_metrics_the_server_counts_itself_are_refused(): void {
		foreach ( [ Metric::Completion->value, Metric::Failure->value, 'click', [ 'view' ], null ] as $metric ) {
			$this->assertSame( 400, EventController::record( $this->request( [ 'metric' => $metric ] ) )->status );
		}

		$this->assertSame( [], $this->wpdb->queries );
	}

	public function test_an_unknown_form_is_not_found(): void {
		$request = new WP_REST_Request( [ 'key' => 'form_gone' ], [ 'metric' => 'view' ] );

		$this->assertSame( 404, EventController::record( $request )->status );
		$this->assertSame( [], $this->wpdb->queries );
	}

	public function test_nothing_is_counted_while_stats_are_off(): void {
		Filters\expectApplied( 'tomorrow/forms/stats/enabled' )->andReturn( false );

		$this->assertSame( EventController::NO_CONTENT, EventController::record( $this->request( [ 'metric' => 'start' ] ) )->status );
		$this->assertSame( [], $this->wpdb->queries );
	}

	private function request( array $body ): WP_REST_Request {
		return new WP_REST_Request( [ 'key' => 'form_stats' ], $body );
	}
}
