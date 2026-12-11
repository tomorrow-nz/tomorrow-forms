<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use RuntimeException;
use Tomorrow\Forms\Admin\EntriesExport;
use Tomorrow\Forms\Form;
use Tomorrow\Tests\TestCase;

class EntriesExportTest extends TestCase {

	const REQUEST = [ 'entry_form', 'entry_read', 's', 'm', 'post_status' ];

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'metadata_exists' )->justReturn( true );

		Functions\when( 'current_user_can' )->justReturn( true );

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'wp_unslash' )->alias( fn ( $value ) => is_string( $value ) ? stripslashes( $value ) : $value );
		Functions\when( 'sanitize_text_field' )->alias( fn ( string $value ) => trim( strip_tags( $value ) ) );
		Functions\when( 'sanitize_key' )->alias( fn ( string $value ) => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ) );
		Functions\when( 'get_post_stati' )->justReturn( [ 'publish' => 'publish', 'draft' => 'draft', 'trash' => 'trash' ] );
		Functions\when( 'get_post_type_object' )->justReturn( (object) [ 'cap' => (object) [ 'edit_others_posts' => 'edit_others_pages' ] ] );
		Functions\when( 'wp_die' )->alias( function ( string $message, string $title = '', array $args = [] ): void {
			throw new RuntimeException( $message . ' (' . ( $args['response'] ?? 0 ) . ')' );
		} );
	}

	protected function tearDown(): void {
		foreach ( [ ...self::REQUEST, 'af_export' ] as $name ) {
			unset( $_GET[ $name ] );
		}

		parent::tearDown();
	}

	public function test_button_is_only_on_the_entries_list_for_users_who_may_export(): void {
		$this->screen( 'edit-af_entry' );

		Functions\when( 'current_user_can' )->alias( fn ( string $cap ) => 'edit_others_pages' === $cap );

		$this->expectOutputString( '<div class="alignleft actions"><button type="submit" name="af_export" value="csv" class="button" title="Download the entries matching these filters for the chosen form">Export CSV</button></div>' );

		EntriesExport::renderButton( 'top' );
		EntriesExport::renderButton( 'bottom' );
	}

	public function test_button_is_hidden_from_users_who_may_not_export(): void {
		$this->screen( 'edit-af_entry' );

		Functions\when( 'current_user_can' )->justReturn( false );

		$this->expectOutputString( '' );

		EntriesExport::renderButton( 'top' );
	}

	public function test_other_list_screens_are_not_exported(): void {
		$_GET['af_export'] = 'csv';

		$this->screen( 'edit-post' );

		Functions\expect( 'check_admin_referer' )->never();

		EntriesExport::maybeExport();

		$this->addToAssertionCount( 1 );
	}

	public function test_export_checks_the_nonce_before_anything_else(): void {
		Functions\expect( 'check_admin_referer' )->once()->with( 'bulk-posts' )->andThrow( new RuntimeException( 'nonce' ) );
		Functions\expect( 'current_user_can' )->never();

		$this->expectExceptionMessage( 'nonce' );

		EntriesExport::requestedForm();
	}

	public function test_export_needs_the_right_to_edit_others_entries(): void {
		Functions\when( 'check_admin_referer' )->justReturn( 1 );
		Functions\when( 'current_user_can' )->alias( fn ( string $cap ) => 'edit_pages' === $cap );

		$this->expectExceptionMessage( 'Sorry, you are not allowed to export entries. (403)' );

		EntriesExport::requestedForm();
	}

	public function test_export_needs_one_form(): void {
		$_GET['entry_form'] = '';

		Functions\when( 'check_admin_referer' )->justReturn( 1 );
		Functions\when( 'current_user_can' )->justReturn( true );

		$this->expectExceptionMessage( 'Choose a form to export: each form has its own columns. (400)' );

		EntriesExport::requestedForm();
	}

	public function test_query_carries_the_list_filters(): void {
		$_GET['entry_read']  = 'unread';
		$_GET['s']           = ' Ada <b>Lovelace</b> ';
		$_GET['m']           = '202601\' OR 1';
		$_GET['post_status'] = 'draft';

		$query = EntriesExport::query( new Form( 'form_a' ) );

		$this->assertSame( 'af_entry', $query['post_type'] );
		$this->assertSame( 'draft', $query['post_status'] );
		$this->assertSame( 'Ada Lovelace', $query['s'] );
		$this->assertSame( '2026011', $query['m'] );
		$this->assertFalse( $query['suppress_filters'] );
		$this->assertSame(
			[
				[ 'key' => 'entry_form', 'value' => 'form_a', 'compare' => '=' ],
				[ 'key' => '_tomorrow_forms_unread', 'compare' => 'EXISTS' ],
			],
			$query['meta_query']
		);
	}

	public function test_unknown_or_missing_status_exports_every_status_but_trash(): void {
		$_GET['post_status'] = 'nonsense';

		$this->assertSame( 'any', EntriesExport::query( new Form( 'form_a' ) )['post_status'] );

		unset( $_GET['post_status'] );

		$this->assertSame( 'any', EntriesExport::query( new Form( 'form_a' ) )['post_status'] );
	}

	public function test_entries_are_written_in_batches_and_forgotten_after_each(): void {
		$batch  = array_map( fn ( int $id ) => (object) [ 'ID' => $id, 'post_date' => '2026-01-01 10:00:00' ], range( 1, EntriesExport::BATCH ) );
		$pages  = [];
		$forgot = 0;

		Functions\when( 'acf_get_field_groups' )->justReturn( [ [ 'key' => 'group_a', 'location' => [ [ [ 'param' => 'af_form', 'operator' => '==', 'value' => 'form_a' ] ] ] ] ] );
		Functions\when( 'acf_get_fields' )->justReturn( [ [ 'key' => 'field_name', 'name' => 'name', 'label' => 'Name', 'type' => 'text' ] ] );
		Functions\when( 'acf_get_value' )->alias( fn ( int $entry_id ) => 1 === $entry_id ? '=cmd()' : "Name {$entry_id}" );
		Functions\when( 'get_post_meta' )->justReturn( '' );
		Functions\when( 'wp_cache_delete' )->alias( function () use ( &$forgot ): void {
			++$forgot;
		} );
		Functions\when( 'get_posts' )->alias( function ( array $args ) use ( &$pages, $batch ): array {
			$pages[] = $args['paged'];

			return 1 === $args['paged'] ? $batch : [ (object) [ 'ID' => 999, 'post_date' => '2026-01-02 10:00:00' ] ];
		} );

		$stream = fopen( 'php://memory', 'w+' );

		EntriesExport::write( $stream, new Form( 'form_a' ), [ 'posts_per_page' => EntriesExport::BATCH ] );

		rewind( $stream );

		$lines = explode( "\r\n", trim( stream_get_contents( $stream ) ) );

		$this->assertSame( [ 1, 2 ], $pages );
		$this->assertSame( ( EntriesExport::BATCH + 1 ) * 2, $forgot );
		$this->assertSame( "\xEF\xBB\xBF\"Entry ID\",Submitted,Name", $lines[0] );
		$this->assertSame( "1,\"2026-01-01 10:00:00\",'=cmd()", $lines[1] );
		$this->assertSame( '999,"2026-01-02 10:00:00","Name 999"', end( $lines ) );
		$this->assertCount( EntriesExport::BATCH + 2, $lines );
	}

	private function screen( string $id ): void {
		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'id' => $id ] );
	}
}
