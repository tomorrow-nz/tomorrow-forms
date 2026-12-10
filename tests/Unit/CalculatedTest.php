<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\Calculated;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\MergeTags;
use Tomorrow\Forms\Submission;
use Tomorrow\Tests\TestCase;

class CalculatedTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( '__' )->returnArg();
		Functions\when( 'esc_html' )->alias( 'htmlspecialchars' );
		Functions\when( 'wp_kses_post' )->alias( fn ( string $html ): string => strip_tags( $html, '<strong><p>' ) );

		Filters\expectApplied( MergeTags::RESOLVE )->andReturnUsing( fn ( mixed $output, string $tag, array $fields ): mixed => MergeTags::field( $output, $tag, $fields ) );
	}

	public function test_a_template_is_filled_from_what_was_entered(): void {
		$submission = self::submission( [ 'field_total' => '<p>Hello <strong>{field:name}</strong></p>' ], [ self::text( 'Ada <b>' ), self::calculated( 'total' ) ] );

		Calculated::apply( $submission );

		$this->assertSame( '<p>Hello <strong>Ada &lt;b&gt;</strong></p>', $submission->value( 'total' ) );
		$this->assertSame( [ 'field_total' => '<p>Hello <strong>Ada &lt;b&gt;</strong></p>' ], Calculated::values( $submission ) );
	}

	public function test_a_field_another_one_uses_is_worked_out_first(): void {
		$submission = self::submission(
			[ 'field_summary' => 'Summary: {field:total}', 'field_total' => 'Total for {field:name}' ],
			[ self::text( 'Ada' ), self::calculated( 'summary' ), self::calculated( 'total' ) ]
		);

		Calculated::apply( $submission );

		$this->assertSame( 'Summary: Total for Ada', $submission->value( 'summary' ) );
	}

	public function test_fields_that_use_each_other_do_not_loop(): void {
		$submission = self::submission(
			[ 'field_a' => 'A[{field:b}]', 'field_b' => 'B[{field:a}]' ],
			[ self::calculated( 'a' ), self::calculated( 'b' ) ]
		);

		Calculated::apply( $submission );

		$this->assertSame( 'A[B[]]', $submission->value( 'a' ) );
		$this->assertSame( 'B[]', $submission->value( 'b' ) );
	}

	public function test_a_theme_filter_can_work_out_the_value_and_its_markup_is_cleaned(): void {
		$submission = self::submission( [], [ self::text( '4' ), self::calculated( 'total' ) ] );

		Filters\expectApplied( 'af/field/calculate_value/name=total' )
			->once()
			->with( '', $submission->fields[1], $submission->form->toArray(), [ 'a' => 1 ] )
			->andReturn( '<strong>$8</strong><script>x()</script>' );

		Calculated::apply( $submission );

		$this->assertSame( '<strong>$8</strong>x()', $submission->value( 'total' ) );
		$this->assertSame( '<strong>$8</strong>x()', $submission->field( 'total' )['_input'] );
	}

	public function test_settings_saved_on_the_form_post_become_the_form_templates(): void {
		Functions\expect( 'get_field' )->twice()->with( Calculated::SETTINGS_FIELD, 12 )->andReturn( [ 'field_total' => 'x' ], false );

		$this->assertSame( [ 'calculated' => [ 'field_total' => 'x' ] ], Calculated::load( [], (object) [ 'ID' => 12 ] ) );
		$this->assertSame( [ 'calculated' => [] ], Calculated::load( Calculated::addDefault( [] ), (object) [ 'ID' => 12 ] ) );
	}

	private static function submission( array $templates, array $fields ): Submission {
		return new Submission( new Form( key: 'form_quote', extra: [ 'calculated' => $templates ] ), [ 'a' => 1 ], $fields );
	}

	private static function text( string $value ): array {
		return [ 'key' => 'field_name', 'name' => 'name', 'label' => 'Name', 'type' => 'text', 'value' => $value, '_input' => $value ];
	}

	private static function calculated( string $name ): array {
		return [ 'key' => "field_{$name}", 'name' => $name, 'label' => ucfirst( $name ), 'type' => 'calculated', 'value' => '', '_input' => '' ];
	}
}
