<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;
use Tomorrow\Forms\Admin\ReadState;
use Tomorrow\Forms\Admin\ReadStatus;
use Tomorrow\Tests\TestCase;

class ReadStatusTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'number_format_i18n' )->alias( fn ( int $number ) => (string) $number );
		Functions\when( 'get_post_type' )->alias( fn ( int $post_id ) => $post_id < 100 ? 'af_entry' : 'post' );
	}

	protected function tearDown(): void {
		unset( $_GET['post'], $_GET['entry_read'], $_GET['af_marked'], $_GET['af_marked_state'], $GLOBALS['menu'], $GLOBALS['submenu'], $GLOBALS['wpdb'] );

		parent::tearDown();
	}

	public function test_a_new_entry_is_unread(): void {
		Functions\expect( 'update_post_meta' )->once()->with( 7, '_tomorrow_forms_unread', '1' );

		ReadStatus::markNew( 7 );
	}

	public function test_opening_an_entry_marks_it_read(): void {
		$_GET['post'] = '7';

		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\expect( 'delete_post_meta' )->once()->with( 7, '_tomorrow_forms_unread' );

		ReadStatus::markOpened();
	}

	public function test_opening_something_else_changes_nothing(): void {
		Functions\when( 'current_user_can' )->alias( fn ( string $cap, int $post_id ) => 8 !== $post_id );
		Functions\expect( 'delete_post_meta' )->never();

		foreach ( [ '150', [ '7' ], '8', 'abc' ] as $post ) {
			$_GET['post'] = $post;

			ReadStatus::markOpened();
		}
	}

	public function test_bulk_marking_skips_entries_the_user_cannot_edit_and_other_post_types(): void {
		Functions\when( 'current_user_can' )->alias( fn ( string $cap, int $post_id ) => 8 !== $post_id );
		Functions\when( 'add_query_arg' )->alias( fn ( array $args, string $url ) => $url . '?' . http_build_query( $args ) );
		Functions\expect( 'update_post_meta' )->twice()->with( Mockery::anyOf( 7, 9 ), '_tomorrow_forms_unread', '1' );

		$sendback = ReadStatus::handleBulk( 'edit.php', 'af_mark_unread', [ '7', '8', '9', '150' ] );

		$this->assertSame( 'edit.php?af_marked=2&af_marked_state=unread', $sendback );
	}

	public function test_other_bulk_actions_are_passed_through(): void {
		Functions\expect( 'update_post_meta' )->never();

		$this->assertSame( 'edit.php', ReadStatus::handleBulk( 'edit.php', 'trash', [ 7 ] ) );
		$this->assertSame( 'edit.php', ReadStatus::handleBulk( 'edit.php', 'af_mark_everything', [ 7 ] ) );
	}

	public function test_bulk_actions_offer_both_states(): void {
		$this->assertSame(
			[ 'trash' => 'Move to Trash', 'af_mark_read' => 'Mark as read', 'af_mark_unread' => 'Mark as unread' ],
			ReadStatus::bulkActions( [ 'trash' => 'Move to Trash' ] )
		);
	}

	public function test_row_action_offers_the_opposite_state_through_the_bulk_handler(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'get_post_meta' )->justReturn( '1' );
		Functions\when( 'wp_create_nonce' )->justReturn( 'nonce' );
		Functions\when( 'admin_url' )->alias( fn ( string $path ) => 'https://site.test/wp-admin/' . $path );
		Functions\when( 'add_query_arg' )->alias( fn ( array $args, string $url ) => $url . '?' . http_build_query( $args ) );

		$actions = ReadStatus::rowActions( [], (object) [ 'ID' => 7, 'post_type' => 'af_entry' ] );

		$this->assertSame(
			'<a href="https://site.test/wp-admin/edit.php?post_type=af_entry&action=af_mark_read&post%5B0%5D=7&_wpnonce=nonce">Mark as read</a>',
			$actions['af_read']
		);
	}

	public function test_row_action_is_only_on_entries_the_user_can_edit(): void {
		Functions\when( 'current_user_can' )->justReturn( false );

		$this->assertSame( [], ReadStatus::rowActions( [], (object) [ 'ID' => 7, 'post_type' => 'af_entry' ] ) );
		$this->assertSame( [], ReadStatus::rowActions( [], (object) [ 'ID' => 150, 'post_type' => 'post' ] ) );
	}

	public function test_unread_rows_get_a_class(): void {
		Functions\when( 'is_admin' )->justReturn( true );
		Functions\when( 'get_post_meta' )->alias( fn ( int $post_id ) => 7 === $post_id ? '1' : '' );

		$this->assertSame( [ 'iedit', 'af-entry-unread' ], ReadStatus::rowClass( [ 'iedit' ], [], 7 ) );
		$this->assertSame( [ 'iedit' ], ReadStatus::rowClass( [ 'iedit' ], [], 9 ) );
		$this->assertSame( [ 'iedit' ], ReadStatus::rowClass( [ 'iedit' ], [], 150 ) );
	}

	public function test_read_filter_adds_a_meta_clause_to_the_main_list_query(): void {
		$_GET['entry_read'] = 'unread';

		Functions\when( 'is_admin' )->justReturn( true );

		$query = Mockery::mock( 'WP_Query' );
		$query->shouldReceive( 'is_main_query' )->andReturn( true );
		$query->shouldReceive( 'get' )->with( 'post_type' )->andReturn( 'af_entry' );
		$query->shouldReceive( 'get' )->with( 'meta_query' )->andReturn( [ [ 'key' => 'entry_form', 'value' => 'form_a' ] ] );
		$query->shouldReceive( 'set' )->once()->with( 'meta_query', [
			[ 'key' => 'entry_form', 'value' => 'form_a' ],
			[ 'key' => '_tomorrow_forms_unread', 'compare' => 'EXISTS' ],
		] );

		ReadStatus::filterList( $query );
	}

	public function test_crafted_read_filter_values_are_ignored(): void {
		Functions\when( 'is_admin' )->justReturn( true );

		$query = Mockery::mock( 'WP_Query' );
		$query->shouldReceive( 'is_main_query' )->andReturn( true );
		$query->shouldReceive( 'get' )->with( 'post_type' )->andReturn( 'af_entry' );
		$query->shouldNotReceive( 'set' );

		foreach ( [ 'UNREAD', [ 'unread' ], "unread'" ] as $value ) {
			$_GET['entry_read'] = $value;

			ReadStatus::filterList( $query );
		}
	}

	public function test_read_state_is_the_absence_of_the_unread_meta(): void {
		$this->assertSame( [ 'key' => '_tomorrow_forms_unread', 'compare' => 'NOT EXISTS' ], ReadState::Read->clause() );
		$this->assertSame( ReadState::Unread, ReadState::Read->opposite() );
		$this->assertSame( ReadState::Read, ReadState::fromAction( 'af_mark_read' ) );
		$this->assertNull( ReadState::fromAction( 'read' ) );
	}

	public function test_menu_shows_the_unread_count_on_entries_and_forms(): void {
		$this->unread( 3 );

		$GLOBALS['menu']    = [ 25 => [ 'Comments', 'edit_posts', 'edit-comments.php' ], 80 => [ 'Forms', 'edit_pages', 'edit.php?post_type=af_form' ] ];
		$GLOBALS['submenu'] = [
			'edit.php?post_type=af_form' => [
				5  => [ 'Forms', 'edit_pages', 'edit.php?post_type=af_form' ],
				10 => [ 'Entries', 'edit_pages', 'edit.php?post_type=af_entry' ],
			],
		];

		ReadStatus::menuBubble();

		$bubble = ' <span class="awaiting-mod count-3"><span class="pending-count" aria-hidden="true">3</span><span class="screen-reader-text">3 unread entries</span></span>';

		$this->assertSame( 'Entries' . $bubble, $GLOBALS['submenu']['edit.php?post_type=af_form'][10][0] );
		$this->assertSame( 'Forms', $GLOBALS['submenu']['edit.php?post_type=af_form'][5][0] );
		$this->assertSame( 'Forms' . $bubble, $GLOBALS['menu'][80][0] );
		$this->assertSame( 'Comments', $GLOBALS['menu'][25][0] );
	}

	public function test_menu_skips_the_count_for_users_who_cannot_see_entries(): void {
		Functions\when( 'get_post_type_object' )->justReturn( (object) [ 'cap' => (object) [ 'edit_posts' => 'edit_pages' ] ] );
		Functions\when( 'current_user_can' )->justReturn( false );

		$GLOBALS['wpdb'] = Mockery::mock();
		$GLOBALS['wpdb']->shouldNotReceive( 'get_var' );

		ReadStatus::menuBubble();

		$this->addToAssertionCount( 1 );
	}

	public function test_menu_has_no_bubble_when_everything_is_read(): void {
		$this->unread( 0 );

		$GLOBALS['submenu'] = [ 'edit.php?post_type=af_form' => [ 10 => [ 'Entries', 'edit_pages', 'edit.php?post_type=af_entry' ] ] ];

		ReadStatus::menuBubble();

		$this->assertSame( 'Entries', $GLOBALS['submenu']['edit.php?post_type=af_form'][10][0] );
	}

	public function test_notice_reports_how_many_were_marked(): void {
		$_GET['af_marked']       = '2';
		$_GET['af_marked_state'] = 'read';

		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'id' => 'edit-af_entry' ] );

		$this->expectOutputString( '<div class="notice notice-success is-dismissible"><p>2 entries marked as read.</p></div>' );

		ReadStatus::notice();
	}

	public function test_notice_is_only_on_the_entries_list(): void {
		$_GET['af_marked']       = '2';
		$_GET['af_marked_state'] = 'read';

		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'id' => 'edit-post' ] );

		$this->expectOutputString( '' );

		ReadStatus::notice();
	}

	private function unread( int $count ): void {
		Functions\when( 'get_post_type_object' )->justReturn( (object) [ 'cap' => (object) [ 'edit_posts' => 'edit_pages' ] ] );
		Functions\when( 'current_user_can' )->alias( fn ( string $cap ) => 'edit_pages' === $cap );

		$wpdb           = Mockery::mock();
		$wpdb->posts    = 'wp_posts';
		$wpdb->postmeta = 'wp_postmeta';

		$wpdb->shouldReceive( 'prepare' )->once()->with( Mockery::type( 'string' ), 'af_entry', 'publish', '_tomorrow_forms_unread' )->andReturn( 'prepared' );
		$wpdb->shouldReceive( 'get_var' )->once()->with( 'prepared' )->andReturn( (string) $count );

		$GLOBALS['wpdb'] = $wpdb;
	}
}
