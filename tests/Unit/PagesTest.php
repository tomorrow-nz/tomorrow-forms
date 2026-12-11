<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\Pages;
use Tomorrow\Tests\TestCase;

class PagesTest extends TestCase {

	const FIELDS = [
		[ 'key' => 'field_intro', 'name' => 'intro', 'type' => 'message' ],
		[ 'key' => 'field_page_a', 'name' => '', 'type' => 'page', 'label' => 'You <script>x</script>', 'show_numbering' => 1, 'next_text' => 'Onwards' ],
		[ 'key' => 'field_name', 'name' => 'name', 'type' => 'text' ],
		[ 'key' => 'field_total', 'name' => 'total', 'type' => 'calculated' ],
		[ 'key' => 'field_page_empty', 'name' => '', 'type' => 'page', 'label' => 'Nothing' ],
		[ 'key' => 'field_rows', 'name' => 'rows', 'type' => 'flexible_content' ],
		[ 'key' => 'field_page_b', 'name' => '', 'type' => 'page', 'label' => 'Contact', 'previous_text' => 'Ignored' ],
		[ 'key' => 'field_email', 'name' => 'email', 'type' => 'email' ],
	];

	protected function setUp(): void {
		parent::setUp();

		Functions\when( '__' )->returnArg();
		Functions\when( 'wp_kses_post' )->alias( 'strip_tags' );
	}

	public function test_a_page_runs_from_its_page_field_to_the_next(): void {
		$pages = Pages::of( self::FIELDS );

		$this->assertSame( [ 'field_page_a', 'field_page_b' ], array_column( array_column( $pages, 'field' ), 'key' ) );
		$this->assertSame( [ [ 'field_name', 'field_total' ], [ 'field_email' ] ], array_column( $pages, 'keys' ) );
	}

	public function test_fields_before_the_first_page_are_on_no_page(): void {
		$this->assertSame(
			[ 'field_name' => 0, 'field_total' => 0, 'field_email' => 1 ],
			Pages::indexes( Pages::of( self::FIELDS ) )
		);
	}

	public function test_a_form_without_page_fields_has_no_pages_or_buttons(): void {
		$pages = Pages::of( [ self::FIELDS[0], self::FIELDS[2] ] );

		$this->assertSame( [], $pages );
		$this->assertSame( [], Pages::buttons( $pages ) );
	}

	public function test_the_first_page_field_labels_the_buttons_and_decides_numbering(): void {
		$pages   = Pages::of( self::FIELDS );
		$buttons = Pages::buttons( $pages );
		$steps   = Pages::steps( $pages );

		$this->assertSame( 'Previous', $buttons['previous_text'] );
		$this->assertSame( 'Onwards', $buttons['next_text'] );
		$this->assertSame( [ 'type' => 'button', 'hidden' => true, 'class' => 'af-next-button' ], $buttons['next'] );
		$this->assertTrue( $steps['numbered'] );
		$this->assertSame( [ [ 'key' => 'field_page_a', 'label' => 'You x' ], [ 'key' => 'field_page_b', 'label' => 'Contact' ] ], $steps['pages'] );
	}

	public function test_a_theme_can_add_button_attributes_but_not_make_them_submit(): void {
		Filters\expectApplied( Pages::PREVIOUS_FILTER )
			->once()
			->with( [ 'class' => 'af-previous-button' ], self::FIELDS[1] )
			->andReturn( [ 'class' => 'af-previous-button btn', 'type' => 'submit', 'data-step' => 'back' ] );

		$this->assertSame(
			[ 'type' => 'button', 'hidden' => true, 'class' => 'af-previous-button btn', 'data-step' => 'back' ],
			Pages::buttons( Pages::of( self::FIELDS ) )['previous']
		);
	}
}
