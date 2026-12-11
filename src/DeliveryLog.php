<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the notification attempts Emails records on an entry, one row per recipient.
 */
final class DeliveryLog {

	const DEFAULTS = [
		'email'     => '',
		'recipient' => '',
		'subject'   => '',
		'sent'      => false,
		'error'     => '',
		'date'      => '',
	];

	/**
	 * The entry's attempts, newest first.
	 */
	public static function rows( int $entry_id ): array {
		$rows = get_post_meta( $entry_id, Emails::LOG_META );
		$rows = array_filter( is_array( $rows ) ? $rows : [], 'is_array' );

		return array_reverse( array_map( self::normalise( ... ), array_values( $rows ) ) );
	}

	/**
	 * Whether the latest attempt of any notification to any of its recipients failed.
	 */
	public static function failing( int $entry_id ): bool {
		$latest = [];

		foreach ( self::rows( $entry_id ) as $row ) {
			$latest[ "{$row['email']}\n{$row['recipient']}" ] ??= $row['sent'];
		}

		return in_array( false, $latest, true );
	}

	private static function normalise( array $row ): array {
		$normalised = array_map( fn ( mixed $value ): string => is_scalar( $value ) ? (string) $value : '', array_merge( self::DEFAULTS, array_intersect_key( $row, self::DEFAULTS ) ) );

		$normalised['sent'] = ! empty( $row['sent'] );

		return $normalised;
	}
}
