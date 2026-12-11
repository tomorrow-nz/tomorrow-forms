<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Retention\Period;
use Tomorrow\Forms\Retention\Retention;
use Tomorrow\Tests\TestCase;

class RetentionPeriodTest extends TestCase {

	private mixed $site = null;

	protected function setUp(): void {
		parent::setUp();

		$this->site = null;

		Functions\when( 'get_field' )->alias( fn( string $selector, mixed $post_id = false ) => Period::SITE_FIELD === $selector && 'options' === $post_id ? $this->site : null );
		Functions\when( 'wp_parse_args' )->alias( fn( array $args, array $defaults ) => array_merge( $defaults, $args ) );
		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'get_post_stati' )->justReturn( [ 'publish' => 'publish', 'draft' => 'draft', 'archived' => 'archived' ] );
		Functions\when( 'get_posts' )->justReturn( [] );
	}

	public function test_entries_are_kept_forever_by_default(): void {
		foreach ( [ null, '', '0', 0, false ] as $site ) {
			$this->site = $site;

			$this->assertSame( 0, Period::days( self::form() ) );
		}
	}

	public function test_the_site_period_applies_to_a_form_without_its_own(): void {
		$this->site = '30';

		$this->assertSame( 30, Period::days( self::form() ) );
		$this->assertSame( 30, Period::days( self::form( '' ) ) );
	}

	public function test_a_form_may_keep_entries_for_less_or_longer_than_the_site(): void {
		$this->site = 30;

		$this->assertSame( 7, Period::days( self::form( 7 ) ) );
		$this->assertSame( 365, Period::days( self::form( '365' ) ) );
	}

	public function test_a_form_set_to_zero_keeps_its_entries_forever_whatever_the_site_says(): void {
		$this->site = 30;

		$this->assertSame( 0, Period::days( self::form( 0 ) ) );
	}

	public function test_the_filter_has_the_last_word(): void {
		$this->site = 30;
		$form       = self::form( 7 );

		Filters\expectApplied( Period::FILTER )->once()->with( 7, $form, 'form_retention' )->andReturn( 2 );

		$this->assertSame( 2, Period::days( $form, 'form_retention' ) );
	}

	public function test_nonsense_and_negative_periods_are_never_negative(): void {
		$this->assertNull( Period::parse( 'soon' ) );
		$this->assertNull( Period::parse( [] ) );
		$this->assertSame( 0, Period::parse( '-5' ) );
		$this->assertSame( 3, Period::parse( '3.7' ) );

		Filters\expectApplied( Period::FILTER )->andReturn( -10 );

		$this->assertSame( 0, Period::days( self::form() ) );
	}

	public function test_a_registered_form_sets_its_period_in_code(): void {
		$this->site = 30;

		FormRepository::register( [ 'key' => 'form_retention_coded', Period::FORM_KEY => 14 ] );

		$this->assertSame( 14, Period::forKey( 'form_retention_coded' ) );
	}

	public function test_entries_of_a_deleted_form_or_none_follow_the_site(): void {
		$this->site = 45;

		Filters\expectApplied( Period::FILTER )->once()->with( 45, null, 'form_gone' )->andReturnFirstArg();
		Filters\expectApplied( Period::FILTER )->once()->with( 45, null, '' )->andReturnFirstArg();

		$this->assertSame( 45, Period::forKey( 'form_gone' ) );
		$this->assertSame( 45, Period::forKey( '' ) );
	}

	public function test_an_unpublished_form_still_keeps_its_own_period(): void {
		$this->site = 30;

		Functions\when( 'get_posts' )->alias( fn( array $args ) => 'publish' === $args['post_status'] ? [] : [ 12 ] );
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 12, 'post_type' => 'af_form', 'post_title' => 'Drafted', 'post_status' => 'draft' ] );
		Functions\when( 'get_post_meta' )->justReturn( 'form_drafted' );
		Functions\when( 'get_field' )->alias( fn( string $selector, mixed $post_id = false ) => match ( true ) {
			Period::SITE_FIELD === $selector               => $this->site,
			'form_entry_retention_days' === $selector => '0',
			default                                        => null,
		} );
		Filters\expectApplied( 'af/form/from_post' )->andReturnUsing( fn( array $form, object $post ) => Retention::load( $form, $post ) );

		$this->assertSame( 0, Period::forKey( 'form_drafted' ) );
	}

	public function test_a_saved_form_loads_its_own_period(): void {
		Functions\when( 'get_field' )->alias( fn( string $selector, mixed $post_id = false ) => 'form_entry_retention_days' === $selector ? [ 12 => '10', 13 => '' ][ $post_id ] : null );

		$this->assertSame( 10, Retention::load( [ 'key' => 'form_a' ], (object) [ 'ID' => 12 ] )[ Period::FORM_KEY ] );
		$this->assertNull( Retention::load( [ 'key' => 'form_b' ], (object) [ 'ID' => 13 ] )[ Period::FORM_KEY ] );
	}

	private static function form( mixed $days = null ): Form {
		$form = [ 'key' => 'form_retention' ];

		if ( null !== $days ) {
			$form[ Period::FORM_KEY ] = $days;
		}

		return Form::fromArray( $form );
	}
}
