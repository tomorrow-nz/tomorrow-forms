<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\Entries;
use Tomorrow\Forms\PostTypes;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Searching entries matches what was submitted: each word must be in the title or in one of the entry's field values.
 */
final class EntriesSearch {

	const HIDDEN_META = '_';

	public static function init(): void {
		add_filter( 'posts_search', [ self::class, 'search' ], 10, 2 );
	}

	public static function search( string $search, WP_Query $query ): string {
		$terms = $query->get( 'search_terms' );

		if ( '' === $search || PostTypes::ENTRY !== $query->get( 'post_type' ) || ! is_array( $terms ) || ! $terms ) {
			return $search;
		}

		return ' AND (' . implode( ' AND ', array_map( self::termClause( ... ), $terms ) ) . ') ';
	}

	/**
	 * Hidden meta (ACF's field references) and the entry's own bookkeeping are not field values.
	 */
	private static function termClause( string $term ): string {
		global $wpdb;

		$like       = '%' . $wpdb->esc_like( $term ) . '%';
		$own_meta   = implode( ', ', array_fill( 0, count( Entries::OWN_META ), '%s' ) );
		$hidden     = $wpdb->esc_like( self::HIDDEN_META ) . '%';
		$entry_meta = "SELECT 1 FROM {$wpdb->postmeta} entry_meta WHERE entry_meta.post_id = {$wpdb->posts}.ID"
			. " AND entry_meta.meta_key NOT LIKE %s AND entry_meta.meta_key NOT IN ({$own_meta}) AND entry_meta.meta_value LIKE %s";

		return $wpdb->prepare( "({$wpdb->posts}.post_title LIKE %s OR EXISTS ({$entry_meta}))", [ $like, $hidden, ...Entries::OWN_META, $like ] );
	}
}
