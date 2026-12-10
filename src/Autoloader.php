<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the plugin's classes without Composer, so the plugin runs from a plain checkout.
 */
final class Autoloader {

	const PREFIX = __NAMESPACE__ . '\\';

	public static function register(): void {
		spl_autoload_register( [ self::class, 'load' ] );
	}

	public static function load( string $class ): void {
		if ( ! str_starts_with( $class, self::PREFIX ) ) {
			return;
		}

		$file = __DIR__ . '/' . str_replace( '\\', '/', substr( $class, strlen( self::PREFIX ) ) ) . '.php';

		if ( is_file( $file ) ) {
			require_once $file;
		}
	}
}
