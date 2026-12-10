<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\FieldView;
use Tomorrow\Tests\TestCase;

class FieldViewTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'wp_kses_post' )->alias( fn( $html ) => strip_tags( $html, '<a><strong><em><br><p>' ) );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'esc_html' )->alias( 'htmlspecialchars' );
		Functions\when( '__' )->returnArg();
		Functions\when( 'add_query_arg' )->alias( fn( $key, $value, $url ) => "{$url}?{$key}={$value}" );
		Functions\when( 'plugins_url' )->alias( fn( $path ) => 'https://example.test/wp-content/plugins/tomorrow-forms/' . $path );
		Functions\when( 'wp_normalize_path' )->returnArg();
		Functions\when( 'trailingslashit' )->alias( fn( $path ) => rtrim( $path, '/' ) . '/' );
		Functions\when( 'wpautop' )->alias( fn( $text ) => "<p>{$text}</p>" );
	}

	public function test_wrapper_keeps_the_legacy_classes_and_data_attributes(): void {
		$wrapper = FieldView::wrapper( $this->field( [
			'type'     => 'date_picker',
			'name'     => 'start_date',
			'key'      => 'field_start_date',
			'required' => 1,
			'wrapper'  => [ 'width' => '50', 'class' => 'half', 'id' => 'start' ],
		] ) );

		$this->assertSame( 'half af-field af-field-type-date-picker af-field-start-date acf-field acf-field-date-picker acf-field-start-date af-field-required', $wrapper['class'] );
		$this->assertSame( 'start', $wrapper['id'] );
		$this->assertSame( 'width:50%', $wrapper['style'] );
		$this->assertSame( 'start_date', $wrapper['data-name'] );
		$this->assertSame( 'field_start_date', $wrapper['data-key'] );
		$this->assertSame( 'date_picker', $wrapper['data-type'] );
		$this->assertArrayNotHasKey( 'data-conditions', $wrapper );
	}

	public function test_wrapper_carries_conditional_logic_and_ignores_a_bad_width(): void {
		$logic   = [ [ [ 'field' => 'field_other', 'operator' => '==', 'value' => 'yes' ] ] ];
		$wrapper = FieldView::wrapper( $this->field( [ 'conditional_logic' => $logic, 'wrapper' => [ 'width' => '50%;color:red' ] ] ) );

		$this->assertSame( $logic, $wrapper['data-conditions'] );
		$this->assertArrayNotHasKey( 'style', $wrapper );
	}

	public function test_text_input_attributes(): void {
		$context = $this->context( [
			'placeholder'  => 'Jane',
			'maxlength'    => 40,
			'required'     => 1,
			'value'        => 'Nick',
			'instructions' => 'As on your <a href="/id">ID</a><script>x</script>',
		] );

		$this->assertSame( [
			'type'             => 'text',
			'value'            => 'Nick',
			'placeholder'      => 'Jane',
			'maxlength'        => '40',
			'id'               => 'acf-field_name',
			'name'             => 'acf[field_name]',
			'required'         => true,
			'aria-describedby' => 'acf-field_name-instructions acf-field_name-error',
		], $context['input'] );

		$this->assertSame( 'As on your <a href="/id">ID</a>x', $context['instructions'] );
		$this->assertFalse( $context['grouped'] );
		$this->assertSame( 'forms/fields/text.twig', $context['template'] );
	}

	public function test_a_required_file_input_is_optional_once_a_file_is_stored(): void {
		$empty  = $this->context( [ 'type' => 'file', 'required' => 1 ] );
		$stored = $this->context( [ 'type' => 'file', 'required' => 1, 'value' => '42' ] );

		$this->assertTrue( $empty['input']['required'] );
		$this->assertArrayNotHasKey( 'required', $stored['input'] );
		$this->assertArrayNotHasKey( 'value', $stored['input'] );
	}

	public function test_a_later_instance_suffixes_every_id_the_field_uses(): void {
		$field   = $this->field( [ 'instructions' => 'Help', 'type' => 'radio', 'choices' => [ 'a' => 'A' ] ] );
		$first   = FieldView::context( $field, 'label' );
		$second  = FieldView::context( $field, 'label', '-2' );

		$this->assertSame( 'acf-field_name', $first['id'] );
		$this->assertSame( 'acf-field_name-2', $second['id'] );
		$this->assertSame( 'acf-field_name-2', $second['input']['id'] );
		$this->assertSame( 'acf-field_name-2-instructions', $second['instructions_id'] );
		$this->assertSame( 'acf-field_name-2-error', $second['error_id'] );
		$this->assertSame( 'acf-field_name-2-instructions acf-field_name-2-error', $second['input']['aria-describedby'] );
		$this->assertSame( 'acf-field_name-2-instructions acf-field_name-2-error', $second['group']['aria-describedby'] );
		$this->assertSame( 'acf-field_name-2-0', $second['choices'][0]['input']['id'] );
		$this->assertSame( 'acf[field_name]', $second['input']['name'] );
	}

	public function test_autocomplete_defaults_only_where_the_type_is_unambiguous(): void {
		$this->assertSame( 'email', $this->context( [ 'type' => 'email' ] )['input']['autocomplete'] );
		$this->assertSame( 'url', $this->context( [ 'type' => 'url' ] )['input']['autocomplete'] );
		$this->assertArrayNotHasKey( 'autocomplete', $this->context( [ 'type' => 'text' ] )['input'] );
		$this->assertArrayNotHasKey( 'autocomplete', $this->context( [ 'type' => 'password' ] )['input'] );
	}

	public function test_a_theme_can_set_the_autocomplete_token_on_the_field(): void {
		$this->assertSame( 'given-name', $this->context( [ 'autocomplete' => 'given-name' ] )['input']['autocomplete'] );
		$this->assertSame( 'new-password', $this->context( [ 'type' => 'password', 'autocomplete' => 'new-password' ] )['input']['autocomplete'] );
		$this->assertSame( 'off', $this->context( [ 'type' => 'email', 'autocomplete' => 'off' ] )['input']['autocomplete'] );
		$this->assertSame( 'country', $this->context( [ 'type' => 'select', 'autocomplete' => 'country' ] )['input']['autocomplete'] );
		$this->assertArrayNotHasKey( 'autocomplete', $this->context( [ 'type' => 'file', 'autocomplete' => 'name' ] )['input'] );
	}

	public function test_password_is_never_prefilled(): void {
		$input = $this->context( [ 'type' => 'password', 'value' => 'hunter2' ] )['input'];

		$this->assertArrayNotHasKey( 'value', $input );
	}

	public function test_number_keeps_a_zero_minimum_and_defaults_the_step(): void {
		$input = $this->context( [ 'type' => 'number', 'min' => 0, 'max' => 10, 'step' => '' ] )['input'];

		$this->assertSame( '0', $input['min'] );
		$this->assertSame( '10', $input['max'] );
		$this->assertSame( 'any', $input['step'] );
	}

	public function test_range_falls_back_to_acf_defaults(): void {
		$input = $this->context( [ 'type' => 'range', 'min' => '', 'max' => '', 'step' => '' ] )['input'];

		$this->assertSame( [ '0', '100', '1', '0' ], [ $input['min'], $input['max'], $input['step'], $input['value'] ] );
	}

	public function test_textarea_rows_and_value(): void {
		$context = $this->context( [ 'type' => 'textarea', 'rows' => 4, 'value' => "One\nTwo" ] );

		$this->assertSame( '4', $context['input']['rows'] );
		$this->assertSame( "One\nTwo", $context['value'] );
		$this->assertArrayNotHasKey( 'value', $context['input'] );
	}

	public function test_date_picker_is_a_native_date_input(): void {
		$this->assertSame( '2026-12-11', $this->context( [ 'type' => 'date_picker', 'value' => '20261211' ] )['input']['value'] );
		$this->assertSame( '2026-12-11', $this->context( [ 'type' => 'date_picker', 'value' => '2026-12-11' ] )['input']['value'] );
		$this->assertSame( 'date', $this->context( [ 'type' => 'date_picker' ] )['input']['type'] );
		$this->assertArrayNotHasKey( 'value', $this->context( [ 'type' => 'date_picker', 'value' => 'next tuesday' ] )['input'] );
	}

	public function test_file_accepts_the_configured_types(): void {
		$input = $this->context( [ 'type' => 'file', 'mime_types' => 'pdf, .docx,image/png' ] )['input'];

		$this->assertSame( 'file', $input['type'] );
		$this->assertSame( '.pdf,.docx,image/png', $input['accept'] );
	}

	public function test_true_false_is_checked_from_the_value(): void {
		$context = $this->context( [ 'type' => 'true_false', 'value' => 1, 'message' => 'I <strong>agree</strong><script>x</script>' ] );

		$this->assertTrue( $context['input']['checked'] );
		$this->assertSame( '1', $context['input']['value'] );
		$this->assertSame( 'I <strong>agree</strong>x', $context['message'] );
		$this->assertArrayNotHasKey( 'checked', $this->context( [ 'type' => 'true_false', 'value' => 0 ] )['input'] );
	}

	public function test_select_builds_options_optgroups_and_the_empty_option(): void {
		$context = $this->context( [
			'type'       => 'select',
			'allow_null' => 1,
			'value'      => 'akl',
			'choices'    => [
				'North' => [ 'akl' => 'Auckland', 'wlg' => 'Wellington' ],
				'other' => 'Other',
			],
		] );

		$this->assertSame( [ 'value' => '', 'label' => '- Select -', 'selected' => false ], $context['choices'][0] );
		$this->assertSame( 'North', $context['choices'][1]['label'] );
		$this->assertTrue( $context['choices'][1]['choices'][0]['selected'] );
		$this->assertFalse( $context['choices'][1]['choices'][1]['selected'] );
		$this->assertSame( 'acf[field_name]', $context['input']['name'] );
	}

	public function test_select_keeps_a_theme_supplied_empty_choice(): void {
		$choices = $this->context( [ 'type' => 'select', 'allow_null' => 1, 'choices' => [ '' => 'Select your region', 'akl' => 'Auckland' ] ] )['choices'];

		$this->assertCount( 2, $choices );
		$this->assertSame( 'Select your region', $choices[0]['label'] );
	}

	public function test_multiple_select_posts_an_array(): void {
		$context = $this->context( [ 'type' => 'select', 'multiple' => 1, 'allow_null' => 1, 'value' => [ 'a', 'b' ], 'choices' => [ 'a' => 'A', 'b' => 'B', 'c' => 'C' ] ] );

		$this->assertSame( 'acf[field_name][]', $context['input']['name'] );
		$this->assertTrue( $context['input']['multiple'] );
		$this->assertSame( [ true, true, false ], array_column( $context['choices'], 'selected' ) );
	}

	public function test_checkbox_group(): void {
		$context = $this->context( [ 'type' => 'checkbox', 'required' => 1, 'layout' => 'horizontal', 'value' => [ 'b' ], 'choices' => [ 'a' => 'A', 'b' => 'B' ] ] );

		$this->assertTrue( $context['grouped'] );
		$this->assertTrue( $context['announce_required'] );
		$this->assertSame( 'horizontal', $context['layout'] );
		$this->assertSame( [ 'role' => 'group', 'aria-labelledby' => 'acf-field_name-label', 'aria-describedby' => 'acf-field_name-error' ], $context['group'] );
		$this->assertSame( [
			'type'    => 'checkbox',
			'id'      => 'acf-field_name-1',
			'name'    => 'acf[field_name][]',
			'value'   => 'b',
			'checked' => true,
		], $context['choices'][1]['input'] );
	}

	public function test_radio_inputs_share_a_name_and_carry_required(): void {
		$context = $this->context( [ 'type' => 'radio', 'required' => 1, 'value' => 'a', 'choices' => [ 'a' => 'A', 'b' => 'B' ] ] );

		$this->assertFalse( $context['announce_required'] );
		$this->assertSame( 'acf[field_name]', $context['choices'][0]['input']['name'] );
		$this->assertTrue( $context['choices'][0]['input']['required'] );
		$this->assertTrue( $context['choices'][0]['input']['checked'] );
		$this->assertArrayNotHasKey( 'checked', $context['choices'][1]['input'] );
	}

	public function test_message_field_takes_no_input_and_formats_its_text(): void {
		$context = $this->context( [ 'type' => 'message', 'message' => 'Hello <em>there</em>', 'new_lines' => 'wpautop' ] );

		$this->assertFalse( $context['takes_input'] );
		$this->assertSame( '<p>Hello <em>there</em></p>', $context['message'] );
		$this->assertArrayNotHasKey( 'aria-describedby', $context['input'] );

		$escaped = $this->context( [ 'type' => 'message', 'message' => '<em>x</em>', 'esc_html' => 1 ] );

		$this->assertSame( '&lt;em&gt;x&lt;/em&gt;', $escaped['message'] );
	}

	private function context( array $field ): array {
		return FieldView::context( $this->field( $field ), 'label' );
	}

	private function field( array $field ): array {
		return $field + [
			'key'   => 'field_name',
			'name'  => 'name',
			'label' => 'Name',
			'type'  => 'text',
		];
	}
}
