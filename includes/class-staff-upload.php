<?php
/**
 * Validate and read a request's temporary upload without storing it in WordPress.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Staff_Upload {
	public const IMPORT_LIMIT = 5 * MB_IN_BYTES;
	public const IMAGE_LIMIT  = 10 * MB_IN_BYTES;

	private const IMPORT_TYPES = [
		'csv'  => 'text/csv',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
	];
	private const IMAGE_TYPES = [
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
		'gif'  => 'image/gif',
	];

	public static function read( bool $image, ?int $maximum = null ): array|WP_Error {
		$limit = self::limit( $image, $maximum );
		$types = $image ? self::IMAGE_TYPES : self::IMPORT_TYPES;
		// Staff verified the WordPress nonce before dispatching to an upload handler.
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate PHP upload metadata below. Sanitizing a server-generated upload path would change it.
		$file = isset( $_FILES['upload'] ) && is_array( $_FILES['upload'] ) ? $_FILES['upload'] : [];
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
		if ( in_array( $error, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) ) {
			return self::too_large( $limit );
		}
		if ( UPLOAD_ERR_OK !== $error || ! is_string( $file['tmp_name'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] ) || ! is_string( $file['name'] ?? null ) ) {
			return new WP_Error( 'rentalbench_upload_missing', __( 'Choose a file and try uploading it again.', 'rentalbench' ) );
		}
		$name = sanitize_file_name( $file['name'] );
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! isset( $types[ $ext ] ) || preg_match( '/[\x00-\x1f\x7f"\\\\]/', $name ) ) {
			return self::invalid_type( $image );
		}
		$path = $file['tmp_name'];
		if ( ! is_int( $file['size'] ?? null ) || $file['size'] < 1 ) {
			return new WP_Error( 'rentalbench_upload_empty', __( 'The selected file is empty.', 'rentalbench' ) );
		}
		if ( $file['size'] > $limit ) {
			return self::too_large( $limit );
		}
		if ( $image && wp_get_image_mime( $path ) !== $types[ $ext ] ) {
			return self::invalid_type( true );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only PHP's verified temporary upload, with a byte limit.
		$content = file_get_contents( $path, false, null, 0, $limit + 1 );
		if ( ! is_string( $content ) || strlen( $content ) !== $file['size'] ) {
			return new WP_Error( 'rentalbench_upload_incomplete', __( 'WordPress could not read the complete upload.', 'rentalbench' ) );
		}
		return [ 'name' => $name, 'type' => $types[ $ext ], 'content' => $content ];
	}

	public static function limit( bool $image, ?int $maximum = null ): int {
		return min( wp_max_upload_size(), $maximum ?? ( $image ? self::IMAGE_LIMIT : self::IMPORT_LIMIT ) );
	}

	private static function invalid_type( bool $image ): WP_Error {
		$message = $image
			? __( 'Choose a JPG, PNG, WebP, or GIF image.', 'rentalbench' )
			: __( 'Choose a CSV or XLSX file.', 'rentalbench' );
		return new WP_Error( 'rentalbench_upload_type', $message );
	}

	private static function too_large( int $limit ): WP_Error {
		/* translators: %s is the maximum upload size. */
		return new WP_Error( 'rentalbench_upload_size', sprintf( __( 'Choose a file under %s.', 'rentalbench' ), size_format( $limit ) ) );
	}
}
