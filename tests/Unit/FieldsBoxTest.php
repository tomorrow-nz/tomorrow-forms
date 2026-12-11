<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Admin\FieldsBox;
use Tomorrow\Tests\TestCase;

class FieldsBoxTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'admin_url' )->alias( fn( string $path ) => 'https://example.test/wp-admin/' . $path );
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 4, 'post_type' => 'af_form' ] );
		Functions\when( 'get_post_meta' )->justReturn( 'form_contact' );
		Functions\when( 'acf_get_field_type_label' )->alias( 'ucfirst' );
		Functions\when( 'get_edit_post_link' )->alias( fn( int $id ) => "https://example.test/wp-admin/post.php?post={$id}" );
	}

	public function test_the_box_lists_each_assigned_group_with_its_fields(): void {
		$group = [ 'ID' => 9, 'key' => 'group_contact', 'title' => 'Contact <details>', 'location' => [ [ [ 'param' => 'af_form', 'operator' => '==', 'value' => 'form_contact' ] ] ] ];

		Functions\when( 'acf_get_field_groups' )->justReturn( [ $group ] );
		Functions\when( 'acf_get_fields' )->justReturn( [ [ 'label' => 'Your <b>name</b>', 'name' => 'name', 'type' => 'text' ] ] );

		ob_start();
		FieldsBox::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<a href="https://example.test/wp-admin/post.php?post=9">Contact &lt;details&gt;</a>', $html );
		$this->assertStringContainsString( '<td>Your name</td><td><code>name</code></td><td>Text</td>', $html );
		$this->assertStringNotContainsString( 'No field groups', $html );
	}

	public function test_a_form_without_groups_says_so(): void {
		Functions\when( 'acf_get_field_groups' )->justReturn( [] );

		ob_start();
		FieldsBox::render();

		$this->assertStringContainsString( 'No field groups are connected to this form.', (string) ob_get_clean() );
	}
}
