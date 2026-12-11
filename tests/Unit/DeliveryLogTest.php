<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\DeliveryLog;
use Tomorrow\Forms\ResendOutcome;
use Tomorrow\Tests\TestCase;

class DeliveryLogTest extends TestCase {

	private array $log = [];

	protected function setUp(): void {
		parent::setUp();

		$this->log = [];

		Functions\when( 'get_post_meta' )->alias( fn ( int $id, string $key ) => 31 === $id && 'entry_email_log' === $key ? $this->log : [] );
	}

	public function test_rows_come_newest_first_with_every_column(): void {
		$this->log = [
			[ 'email' => 'Admin', 'recipient' => 'a@example.com', 'subject' => 'Hi', 'sent' => true, 'error' => '', 'date' => '2026-12-01 10:00:00' ],
			[ 'email' => 'User', 'recipient' => 'b@example.com', 'sent' => false, 'error' => 'SMTP down', 'date' => '2026-12-01 10:00:01', 'body' => '<p>secret</p>' ],
			'not a row',
		];

		$rows = DeliveryLog::rows( 31 );

		$this->assertSame( [ 'User', 'Admin' ], array_column( $rows, 'email' ) );
		$this->assertSame( [ 'email' => 'User', 'recipient' => 'b@example.com', 'subject' => '', 'sent' => false, 'error' => 'SMTP down', 'date' => '2026-12-01 10:00:01' ], $rows[0] );
	}

	public function test_an_entry_is_failing_while_any_latest_attempt_failed(): void {
		$this->log = [
			$this->row( 'Admin', 'a@example.com', true ),
			$this->row( 'Admin', 'b@example.com', false ),
		];

		$this->assertTrue( DeliveryLog::failing( 31 ) );
	}

	public function test_a_later_successful_attempt_clears_the_failure(): void {
		$this->log = [
			$this->row( 'Admin', 'a@example.com', false ),
			$this->row( 'User', 'b@example.com', true ),
			$this->row( 'Admin', 'a@example.com', true ),
		];

		$this->assertFalse( DeliveryLog::failing( 31 ) );
	}

	public function test_a_later_failure_marks_the_entry_again(): void {
		$this->log = [
			$this->row( 'Admin', 'a@example.com', true ),
			$this->row( 'Admin', 'a@example.com', false ),
		];

		$this->assertTrue( DeliveryLog::failing( 31 ) );
	}

	public function test_an_entry_without_a_log_is_not_failing(): void {
		$this->assertFalse( DeliveryLog::failing( 31 ) );
		$this->assertSame( [], DeliveryLog::rows( 31 ) );
	}

	public function test_the_outcome_is_judged_from_the_added_rows(): void {
		$sent   = $this->row( 'Admin', 'a@example.com', true );
		$failed = $this->row( 'Admin', 'b@example.com', false );

		$this->assertSame( ResendOutcome::Nothing, ResendOutcome::of( [] ) );
		$this->assertSame( ResendOutcome::Sent, ResendOutcome::of( [ $sent, $sent ] ) );
		$this->assertSame( ResendOutcome::Failed, ResendOutcome::of( [ $failed ] ) );
		$this->assertSame( ResendOutcome::Partial, ResendOutcome::of( [ $sent, $failed ] ) );
	}

	private function row( string $email, string $recipient, bool $sent ): array {
		return [ 'email' => $email, 'recipient' => $recipient, 'subject' => 'Hi', 'sent' => $sent, 'error' => $sent ? '' : 'SMTP down', 'date' => '2026-12-01 10:00:00' ];
	}
}
