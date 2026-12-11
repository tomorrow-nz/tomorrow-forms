<?php

namespace Tomorrow\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Tomorrow\Forms\Admin\Csv;
use Tomorrow\Tests\TestCase;

class CsvTest extends TestCase {

	public static function formulas(): array {
		return [
			'equals'          => [ '=HYPERLINK("http://evil.test")', "'=HYPERLINK(\"http://evil.test\")" ],
			'plus'            => [ '+1+1', "'+1+1" ],
			'minus'           => [ '-2+3', "'-2+3" ],
			'at'              => [ '@SUM(A1)', "'@SUM(A1)" ],
			'tab'             => [ "\t=1", "'\t=1" ],
			'carriage return' => [ "\r=1", "'\r=1" ],
		];
	}

	#[DataProvider( 'formulas' )]
	public function test_cells_a_spreadsheet_would_evaluate_are_quoted( string $value, string $expected ): void {
		$this->assertSame( $expected, Csv::cell( $value ) );
	}

	public function test_plain_cells_are_unchanged(): void {
		$this->assertSame( 'Ada = 1', Csv::cell( 'Ada = 1' ) );
		$this->assertSame( '', Csv::cell( '' ) );
		$this->assertSame( '42', Csv::cell( 42 ) );
		$this->assertSame( '', Csv::cell( [ 'a' ] ) );
	}

	public function test_output_starts_with_a_bom_and_quotes_what_needs_it(): void {
		$stream = fopen( 'php://memory', 'w+' );

		Csv::start( $stream );
		Csv::write( $stream, [ '7', 'Smith, Ada', "two\nlines", 'say "hi"', '=1+1', 'Māori' ] );

		rewind( $stream );

		$this->assertSame(
			"\xEF\xBB\xBF" . "7,\"Smith, Ada\",\"two\nlines\",\"say \"\"hi\"\"\",'=1+1,Māori\r\n",
			stream_get_contents( $stream )
		);
	}

	public function test_a_formula_behind_leading_spaces_is_still_guarded(): void {
		$this->assertSame( "'  =1+1", Csv::cell( '  =1+1' ) );
		$this->assertSame( "'\n@SUM(A1)", Csv::cell( "\n@SUM(A1)" ) );
		$this->assertSame( '  plain', Csv::cell( '  plain' ) );
	}
}
