<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;
use ReflectionProperty;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Retention\EntryFiles;
use Tomorrow\Forms\Submission;
use Tomorrow\Tests\TestCase;

class RetentionFilesTest extends TestCase {

	private array $recorded = [];

	private array $posts = [];

	private array $references = [];

	private array $queries = [];

	protected function setUp(): void {
		parent::setUp();

		$this->recorded   = [];
		$this->posts      = [];
		$this->references = [ 'wp_postmeta' => [], 'wp_usermeta' => [], 'wp_termmeta' => [], 'wp_posts' => [] ];
		$this->queries    = [];

		Functions\when( 'get_post_meta' )->alias( fn( int $post_id, string $key ) => EntryFiles::META === $key ? ( $this->recorded[ $post_id ] ?? '' ) : '' );
		Functions\when( 'get_post' )->alias( fn( int $post_id ) => $this->posts[ $post_id ] ?? null );

		$wpdb           = Mockery::mock();
		$wpdb->postmeta = 'wp_postmeta';
		$wpdb->usermeta = 'wp_usermeta';
		$wpdb->termmeta = 'wp_termmeta';
		$wpdb->posts    = 'wp_posts';
		$wpdb->last_error = '';

		$wpdb->shouldReceive( 'esc_like' )->andReturnArg( 0 );
		$wpdb->shouldReceive( 'prepare' )->andReturnUsing( function ( string $sql, mixed ...$values ): string {
			$this->queries[] = [ $sql, $values ];

			return $sql;
		} );
		$wpdb->shouldReceive( 'get_col' )->andReturnUsing( fn( string $sql ): array => $this->references[ explode( ' ', explode( 'FROM ', $sql )[1] )[0] ] );

		$GLOBALS['wpdb'] = $wpdb;
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		new ReflectionProperty( Forms::class, 'submission' )->setValue( null, null );

		parent::tearDown();
	}

	public function test_the_uploads_a_submission_stored_are_recorded_on_its_entry(): void {
		$submission          = $this->submission( 40, [ 7, '8' ] );
		$submission->entryId = 40;

		Functions\expect( 'update_post_meta' )->once()->with( 40, EntryFiles::META, [ 7, 8 ] );

		EntryFiles::record( 40 );
	}

	public function test_nothing_is_recorded_without_uploads_or_for_another_entry(): void {
		Functions\expect( 'update_post_meta' )->never();

		$this->submission( 40, [] );
		EntryFiles::record( 40 );

		$this->submission( 40, [ 7 ] );
		EntryFiles::record( 41 );
	}

	public function test_an_unshared_upload_is_deleted_with_its_entry(): void {
		$this->recorded = [ 40 => [ 7, 8 ], 41 => [ 9 ] ];
		$this->posts    = [ 7 => self::attachment(), 8 => self::attachment( 40 ), 9 => self::attachment() ];

		$this->assertSame( [ 40 => [ 7, 8 ], 41 => [ 9 ] ], EntryFiles::deletable( [ 40, 41 ] ) );
	}

	public function test_files_of_entries_from_before_recording_are_left_alone(): void {
		$this->posts = [ 7 => self::attachment() ];

		$this->assertSame( [], EntryFiles::deletable( [ 40 ] ) );
		$this->assertSame( [], $this->queries );
	}

	public function test_an_upload_attached_to_another_post_or_no_longer_an_attachment_is_kept(): void {
		$this->recorded = [ 40 => [ 7, 8, 9 ] ];
		$this->posts    = [ 7 => self::attachment( 99 ), 8 => (object) [ 'post_type' => 'page', 'post_parent' => 0 ] ];

		$this->assertSame( [], EntryFiles::deletable( [ 40 ] ) );
	}

	public function test_an_upload_still_referenced_elsewhere_is_kept(): void {
		$this->recorded   = [ 40 => [ 7, 8, 9, 10 ] ];
		$this->posts      = [ 7 => self::attachment(), 8 => self::attachment(), 9 => self::attachment(), 10 => self::attachment() ];
		$this->references = [
			'wp_postmeta' => [ '7', 'a:2:{i:0;s:2:"12";i:1;s:1:"8";}' ],
			'wp_usermeta' => [ 'a:1:{i:0;i:9;}' ],
			'wp_termmeta' => [],
			'wp_posts'    => [],
		];

		$this->assertSame( [ 40 => [ 10 ] ], EntryFiles::deletable( [ 40 ] ) );
	}

	public function test_an_upload_placed_in_a_posts_content_is_kept(): void {
		$this->recorded            = [ 40 => [ 7 ] ];
		$this->posts               = [ 7 => self::attachment() ];
		$this->references['wp_posts'] = [ 91 ];

		$this->assertSame( [], EntryFiles::deletable( [ 40 ] ) );
	}

	public function test_every_upload_is_kept_when_a_lookup_fails(): void {
		$this->recorded = [ 40 => [ 7 ] ];
		$this->posts    = [ 7 => self::attachment() ];

		$GLOBALS['wpdb']->last_error = 'Lost connection';

		$this->assertSame( [], EntryFiles::deletable( [ 40 ] ) );
	}

	public function test_references_are_looked_up_outside_the_entries_and_files_themselves(): void {
		$this->recorded = [ 40 => [ 7 ], 41 => [] ];
		$this->posts    = [ 7 => self::attachment() ];

		EntryFiles::deletable( [ 40, 41 ] );

		[ $post_sql, $post_values ] = $this->queries[0];
		[ $user_sql, $user_values ] = $this->queries[1];

		$this->assertStringContainsString( 'FROM wp_postmeta WHERE post_id NOT IN (%d, %d, %d) AND ( meta_value IN (%s) OR meta_value LIKE %s OR meta_value LIKE %s )', $post_sql );
		$this->assertSame( [ 40, 41, 7, '7', '%"7"%', '%i:7;%' ], $post_values );
		$this->assertStringContainsString( 'FROM wp_usermeta WHERE ( meta_value IN (%s) OR meta_value LIKE %s OR meta_value LIKE %s )', $user_sql );
		$this->assertSame( [ '7', '%"7"%', '%i:7;%' ], $user_values );
		$this->assertStringContainsString( 'FROM wp_termmeta', $this->queries[2][0] );
	}

	private function submission( int $entry_id, array $uploads ): Submission {
		$submission          = new Submission( Form::fromArray( [ 'key' => 'form_files' ] ), [], [] );
		$submission->entryId = $entry_id;
		$submission->uploads = $uploads;

		Forms::begin( $submission );

		return $submission;
	}

	private static function attachment( int $parent = 0 ): object {
		return (object) [
			'post_type'   => 'attachment',
			'post_parent' => $parent,
		];
	}
}
