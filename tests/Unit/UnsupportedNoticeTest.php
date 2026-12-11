<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Admin\UnsupportedNotice;
use Tomorrow\Tests\TestCase;

class UnsupportedNoticeTest extends TestCase {

	const FIELDS = [
		[ 'key' => 'field_name', 'name' => 'name', 'label' => 'Name', 'type' => 'text' ],
		[ 'key' => 'field_rows', 'name' => 'rows', 'label' => 'Rows <b>', 'type' => 'flexible_content' ],
		[ 'key' => 'field_consent', 'name' => 'consent', 'label' => 'Consent', 'type' => 'gallery', 'required' => 1 ],
	];

	private array $fields = self::FIELDS;

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 12, 'post_type' => 'af_form' ] );
		Functions\when( 'get_post_meta' )->justReturn( 'form_contact' );
		Functions\when( 'acf_get_field_groups' )->justReturn( [
			[ 'key' => 'group_a', 'location' => [ [ [ 'param' => 'af_form', 'operator' => '==', 'value' => 'form_contact' ] ] ] ],
		] );
		Functions\when( 'acf_get_fields' )->alias( fn() => $this->fields );
	}

	public function test_the_form_screen_lists_each_unsupported_field(): void {
		$notice = $this->notice( 'af_form' );

		$this->assertStringContainsString( 'notice-error', $notice );
		$this->assertStringContainsString( '<li>Rows &lt;b&gt; (field_rows, flexible_content)</li>', $notice );
		$this->assertStringContainsString( 'Consent (field_consent, gallery)', $notice );
		$this->assertStringNotContainsString( 'field_name', $notice );
	}

	public function test_a_required_field_is_said_to_close_the_form_only_where_it_is_included(): void {
		$notice = $this->notice( 'af_form' );

		$this->assertStringContainsString( 'closed to visitors wherever a required field of a type that cannot be shown on the site is included', $notice );
		$this->assertStringNotContainsString( 'This form is closed to visitors:', $notice );
	}

	public function test_only_a_required_field_makes_it_an_error(): void {
		$this->fields = array_slice( self::FIELDS, 0, 2 );

		$this->assertStringContainsString( 'notice-warning', $this->notice( 'af_form' ) );
	}

	public function test_nothing_is_shown_for_a_supported_form_or_another_screen(): void {
		$this->assertSame( '', $this->notice( 'page' ) );

		$this->fields = array_slice( self::FIELDS, 0, 1 );

		$this->assertSame( '', $this->notice( 'af_form' ) );
	}

	private function notice( string $screen_post_type ): string {
		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'base' => 'post', 'post_type' => $screen_post_type ] );

		ob_start();
		UnsupportedNotice::render();

		return (string) ob_get_clean();
	}
}
