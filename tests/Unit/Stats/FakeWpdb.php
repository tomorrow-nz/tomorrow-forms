<?php

namespace Tomorrow\Tests\Unit\Stats;

/**
 * Records the queries the stats table sends, with prepare() quoting values as wpdb would.
 */
class FakeWpdb {

	public string $prefix = 'wp_';

	public array $queries = [];

	public array $deleted = [];

	public array $results = [];

	public static function install(): self {
		if ( ! defined( 'ARRAY_A' ) ) {
			define( 'ARRAY_A', 'ARRAY_A' );
		}

		$GLOBALS['wpdb'] = new self();

		return $GLOBALS['wpdb'];
	}

	public function prepare( string $query, mixed ...$args ): string {
		return vsprintf( str_replace( '%s', "'%s'", $query ), array_map( 'addslashes', $args ) );
	}

	public function query( string $query ): int {
		$this->queries[] = $query;

		return 1;
	}

	public function get_results( string $query, string $output ): array {
		$this->queries[] = $query;

		return array_shift( $this->results ) ?? [];
	}

	public function delete( string $table, array $where, array $format ): int {
		$this->deleted[] = [ $table, $where ];

		return 1;
	}

	public function get_charset_collate(): string {
		return 'DEFAULT CHARACTER SET utf8mb4';
	}
}
