<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\MergeTags;
use Tomorrow\Forms\Submission;
use Tomorrow\Tests\TestCase;

class MergeTagsTest extends TestCase {

	const FIELDS = [
		[ 'key' => 'field_name', 'name' => 'name', 'label' => 'Name', 'type' => 'text', 'value' => '<b>Ada</b> & co' ],
		[ 'key' => 'field_agree', 'name' => 'agree', 'label' => 'Agree <i>?</i>', 'type' => 'true_false', 'value' => 1 ],
		[ 'key' => 'field_topics', 'name' => 'topics', 'label' => 'Topics', 'type' => 'checkbox', 'value' => [ 'a', [ 'value' => 'b', 'label' => 'Bee' ] ] ],
		[ 'key' => 'field_message', 'name' => 'message', 'label' => 'Message', 'type' => 'textarea', 'new_lines' => '', 'value' => "Hi<script>x</script>\nthere" ],
		[ 'key' => 'field_cv', 'name' => 'cv', 'label' => 'CV', 'type' => 'file', 'value' => [ 'url' => 'https://example.com/cv.pdf', 'title' => 'My "CV"' ] ],
		[
			'key'        => 'field_address',
			'name'       => 'address',
			'label'      => 'Address',
			'type'       => 'group',
			'value'      => [ 'city' => 'Napier <NZ>' ],
			'sub_fields' => [ [ 'key' => 'field_city', 'name' => 'city', 'label' => 'City', 'type' => 'text' ] ],
		],
	];

	protected function setUp(): void {
		parent::setUp();

		Functions\stubEscapeFunctions();
		Functions\stubTranslationFunctions();
		Functions\when( 'wp_kses' )->alias( fn( string $html ) => strip_tags( $html, '<br><p>' ) );

		Filters\expectApplied( MergeTags::RESOLVE )->andReturnUsing( function ( $output, $tag, $fields ) {
			$output = MergeTags::allFields( $output, $tag, $fields );
			$output = MergeTags::subField( $output, $tag, $fields );

			return MergeTags::field( $output, $tag, $fields );
		} );
	}

	public function test_field_values_are_escaped(): void {
		$this->assertSame( 'Hello &lt;b&gt;Ada&lt;/b&gt; &amp; co!', MergeTags::resolveWith( 'Hello {field:name}!', self::FIELDS ) );
	}

	public function test_a_textarea_is_safe_inside_an_attribute(): void {
		$fields = [ [ 'key' => 'field_m', 'name' => 'm', 'type' => 'textarea', 'new_lines' => '', 'value' => "x\" onmouseover=\"alert(1)\nit's" ] ];

		$this->assertSame( "x&quot; onmouseover=&quot;alert(1)<br />\nit&#039;s", MergeTags::resolveWith( '{field:m}', $fields ) );
	}

	public function test_a_textarea_formatted_by_acf_keeps_only_its_line_tags(): void {
		$fields = [ [ 'key' => 'field_m', 'name' => 'm', 'type' => 'textarea', 'new_lines' => 'wpautop', 'value' => '<p>One<br />Two "q"</p><a href="x">' ] ];

		$this->assertSame( '<p>One<br />Two &quot;q&quot;</p>&lt;a href=&quot;x&quot;&gt;', MergeTags::resolveWith( '{field:m}', $fields ) );
	}

	public function test_a_password_never_resolves(): void {
		$fields = [
			self::FIELDS[0],
			[ 'key' => 'field_pass', 'name' => 'pass', 'label' => 'Password', 'type' => 'password', 'value' => 'hunter2', '_input' => 'hunter2' ],
		];

		Filters\expectApplied( 'af/field/render_include/name=pass' )->never();

		$this->assertSame( '[]', MergeTags::resolveWith( '[{field:pass}{field:field_pass}]', $fields ) );
		$this->assertStringNotContainsString( 'hunter2', MergeTags::resolveWith( '{all_fields}', $fields ) );
		$this->assertStringNotContainsString( 'Password', MergeTags::resolveWith( '{all_fields}', $fields ) );
	}

	public function test_each_tag_can_be_converted_for_its_destination(): void {
		$this->assertSame( 'a YES b', MergeTags::resolveWith( 'a {field:agree} b', self::FIELDS, 'strtoupper' ) );
	}

	public function test_a_field_is_found_by_key_too(): void {
		$this->assertSame( 'Yes', MergeTags::resolveWith( '{field:field_agree}', self::FIELDS ) );
	}

	public function test_unknown_tags_resolve_to_nothing(): void {
		$this->assertSame( 'a  b ', MergeTags::resolveWith( 'a {field:nope} b {whatever}', self::FIELDS ) );
	}

	public function test_choices_are_joined_using_labels_when_present(): void {
		$this->assertSame( 'a, Bee', MergeTags::resolveWith( '{field:topics}', self::FIELDS ) );
	}

	public function test_textarea_keeps_line_breaks_and_escapes_markup(): void {
		$this->assertSame( "Hi&lt;script&gt;x&lt;/script&gt;<br />\nthere", MergeTags::resolveWith( '{field:message}', self::FIELDS ) );
	}

	public function test_file_renders_an_escaped_link(): void {
		$this->assertSame( '<a href="https://example.com/cv.pdf">My &quot;CV&quot;</a>', MergeTags::resolveWith( '{field:cv}', self::FIELDS ) );
	}

	public function test_sub_field_tag_renders_the_nested_value(): void {
		$this->assertSame( 'Napier &lt;NZ&gt;', MergeTags::resolveWith( '{field:address[city]}', self::FIELDS ) );
		$this->assertSame( '', MergeTags::resolveWith( '{field:address[street]}', self::FIELDS ) );
	}

	public function test_all_fields_renders_a_table_with_escaped_labels(): void {
		$table = MergeTags::resolveWith( '{all_fields}', array_slice( self::FIELDS, 0, 2 ) );

		$this->assertSame(
			'<table class="af-field-include">'
			. '<tr><th>Name</th></tr><tr><td>&lt;b&gt;Ada&lt;/b&gt; &amp; co</td></tr>'
			. '<tr><th>Agree &lt;i&gt;?&lt;/i&gt;</th></tr><tr><td>Yes</td></tr>'
			. '</table>',
			$table
		);
	}

	public function test_a_submitted_value_cannot_pull_in_another_field(): void {
		$fields = [
			[ 'key' => 'field_a', 'name' => 'a', 'type' => 'text', 'value' => '{field:b}' ],
			[ 'key' => 'field_b', 'name' => 'b', 'type' => 'text', 'value' => 'secret' ],
		];

		$this->assertSame( '{field:b} / secret', MergeTags::resolveWith( '{field:a} / {field:b}', $fields ) );
	}

	public function test_an_earlier_filter_overrides_the_built_in_tags(): void {
		$this->assertSame( 'theirs', MergeTags::field( 'theirs', 'field:name', self::FIELDS ) );
		$this->assertSame( 'theirs', MergeTags::allFields( 'theirs', 'all_fields', self::FIELDS ) );
	}

	public function test_render_include_filter_can_replace_a_value(): void {
		Filters\expectApplied( 'af/field/render_include/name=name' )->once()->andReturn( 'custom' );

		$this->assertSame( 'custom', MergeTags::resolveWith( '{field:name}', self::FIELDS ) );
	}

	public function test_resolve_reads_the_given_submission(): void {
		$submission = new Submission( Form::fromArray( [ 'key' => 'form_contact' ] ), [], self::FIELDS );

		$this->assertSame( 'Yes', MergeTags::resolve( '{field:agree}', $submission ) );
	}
}
