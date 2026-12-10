<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Attributes;
use Tomorrow\Tests\TestCase;

class AttributesTest extends TestCase {

	public function test_unset_attributes_are_dropped_and_zero_is_kept(): void {
		$clean = Attributes::clean( [
			'id'          => '',
			'placeholder' => null,
			'required'    => false,
			'novalidate'  => true,
			'min'         => 0,
			'class'       => ' af-field ',
		] );

		$this->assertSame( [ 'novalidate' => true, 'min' => '0', 'class' => 'af-field' ], $clean );
	}

	public function test_arrays_become_json(): void {
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );

		$clean = Attributes::clean( [ 'data-conditions' => [ [ [ 'field' => 'field_a', 'operator' => '==', 'value' => '1' ] ] ] ] );

		$this->assertSame( '[[{"field":"field_a","operator":"==","value":"1"}]]', $clean['data-conditions'] );
	}
}
