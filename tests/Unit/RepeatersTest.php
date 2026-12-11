<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Repeaters;
use Tomorrow\Tests\TestCase;

final class RepeatersTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( '__' )->returnArg();
	}

	public function test_stored_rows_are_shown_padded_to_the_minimum(): void {
		$rows = Repeaters::rows( $this->repeater( [ 'min' => 2, 'value' => [ [ 'header' => 'Day one' ] ] ] ) );

		$this->assertCount( 2, $rows );
		$this->assertSame( 'acf[field_dates][row-0][field_header]', $rows[0][0]['_input_name'] );
		$this->assertSame( 'field_dates-row-1-field_header', $rows[1][0]['_id_path'] );
		$this->assertSame( [ 'Day one', '' ], [ $rows[0][0]['value'], $rows[1][0]['value'] ] );
	}

	public function test_a_required_repeater_starts_with_one_row_and_an_optional_one_with_none(): void {
		$this->assertCount( 1, Repeaters::rows( $this->repeater( [ 'required' => 1 ] ) ) );
		$this->assertCount( 0, Repeaters::rows( $this->repeater() ) );
	}

	public function test_the_blank_row_carries_a_placeholder_for_its_key(): void {
		$this->assertSame( 'acf[field_dates][__field_dates__][field_header]', Repeaters::blank( $this->repeater() )[0]['_input_name'] );
	}

	public function test_posted_rows_are_stored_as_a_list_capped_at_the_maximum(): void {
		$posted = [ 'row-4' => [ 'field_header' => 'A', 'field_x' => 'no' ], 'junk', 'row-9' => [ 'field_header' => 'B' ], 'row-10' => [ 'field_header' => 'C' ] ];

		$this->assertSame(
			[ [ 'field_header' => 'A', 'field_info' => '' ], [ 'field_header' => 'B', 'field_info' => '' ] ],
			Repeaters::storable( $this->repeater( [ 'max' => 2 ] ), $posted )
		);
		$this->assertSame( [], Repeaters::storable( $this->repeater(), 'nope' ) );
	}

	public function test_submitted_rows_carry_their_input_under_positional_names(): void {
		$rows = Repeaters::submitted( $this->repeater( [ '_input' => [ [ 'field_header' => 'A', 'field_info' => '' ], [ 'field_header' => 'B', 'field_info' => 'x' ] ] ] ) );

		$this->assertSame( 'B', $rows[1][0]['_input'] );
		$this->assertSame( 'acf[field_dates][1][field_info]', $rows[1][1]['_input_name'] );
	}

	public function test_row_counts_outside_the_limits_are_refused(): void {
		$two = [ [ 'field_header' => 'A' ], [ 'field_header' => 'B' ] ];

		$this->assertSame( 'Please add at least 3 rows.', Repeaters::violation( $this->repeater( [ 'min' => 3, '_input' => $two ] ) ) );
		$this->assertSame( 'Please add no more than 1 rows.', Repeaters::violation( $this->repeater( [ 'max' => 1, '_input' => $two ] ) ) );
		$this->assertNull( Repeaters::violation( $this->repeater( [ 'min' => 2, 'max' => 2, '_input' => $two ] ) ) );
	}

	private function repeater( array $extra = [] ): array {
		return $extra + [
			'key'        => 'field_dates',
			'name'       => 'dates',
			'type'       => 'repeater',
			'sub_fields' => [
				[ 'key' => 'field_header', 'name' => 'header', 'type' => 'text' ],
				[ 'key' => 'field_info', 'name' => 'info', 'type' => 'textarea' ],
			],
		];
	}
}
