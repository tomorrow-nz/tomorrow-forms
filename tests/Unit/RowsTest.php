<?php

namespace Tomorrow\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tomorrow\Forms\Rows;

final class RowsTest extends TestCase {

	public function test_the_first_field_of_each_row_is_marked(): void {
		$fields = Rows::mark( [
			$this->field( 50 ),
			$this->field( 50 ),
			$this->field( 50, 'wide' ),
			$this->field( '' ),
			$this->field( 33.33 ),
			$this->field( 33.33 ),
			$this->field( 33.33 ),
			$this->field( 60 ),
			$this->field( 60 ),
			$this->field( 100 ),
		] );

		$this->assertSame(
			[ '-c0', '', 'wide -c0', '', '-c0', '', '', '-c0', '-c0', '' ],
			array_map( fn ( array $field ): string => $field['wrapper']['class'], $fields )
		);
	}

	private function field( mixed $width, string $class = '' ): array {
		return [ 'wrapper' => [ 'width' => $width, 'class' => $class ] ];
	}
}
