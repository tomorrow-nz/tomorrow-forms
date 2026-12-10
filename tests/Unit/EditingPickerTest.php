<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Tomorrow\Forms\Editing\Picker;

class EditingPickerTest extends EditingTestCase {

	public function test_saved_values_normalise_to_the_legacy_shape(): void {
		$this->assertSame( [ 'field' => false, 'format' => false ], Picker::normalise( null ) );
		$this->assertSame( [ 'field' => false, 'format' => false ], Picker::normalise( [ 'field' => '', 'format' => '' ] ) );
		$this->assertSame( [ 'field' => 'field_a', 'format' => false ], Picker::normalise( [ 'field' => 'field_a' ] ) );
		$this->assertSame( [ 'field' => 'custom', 'format' => '{field:a}' ], Picker::normalise( [ 'format' => '{field:a}', 'field' => 'custom', 'x' => 1 ] ) );
	}

	public function test_only_field_keys_count_as_fields(): void {
		$this->assertSame( 'field_a', Picker::fieldKey( [ 'field' => 'field_a' ] ) );
		$this->assertSame( '', Picker::fieldKey( [ 'field' => 'same_as_email' ] ) );
		$this->assertSame( '', Picker::fieldKey( [ 'field' => 'custom' ] ) );
		$this->assertSame( 'same_as_email', Picker::choice( [ 'field' => 'same_as_email' ] ) );
	}

	public function test_a_picked_field_resolves_to_its_submitted_value(): void {
		$submission = $this->begin( $this->form(), [], [ $this->field( 'field_a', 'Tom & <b>Jerry</b>' ) ] );

		$this->assertSame( 'Tom &amp; &lt;b&gt;Jerry&lt;/b&gt;', Picker::html( [ 'field' => 'field_a' ], $submission ) );
		$this->assertSame( 'Tom & <b>Jerry</b>', Picker::text( [ 'field' => 'field_a' ], $submission ) );
	}

	public function test_a_custom_format_resolves_merge_tags(): void {
		$submission = $this->begin( $this->form(), [], [ $this->field( 'field_a', 'x' ) ] );

		Filters\expectApplied( 'af/merge_tags/resolve' )->once()->with( '', 'field:a', $submission->fields )->andReturn( 'Jerry' );

		$this->assertSame( 'Hello Jerry', Picker::text( [ 'field' => 'custom', 'format' => 'Hello {field:a}' ], $submission ) );
	}

	public function test_nothing_picked_or_submitted_resolves_to_null(): void {
		$submission = $this->begin( $this->form(), [], [] );

		$this->assertNull( Picker::html( [ 'field' => false, 'format' => false ], $submission ) );
		$this->assertNull( Picker::text( [ 'field' => 'field_missing' ], $submission ) );
		$this->assertNull( Picker::text( [ 'field' => 'generate' ], $submission ) );
	}
}
