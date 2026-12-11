<?php

namespace Tomorrow\Forms\Retention;

use Tomorrow\Forms\Entries;
use Tomorrow\Forms\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the entries older than their form's retention period.
 */
final class ExpiredEntries {

	const NO_FORM = '';

	const SECONDS_PER_DAY = 86400;

	const DATE_FORMAT = 'Y-m-d H:i:s';

	const DATE_COLUMN = 'post_date_gmt';

	const UNDATED = '1970-01-01';

	const STATUSES = [ 'any', 'trash' ];

	const ALL = -1;

	/**
	 * Up to $limit expired entry IDs, oldest first within each form, keyed to their form key.
	 */
	public static function find( int $limit ): array {
		$found = [];

		foreach ( self::periods() as $form_key => $days ) {
			$remaining = $limit - count( $found );

			if ( $remaining < 1 ) {
				break;
			}

			foreach ( get_posts( self::args( $form_key, $days, $remaining ) ) as $entry_id ) {
				$found[ (int) $entry_id ] = $form_key;
			}
		}

		return $found;
	}

	public static function count(): int {
		$count = 0;

		foreach ( self::periods() as $form_key => $days ) {
			$count += count( get_posts( self::args( $form_key, $days, self::ALL ) ) );
		}

		return $count;
	}

	/**
	 * The query for a form's entries saved before the cut-off, by the GMT date so time zone changes cannot shift it.
	 */
	public static function args( string $form_key, int $days, int $limit ): array {
		return [
			'post_type'              => PostTypes::ENTRY,
			'post_status'            => self::STATUSES,
			'posts_per_page'         => $limit,
			'fields'                 => 'ids',
			'orderby'                => 'date',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'suppress_filters'       => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'date_query'             => [
				'column' => self::DATE_COLUMN,
				[
					'before' => self::cutoff( $days ),
					'after'  => self::UNDATED,
				],
			],
			'meta_query'             => self::formClause( $form_key ),
		];
	}

	/**
	 * Each form key entries are saved under with a period to keep them for, skipping those kept forever.
	 */
	private static function periods(): array {
		$periods = [];

		foreach ( self::formKeys() as $form_key ) {
			$periods[ $form_key ] = Period::forKey( $form_key );
		}

		return array_filter( $periods );
	}

	private static function formKeys(): array {
		global $wpdb;

		$keys = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT meta.meta_value FROM {$wpdb->postmeta} meta
			INNER JOIN {$wpdb->posts} posts ON posts.ID = meta.post_id
			WHERE posts.post_type = %s AND meta.meta_key = %s",
			PostTypes::ENTRY,
			Entries::FORM_META
		) );

		return array_values( array_unique( [ ...array_map( 'strval', (array) $keys ), self::NO_FORM ] ) );
	}

	/**
	 * Entries added by hand may have no form at all, and follow the site setting like those of a deleted form.
	 */
	private static function formClause( string $form_key ): array {
		if ( self::NO_FORM !== $form_key ) {
			return [
				[
					'key'   => Entries::FORM_META,
					'value' => $form_key,
				],
			];
		}

		return [
			'relation' => 'OR',
			[
				'key'     => Entries::FORM_META,
				'compare' => 'NOT EXISTS',
			],
			[
				'key'   => Entries::FORM_META,
				'value' => self::NO_FORM,
			],
		];
	}

	private static function cutoff( int $days ): string {
		return gmdate( self::DATE_FORMAT, time() - $days * self::SECONDS_PER_DAY );
	}
}
