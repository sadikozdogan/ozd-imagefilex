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
	 * @param array $names          Optional user-facing names in path order.
	 * @return string
	 */
	public function create_zip_download( array $paths, bool $delete_sources = false, array $names = array() ): string {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return '';
		}
		$zip_path = Temporary_Files::create( 'zip' );
		if ( is_wp_error( $zip_path ) ) {
			return '';
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $zip_path, \ZipArchive::OVERWRITE ) ) {
			wp_delete_file( $zip_path );
			return '';
		}
		$used_names = array();
		$added      = 0;
		foreach ( $paths as $index => $path ) {
			if ( is_file( $path ) ) {
				$archive_name = isset( $names[ $index ] ) ? sanitize_file_name( $names[ $index ] ) : wp_basename( $path );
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
	 * Append at most twenty protected outputs to a user-owned batch ZIP.
	 *
	 * No client-supplied filesystem paths are accepted. A separate lock file
	 * serializes requests without keeping the ZIP itself open on Windows.
	 *
	 * @throws \RuntimeException Internally caught when a batch cannot be archived.
	 */
	public function ajax_archive(): void {
		check_ajax_referer( 'ozdemag_imagefilex_action', 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to download this file.', 'ozd-imagefilex' ) ), 403 );
		}
		$message = __( 'The ZIP could not be prepared. Individual download links remain available. Try preparing the ZIP again before the links expire.', 'ozd-imagefilex' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce checked above.
		$tokens = isset( $_POST['tokens'] ) && is_array( $_POST['tokens'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['tokens'] ) ) : array();
		$token  = isset( $_POST['archive'] ) && is_string( $_POST['archive'] ) ? sanitize_text_field( wp_unslash( $_POST['archive'] ) ) : '';
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		$finish = ! empty( $_POST['finish'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! class_exists( 'ZipArchive' ) || count( $tokens ) > 20 || ( '' === $token && ( $offset || ! $tokens ) ) ) {
			wp_send_json_error( array( 'message' => $message ) );
		}
		$token = $token ? $token : wp_generate_password( 48, false, false );
		if ( ! preg_match( '/^[A-Za-z0-9]{48}$/', $token ) ) {
			wp_send_json_error( array( 'message' => $message ) );
		}
		$key       = 'ozdemag_imagefilex_archive_' . hash( 'sha256', $token );
		$directory = Temporary_Files::directory();
		if ( is_wp_error( $directory ) ) {
			wp_send_json_error( array( 'message' => $directory->get_error_message() ) );
		}
		// Reuse at most 256 stable lock files; cleanup must never unlink a request-order lock.
		$lock_path = $directory . 'archive-' . substr( hash( 'sha256', $token ), 0, 2 ) . '.lock';
		if ( is_link( $lock_path ) ) {
			wp_send_json_error( array( 'message' => $message ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Stable local lock serializes initialization and appending, including on Windows.
		$lock = fopen( $lock_path, 'c' );
		if ( ! $lock ) {
			wp_send_json_error( array( 'message' => $message ) );
		}
		if ( ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the advisory lock handle.
			fclose( $lock );
			wp_send_json_error( array( 'message' => $message ) );
		}
		$error       = false;
		$reply       = array();
		$output_lock = false;
		try {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Refresh the private lock for scheduled temporary-file cleanup.
			touch( $lock_path );
			$state = get_transient( $key );
			if ( false === $state && 0 === $offset && $tokens ) {
				$path = Temporary_Files::create( 'zip' );
				if ( is_wp_error( $path ) ) {
					throw new \RuntimeException( $message );
				}
				$state = array(
					'user_id' => get_current_user_id(),
					'path'    => $path,
					'count'   => 0,
				);
				set_transient( $key, $state, HOUR_IN_SECONDS );
			}
			if ( ! is_array( $state ) || get_current_user_id() !== (int) $state['user_id'] || ! is_file( $state['path'] ) ) {
				throw new \RuntimeException( $message );
			}
			// Share this output lock with scheduled cleanup, separately from the request-order lock.
			$output_lock_path = $state['path'] . '.lock';
			if ( is_link( $output_lock_path ) ) {
				throw new \RuntimeException( $message );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Separate lock avoids holding the ZIP open while ZipArchive writes on Windows.
			$output_lock = fopen( $output_lock_path, 'c' );
			if ( ! $output_lock || ! flock( $output_lock, LOCK_EX | LOCK_NB ) ) {
				throw new \RuntimeException( $message );
			}
			if ( ! is_file( $state['path'] ) ) {
				throw new \RuntimeException( $message );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Refresh active file and lock ages before appending.
			touch( $state['path'] );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Keep the cleanup lock age aligned with the active archive.
			touch( $output_lock_path );
			$replay = is_array( $state ) && $tokens && isset( $state['last_offset'], $state['last_hash'] ) && $offset === $state['last_offset'] && hash_equals( $state['last_hash'], hash( 'sha256', wp_json_encode( $tokens ) ) );
			if ( $replay ) {
				$tokens = array();
				$offset = (int) $state['count'];
			}
			if ( ! is_array( $state ) || $offset !== (int) $state['count'] || ( ! empty( $state['download_url'] ) && ( ! $finish || $tokens ) ) ) {
				throw new \RuntimeException( $message );
			}
			$paths = array();
			foreach ( $tokens as $source_token ) {
				if ( ! is_string( $source_token ) ) {
					throw new \RuntimeException( $message );
				}
				$data = get_transient( 'ozdemag_imagefilex_download_' . hash( 'sha256', $source_token ) );
				if ( ! is_array( $data ) || get_current_user_id() !== (int) $data['user_id'] || ! is_file( $data['path'] ) || ! is_readable( $data['path'] ) || 'zip' === strtolower( pathinfo( $data['name'], PATHINFO_EXTENSION ) ) ) {
					throw new \RuntimeException( $message );
				}
				$paths[] = $data;
			}
			if ( $paths ) {
				$zip    = new \ZipArchive();
				$opened = $zip->open( $state['path'], 0 === $state['count'] ? \ZipArchive::OVERWRITE : 0 );
				if ( true !== $opened ) {
					throw new \RuntimeException( $message );
				}
				try {
					foreach ( $paths as $index => $data ) {
						$name = ( $offset + $index + 1 ) . '-' . sanitize_file_name( $data['name'] );
						if ( ! $zip->addFile( $data['path'], $name ) ) {
							$zip->unchangeAll();
							throw new \RuntimeException( $message );
						}
					}
				} finally {
					$closed = $zip->close();
				}
				if ( ! $closed ) {
					throw new \RuntimeException( $message );
				}
				$state['count']      += count( $paths );
				$state['last_offset'] = $offset;
				$state['last_hash']   = hash( 'sha256', wp_json_encode( $tokens ) );
			}
			if ( $finish && empty( $state['download_url'] ) ) {
				$state['download_url'] = $this->create_download( $state['path'], true, 'ozd-imagefilex-toplu.zip' );
				if ( ! $state['download_url'] ) {
					throw new \RuntimeException( $message );
				}
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Keep active archives out of age-based cleanup.
			touch( $state['path'] );
			set_transient( $key, $state, HOUR_IN_SECONDS );
			$reply = array(
				'archive'      => $token,
				'count'        => $state['count'],
				'download_url' => $state['download_url'] ?? '',
			);
		} catch ( \Throwable $exception ) {
			$error = true;
		} finally {
			if ( is_resource( $output_lock ) ) {
				flock( $output_lock, LOCK_UN );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Release the archive cleanup lock on every path.
				fclose( $output_lock );
			}
			flock( $lock, LOCK_UN );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the advisory lock handle.
			fclose( $lock );
		}
		if ( $error ) {
			wp_send_json_error( array( 'message' => $message ) );
		}
		wp_send_json_success( $reply );
	}

	/**
	 * Validate and stream a one-time download.
	 */
	public function stream_download(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The random single-use transient token authorizes this read-only download.
		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		$key   = 'ozdemag_imagefilex_download_' . hash( 'sha256', $token );
		$data  = get_transient( $key );

		if ( ! is_array( $data ) || get_current_user_id() !== (int) $data['user_id'] || ! is_file( $data['path'] ) ) {
			wp_die( esc_html__( 'The download link is invalid or has expired.', 'ozd-imagefilex' ), '', array( 'response' => 403 ) );
		}

		delete_transient( $key );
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
