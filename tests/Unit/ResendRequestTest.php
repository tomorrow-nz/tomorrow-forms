<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use RuntimeException;
use Tomorrow\Forms\Resender;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Admin\ResendRequest;
use Tomorrow\Forms\Emails;

class ResendRequestTest extends DeliveryTestCase {

	protected function setUp(): void {
		parent::setUp();

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [ 'entry_id' => (string) self::ENTRY_ID, 'notification' => Resender::token( FormRepository::find( self::FORM_KEY ), 0 ) ];

		Actions\expectDone( Emails::SEND )->zeroOrMoreTimes()->whenHappen( Emails::send( ... ) );
		Functions\when( 'absint' )->alias( fn ( mixed $value ): int => abs( (int) $value ) );
		Functions\when( 'sanitize_key' )->alias( fn ( string $key ): string => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) );
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'check_admin_referer' )->justReturn( 1 );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'get_edit_post_link' )->alias( fn ( int $id ) => "https://example.test/wp-admin/post.php?post={$id}&action=edit" );
		Functions\when( 'add_query_arg' )->alias( fn ( string $key, string $value, string $url ) => "{$url}&{$key}={$value}" );
		Functions\when( 'wp_die' )->alias( function ( string $message, string $title, array $args ): void {
			throw new RuntimeException( "die {$args['response']}" );
		} );
		Functions\when( 'wp_safe_redirect' )->alias( function ( string $url ): void {
			throw new RuntimeException( "redirect {$url}" );
		} );
	}

	protected function tearDown(): void {
		$_POST = [];
		$_GET  = [];

		unset( $_SERVER['REQUEST_METHOD'] );

		parent::tearDown();
	}

	public function test_the_chosen_notification_is_sent_and_the_outcome_reported(): void {
		$checked = [];

		Functions\when( 'check_admin_referer' )->alias( function ( ...$args ) use ( &$checked ): int {
			$checked[] = $args;

			return 1;
		} );
		Functions\when( 'current_user_can' )->alias( function ( ...$args ) use ( &$checked ): bool {
			$checked[] = $args;

			return true;
		} );

		$this->assertHandled( 'redirect https://example.test/wp-admin/post.php?post=31&action=edit&tomorrow_forms_resent=sent' );
		$this->assertSame( [ [ 'tomorrow_forms_resend_31', 'tomorrow_forms_resend_nonce' ], [ 'edit_post', self::ENTRY_ID ] ], $checked );
		$this->assertSame( [ 'office@example.com' ], array_column( $this->sent, 0 ) );
	}

	public function test_a_get_request_sends_nothing(): void {
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$this->assertHandled( 'die 405' );
		$this->assertSame( [], $this->sent );
	}

	public function test_a_bad_nonce_sends_nothing(): void {
		Functions\when( 'check_admin_referer' )->alias( function (): void {
			throw new RuntimeException( 'nonce' );
		} );

		$this->assertHandled( 'nonce' );
		$this->assertSame( [], $this->sent );
	}

	public function test_a_user_who_cannot_edit_the_entry_sends_nothing(): void {
		Functions\when( 'current_user_can' )->justReturn( false );

		$this->assertHandled( 'die 403' );
		$this->assertSame( [], $this->sent );
	}

	public function test_a_crafted_notification_is_unavailable(): void {
		$_POST['notification'] = [ '0' ];

		$this->assertHandled( 'redirect https://example.test/wp-admin/post.php?post=31&action=edit&tomorrow_forms_resent=unavailable' );
		$this->assertSame( [], $this->sent );
	}

	public function test_the_notice_reports_the_outcome_on_an_entry_screen(): void {
		$_GET['tomorrow_forms_resent'] = 'failed';

		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'post_type' => 'af_entry' ] );

		$this->expectOutputString( '<div class="notice notice-error is-dismissible"><p>Sending failed. The Notifications box shows why.</p></div>' );

		ResendRequest::renderNotice();
	}

	public function test_no_notice_for_an_unknown_outcome_or_another_screen(): void {
		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'post_type' => 'af_entry' ] );

		$_GET['tomorrow_forms_resent'] = '<script>';
		ResendRequest::renderNotice();

		$_GET['tomorrow_forms_resent'] = 'sent';
		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'post_type' => 'post' ] );
		ResendRequest::renderNotice();

		$this->expectOutputString( '' );
	}

	public function test_the_outcome_argument_is_dropped_from_the_address_bar(): void {
		$this->assertSame( [ 'message', 'tomorrow_forms_resent' ], ResendRequest::removableArgs( [ 'message' ] ) );
	}

	private function assertHandled( string $ending ): void {
		try {
			ResendRequest::handle();
		} catch ( RuntimeException $stop ) {
			$this->assertSame( $ending, $stop->getMessage() );

			return;
		}

		$this->fail( 'The request was neither refused nor redirected.' );
	}
}
