<?php

namespace Tomorrow\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Tomorrow\Forms\Conditions;
use Tomorrow\Tests\TestCase;

class ConditionsTest extends TestCase {

	public function test_a_field_without_logic_is_visible(): void {
		$this->assertTrue( Conditions::visible( [ 'key' => 'field_a' ], [] ) );
		$this->assertTrue( Conditions::visible( [ 'key' => 'field_a', 'conditional_logic' => 0 ], [] ) );
		$this->assertTrue( Conditions::visible( [ 'key' => 'field_a', 'conditional_logic' => [] ], [] ) );
	}

	#[DataProvider( 'rules' )]
	public function test_operator( string $operator, string $expected, mixed $input, bool $visible ): void {
		$field = self::field( [ [ self::rule( $operator, $expected ) ] ] );

		$this->assertSame( $visible, Conditions::visible( $field, [ 'field_other' => $input ] ) );
	}

	public static function rules(): array {
		return [
			'equal'                     => [ '==', 'Yes', 'yes', true ],
			'not equal'                 => [ '==', 'yes', 'no', false ],
			'equal in checkbox'         => [ '==', 'b', [ 'a', 'b' ], true ],
			'equal true_false'          => [ '==', '1', 1, true ],
			'differs'                   => [ '!=', 'yes', 'no', true ],
			'differs but same'          => [ '!=', 'yes', 'yes', false ],
			'empty string'              => [ '==empty', '', '', true ],
			'empty array'               => [ '==empty', '', [], true ],
			'empty but filled'          => [ '==empty', '', 'x', false ],
			'has value'                 => [ '!=empty', '', 'x', true ],
			'has value but blank'       => [ '!=empty', '', '', false ],
			'contains'                  => [ '==contains', 'steel', 'Core Steel shed', true ],
			'contains nothing'          => [ '==contains', 'wood', 'Core Steel shed', false ],
			'pattern'                   => [ '==pattern', '^\d{4}$', '8011', true ],
			'pattern miss'              => [ '==pattern', '^\d{4}$', '80111', false ],
			'broken pattern'            => [ '==pattern', '(', 'anything', false ],
			'less than'                 => [ '<', '10', '9.5', true ],
			'less than miss'            => [ '<', '10', '10', false ],
			'greater than'              => [ '>', '10', '11', true ],
			'greater than not a number' => [ '>', '10', 'eleven', false ],
			'less than not a number'    => [ '<', '10', '', false ],
			'greater than by count'     => [ '>', '1', [ 'a', 'b' ], true ],
		];
	}

	public function test_a_missing_input_counts_as_empty(): void {
		$this->assertFalse( Conditions::visible( self::field( [ [ self::rule( '==', 'yes' ) ] ] ), [] ) );
		$this->assertTrue( Conditions::visible( self::field( [ [ self::rule( '==empty', '' ) ] ] ), [] ) );
	}

	public function test_rules_in_a_group_must_all_pass(): void {
		$field = self::field( [ [ self::rule( '==', 'yes' ), self::rule( '==', 'red', 'field_colour' ) ] ] );

		$this->assertTrue( Conditions::visible( $field, [ 'field_other' => 'yes', 'field_colour' => 'red' ] ) );
		$this->assertFalse( Conditions::visible( $field, [ 'field_other' => 'yes', 'field_colour' => 'blue' ] ) );
	}

	public function test_any_group_may_pass(): void {
		$field = self::field( [ [ self::rule( '==', 'yes' ) ], [ self::rule( '==', 'red', 'field_colour' ) ] ] );

		$this->assertTrue( Conditions::visible( $field, [ 'field_other' => 'no', 'field_colour' => 'red' ] ) );
		$this->assertFalse( Conditions::visible( $field, [ 'field_other' => 'no', 'field_colour' => 'blue' ] ) );
	}

	public function test_malformed_logic_hides_the_field(): void {
		$this->assertFalse( Conditions::visible( self::field( [ 'nonsense' ] ), [] ) );
		$this->assertFalse( Conditions::visible( self::field( [ [ [ 'operator' => '==' ] ] ] ), [] ) );
	}

	private static function field( array $logic ): array {
		return [
			'key'               => 'field_a',
			'conditional_logic' => $logic,
		];
	}

	private static function rule( string $operator, string $value, string $field = 'field_other' ): array {
		return [
			'field'    => $field,
			'operator' => $operator,
			'value'    => $value,
		];
	}
}
