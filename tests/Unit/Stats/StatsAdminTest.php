<?php

namespace Tomorrow\Tests\Unit\Stats;

use Brain\Monkey\Functions;
use DateTimeZone;
use ReflectionProperty;
use Tomorrow\Forms\Stats\ConversionColumn;
use Tomorrow\Forms\Stats\StatsBox;
use Tomorrow\Tests\TestCase;

class StatsAdminTest extends TestCase {

	const FIELDS = [
		[ 'key' => 'field_page_one', 'name' => 'one', 'label' => 'About you', 'type' => 'page' ],
		[ 'key' => 'field_name', 'name' => 'name', 'label' => 'Name', 'type' => 'text' ],
		[ 'key' => 'field_page_two', 'name' => 'two', 'label' => 'Your <em>order</em>', 'type' => 'page' ],
		[ 'key' => 'field_qty', 'name' => 'qty', 'label' => 'Quantity', 'type' => 'number' ],
	];

	private FakeWpdb $wpdb;

	protected function setUp(): void {
		parent::setUp();

		$this->wpdb = FakeWpdb::install();

		( new ReflectionProperty( ConversionColumn::class, 'totals' ) )->setValue( null, null );

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'wp_timezone' )->justReturn( new DateTimeZone( 'UTC' ) );
		Functions\when( 'number_format_i18n' )->alias( fn( float|int $number, int $decimals = 0 ) => number_format( $number, $decimals ) );
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'acf_get_field_groups' )->justReturn( [
			[ 'key' => 'group_a', 'location' => [ [ [ 'param' => 'af_form', 'operator' => '==', 'value' => 'form_stats' ] ] ] ],
		] );
		Functions\when( 'acf_get_fields' )->justReturn( self::FIELDS );
		Functions\when( 'acf_get_field' )->alias( fn( string $key ) => 'field_name' === $key ? [ 'label' => 'Name & <script>x</script>' ] : false );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );

		parent::tearDown();
	}

	public function test_the_box_is_added_to_saved_forms_only(): void {
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 4, 'post_type' => 'af_form' ] );
		Functions\when( 'get_post_meta' )->justReturn( '' );
		Functions\expect( 'add_meta_box' )->never();

		StatsBox::add();
	}

	public function test_a_saved_form_gets_the_box(): void {
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 4, 'post_type' => 'af_form' ] );
		Functions\when( 'get_post_meta' )->justReturn( 'form_stats' );
		Functions\expect( 'add_meta_box' )->once()->with( 'af-stats', 'Stats', [ StatsBox::class, 'render' ], 'af_form', 'normal', 'low' );

		StatsBox::add();
	}

	public function test_the_box_shows_each_period_with_the_page_funnel_and_failing_fields(): void {
		$this->wpdb->results[] = [
			[ 'metric' => 'view', 'subject' => '', 'days_7' => '10', 'days_30' => '40', 'days_90' => '100' ],
			[ 'metric' => 'start', 'subject' => '', 'days_7' => '5', 'days_30' => '20', 'days_90' => '50' ],
			[ 'metric' => 'page', 'subject' => '1', 'days_7' => '4', 'days_30' => '12', 'days_90' => '30' ],
			[ 'metric' => 'completion', 'subject' => '', 'days_7' => '2', 'days_30' => '10', 'days_90' => '25' ],
			[ 'metric' => 'failure', 'subject' => 'field_name', 'days_7' => '0', 'days_30' => '3', 'days_90' => '3' ],
			[ 'metric' => 'failure', 'subject' => 'field_gone', 'days_7' => '0', 'days_30' => '1', 'days_90' => '1' ],
		];

		$html = $this->rendered();

		$this->assertSame( 3, substr_count( $html, 'class="af-stats-panel"' ) );
		$this->assertStringContainsString( 'value="30" checked', $html );
		$this->assertStringContainsString( '<dt>Conversion</dt><dd>25.0%</dd>', $html );
		$this->assertStringContainsString( 'Reached page 2: Your order', $html );
		$this->assertStringContainsString( 'style="width: 30%"', $html );
		$this->assertStringContainsString( '<th scope="row">Name &amp; x</th>', $html );
		$this->assertStringContainsString( '<th scope="row">field_gone</th>', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( "WHERE form_key = 'form_stats'", $this->wpdb->queries[0] );
	}

	public function test_a_period_without_counts_says_so(): void {
		$html = $this->rendered();

		$this->assertSame( 3, substr_count( $html, 'Nothing counted in this period yet.' ) );
	}

	public function test_the_conversion_column_follows_the_entries(): void {
		$columns = ConversionColumn::addColumn( [ 'cb' => '', 'title' => 'Title', 'entries' => 'Entries', 'author' => 'Author' ] );

		$this->assertSame( [ 'cb', 'title', 'entries', 'conversion', 'author' ], array_keys( $columns ) );
		$this->assertSame( [ 'title', 'conversion' ], array_keys( ConversionColumn::addColumn( [ 'title' => 'Title' ] ) ) );
	}

	public function test_the_conversion_column_shows_completions_over_views(): void {
		$this->wpdb->results[] = [ [ 'form_key' => 'form_stats', 'total' => '40' ] ];
		$this->wpdb->results[] = [ [ 'form_key' => 'form_stats', 'total' => '10' ] ];

		Functions\when( 'get_post_meta' )->alias( fn( int $post_id ) => 4 === $post_id ? 'form_stats' : 'form_quiet' );

		ob_start();
		ConversionColumn::render( 'conversion', 4 );
		ConversionColumn::render( 'conversion', 5 );
		ConversionColumn::render( 'entries', 4 );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '25.0%<br><span class="description">10 of 40 views</span>', $html );
		$this->assertStringContainsString( 'No views', $html );
		$this->assertCount( 2, $this->wpdb->queries );
	}

	private function rendered(): string {
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 4, 'post_type' => 'af_form' ] );
		Functions\when( 'get_post_meta' )->justReturn( 'form_stats' );

		ob_start();
		StatsBox::render();

		return (string) ob_get_clean();
	}
}
