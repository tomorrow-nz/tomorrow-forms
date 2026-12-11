<?php

namespace Tomorrow\Tests\Unit;

use Mockery;
use Tomorrow\Forms\Admin\EntriesSearch;
use Tomorrow\Tests\TestCase;

class EntriesSearchTest extends TestCase {

	const CORE_SEARCH = " AND ((wp_posts.post_title LIKE '%ada%'))";

	private array $prepared = [];

	protected function setUp(): void {
		parent::setUp();

		$wpdb           = Mockery::mock();
		$wpdb->posts    = 'wp_posts';
		$wpdb->postmeta = 'wp_postmeta';

		$wpdb->shouldReceive( 'esc_like' )->andReturnUsing( fn ( string $text ) => addcslashes( $text, '_%\\' ) );
		$wpdb->shouldReceive( 'prepare' )->andReturnUsing( function ( string $sql, array $values ): string {
			$this->prepared[] = [ $sql, $values ];

			return '(clause ' . count( $this->prepared ) . ')';
		} );

		$GLOBALS['wpdb'] = $wpdb;
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );

		parent::tearDown();
	}

	public function test_other_post_types_keep_their_search(): void {
		foreach ( [ 'post', 'page', [ 'af_entry', 'post' ], 'any' ] as $post_type ) {
			$this->assertSame( self::CORE_SEARCH, EntriesSearch::search( self::CORE_SEARCH, $this->query( $post_type, [ 'ada' ] ) ) );
		}

		$this->assertSame( [], $this->prepared );
	}

	public function test_entries_query_without_a_search_is_left_alone(): void {
		$this->assertSame( '', EntriesSearch::search( '', $this->query( 'af_entry', [] ) ) );
	}

	public function test_every_term_must_match_the_title_or_a_field_value(): void {
		$search = EntriesSearch::search( self::CORE_SEARCH, $this->query( 'af_entry', [ 'ada', '50%' ] ) );

		$this->assertSame( ' AND ((clause 1) AND (clause 2)) ', $search );

		[ $sql, $values ] = $this->prepared[1];

		$this->assertStringContainsString( 'wp_posts.post_title LIKE %s OR EXISTS (SELECT 1 FROM wp_postmeta entry_meta WHERE entry_meta.post_id = wp_posts.ID', $sql );
		$this->assertSame(
			[ '%50\\%%', '\\_%', 'entry_form', 'entry_submission_date', 'entry_email_log', 'entry_integration_log', '%50\\%%' ],
			$values
		);
		$this->assertSame( substr_count( $sql, '%s' ), count( $values ) );
	}

	private function query( mixed $post_type, array $terms ): Mockery\MockInterface {
		$query = Mockery::mock( 'WP_Query' );
		$query->shouldReceive( 'get' )->with( 'post_type' )->andReturn( $post_type );
		$query->shouldReceive( 'get' )->with( 'search_terms' )->andReturn( $terms );

		return $query;
	}
}
