<?php

namespace Tomorrow\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Tomorrow\Forms\Conditions;
use Tomorrow\Forms\SubmissionFactory;
use Tomorrow\Tests\TestCase;

/**
 * Runs the fixtures tests/js/conditions.test.mjs runs against forms.js, so both sides must give the same answers.
 */
class ConditionsParityTest extends TestCase {

	const FIXTURES = __DIR__ . '/../fixtures/conditions.json';

	#[DataProvider( 'values' )]
	public function test_a_posted_value_takes_the_shape_the_browser_compares( array $field, mixed $posted, mixed $value ): void {
		$this->assertSame( $value, SubmissionFactory::storable( $field, $posted ) );
	}

	#[DataProvider( 'visibility' )]
	public function test_the_same_fields_are_visible_as_in_the_browser( array $fields, array $values, array $visible ): void {
		$this->assertSame( $visible, array_keys( array_filter( Conditions::shown( $fields, $values ) ) ) );
	}

	public static function values(): array {
		return array_column(
			array_map( fn ( array $case ): array => [ $case['name'], [ $case['field'], $case['posted'], $case['value'] ] ], self::fixtures()['values'] ),
			1,
			0
		);
	}

	public static function visibility(): array {
		return array_column(
			array_map( fn ( array $case ): array => [ $case['name'], [ $case['fields'], $case['values'], $case['visible'] ] ], self::fixtures()['visibility'] ),
			1,
			0
		);
	}

	private static function fixtures(): array {
		return json_decode( (string) file_get_contents( self::FIXTURES ), true, 512, JSON_THROW_ON_ERROR );
	}
}
