<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Mockery;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Retention\EntryFiles;
use Tomorrow\Forms\Retention\ExpiredEntries;
use Tomorrow\Forms\Retention\Period;
use Tomorrow\Forms\Retention\Retention;
use Tomorrow\Tests\TestCase;

class RetentionCleanupTest extends TestCase {

	const DAY = 86400;

	private mixed $site = 30;

	private array $entries = [];

	private array $queries = [];

	private array $types = [];

	protected function setUp(): void {
		parent::setUp();

		$this->site    = 30;
		$this->entries = [];
		$this->queries = [];
		$this->types   = [];

		Functions\when( 'get_field' )->alias( fn( string $selector, mixed $post_id = false ) => Period::SITE_FIELD === $selector ? $this->site : null );
		Functions\when( 'wp_parse_args' )->alias( fn( array $args, array $defaults ) => array_merge( $defaults, $args ) );
		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'get_post_stati' )->justReturn( [ 'publish' => 'publish', 'draft' => 'draft', 'archived' => 'archived' ] );
		Functions\when( 'get_post_meta' )->justReturn( '' );
		Functions\when( 'get_post_type' )->alias( fn( int $post_id ) => $this->types[ $post_id ] ?? 'af_entry' );
		Functions\when( 'get_posts' )->alias( function ( array $args ): array {
			if ( 'af_entry' !== $args['post_type'] ) {
				return [];
			}

			$this->queries[] = $args;
			$key             = $args['meta_query'][0]['value'] ?? '';
			$ids             = $this->entries[ $key ] ?? [];

			return -1 === $args['posts_per_page'] ? $ids : array_slice( $ids, 0, $args['posts_per_page'] );
		} );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );

		parent::tearDown();
	}

	public function test_init_registers_every_hook(): void {
		Retention::init();

		$this->assertNotFalse( has_filter( 'af/settings_fields', 'Tomorrow\Forms\Retention\Fields::addSiteFields' ) );
		$this->assertNotFalse( has_filter( 'af/form/settings_fields', 'Tomorrow\Forms\Retention\Fields::addFormField' ) );
		$this->assertNotFalse( has_filter( 'acf/prepare_field/key=field_af_entry_retention_status', 'Tomorrow\Forms\Retention\Fields::describeStatus' ) );
		$this->assertNotFalse( has_filter( 'af/form/from_post', [ Retention::class, 'load' ] ) );
		$this->assertNotFalse( has_action( 'af/form/entry_created', [ EntryFiles::class, 'record' ] ) );
		$this->assertNotFalse( has_action( 'init', [ Retention::class, 'schedule' ] ) );
		$this->assertNotFalse( has_action( 'tomorrow/forms/expire_entries', [ Retention::class, 'run' ] ) );
	}

	public function test_the_daily_event_is_scheduled_only_when_missing(): void {
		Functions\expect( 'wp_next_scheduled' )->twice()->with( 'tomorrow/forms/expire_entries' )->andReturn( false, 1700000000 );
		Functions\expect( 'wp_schedule_event' )->once()->with( Mockery::type( 'int' ), 'daily', 'tomorrow/forms/expire_entries' );

		Retention::schedule();
		Retention::schedule();
	}

	public function test_deactivation_clears_the_event(): void {
		Functions\expect( 'wp_clear_scheduled_hook' )->once()->with( 'tomorrow/forms/expire_entries' );

		Retention::unschedule();
	}

	public function test_the_query_finds_entries_of_a_form_saved_before_the_cut_off(): void {
		$args   = ExpiredEntries::args( 'form_contact', 30, 200 );
		$before = $args['date_query'][0]['before'];

		$this->assertSame( 'af_entry', $args['post_type'] );
		$this->assertSame( [ 'any', 'trash' ], $args['post_status'] );
		$this->assertSame( 200, $args['posts_per_page'] );
		$this->assertSame( 'ids', $args['fields'] );
		$this->assertSame( [ 'date', 'ASC' ], [ $args['orderby'], $args['order'] ] );
		$this->assertTrue( $args['suppress_filters'] );
		$this->assertSame( 'post_date_gmt', $args['date_query']['column'] );
		$this->assertEqualsWithDelta( time() - 30 * self::DAY, strtotime( $before . ' UTC' ), 2 );
		$this->assertSame( '1970-01-01', $args['date_query'][0]['after'] );
		$this->assertSame( [ [ 'key' => 'entry_form', 'value' => 'form_contact' ] ], $args['meta_query'] );
	}

	public function test_entries_without_a_form_are_matched_by_a_missing_or_empty_form_key(): void {
		$clause = ExpiredEntries::args( '', 30, 200 )['meta_query'];

		$this->assertSame( 'OR', $clause['relation'] );
		$this->assertSame( [ 'key' => 'entry_form', 'compare' => 'NOT EXISTS' ], $clause[0] );
		$this->assertSame( [ 'key' => 'entry_form', 'value' => '' ], $clause[1] );
	}

	public function test_each_form_is_queried_with_its_own_period_and_forever_forms_are_skipped(): void {
		FormRepository::register( [ 'key' => 'form_retention_short', Period::FORM_KEY => 7 ] );
		FormRepository::register( [ 'key' => 'form_retention_forever', Period::FORM_KEY => 0 ] );
		$this->formKeys( [ 'form_retention_short', 'form_retention_forever', 'form_retention_deleted' ] );

		$this->entries = [
			'form_retention_short'   => [ 1, 2 ],
			'form_retention_forever' => [ 3 ],
			'form_retention_deleted' => [ 4 ],
			''                       => [ 5 ],
		];

		$this->assertSame( [ 1 => 'form_retention_short', 2 => 'form_retention_short', 4 => 'form_retention_deleted', 5 => '' ], ExpiredEntries::find( 200 ) );
		$this->assertSame( [ 7, 30, 30 ], array_map( fn( array $args ): int => (int) round( ( time() - strtotime( $args['date_query'][0]['before'] . ' UTC' ) ) / self::DAY ), $this->queries ) );
	}

	public function test_nothing_is_queried_when_every_period_is_forever(): void {
		$this->site = '';
		$this->formKeys( [ 'form_retention_deleted' ] );

		$this->assertSame( [], ExpiredEntries::find( 200 ) );
		$this->assertSame( [], $this->queries );
	}

	public function test_a_batch_stops_at_its_limit_across_forms(): void {
		$this->formKeys( [ 'form_retention_a', 'form_retention_b', 'form_retention_c' ] );

		$this->entries = [
			'form_retention_a' => [ 1, 2 ],
			'form_retention_b' => [ 3, 4 ],
			'form_retention_c' => [ 5 ],
		];

		$this->assertSame( [ 1, 2, 3 ], array_keys( ExpiredEntries::find( 3 ) ) );
		$this->assertSame( [ 3, 1 ], array_column( $this->queries, 'posts_per_page' ) );
	}

	public function test_the_count_covers_every_expired_entry(): void {
		$this->formKeys( [ 'form_retention_a' ] );

		$this->entries = [
			'form_retention_a' => range( 1, 250 ),
			''                 => [ 900 ],
		];

		$this->assertSame( 251, ExpiredEntries::count() );
	}

	public function test_a_run_deletes_expired_entries_and_announces_each(): void {
		$this->formKeys( [ 'form_retention_a' ] );
		$this->entries = [ 'form_retention_a' => [ 11, 12 ] ];

		Actions\expectDone( 'tomorrow/forms/entry/expiring' )->once()->with( 11, 'form_retention_a' );
		Actions\expectDone( 'tomorrow/forms/entry/expiring' )->once()->with( 12, 'form_retention_a' );
		Actions\expectDone( 'tomorrow/forms/entries/expired' )->once()->with( 2 );
		Functions\expect( 'wp_delete_post' )->twice()->with( Mockery::anyOf( 11, 12 ), true )->andReturn( (object) [] );
		Functions\expect( 'wp_schedule_single_event' )->never();

		Retention::run();
	}

	public function test_a_full_batch_comes_back_a_minute_later(): void {
		$this->formKeys( [ 'form_retention_a' ] );
		$this->entries = [ 'form_retention_a' => range( 1, 250 ) ];

		Functions\expect( 'wp_delete_post' )->times( 200 )->andReturn( (object) [] );
		Functions\expect( 'wp_schedule_single_event' )->once()->with( Mockery::on( fn( int $time ): bool => abs( $time - ( time() + 60 ) ) <= 2 ), 'tomorrow/forms/expire_entries' );
		Actions\expectDone( 'tomorrow/forms/entries/expired' )->once()->with( 200 );

		Retention::run();
	}

	public function test_a_full_batch_that_deletes_nothing_does_not_loop(): void {
		$this->formKeys( [ 'form_retention_a' ] );
		$this->entries = [ 'form_retention_a' => range( 1, 200 ) ];

		Functions\expect( 'wp_delete_post' )->times( 200 )->andReturn( false );
		Functions\expect( 'wp_schedule_single_event' )->never();
		Actions\expectDone( 'tomorrow/forms/entries/expired' )->once()->with( 0 );

		Retention::run();
	}

	public function test_only_entries_are_ever_deleted(): void {
		$this->formKeys( [ 'form_retention_a' ] );
		$this->entries = [ 'form_retention_a' => [ 11, 12 ] ];
		$this->types   = [ 12 => 'page' ];

		Functions\expect( 'wp_delete_post' )->once()->with( 11, true )->andReturn( (object) [] );
		Actions\expectDone( 'tomorrow/forms/entry/expiring' )->once()->with( 11, 'form_retention_a' );
		Actions\expectDone( 'tomorrow/forms/entries/expired' )->once()->with( 1 );

		Retention::run();
	}

	private function formKeys( array $keys ): void {
		$wpdb           = Mockery::mock();
		$wpdb->posts    = 'wp_posts';
		$wpdb->postmeta = 'wp_postmeta';

		$wpdb->shouldReceive( 'prepare' )->andReturn( 'prepared' );
		$wpdb->shouldReceive( 'get_col' )->andReturn( $keys );

		$GLOBALS['wpdb'] = $wpdb;
	}
}
