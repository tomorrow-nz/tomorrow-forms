<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\Integrations\MailchimpPick;
use Tomorrow\Forms\MergeTags;
use Tomorrow\Tests\TestCase;

class MailchimpPickTest extends TestCase {

	const FIELDS = [
		[ 'key' => 'field_first', 'name' => 'first_name', 'label' => 'First name', 'type' => 'text', 'value' => "Ada <b>O'Neil</b>", '_input' => "Ada <b>O'Neil</b>" ],
		[ 'key' => 'field_email', 'name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => 'ada@example.com', '_input' => 'ada@example.com' ],
		[ 'key' => 'field_secret', 'name' => 'secret', 'label' => 'Password', 'type' => 'password', 'value' => 'hunter2', '_input' => 'hunter2' ],
		[ 'key' => 'field_topics', 'name' => 'topics', 'label' => 'Topics', 'type' => 'checkbox', 'value' => [ 'a', 'b' ], '_input' => [ 'a', 'b' ] ],
	];

	protected function setUp(): void {
		parent::setUp();
		Functions\stubEscapeFunctions();
		Functions\stubTranslationFunctions();
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'sanitize_text_field' )->alias( 'trim' );
	}

	public function test_shape_is_always_a_field_and_format_pair(): void {
		$this->assertSame( [ 'field' => '', 'format' => '' ], MailchimpPick::shape( false ) );
		$this->assertSame( [ 'field' => 'email', 'format' => '' ], MailchimpPick::shape( [ 'field' => 'email' ] ) );
		$this->assertSame( [ 'field' => '', 'format' => '' ], MailchimpPick::shape( [ 'field' => false, 'format' => false ] ) );
		$this->assertSame( [ 'field' => 'custom', 'format' => '{field:email}' ], MailchimpPick::shape( [ 'format' => '{field:email}', 'field' => 'custom', 'extra' => 1 ] ) );
	}

	public function test_field_is_found_by_key_or_by_name(): void {
		$this->assertSame( 'ada@example.com', MailchimpPick::value( [ 'field' => 'field_email', 'format' => '' ], self::FIELDS ) );
		$this->assertSame( 'ada@example.com', MailchimpPick::value( [ 'field' => 'email' ], self::FIELDS ) );
	}

	public function test_value_is_plain_text(): void {
		$this->assertSame( "Ada O'Neil", MailchimpPick::value( [ 'field' => 'first_name' ], self::FIELDS ) );
	}

	public function test_custom_format_resolves_merge_tags_to_plain_text(): void {
		Filters\expectApplied( MergeTags::RESOLVE )->andReturnUsing( fn( $output, $tag, $fields ) => MergeTags::field( $output, $tag, $fields ) );

		$pick = [ 'field' => 'custom', 'format' => '{field:first_name} via {field:email}' ];

		$this->assertSame( "Ada O'Neil via ada@example.com", MailchimpPick::value( $pick, self::FIELDS ) );
	}

	public function test_nothing_comes_from_an_unset_missing_password_or_list_field(): void {
		$this->assertSame( '', MailchimpPick::value( false, self::FIELDS ) );
		$this->assertSame( '', MailchimpPick::value( [ 'field' => 'nope' ], self::FIELDS ) );
		$this->assertSame( '', MailchimpPick::value( [ 'field' => 'secret' ], self::FIELDS ) );
		$this->assertSame( '', MailchimpPick::value( [ 'field' => 'topics' ], self::FIELDS ) );
	}
}
