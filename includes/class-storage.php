<?php
/**
 * Generated-file storage and download handling.
 *
 * @package OZD_ImageFileX
 */

namespace Ozdemag\ImageFileX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers generated images and serves protected temporary downloads.
 */
class Storage {

	/**
	 * Register a generated image in the Media Library.
	 *
	 * @param string $path Generated image path.
	 * @return int|\WP_Error
	 */
	public function register_attachment( string $path ) {
		if ( ! is_file( $path ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_missing_output', __( 'The generated file could not be found.', 'ozd-imagefilex' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$type = wp_check_filetype( wp_basename( $path ) );
		$id   = wp_insert_attachment(
			array(
				'post_mime_type' => $type['type'],
				'post_title'     => sanitize_text_field( pathinfo( wp_basename( $path ), PATHINFO_FILENAME ) ),
				'post_status'    => 'inherit',
			),
			$path,
			0,
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$metadata = wp_generate_attachment_metadata( $id, $path );
		wp_update_attachment_metadata( $id, $metadata );
		return $id;
	}

	/**
	 * Create a one-time protected download URL.
	 *
	 * @param string $path          File path.
	 * @param bool   $delete_after  Whether to delete the file after download.
	 * @param string $download_name Optional browser download name.
	 * @return string
	 */
	public function create_download( string $path, bool $delete_after, string $download_name = '' ): string {
		if ( ! is_file( $path ) ) {
			return '';
		}
		$token = wp_generate_password( 48, false, false );
		set_transient(
			'ozdemag_imagefilex_download_' . hash( 'sha256', $token ),
			array(
				'user_id'      => get_current_user_id(),
				'path'         => $path,
				'name'         => $download_name ? sanitize_file_name( $download_name ) : wp_basename( $path ),
				'delete_after' => $delete_after,
			),
			30 * MINUTE_IN_SECONDS
		);
		return add_query_arg(
			array(
				'action' => 'ozdemag_imagefilex_download',
				'token'  => $token,
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Create a protected ZIP download from generated files.
	 *
	 * @param array $paths          Generated file paths.
	 * @param bool  $delete_sources Whether to delete source files after archiving.
	 * @return string
	 */
	public function create_zip_download( array $paths, bool $delete_sources = false ): string {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return '';
		}
		$zip_path = wp_tempnam( 'ozdemag-imagefilex-toplu.zip' );
		if ( ! $zip_path ) {
			return '';
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $zip_path, \ZipArchive::OVERWRITE ) ) {
			wp_delete_file( $zip_path );
			return '';
		}
		$used_names = array();
		$added      = 0;
		foreach ( $paths as $path ) {
			if ( is_file( $path ) ) {
				$archive_name = wp_basename( $path );
				$base_name    = pathinfo( $archive_name, PATHINFO_FILENAME );
				$extension    = pathinfo( $archive_name, PATHINFO_EXTENSION );
				$suffix       = 1;
				while ( in_array( $archive_name, $used_names, true ) ) {
					$archive_name = $base_name . '-' . $suffix . ( $extension ? '.' . $extension : '' );
					++$suffix;
				}
				$used_names[] = $archive_name;
				if ( $zip->addFile( $path, $archive_name ) ) {
					++$added;
				}
			}
		}
		if ( 0 === $added || ! $zip->close() ) {
			wp_delete_file( $zip_path );
			return '';
		}
		if ( $delete_sources ) {
			foreach ( $paths as $path ) {
				wp_delete_file( $path );
			}
		}
		return $this->create_download( $zip_path, true, 'ozd-imagefilex-toplu.zip' );
	}

	/**
	 * Validate and stream a one-time download.
	 */
	public function stream_download(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The random single-use transient token authorizes this read-only download.
		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		$key   = 'ozdemag_imagefilex_download_' . hash( 'sha256', $token );
		$data  = get_transient( $key );
		delete_transient( $key );

		if ( ! is_array( $data ) || get_current_user_id() !== (int) $data['user_id'] || ! is_file( $data['path'] ) ) {
			wp_die( esc_html__( 'The download link is invalid or has expired.', 'ozd-imagefilex' ), '', array( 'response' => 403 ) );
		}

		nocache_headers();
		$type = wp_check_filetype( $data['name'] );
		header( 'Content-Type: ' . ( $type['type'] ? $type['type'] : 'application/octet-stream' ) );
		header( 'Content-Length: ' . filesize( $data['path'] ) );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $data['name'] ) . '"' );
        // phpcs:ignore -- Direct streaming is required for this protected local download response.
        readfile( $data['path'] );
		if ( ! empty( $data['delete_after'] ) ) {
			wp_delete_file( $data['path'] );
		}
		exit;
	}
}
