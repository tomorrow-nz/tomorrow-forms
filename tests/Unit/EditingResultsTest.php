<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Editing\Results;

class EditingResultsTest extends EditingTestCase {

	public function test_saved_ids_are_read_back_for_the_current_submission(): void {
		$submission = $this->begin( $this->form(), [], [] );

		$this->assertNull( Results::postId() );

		Results::record( $submission, Results::USER, 77 );
		Results::record( $submission, Results::POST, 55 );

		$this->assertSame( 55, Results::postId() );
		$this->assertSame( 77, Results::userId() );
	}

	public function test_ids_do_not_leak_into_another_submission(): void {
		Results::record( $this->begin( $this->form(), [], [] ), Results::POST, 55 );

		$this->begin( $this->form(), [], [] );

		$this->assertNull( Results::postId() );
	}

	public function test_ids_join_the_legacy_submission_array(): void {
		$submission = $this->begin( $this->form(), [], [] );

		Results::record( $submission, Results::POST, 55 );
		Results::record( $submission, Results::USER, 77 );

		$legacy = Results::expose( [ 'entry' => null ], $submission );

		$this->assertSame( 55, $legacy['post'] );
		$this->assertSame( 77, $legacy['user'] );
		$this->assertSame( [ 'entry' => null ], Results::expose( [ 'entry' => null ], $this->begin( $this->form(), [], [] ) ) );
	}

	public function test_merge_tags_resolve_to_the_saved_post(): void {
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/listing/55/' );

		Results::record( $this->begin( $this->form(), [], [] ), Results::POST, 55 );

		$this->assertSame( '55', Results::resolveTag( '', 'post_id' ) );
		$this->assertSame( 'https://example.com/listing/55/', Results::resolveTag( '', 'post_url' ) );
		$this->assertSame( 'kept', Results::resolveTag( 'kept', 'entry_id' ) );
	}

	public function test_merge_tags_stay_empty_without_a_saved_post(): void {
		$this->begin( $this->form(), [], [] );

		$this->assertSame( '', Results::resolveTag( '', 'post_id' ) );
		$this->assertSame( '', Results::resolveTag( '', 'post_url' ) );
	}

	public function test_tags_are_offered_only_by_forms_that_edit_posts(): void {
		$this->assertSame( [], Results::tags( [], $this->form() ) );

		$this->assertSame(
			[ 'post_id', 'post_url' ],
			array_column( Results::tags( [], $this->form( $this->postSettings() ) ), 'value' )
		);
	}
}
