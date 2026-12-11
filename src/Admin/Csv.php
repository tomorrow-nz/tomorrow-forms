<?php

namespace Tomorrow\Forms\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes UTF-8 CSV that spreadsheets open as text: a cell a spreadsheet would read as a formula is quoted first.
 */
final class Csv {

	const BOM = "\xEF\xBB\xBF";

	const FORMULA_STARTS = [ '=', '+', '-', '@', "\t", "\r" ];

	const FORMULA_GUARD = "'";

	const IGNORED_LEAD = " \n\0\x0B";

	const EOL = "\r\n";

	public static function start( $stream ): void {
		fwrite( $stream, self::BOM );
	}

	public static function write( $stream, array $cells ): void {
		fputcsv( $stream, array_map( self::cell( ... ), $cells ), ',', '"', '', self::EOL );
	}

	public static function cell( mixed $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';

		$first = ltrim( $value, self::IGNORED_LEAD )[0] ?? '';

		if ( ! in_array( $first, self::FORMULA_STARTS, true ) && ! in_array( $value[0] ?? '', self::FORMULA_STARTS, true ) ) {
			return $value;
		}

		return self::FORMULA_GUARD . $value;
	}
}
