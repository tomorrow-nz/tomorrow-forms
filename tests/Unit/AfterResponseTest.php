<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use RuntimeException;
use Tomorrow\Forms\AfterResponse;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Submission;
use Tomorrow\Tests\TestCase;

class AfterResponseTest extends TestCase {

	public function test_nothing_fires_until_dispatch_and_then_only_once(): void {
		$submission = self::submission();

		Actions\expectDone( AfterResponse::HOOK )->once()->with( $submission );

		AfterResponse::queue( $submission );

		$this->assertSame( 0, did_action( AfterResponse::HOOK ) );

		AfterResponse::dispatch();
		AfterResponse::dispatch();

		$this->assertSame( 1, did_action( AfterResponse::HOOK ) );
	}

	public function test_dispatch_without_a_submission_does_nothing(): void {
		AfterResponse::dispatch();

		$this->assertSame( 0, did_action( AfterResponse::HOOK ) );
	}

	public function test_a_failing_listener_is_logged_not_thrown(): void {
		$log      = (string) tempnam( sys_get_temp_dir(), 'log' );
		$previous = ini_set( 'error_log', $log );

		Actions\expectDone( AfterResponse::HOOK )->once()->andThrow( new RuntimeException( 'SMTP exploded' ) );

		AfterResponse::queue( self::submission() );
		AfterResponse::dispatch();

		ini_set( 'error_log', (string) $previous );
		$logged = (string) file_get_contents( $log );
		unlink( $log );

		$this->assertStringContainsString( 'after-response work failed for form_contact: SMTP exploded', $logged );
	}

	private static function submission(): Submission {
		return new Submission( new Form( key: 'form_contact' ), [], [] );
	}
}
