<?php
/**
 * Regenerate registered thumbnail sizes without replacing original files.
 *
 * @package OZD_ImageFileX
 */

namespace Ozdemag\ImageFileX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates new size files and updates the existing attachment's size metadata.
 */
class Thumbnail_Regenerator {

	/**
	 * Rebuild selected registered sizes for a single attachment.
	 *
	 * @param int    $id        Attachment ID.
	 * @param string $mode      Missing/incorrect sizes or all sizes.
	 * @param array  $requested Registered size names.
	 * @return array|\WP_Error
	 */
	public function process( int $id, string $mode, array $requested ) {
		if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $id ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_permission', __( 'You do not have permission to edit this image.', 'ozd-imagefilex' ) );
		}
		if ( ! wp_attachment_is_image( $id ) || ! in_array( $mode, array( 'missing', 'all' ), true ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_regenerate_input', __( 'Select a valid image and regeneration mode.', 'ozd-imagefilex' ) );
		}
		$file    = get_attached_file( $id );
		$uploads = wp_upload_dir();
		$real    = $file ? realpath( $file ) : false;
		$base    = realpath( $uploads['basedir'] );
		if ( ! $real || ! $base || 0 !== strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $base ) ) ) || ! is_readable( $real ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_regenerate_source', __( 'A readable local source image inside the uploads directory is required.', 'ozd-imagefilex' ) );
		}
		// The current attachment may contain WordPress crops/rotations. Using
		// original_image would undo edits and omit the edit hash from srcset files.
		$source = $real;
		$info   = wp_getimagesize( $source );
		if ( ! $info || $info[0] > 8192 || $info[1] > 8192 || $info[0] * $info[1] > 40000000 || wp_filesize( $source ) > 20 * MB_IN_BYTES ) {
			return new \WP_Error( 'ozdemag_imagefilex_regenerate_limit', __( 'The source is invalid or exceeds the processing limits (20 MB, 8192 pixels per side, 40 million pixels).', 'ozd-imagefilex' ) );
		}
		if ( 'image/gif' === ( $info['mime'] ?? '' ) || 'image/svg+xml' === ( $info['mime'] ?? '' ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_regenerate_format', __( 'GIF and SVG thumbnail regeneration is not supported by this tool.', 'ozd-imagefilex' ) );
		}
		$metadata = wp_get_attachment_metadata( $id );
		if ( ! is_array( $metadata ) || empty( $metadata['file'] ) ) {
			$main_info = wp_getimagesize( $real );
			$metadata  = array(
				'file'   => _wp_relative_upload_path( $real ),
				'width'  => (int) $main_info[0],
				'height' => (int) $main_info[1],
				'sizes'  => array(),
			);
		}
		// Reuse the WordPress core filter so registered-size exclusions remain respected.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- This hook is defined by WordPress core.
		$sizes = apply_filters( 'intermediate_image_sizes_advanced', wp_get_registered_image_subsizes(), $metadata, $id );
		$sizes = array_intersect_key( $sizes, array_flip( $requested ) );
		if ( ! $sizes ) {
			return new \WP_Error( 'ozdemag_imagefilex_regenerate_sizes', __( 'No selected image size is currently registered and enabled for this attachment.', 'ozd-imagefilex' ) );
		}
		$result = array(
			'created' => 0,
			'skipped' => 0,
			'errors'  => array(),
		);
		foreach ( $sizes as $name => $size ) {
			try {
				$generated = $this->generate_size( $id, $source, dirname( $real ), $name, $size, $mode );
				if ( is_wp_error( $generated ) ) {
					$result['errors'][] = $name . ': ' . $generated->get_error_message();
				} elseif ( false === $generated ) {
					++$result['skipped'];
				} else {
					$latest                   = wp_get_attachment_metadata( $id );
					$latest                   = is_array( $latest ) && ! empty( $latest['file'] ) ? $latest : $metadata;
					$latest['sizes'][ $name ] = $generated['metadata'];
					wp_update_attachment_metadata( $id, $latest );
					$stored = wp_get_attachment_metadata( $id );
					if ( ( $stored['sizes'][ $name ]['file'] ?? '' ) !== $generated['metadata']['file'] ) {
						wp_delete_file( $generated['path'] );
						$result['errors'][] = $name . ': ' . __( 'The new thumbnail metadata could not be saved.', 'ozd-imagefilex' );
					} else {
						$metadata = $stored;
						++$result['created'];
					}
				}
			} catch ( \Throwable $exception ) {
				$result['errors'][] = $name . ': ' . __( 'The server could not generate this image size.', 'ozd-imagefilex' );
			}
		}
		$result['success'] = empty( $result['errors'] );
		/* translators: 1: Created thumbnail count, 2: Skipped thumbnail count. */
		$result['message'] = sprintf( __( 'Created: %1$d. Skipped: %2$d.', 'ozd-imagefilex' ), $result['created'], $result['skipped'] );
		if ( $result['errors'] ) {
			$result['message'] .= ' ' . implode( ' ', $result['errors'] );
		}
		return $result;
	}

	/**
	 * Generate a uniquely named sub-size with the standard WordPress editor.
	 *
	 * @param int    $id        Attachment ID.
	 * @param string $source    Source image path.
	 * @param string $directory Output directory.
	 * @param string $name      Registered size name.
	 * @param array  $size      Registered dimensions and crop rules.
	 * @param string $mode      Regeneration mode.
	 * @return array|false|\WP_Error
	 */
	private function generate_size( int $id, string $source, string $directory, string $name, array $size, string $mode ) {
		$editor = wp_get_image_editor( $source );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}
		$rotated = $editor->maybe_exif_rotate();
		if ( is_wp_error( $rotated ) ) {
			return $rotated;
		}
		$current    = $editor->get_size();
		$dimensions = image_resize_dimensions( $current['width'], $current['height'], $size['width'], $size['height'], $size['crop'] );
		if ( ! $dimensions ) {
			return false;
		}
		if ( $dimensions[4] * $dimensions[5] > 12000000 ) {
			return new \WP_Error( 'ozdemag_imagefilex_regenerate_target', __( 'The target image cannot exceed 12 million pixels.', 'ozd-imagefilex' ) );
		}
		$existing = wp_get_attachment_metadata( $id );
		$entry    = $existing['sizes'][ $name ] ?? array();
		if ( 'missing' === $mode && ! empty( $entry['file'] ) && wp_basename( $entry['file'] ) === $entry['file'] ) {
			$old_path = trailingslashit( $directory ) . $entry['file'];
			$old_info = is_file( $old_path ) ? wp_getimagesize( $old_path ) : false;
			if ( $old_info && (int) $old_info[0] === $dimensions[4] && (int) $old_info[1] === $dimensions[5] ) {
				return false;
			}
		}
		$resized = $editor->resize( $size['width'], $size['height'], $size['crop'] );
		if ( is_wp_error( $resized ) ) {
			return $resized;
		}
		$suffix      = 'imagefilex-' . sanitize_key( $name ) . '-' . wp_generate_password( 12, false, false );
		$destination = $editor->generate_filename( $suffix, $directory );
		$saved       = $editor->save( $destination );
		if ( is_wp_error( $saved ) ) {
			wp_delete_file( $destination );
			return $saved;
		}
		clearstatcache( true, $saved['path'] );
		$verified = wp_filesize( $saved['path'] ) ? wp_getimagesize( $saved['path'] ) : false;
		if ( ! $verified || $verified[0] !== $dimensions[4] || $verified[1] !== $dimensions[5] ) {
			wp_delete_file( $saved['path'] );
			return new \WP_Error( 'ozdemag_imagefilex_regenerate_output', __( 'The new thumbnail could not be verified.', 'ozd-imagefilex' ) );
		}
		return array(
			'path'     => $saved['path'],
			'metadata' => array(
				'file'      => wp_basename( $saved['path'] ),
				'width'     => (int) $verified[0],
				'height'    => (int) $verified[1],
				'mime-type' => $verified['mime'],
				'filesize'  => (int) wp_filesize( $saved['path'] ),
			),
		);
	}
}
