<?php

namespace Tomorrow\Forms\Stats;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One form's stats over one period, worked out from the rows Table::forForm() returns.
 */
final readonly class Report {

	const TOP_FIELDS = 10;

	/**
	 * Pages are counts by page index; failures are counts by field key, most first.
	 */
	public function __construct(
		public int $views = 0,
		public int $starts = 0,
		public int $completions = 0,
		public array $pages = [],
		public array $failures = [],
	) {
	}

	public static function from( array $rows, Period $period ): self {
		$totals = [];

		foreach ( $rows as $row ) {
			$count = (int) ( $row[ $period->column() ] ?? 0 );

			if ( $count > 0 ) {
				$totals[ (string) $row['metric'] ][ (string) $row['subject'] ] = $count;
			}
		}

		$failures = $totals[ Metric::Failure->value ] ?? [];

		arsort( $failures );

		return new self(
			views: array_sum( $totals[ Metric::View->value ] ?? [] ),
			starts: array_sum( $totals[ Metric::Start->value ] ?? [] ),
			completions: array_sum( $totals[ Metric::Completion->value ] ?? [] ),
			pages: $totals[ Metric::Page->value ] ?? [],
			failures: array_slice( $failures, 0, self::TOP_FIELDS, true ),
		);
	}

	public function isEmpty(): bool {
		return 0 === $this->views + $this->starts + $this->completions;
	}

	/**
	 * A count as a share of the views, or null before anything was viewed.
	 */
	public function share( int $count ): ?float {
		return $this->views > 0 ? $count / $this->views * 100 : null;
	}

	public function conversion(): ?float {
		return $this->share( $this->completions );
	}
}
