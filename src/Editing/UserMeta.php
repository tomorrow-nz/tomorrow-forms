<?php

namespace Tomorrow\Forms\Editing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Knows the user meta WordPress keeps roles, capabilities and logins in, which no form field may read or write.
 */
final class UserMeta {

	const SIGN_IN_KEYS = [ 'session_tokens', '_application_passwords' ];

	const ROLE_KEY = '/^(\d+_)?(capabilities|user_level)$/';

	/**
	 * ACF stores a field under its name and a reference under `_name`; either landing on a protected key counts.
	 */
	public static function isProtected( string $field_name ): bool {
		return self::isProtectedKey( $field_name ) || self::isProtectedKey( "_{$field_name}" );
	}

	/**
	 * Case and accents are folded because the database matches meta keys by its collation.
	 */
	private static function isProtectedKey( string $key ): bool {
		global $wpdb;

		$key    = strtolower( remove_accents( $key ) );
		$prefix = strtolower( (string) $wpdb->base_prefix );

		if ( in_array( $key, self::SIGN_IN_KEYS, true ) ) {
			return true;
		}

		return str_starts_with( $key, $prefix ) && 1 === preg_match( self::ROLE_KEY, substr( $key, strlen( $prefix ) ) );
	}
}
