<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The one place submitted values cross into ACF's storage, and the guard that keeps ACF's own post save out of it.
 */
final class AcfWriter {

	const SKIP_FILTER = 'acf/form-post/skip_save';

	const POSTED = 'acf';

	private static int $guarding = 0;

	/**
	 * Save a submitted field to a post, user or term. Slashed because the metadata functions ACF calls unslash.
	 */
	public static function save( array $field, int|string $object_id ): void {
		acf_update_value( wp_slash( $field['_input'] ), $object_id, $field );
	}

	/**
	 * Insert or update a post without ACF's save_post handler also saving the raw $_POST['acf'] of the request.
	 */
	public static function guarded( callable $write ): mixed {
		if ( ! has_filter( self::SKIP_FILTER, [ self::class, 'skipsAcfSave' ] ) ) {
			add_filter( self::SKIP_FILTER, [ self::class, 'skipsAcfSave' ] );
		}

		$posted = $_POST[ self::POSTED ] ?? null;

		unset( $_POST[ self::POSTED ] );

		++self::$guarding;

		try {
			return $write();
		} finally {
			--self::$guarding;

			if ( null !== $posted ) {
				$_POST[ self::POSTED ] = $posted;
			}
		}
	}

	public static function skipsAcfSave( mixed $skip ): bool {
		return $skip || self::$guarding > 0;
	}
}
