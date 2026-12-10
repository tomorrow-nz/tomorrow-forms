<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Admin\FormsList;
use Tomorrow\Tests\TestCase;

class FormsListTest extends TestCase {

	public function test_columns_follow_the_title_and_replace_the_date(): void {
		Functions\stubTranslationFunctions();

		$columns = FormsList::columns( [ 'cb' => '<input>', 'title' => 'Title', 'date' => 'Date' ] );

		$this->assertSame( [ 'cb', 'title', 'key', 'fields', 'entries' ], array_keys( $columns ) );
	}

	public function test_months_filter_is_hidden_for_forms_only(): void {
		$this->assertTrue( FormsList::hideMonths( false, 'af_form' ) );
		$this->assertFalse( FormsList::hideMonths( false, 'post' ) );
	}

	public function test_unknown_columns_render_nothing(): void {
		$this->expectOutputString( '' );

		FormsList::renderColumn( 'title', 5 );
	}
}
