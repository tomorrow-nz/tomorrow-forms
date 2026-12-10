<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tomorrow\Forms\Admin\EntriesList;
use Tomorrow\Tests\TestCase;

class EntriesListTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'wp_unslash' )->alias( fn( $value ) => is_string( $value ) ? stripslashes( $value ) : $value );
		Functions\when( 'sanitize_text_field' )->returnArg();
	}

	protected function tearDown(): void {
		unset( $_GET['entry_form'] );
		parent::tearDown();
	}

	public static function rejectedValues(): array {
		return [
			'array'             => [ [ 'form_a', 'form_b' ] ],
			'compare injection' => [ [ 'compare' => 'LIKE', 'value' => '%' ] ],
			'sql'               => [ "form_a' OR '1'='1" ],
			'wildcard'          => [ 'form_%' ],
			'markup'            => [ 'form_a"><script>' ],
			'trailing newline'  => [ "form_a\n" ],
			'no prefix'         => [ 'contact' ],
			'empty'             => [ '' ],
		];
	}

	#[DataProvider( 'rejectedValues' )]
	public function test_crafted_filter_values_are_rejected( mixed $value ): void {
		$_GET['entry_form'] = $value;

		$this->assertSame( '', EntriesList::requestedForm() );
	}

	public function test_well_formed_key_is_accepted(): void {
		$_GET['entry_form'] = 'form_5f2a_Contact';

		$this->assertSame( 'form_5f2a_Contact', EntriesList::requestedForm() );

		$_GET['entry_form'] = 'form_contact-us';

		$this->assertSame( 'form_contact-us', EntriesList::requestedForm() );
	}

	public function test_main_entries_query_gets_an_exact_meta_comparison(): void {
		$_GET['entry_form'] = 'form_abc';

		Functions\when( 'is_admin' )->justReturn( true );

		$existing = [ [ 'key' => 'other', 'value' => '1' ] ];
		$query    = $this->query( 'af_entry', $existing );

		$query->shouldReceive( 'set' )->once()->with(
			'meta_query',
			[ ...$existing, [ 'key' => 'entry_form', 'value' => 'form_abc', 'compare' => '=' ] ]
		);

		EntriesList::filterByForm( $query );
	}

	public function test_rejected_value_leaves_the_query_alone(): void {
		$_GET['entry_form'] = [ 'form_abc' ];

		Functions\when( 'is_admin' )->justReturn( true );

		$query = $this->query( 'af_entry' );
		$query->shouldNotReceive( 'set' );

		EntriesList::filterByForm( $query );
	}

	public function test_other_queries_are_left_alone(): void {
		$_GET['entry_form'] = 'form_abc';

		Functions\when( 'is_admin' )->justReturn( true );

		$other_type = $this->query( 'post' );
		$other_type->shouldNotReceive( 'set' );

		$secondary = $this->query( 'af_entry', '', false );
		$secondary->shouldNotReceive( 'set' );

		EntriesList::filterByForm( $other_type );
		EntriesList::filterByForm( $secondary );
	}

	public function test_front_end_queries_are_left_alone(): void {
		$_GET['entry_form'] = 'form_abc';

		Functions\when( 'is_admin' )->justReturn( false );

		$query = $this->query( 'af_entry' );
		$query->shouldNotReceive( 'set' );

		EntriesList::filterByForm( $query );
	}

	public function test_form_column_follows_the_title(): void {
		$columns = EntriesList::columns( [ 'cb' => '<input>', 'title' => 'Title', 'date' => 'Date' ] );

		$this->assertSame( [ 'cb', 'title', 'form', 'date' ], array_keys( $columns ) );
	}

	public function test_entry_without_a_form_renders_an_empty_cell(): void {
		Functions\when( 'get_post_meta' )->justReturn( '' );

		$this->expectOutputString( '' );

		EntriesList::renderColumn( 'form', 7 );
	}

	public function test_filter_is_not_rendered_on_other_lists(): void {
		$this->expectOutputString( '' );

		EntriesList::renderFilter( 'post' );
	}

	public function test_filtered_list_url_encodes_the_key(): void {
		Functions\when( 'admin_url' )->alias( fn( string $path ) => 'https://site.test/wp-admin/' . $path );
		Functions\expect( 'add_query_arg' )
			->once()
			->with( [ 'post_type' => 'af_entry', 'entry_form' => 'form_a%26b%3D1' ], 'https://site.test/wp-admin/edit.php' )
			->andReturn( 'url' );

		$this->assertSame( 'url', EntriesList::url( 'form_a&b=1' ) );
	}

	public function test_submission_info_is_escaped_and_localised(): void {
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 7, 'post_type' => 'af_entry' ] );
		Functions\when( 'get_post_meta' )->justReturn( '2026-01-02 03:04:05' );
		Functions\when( 'get_option' )->alias( fn( string $name ) => 'date_format' === $name ? 'j F Y' : 'g:i a' );
		Functions\when( 'get_date_from_gmt' )->alias( fn( string $date, string $format ) => "<{$format}>" );

		$message = EntriesList::submissionInfo( [ 'key' => 'field_entry_submission_info' ] )['message'];

		$this->assertSame(
			'<strong>Entry ID:</strong> #7<br><strong>Date:</strong> &lt;j F Y&gt;<br><strong>Time:</strong> &lt;g:i a&gt;',
			$message
		);
	}

	public function test_entry_fields_are_untouched_on_other_screens(): void {
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 7, 'post_type' => 'page' ] );

		$field = [ 'key' => 'field_entry_form', 'choices' => [] ];

		$this->assertSame( $field, EntriesList::formChoices( $field ) );
		$this->assertSame( $field, EntriesList::submissionInfo( $field ) );
	}

	private function query( string $post_type, mixed $meta_query = '', bool $main = true ): Mockery\MockInterface {
		$query = Mockery::mock( 'WP_Query' );
		$query->shouldReceive( 'is_main_query' )->andReturn( $main );
		$query->shouldReceive( 'get' )->with( 'post_type' )->andReturn( $post_type );
		$query->shouldReceive( 'get' )->with( 'meta_query' )->andReturn( $meta_query );

		return $query;
	}
}
