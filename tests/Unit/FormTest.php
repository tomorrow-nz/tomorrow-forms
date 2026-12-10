<?php

namespace Tomorrow\Tests\Unit;

use Tomorrow\Forms\Form;
use Tomorrow\Tests\TestCase;

class FormTest extends TestCase {

	public function test_a_form_without_a_key_is_rejected(): void {
		$this->assertNull( Form::fromArray( [ 'title' => 'Contact' ] ) );
	}

	public function test_legacy_array_round_trips(): void {
		$legacy = [
			'key'            => 'form_contact',
			'post_id'        => 12,
			'title'          => 'Contact',
			'display'        => [ 'description' => 'Say hi', 'success_message' => 'Thanks' ],
			'create_entries' => true,
			'emails'         => [ [ 'name' => 'Admin', 'active' => true ] ],
			'restrictions'   => Form::NO_RESTRICTIONS,
			'mailchimp'      => [ 'list' => 'abc' ],
		];

		$this->assertEquals( $legacy, Form::fromArray( $legacy )->toArray() );
	}

	public function test_registered_form_reports_no_post_and_no_emails(): void {
		$form = Form::fromArray( [ 'key' => 'form_code' ] )->toArray();

		$this->assertFalse( $form['post_id'] );
		$this->assertFalse( $form['emails'] );
		$this->assertSame( Form::NO_RESTRICTIONS, $form['restrictions'] );
	}
}
