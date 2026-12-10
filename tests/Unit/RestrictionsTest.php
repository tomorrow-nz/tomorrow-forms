<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use DateTimeImmutable;
use DateTimeZone;
use Mockery;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Restrictions;
use Tomorrow\Tests\TestCase;

class RestrictionsTest extends TestCase {

	const ZONE = 'Pacific/Auckland';

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\when( 'wp_timezone' )->alias( fn() => new DateTimeZone( self::ZONE ) );
		Functions\when( 'current_datetime' )->alias( fn() => new DateTimeImmutable( '2026-06-15 12:00:00', new DateTimeZone( self::ZONE ) ) );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );

		parent::tearDown();
	}

	public function test_an_open_form_has_no_message(): void {
		$this->assertNull( Restrictions::message( Form::fromArray( [ 'key' => 'form_contact' ] ), [] ) );
	}

	public function test_a_filtered_restriction_becomes_the_message(): void {
		Filters\expectApplied( 'af/form/restriction/key=form_contact' )->once()->andReturn( 'Closed' );

		$this->assertSame( 'Closed', Restrictions::message( Form::fromArray( [ 'key' => 'form_contact' ] ), [] ) );
	}

	public function test_entries_limit_closes_the_form_once_reached(): void {
		$form = $this->form( [ 'entries' => [ 'max_entries' => '3', 'message' => 'Full' ] ] );

		$this->stubEntryCount( 2 );
		$this->assertFalse( Restrictions::limitEntries( false, $form ) );

		$this->stubEntryCount( 3 );
		$this->assertSame( 'Full', Restrictions::limitEntries( false, $form ) );
	}

	public function test_login_is_required_only_of_visitors(): void {
		$form = $this->form( [ 'user' => [ 'message' => 'Log in first' ] ] );

		Functions\expect( 'is_user_logged_in' )->twice()->andReturn( false, true );

		$this->assertSame( 'Log in first', Restrictions::requireLogin( false, $form ) );
		$this->assertFalse( Restrictions::requireLogin( false, $form ) );
	}

	public function test_a_restriction_without_a_message_still_closes_the_form(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( false );

		$this->assertSame( 'This form is not available.', Restrictions::requireLogin( false, $this->form( [ 'user' => [ 'message' => '' ] ] ) ) );
	}

	public function test_schedule_closes_the_form_before_and_after(): void {
		$schedule = [ 'message_before' => 'Soon', 'message_after' => 'Over' ];

		$this->assertSame( 'Soon', $this->scheduled( [ 'start' => '2026-06-15 12:30:00', 'end' => '2026-07-01 00:00:00' ] + $schedule ) );
		$this->assertSame( 'Over', $this->scheduled( [ 'start' => '2026-06-01 00:00:00', 'end' => '2026-06-15 11:30:00' ] + $schedule ) );
		$this->assertFalse( $this->scheduled( [ 'start' => '2026-06-15 11:30:00', 'end' => '2026-06-15 12:30:00' ] + $schedule ) );
	}

	public function test_a_blank_schedule_bound_is_open_ended(): void {
		$this->assertFalse( $this->scheduled( [ 'start' => '2026-06-01 00:00:00', 'end' => '', 'message_after' => 'Over' ] ) );
		$this->assertFalse( $this->scheduled( [ 'start' => null, 'end' => '2026-07-01 00:00:00', 'message_before' => 'Soon' ] ) );
	}

	public function test_an_earlier_restriction_is_kept(): void {
		$form = $this->form( [ 'user' => [ 'message' => 'Log in first' ] ] );

		$this->assertSame( 'Closed', Restrictions::requireLogin( 'Closed', $form ) );
	}

	public function test_settings_load_from_the_form_post(): void {
		Functions\when( 'get_field' )->alias( fn( string $name ) => [
			'form_restrict_entries'          => 1,
			'form_max_entries'               => '10',
			'form_entry_restriction_message' => 'Full',
			'form_require_login'             => 0,
			'form_schedule_form'             => 0,
		][ $name ] );

		$form = Restrictions::load( [ 'key' => 'form_contact' ], (object) [ 'ID' => 7 ] );

		$this->assertSame(
			[
				'entries'  => [ 'max_entries' => '10', 'message' => 'Full' ],
				'user'     => false,
				'schedule' => false,
			],
			$form['restrictions']
		);
	}

	private function form( array $restrictions ): array {
		return Form::fromArray( [ 'key' => 'form_contact', 'restrictions' => $restrictions ] )->toArray();
	}

	private function scheduled( array $schedule ): mixed {
		return Restrictions::keepSchedule( false, $this->form( [ 'schedule' => $schedule ] ) );
	}

	private function stubEntryCount( int $count ): void {
		$wpdb           = Mockery::mock();
		$wpdb->posts    = 'wp_posts';
		$wpdb->postmeta = 'wp_postmeta';

		$wpdb->shouldReceive( 'prepare' )->andReturn( 'prepared' );
		$wpdb->shouldReceive( 'get_var' )->andReturn( (string) $count );

		$GLOBALS['wpdb'] = $wpdb;
	}
}
