<?php

namespace Tomorrow\Forms\Retention;

use Tomorrow\Forms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The files a submission uploaded, recorded on its entry so they can be deleted with it when nothing else uses them.
 */
final class EntryFiles {

	const META = '_tomorrow_forms_uploads';

	const ATTACHMENT = 'attachment';

	const UNATTACHED = 0;

	const FILE_META = '_wp_attached_file';

	/**
	 * Record the attachments this request's submission stored on the entry it created.
	 */
	public static function record( mixed $entry_id ): void {
		$submission = Forms::submission();

		if ( ! $submission?->uploads || $submission->entryId !== (int) $entry_id ) {
			return;
		}

		update_post_meta( (int) $entry_id, self::META, array_values( array_map( 'intval', $submission->uploads ) ) );
	}

	/**
	 * The attachments safe to delete with each entry, keyed by entry ID.
	 */
	public static function deletable( array $entry_ids ): array {
		$owners = [];

		foreach ( $entry_ids as $entry_id ) {
			foreach ( self::recorded( (int) $entry_id ) as $attachment_id ) {
				$owners[ $attachment_id ] = (int) $entry_id;
			}
		}

		$owners = array_filter( $owners, self::isOwnedBy( ... ), ARRAY_FILTER_USE_BOTH );

		if ( ! $owners ) {
			return [];
		}

		$shared    = self::referenced( array_keys( $owners ), [ ...array_map( 'intval', $entry_ids ), ...array_keys( $owners ) ] );
		$deletable = [];

		foreach ( array_diff_key( $owners, array_flip( $shared ) ) as $attachment_id => $entry_id ) {
			$deletable[ $entry_id ][] = $attachment_id;
		}

		return $deletable;
	}

	private static function recorded( int $entry_id ): array {
		$recorded = get_post_meta( $entry_id, self::META, true );

		return is_array( $recorded ) ? array_filter( array_map( 'intval', $recorded ) ) : [];
	}

	/**
	 * Uploads are stored unattached, so one attached to another post has been taken into use there.
	 */
	private static function isOwnedBy( int $entry_id, int $attachment_id ): bool {
		$attachment = get_post( $attachment_id );

		if ( ! $attachment || self::ATTACHMENT !== $attachment->post_type ) {
			return false;
		}

		return in_array( (int) $attachment->post_parent, [ self::UNATTACHED, $entry_id ], true );
	}

	/**
	 * Attachments any post, user or term meta holds as its value or in a serialized list (as a string or a number), such as a featured image or a field the editing feature copied.
	 */
	private static function referenced( array $attachment_ids, array $ignored_posts ): array {
		global $wpdb;

		$values = [
			...self::metaValues( 'postmeta', $attachment_ids, 'post_id', $ignored_posts ),
			...self::metaValues( 'usermeta', $attachment_ids ),
			...self::metaValues( 'termmeta', $attachment_ids ),
		];
		$placed = array_filter( $attachment_ids, self::isInContent( ... ) );

		// A lookup that failed proves nothing, so every file is kept.
		if ( '' !== (string) ( $wpdb->last_error ?? '' ) ) {
			return $attachment_ids;
		}

		return array_values( array_filter( $attachment_ids, fn( int $attachment_id ): bool => in_array( $attachment_id, $placed, true ) || self::isIn( $attachment_id, $values ) ) );
	}

	/**
	 * Whether any post's content shows the file, by its image class or its path, as a block or the editor inserts it.
	 */
	private static function isInContent( int $attachment_id ): bool {
		global $wpdb;

		$file     = (string) get_post_meta( $attachment_id, self::FILE_META, true );
		$patterns = array_filter( [ "wp-image-{$attachment_id}", '' === $file ? '' : preg_replace( '/\.[^.\/]+$/', '', $file ) ] );
		$likes    = implode( ' OR ', array_fill( 0, count( $patterns ), 'post_content LIKE %s' ) );

		return (bool) $wpdb->get_col( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN (%s, %s) AND ( {$likes} ) LIMIT 1",
			self::ATTACHMENT,
			'revision',
			...array_map( fn( string $pattern ): string => '%' . $wpdb->esc_like( $pattern ) . '%', array_values( $patterns ) )
		) );
	}

	private static function metaValues( string $table, array $attachment_ids, string $owner_column = '', array $ignored = [] ): array {
		global $wpdb;

		$exact  = implode( ', ', array_fill( 0, count( $attachment_ids ), '%s' ) );
		$listed = implode( ' OR ', array_fill( 0, 2 * count( $attachment_ids ), 'meta_value LIKE %s' ) );
		$skip   = $ignored ? "{$owner_column} NOT IN (" . implode( ', ', array_fill( 0, count( $ignored ), '%d' ) ) . ') AND ' : '';
		$quoted = array_map( fn( int $attachment_id ): string => '%' . $wpdb->esc_like( "\"{$attachment_id}\"" ) . '%', $attachment_ids );
		$whole  = array_map( fn( int $attachment_id ): string => '%' . $wpdb->esc_like( "i:{$attachment_id};" ) . '%', $attachment_ids );

		return (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT meta_value FROM {$wpdb->$table} WHERE {$skip}( meta_value IN ({$exact}) OR {$listed} )",
			...$ignored,
			...array_map( 'strval', $attachment_ids ),
			...$quoted,
			...$whole
		) );
	}

	private static function isIn( int $attachment_id, array $values ): bool {
		return array_any(
			$values,
			fn( mixed $value ): bool => (string) $attachment_id === (string) $value
				|| str_contains( (string) $value, "\"{$attachment_id}\"" )
				|| str_contains( (string) $value, "i:{$attachment_id};" )
		);
	}
}
