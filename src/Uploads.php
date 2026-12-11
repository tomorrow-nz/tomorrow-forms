<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks visitor uploads against their file field and moves them into the media library.
 */
final class Uploads {

	const SCRIPTABLE_EXTENSIONS = [ 'svg', 'svgz', 'htm', 'html', 'xml' ];

	const TOO_LARGE_ERRORS = [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ];

	/**
	 * Pick the posted files that belong to the given file fields out of $_FILES['acf'], keyed by field key,
	 * or by input name for a file field inside a group.
	 */
	public static function collect( array $fields, array $files ): array {
		$uploads = [];

		foreach ( $fields as $field ) {
			$upload = self::isFileField( $field ) ? self::posted( $files, [ $field['key'] ] ) : null;

			if ( null !== $upload ) {
				$uploads[ $field['key'] ] = $upload;
			}

			$uploads += self::nested( $field, $files, [ $field['key'] ] );
		}

		return $uploads;
	}

	/**
	 * The reason an upload cannot be accepted for its field, or null when it can.
	 */
	public static function check( array $field, array $upload ): ?string {
		if ( in_array( $upload['error'], self::TOO_LARGE_ERRORS, true ) ) {
			return __( 'The file is too large.', 'tomorrow-forms' );
		}

		if ( UPLOAD_ERR_OK !== $upload['error'] || ! is_uploaded_file( $upload['tmp_name'] ) ) {
			return __( 'The file could not be uploaded. Please try again.', 'tomorrow-forms' );
		}

		return self::violation( $field, $upload['tmp_name'], $upload['name'] );
	}

	/**
	 * Test a file on disk against the field's size and type limits and WordPress's allowed types.
	 */
	public static function violation( array $field, string $path, string $name ): ?string {
		return self::sizeViolation( $field, (int) filesize( $path ) ) ?? self::typeViolation( $field, $path, $name ) ?? self::imageViolation( $field, $path );
	}

	/**
	 * Store an accepted upload as an attachment and return its ID, or null when WordPress refuses it.
	 */
	public static function store( array $upload ): ?int {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$file = [
			'name'     => sanitize_file_name( $upload['name'] ),
			'tmp_name' => $upload['tmp_name'],
		];

		$attachment_id = media_handle_sideload( $file, 0 );

		if ( is_wp_error( $attachment_id ) ) {
			error_log( 'Tomorrow Forms: upload not stored: ' . $attachment_id->get_error_message() );

			return null;
		}

		return (int) $attachment_id;
	}

	public static function discard( array $attachment_ids ): void {
		foreach ( $attachment_ids as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}
	}

	private static function isFileField( array $field ): bool {
		return FieldType::isUpload( $field['type'] ?? '' );
	}

	private static function nested( array $group, array $files, array $path ): array {
		$uploads = [];

		if ( FieldType::Group->value !== ( $group['type'] ?? '' ) ) {
			return $uploads;
		}

		foreach ( Groups::subFields( $group ) as $field ) {
			$here   = [ ...$path, $field['key'] ];
			$upload = self::isFileField( $field ) ? self::posted( $files, $here ) : null;

			if ( null !== $upload ) {
				$uploads[ Nested::inputName( $field ) ] = $upload;
			}

			$uploads += self::nested( $field, $files, $here );
		}

		return $uploads;
	}

	private static function posted( array $files, array $keys ): ?array {
		$name  = self::dig( $files['name'] ?? null, $keys );
		$path  = self::dig( $files['tmp_name'] ?? null, $keys );
		$error = self::dig( $files['error'] ?? null, $keys ) ?? UPLOAD_ERR_NO_FILE;

		if ( ! is_string( $name ) || ! is_string( $path ) || UPLOAD_ERR_NO_FILE === (int) $error ) {
			return null;
		}

		return [
			'name'     => $name,
			'tmp_name' => $path,
			'error'    => (int) $error,
		];
	}

	private static function dig( mixed $value, array $keys ): mixed {
		foreach ( $keys as $key ) {
			$value = is_array( $value ) ? $value[ $key ] ?? null : null;
		}

		return $value;
	}

	private static function sizeViolation( array $field, int $bytes ): ?string {
		$min = $field['min_size'] ?? 0;
		$max = $field['max_size'] ?? 0;

		if ( $min && $bytes < acf_get_filesize( $min ) ) {
			return sprintf( __( 'File size must be at least %s.', 'tomorrow-forms' ), acf_format_filesize( $min ) );
		}

		if ( $max && $bytes > acf_get_filesize( $max ) ) {
			return sprintf( __( 'File size must not exceed %s.', 'tomorrow-forms' ), acf_format_filesize( $max ) );
		}

		return null;
	}

	private static function typeViolation( array $field, string $path, string $name ): ?string {
		$detected  = wp_check_filetype_and_ext( $path, $name );
		$extension = strtolower( (string) ( $detected['ext'] ?: '' ) );

		if ( ! $extension || ! $detected['type'] || in_array( $extension, self::SCRIPTABLE_EXTENSIONS, true ) ) {
			return __( 'This file type is not allowed.', 'tomorrow-forms' );
		}

		$allowed = self::allowedExtensions( $field );

		if ( $allowed && ! in_array( $extension, $allowed, true ) ) {
			return sprintf( __( 'File type must be %s.', 'tomorrow-forms' ), implode( ', ', $allowed ) );
		}

		return null;
	}

	/**
	 * An image field takes only images, held to the pixel limits set on the field.
	 */
	private static function imageViolation( array $field, string $path ): ?string {
		if ( FieldType::Image->value !== ( $field['type'] ?? '' ) ) {
			return null;
		}

		$size = wp_getimagesize( $path );

		if ( ! $size ) {
			return __( 'Please choose an image.', 'tomorrow-forms' );
		}

		return self::dimensionViolation( __( 'width', 'tomorrow-forms' ), (int) $size[0], $field['min_width'] ?? 0, $field['max_width'] ?? 0 )
			?? self::dimensionViolation( __( 'height', 'tomorrow-forms' ), (int) $size[1], $field['min_height'] ?? 0, $field['max_height'] ?? 0 );
	}

	private static function dimensionViolation( string $side, int $pixels, mixed $min, mixed $max ): ?string {
		if ( $min && $pixels < (int) $min ) {
			return sprintf( __( 'Image %1$s must be at least %2$dpx.', 'tomorrow-forms' ), $side, (int) $min );
		}

		if ( $max && $pixels > (int) $max ) {
			return sprintf( __( 'Image %1$s must not exceed %2$dpx.', 'tomorrow-forms' ), $side, (int) $max );
		}

		return null;
	}

	private static function allowedExtensions( array $field ): array {
		$listed = str_replace( [ ' ', '.' ], '', strtolower( (string) ( $field['mime_types'] ?? '' ) ) );

		return array_values( array_filter( explode( ',', $listed ) ) );
	}
}
