<?php

namespace Tomorrow\Tests\Unit\Stats;

use Brain\Monkey\Functions;
use DateTimeImmutable;
use DateTimeZone;
use Tomorrow\Forms\Stats\Period;
use Tomorrow\Forms\Stats\Report;
use Tomorrow\Forms\Stats\Table;
use Tomorrow\Tests\TestCase;

class ReportTest extends TestCase {

	public function test_each_period_sums_its_own_column(): void {
		$rows = [
			[ 'metric' => 'view', 'subject' => '', 'days_7' => '10', 'days_30' => '40', 'days_90' => '100' ],
			[ 'metric' => 'start', 'subject' => '', 'days_7' => '6', 'days_30' => '20', 'days_90' => '50' ],
			[ 'metric' => 'completion', 'subject' => '', 'days_7' => '2', 'days_30' => '10', 'days_90' => '25' ],
			[ 'metric' => 'page', 'subject' => '1', 'days_7' => '4', 'days_30' => '15', 'days_90' => '30' ],
		];

		$week  = Report::from( $rows, Period::Week );
		$month = Report::from( $rows, Period::Month );

		$this->assertSame( [ 10, 6, 2 ], [ $week->views, $week->starts, $week->completions ] );
		$this->assertSame( [ 1 => 4 ], $week->pages );
		$this->assertSame( 20.0, $week->conversion() );
		$this->assertSame( 25.0, $month->conversion() );
		$this->assertSame( 37.5, $month->share( 15 ) );
	}

	public function test_the_ten_fields_that_fail_most_come_first(): void {
		$rows = array_map(
			fn( int $count ) => [ 'metric' => 'failure', 'subject' => "field_{$count}", 'days_7' => '0', 'days_30' => (string) $count, 'days_90' => (string) $count ],
			range( 1, 12 )
		);

		$failures = Report::from( $rows, Period::Month )->failures;

		$this->assertCount( Report::TOP_FIELDS, $failures );
		$this->assertSame( [ 'field_12', 'field_11' ], array_slice( array_keys( $failures ), 0, 2 ) );
		$this->assertSame( [], Report::from( $rows, Period::Week )->failures );
	}

	public function test_nothing_viewed_has_no_conversion(): void {
		$report = Report::from( [], Period::Quarter );

		$this->assertTrue( $report->isEmpty() );
		$this->assertNull( $report->conversion() );
	}

	public function test_a_period_starts_the_right_number_of_days_back(): void {
		Functions\when( 'wp_timezone' )->justReturn( new DateTimeZone( 'Pacific/Auckland' ) );

		$today = new DateTimeImmutable( 'today', new DateTimeZone( 'Pacific/Auckland' ) );

		$this->assertSame( $today->modify( '-6 days' )->format( Table::DAY_FORMAT ), Period::Week->since() );
		$this->assertSame( $today->modify( '-89 days' )->format( Table::DAY_FORMAT ), Period::Quarter->since() );
	}
}
