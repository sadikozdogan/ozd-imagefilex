<?php
/**
 * Image conversion processor.
 *
 * @package OZD_ImageFileX
 */

namespace Ozdemag\ImageFileX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts and resizes images using the WordPress image editor API.
 */
class Image_Processor {

	private const FORMATS = array(
		'jpg'  => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
		'avif' => 'image/avif',
	);

	/**
	 * Convert an image using validated processing options.
	 *
	 * @param string $source_path Source image path.
	 * @param string $source_name Original source filename.
	 * @param array  $options     Conversion options.
	 * @return array|\WP_Error
	 */
	public function process( string $source_path, string $source_name, array $options ) {
		if ( ! is_file( $source_path ) || ! is_readable( $source_path ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_source_missing', __( 'The source image could not be read.', 'ozd-imagefilex' ) );
		}
		if ( filesize( $source_path ) > 20 * MB_IN_BYTES ) {
			return new \WP_Error( 'ozdemag_imagefilex_source_file_too_large', __( 'Each image can be up to 20 MB.', 'ozd-imagefilex' ) );
		}

		$info = wp_getimagesize( $source_path );
		if ( ! is_array( $info ) || empty( $info[0] ) || empty( $info[1] ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_invalid_image', __( 'The file is not a valid image.', 'ozd-imagefilex' ) );
		}
		if ( $info[0] > 8192 || $info[1] > 8192 || ( $info[0] * $info[1] ) > 40000000 ) {
			return new \WP_Error( 'ozdemag_imagefilex_source_too_large', __( 'The source image exceeds the safe processing limit.', 'ozd-imagefilex' ) );
		}
		if ( 'image/gif' === ( $info['mime'] ?? '' ) && $this->is_animated_gif( $source_path ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_animated_gif', __( 'Animated GIF files are not supported. Processing was stopped to avoid converting only the first frame.', 'ozd-imagefilex' ) );
		}

		$format  = isset( self::FORMATS[ $options['format'] ] ) ? $options['format'] : 'webp';
		$width   = min( 4096, absint( $options['width'] ?? 0 ) );
		$height  = min( 4096, absint( $options['height'] ?? 0 ) );
		$quality = max( 1, min( 100, absint( $options['quality'] ?? 90 ) ) );
		$crop    = 'crop' === ( $options['resize_mode'] ?? 'scale' );

		$temporary_path = '';
		$editor         = wp_get_image_editor( $source_path );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}
		if ( 'jpg' === $format && 'image/jpeg' !== ( $info['mime'] ?? '' ) && is_a( $editor, 'WP_Image_Editor_GD' ) ) {
			$flattened = $this->flatten_transparency( $source_path, (string) ( $info['mime'] ?? '' ), (int) ( $info[0] * $info[1] ) );
			if ( is_wp_error( $flattened ) ) {
				return $flattened;
			}
			if ( $flattened ) {
				$temporary_path = $flattened;
				$editor         = wp_get_image_editor( $temporary_path );
				if ( is_wp_error( $editor ) ) {
					wp_delete_file( $temporary_path );
					return $editor;
				}
			}
		}
		if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
			$rotated = $editor->maybe_exif_rotate();
			if ( is_wp_error( $rotated ) ) {
				if ( $temporary_path ) {
					wp_delete_file( $temporary_path );
				}
				return $rotated;
			}
		}

		if ( $width > 0 || $height > 0 ) {
			$current_size  = $editor->get_size();
			$target_width  = $width;
			$target_height = $height;
			if ( 0 === $width ) {
				$target_width = (int) round( $current_size['width'] * ( $height / $current_size['height'] ) );
			} elseif ( 0 === $height ) {
				$target_height = (int) round( $current_size['height'] * ( $width / $current_size['width'] ) );
			}
			if ( ( $target_width * $target_height ) > 12000000 ) {
				if ( $temporary_path ) {
					wp_delete_file( $temporary_path );
				}
				return new \WP_Error( 'ozdemag_imagefilex_target_too_large', __( 'The target image cannot exceed 12 million pixels.', 'ozd-imagefilex' ) );
			}
			$resize_width  = $width ? $width : null;
			$resize_height = $height ? $height : null;
			$resized       = $editor->resize( $resize_width, $resize_height, $crop );
			if ( is_wp_error( $resized ) ) {
				if ( $temporary_path ) {
					wp_delete_file( $temporary_path );
				}
				return $resized;
			}
		}

		$quality_set = $editor->set_quality( $quality );
		if ( is_wp_error( $quality_set ) ) {
			if ( $temporary_path ) {
				wp_delete_file( $temporary_path );
			}
			return $quality_set;
		}
		$destination = $this->destination_path( $source_name, $format, $options['output_action'] ?? 'library' );
		if ( is_wp_error( $destination ) ) {
			if ( $temporary_path ) {
				wp_delete_file( $temporary_path );
			}
			return $destination;
		}

		$saved = $editor->save( $destination, self::FORMATS[ $format ] );
		if ( $temporary_path ) {
			wp_delete_file( $temporary_path );
		}
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return array(
			'path'     => $saved['path'],
			'filename' => wp_basename( $saved['path'] ),
			'width'    => (int) $saved['width'],
			'height'   => (int) $saved['height'],
			'mime'     => $saved['mime-type'],
		);
	}

	/**
	 * Determine whether a GIF contains multiple frames.
	 *
	 * @param string $path GIF file path.
	 * @return bool
	 */
	private function is_animated_gif( string $path ): bool {
        // phpcs:ignore -- This is a validated local image path; wp_remote_get() is not applicable.
        $contents = file_get_contents( $path );
		if ( false === $contents ) {
			return false;
		}
		return preg_match_all( '/\x00\x21\xF9\x04.{4}\x00[\x2C\x21]/s', $contents ) > 1;
	}

	/**
	 * Flatten a transparent image onto a white background.
	 *
	 * @param string $path   Source image path.
	 * @param string $mime   Source MIME type.
	 * @param int    $pixels Source pixel count.
	 * @return string|\WP_Error
	 */
	private function flatten_transparency( string $path, string $mime, int $pixels ) {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			return '';
		}

		$memory_limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		$estimated    = ( $pixels * 10 ) + ( 20 * MB_IN_BYTES );
		if ( $memory_limit > 0 && ( memory_get_usage( true ) + $estimated ) > $memory_limit ) {
			return new \WP_Error( 'ozdemag_imagefilex_memory_limit', __( 'The server does not have enough memory to convert the transparent image to JPEG. Reduce the image size or enable Imagick.', 'ozd-imagefilex' ) );
		}

		$loaders = array(
			'image/png'  => 'imagecreatefrompng',
			'image/webp' => 'imagecreatefromwebp',
			'image/gif'  => 'imagecreatefromgif',
			'image/avif' => 'imagecreatefromavif',
		);
		$loader  = $loaders[ $mime ] ?? '';
		if ( ! $loader || ! function_exists( $loader ) ) {
			return '';
		}

		$source = $loader( $path );
		if ( ! $source ) {
			return '';
		}
		$width  = imagesx( $source );
		$height = imagesy( $source );
		$canvas = imagecreatetruecolor( $width, $height );
		$white  = imagecolorallocate( $canvas, 255, 255, 255 );
		imagefilledrectangle( $canvas, 0, 0, $width, $height, $white );
		imagealphablending( $canvas, true );
		imagecopy( $canvas, $source, 0, 0, 0, 0, $width, $height );
		imagedestroy( $source );

		$temporary = wp_tempnam( 'ozdemag-imagefilex-flat.png' );
		if ( ! $temporary || ! imagepng( $canvas, $temporary, 6 ) ) {
			imagedestroy( $canvas );
			return '';
		}
		imagedestroy( $canvas );
		return $temporary;
	}

	/**
	 * Build a unique output path.
	 *
	 * @param string $source_name  Original filename.
	 * @param string $format       Output format.
	 * @param string $output_action Requested result action.
	 * @return string|\WP_Error
	 */
	private function destination_path( string $source_name, string $format, string $output_action ) {
		if ( 'download' === $output_action ) {
			$directory = get_temp_dir();
			$base      = sanitize_file_name( pathinfo( $source_name, PATHINFO_FILENAME ) );
			$base      = $base ? $base : 'imagefilex';
			$filename  = wp_unique_filename( $directory, 'ozdemag-imagefilex-' . $base . '.' . $format );
			return trailingslashit( $directory ) . $filename;
		}
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_upload_dir', $uploads['error'] );
		}

		$base = sanitize_file_name( pathinfo( $source_name, PATHINFO_FILENAME ) );
		if ( '' === $base ) {
			$base = 'imagefilex';
		}
		$filename = wp_unique_filename( $uploads['path'], $base . '-imagefilex.' . $format );
		return trailingslashit( $uploads['path'] ) . $filename;
	}
}
