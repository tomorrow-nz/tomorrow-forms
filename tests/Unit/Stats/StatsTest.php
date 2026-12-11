<?php

namespace Tomorrow\Tests\Unit\Stats;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use Tomorrow\Forms\AfterResponse;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\PageController;
use Tomorrow\Forms\Stats\EventController;
use Tomorrow\Forms\Stats\Metric;
use Tomorrow\Forms\Stats\Stats;
use Tomorrow\Forms\Stats\Table;
use Tomorrow\Forms\Submission;
use Tomorrow\Forms\SubmissionController;
use Tomorrow\Tests\TestCase;
use WP_REST_Request;
use WP_REST_Response;

class StatsTest extends TestCase {

	private FakeWpdb $wpdb;

	public static function setUpBeforeClass(): void {
		require_once dirname( __DIR__, 2 ) . '/stubs/rest.php';
	}

	protected function setUp(): void {
		parent::setUp();

		$this->wpdb = FakeWpdb::install();

		Functions\stubTranslationFunctions();
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'wp_date' )->justReturn( '2026-12-11' );
		Functions\when( 'rest_url' )->alias( fn( string $path ) => 'https://example.test/wp-json/' . $path );
		Functions\when( 'plugins_url' )->alias( fn( string $path ) => 'https://example.test/wp-content/plugins/tomorrow-forms/' . $path );
		Functions\when( 'add_query_arg' )->alias( fn( string $key, string $value, string $url ) => "{$url}?{$key}={$value}" );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );

		parent::tearDown();
	}

	public function test_init_registers_every_hook(): void {
		Stats::init();

		$this->assertNotFalse( has_action( 'init', [ Table::class, 'upgrade' ] ) );
		$this->assertNotFalse( has_action( 'rest_api_init', [ EventController::class, 'register' ] ) );
		$this->assertNotFalse( has_filter( 'af/form/attributes', [ Stats::class, 'addEndpoint' ] ) );
		$this->assertNotFalse( has_action( AfterResponse::HOOK, [ Stats::class, 'countCompletion' ] ) );
		$this->assertNotFalse( has_filter( 'rest_request_after_callbacks', [ Stats::class, 'countFailures' ] ) );
		$this->assertNotFalse( has_action( 'before_delete_post', [ Stats::class, 'forgetForm' ] ) );
	}

	public function test_a_counted_form_carries_its_endpoint_and_module(): void {
		$attributes = Stats::addEndpoint( [ 'class' => 'af-form' ], [ 'key' => 'form_contact' ] );

		$this->assertSame( 'https://example.test/wp-json/tomorrow/v1/forms/form_contact/stats', $attributes['data-stats'] );
		$this->assertStringStartsWith( 'https://example.test/wp-content/plugins/tomorrow-forms/assets/stats.js?ver=', $attributes['data-stats-module'] );
	}

	public function test_editors_are_not_counted(): void {
		Functions\when( 'current_user_can' )->alias( fn( string $capability ) => 'edit_pages' === $capability );

		$this->assertFalse( Stats::counts( 'form_contact' ) );
		$this->assertSame( [ 'class' => 'af-form' ], Stats::addEndpoint( [ 'class' => 'af-form' ], [ 'key' => 'form_contact' ] ) );
	}

	public function test_a_theme_can_turn_stats_off_for_a_form(): void {
		Filters\expectApplied( Stats::ENABLED_FILTER )->with( true, 'form_contact' )->andReturn( false );

		$this->assertSame( [ 'class' => 'af-form' ], Stats::addEndpoint( [ 'class' => 'af-form' ], [ 'key' => 'form_contact' ] ) );
	}

	public function test_a_completion_is_counted_for_today(): void {
		Stats::countCompletion( new Submission( Form::fromArray( [ 'key' => 'form_contact' ] ), [], [] ) );

		$this->assertSame(
			"INSERT INTO wp_tomorrow_forms_stats (form_key, day, metric, subject, total) VALUES ('form_contact', '2026-12-11', 'completion', '', 1) ON DUPLICATE KEY UPDATE total = total + 1",
			$this->wpdb->queries[0]
		);
	}

	public function test_a_completion_by_an_editor_is_not_counted(): void {
		Functions\when( 'current_user_can' )->justReturn( true );

		Stats::countCompletion( new Submission( Form::fromArray( [ 'key' => 'form_contact' ] ), [], [] ) );

		$this->assertSame( [], $this->wpdb->queries );
	}

	public function test_each_invalid_field_of_a_submission_is_counted_once(): void {
		$response = $this->invalidReply( [ 'field_email' => 'Email is required', 'field_rows/0/field_qty' => 'Bad', 'field_rows/1/field_qty' => 'Bad' ] );

		$returned = Stats::countFailures( $response, [ 'callback' => [ SubmissionController::class, 'submit' ] ], $this->request() );

		$this->assertSame( $response, $returned );
		$this->assertStringContainsString( "('form_contact', '2026-12-11', 'failure', 'field_email', 1), ('form_contact', '2026-12-11', 'failure', 'field_qty', 1)", $this->wpdb->queries[0] );
	}

	public function test_a_failed_page_check_counts_its_fields(): void {
		Stats::countFailures( $this->invalidReply( [ 'field_name' => 'Name is required' ] ), [ 'callback' => [ PageController::class, 'validate' ] ], $this->request() );

		$this->assertStringContainsString( "'failure', 'field_name', 1)", $this->wpdb->queries[0] );
	}

	public function test_other_replies_and_routes_are_not_counted(): void {
		$ok = Mockery::mock( WP_REST_Response::class );
		$ok->shouldReceive( 'get_status' )->andReturn( 200 );

		Stats::countFailures( $ok, [ 'callback' => [ SubmissionController::class, 'submit' ] ], $this->request() );
		Stats::countFailures( $this->invalidReply( [ 'field_name' => 'x' ] ), [ 'callback' => [ self::class, 'other' ] ], $this->request() );
		Stats::countFailures( $this->invalidReply( [] ), [ 'callback' => [ SubmissionController::class, 'submit' ] ], $this->request() );

		$this->assertSame( [], $this->wpdb->queries );
	}

	public function test_deleting_a_form_forgets_its_counters(): void {
		Functions\when( 'get_post_meta' )->justReturn( 'form_contact' );

		Stats::forgetForm( 5, (object) [ 'post_type' => 'af_entry' ] );
		Stats::forgetForm( 5, (object) [ 'post_type' => 'af_form' ] );

		$this->assertSame( [ [ 'wp_tomorrow_forms_stats', [ 'form_key' => 'form_contact' ] ] ], $this->wpdb->deleted );
	}

	public function test_the_table_is_left_alone_at_the_current_schema(): void {
		Functions\when( 'get_option' )->justReturn( Table::SCHEMA_VERSION );
		Functions\expect( 'dbDelta' )->never();

		Table::upgrade();
	}

	public function test_an_older_schema_is_upgraded_and_recorded(): void {
		Functions\when( 'get_option' )->justReturn( false );
		Functions\expect( 'dbDelta' )->once()->with( Mockery::on( fn( string $sql ) => str_contains( $sql, 'CREATE TABLE wp_tomorrow_forms_stats' ) && str_contains( $sql, 'PRIMARY KEY  (form_key,day,metric,subject)' ) ) );
		Functions\expect( 'update_option' )->once()->with( Table::VERSION_OPTION, Table::SCHEMA_VERSION, true );

		Table::upgrade();
	}

	public function test_a_subject_too_long_for_the_table_is_dropped(): void {
		Table::add( 'form_contact', Metric::Failure, [ str_repeat( 'x', Table::KEY_LENGTH + 1 ) ] );

		$this->assertSame( [], $this->wpdb->queries );
	}

	private function invalidReply( array $fields ): WP_REST_Response {
		$response = Mockery::mock( WP_REST_Response::class );
		$response->shouldReceive( 'get_status' )->andReturn( 422 );
		$response->shouldReceive( 'get_data' )->andReturn( [ 'errors' => [ 'fields' => (object) $fields, 'form' => [] ] ] );

		return $response;
	}

	private function request(): WP_REST_Request {
		return new WP_REST_Request( [ 'key' => 'form_contact' ] );
	}
}
