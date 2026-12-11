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
		$used_imagick = false;
		$result = $this->process_once( $source_path, $source_name, $options, false, $used_imagick );
		// Format probes may list a codec without an installed encoder delegate.
		// Re-open the original once with GD only, and only for encoder failures.
		if ( $used_imagick && extension_loaded( 'gd' ) && is_wp_error( $result ) &&
			in_array( $result->get_error_code(), array( 'image_save_error', 'ozdemag_imagefilex_output_invalid', 'ozdemag_imagefilex_lossless_unavailable' ), true ) ) {
			$retry = $this->process_once( $source_path, $source_name, $options, true, $used_imagick );
			if ( ! is_wp_error( $retry ) ) {
				return $retry;
			}
		}
		return $result;
	}

	/**
	 * Run one conversion attempt, discarding any partial output on error.
	 *
	 * @param string $source_path Source file.
	 * @param string $source_name Original filename.
	 * @param array  $options Conversion options.
	 * @param bool   $gd_only Whether to force GD.
	 * @param bool   $used_imagick Whether Imagick was selected.
	 * @return array|\WP_Error
	 */
	private function process_once( string $source_path, string $source_name, array $options, bool $gd_only, bool &$used_imagick ) {
		$used_imagick = false;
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

		$requested_format = $options['format'] ?? 'webp';
		if ( 'original' === $requested_format ) {
			$requested_format = array_search( $info['mime'] ?? '', self::FORMATS, true );
			if ( false === $requested_format ) {
				return new \WP_Error( 'ozdemag_imagefilex_original_format', __( 'Keeping the source format is supported for JPEG, PNG, WebP, and AVIF only.', 'ozd-imagefilex' ) );
			}
		}
		$format      = isset( self::FORMATS[ $requested_format ] ) ? $requested_format : 'webp';
		$compression = $options['compression'] ?? 'standard';
		if ( ! in_array( $compression, array( 'standard', 'lossy', 'lossless' ), true ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_compression_mode', __( 'Select a valid compression mode.', 'ozd-imagefilex' ) );
		}
		if ( 'lossless' === $compression && ! in_array( $format, array( 'png', 'webp' ), true ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_lossless_format', __( 'Lossless compression is available for PNG and WebP output only. JPEG and AVIF lossless encoding is not supported by this plugin.', 'ozd-imagefilex' ) );
		}
		if ( 'lossy' === $compression && 'png' === $format ) {
			return new \WP_Error( 'ozdemag_imagefilex_lossy_png', __( 'PNG uses lossless compression. Select lossless mode or choose JPEG, WebP, or AVIF for lossy compression.', 'ozd-imagefilex' ) );
		}
		$source_size = (int) wp_filesize( $source_path );
		$width       = min( 4096, absint( $options['width'] ?? 0 ) );
		$height      = min( 4096, absint( $options['height'] ?? 0 ) );
		$quality     = max( 1, min( 100, absint( $options['quality'] ?? 90 ) ) );
		$crop        = 'crop' === ( $options['resize_mode'] ?? 'scale' );

		$temporary_path = '';
		$editor         = $this->get_editor( $source_path, $compression, self::FORMATS[ $format ], $gd_only );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}
		$used_imagick = is_a( $editor, 'WP_Image_Editor_Imagick' );
		if ( 'jpg' === $format && 'image/jpeg' !== ( $info['mime'] ?? '' ) && is_a( $editor, 'WP_Image_Editor_GD' ) ) {
			$flattened = $this->flatten_transparency( $source_path, (string) ( $info['mime'] ?? '' ), (int) ( $info[0] * $info[1] ) );
			if ( is_wp_error( $flattened ) ) {
				return $flattened;
			}
			if ( $flattened ) {
				$temporary_path = $flattened;
				$editor         = $this->get_editor( $temporary_path, $compression, self::FORMATS[ $format ], true );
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
			if ( $crop && $width && $height ) {
				// A fixed-size preset must fill the entire frame, even for smaller sources.
				$ratio       = min( $current_size['width'] / $width, $current_size['height'] / $height );
				$crop_width  = max( 1, (int) round( $width * $ratio ) );
				$crop_height = max( 1, (int) round( $height * $ratio ) );
				$left        = (int) floor( ( $current_size['width'] - $crop_width ) / 2 );
				$top         = (int) floor( ( $current_size['height'] - $crop_height ) / 2 );
				$resized     = $editor->crop( $left, $top, $crop_width, $crop_height, $width, $height );
			} else {
				// Scale remains fit-within and never upscales.
				$dimensions = image_resize_dimensions( $current_size['width'], $current_size['height'], $resize_width, $resize_height, false );
				$resized = $dimensions ? $editor->resize( $resize_width, $resize_height, false ) : true;
			}
			if ( is_wp_error( $resized ) ) {
				if ( $temporary_path ) {
					wp_delete_file( $temporary_path );
				}
				return $resized;
			}
		}

		$quality     = 'lossless' === $compression ? 100 : $quality;
		$quality_set = 'standard' === $compression ? $editor->set_quality( $quality ) : $editor->imagefilex_set_quality( $quality );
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

		// The converter's explicit format must not be remapped by thumbnail defaults.
		$output_filter = static function ( $formats, $filename ) use ( $destination, $format ) {
			if ( wp_normalize_path( (string) $filename ) === wp_normalize_path( $destination ) ) {
				unset( $formats[ self::FORMATS[ $format ] ] );
			}
			return $formats;
		};
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter; scoped to this output path.
		add_filter( 'image_editor_output_format', $output_filter, PHP_INT_MAX, 2 );
		try {
			$saved = $editor->save( $destination, self::FORMATS[ $format ] );
		} finally {
			remove_filter( 'image_editor_output_format', $output_filter, PHP_INT_MAX );
		}
		if ( $temporary_path ) {
			wp_delete_file( $temporary_path );
		}
		if ( is_wp_error( $saved ) ) {
			wp_delete_file( $destination );
			return $saved;
		}
		clearstatcache( true, $saved['path'] );
		$output_size = (int) wp_filesize( $saved['path'] );
		$output_info = $output_size ? wp_getimagesize( $saved['path'] ) : false;
		if ( ! $output_size || ! $output_info || ( $output_info['mime'] ?? '' ) !== self::FORMATS[ $format ] ) {
			wp_delete_file( $saved['path'] );
			if ( ! $output_size ) {
				$message = __( 'The image encoder produced an empty or missing output. Check the server image encoder and temporary-directory permissions. No result was kept.', 'ozd-imagefilex' );
			} elseif ( ! $output_info ) {
				$message = __( 'The generated file could not be read as an image. Check the server image encoder. No result was kept.', 'ozd-imagefilex' );
			} else {
				/* translators: 1: Requested MIME type, 2: Detected MIME type. */
				$message = sprintf( __( 'The encoder returned %2$s instead of the requested %1$s. No result was kept.', 'ozd-imagefilex' ), self::FORMATS[ $format ], (string) ( $output_info['mime'] ?? 'unknown' ) );
			}
			return new \WP_Error( 'ozdemag_imagefilex_output_invalid', $message );
		}
		if ( $crop && $width && $height && ( $width !== (int) $output_info[0] || $height !== (int) $output_info[1] ) ) {
			wp_delete_file( $saved['path'] );
			return new \WP_Error( 'ozdemag_imagefilex_output_invalid', __( 'The encoder did not produce the selected crop size. No result was kept.', 'ozd-imagefilex' ) );
		}
		if ( 'lossless' === $compression && 'webp' === $format ) {
			if ( ! $this->is_lossless_webp( $saved['path'] ) ) {
				wp_delete_file( $saved['path'] );
				return new \WP_Error( 'ozdemag_imagefilex_lossless_unavailable', __( 'The server did not produce a lossless WebP image. Choose PNG or use lossy compression.', 'ozd-imagefilex' ) );
			}
		}

		return array(
			'path'          => $saved['path'],
			'filename'      => 'download' === ( $options['output_action'] ?? 'library' ) ? sanitize_file_name( pathinfo( $source_name, PATHINFO_FILENAME ) . '-imagefilex.' . $format ) : wp_basename( $saved['path'] ),
			'width'         => (int) $output_info[0],
			'height'        => (int) $output_info[1],
			'mime'          => $saved['mime-type'],
			'source_size'   => $source_size,
			'output_size'   => $output_size,
			'saved_percent' => $source_size > 0 ? round( ( ( $source_size - $output_size ) / $source_size ) * 100, 2 ) : 0,
		);
	}

	/**
	 * Select a WordPress editor with instance-local compression support.
	 *
	 * @param string $path        Source path.
	 * @param string $compression Compression mode.
	 * @param string $output_mime Requested output MIME type.
	 * @param bool   $gd_only     Whether to force the GD backend.
	 * @return \WP_Image_Editor|\WP_Error
	 */
	private function get_editor( string $path, string $compression, string $output_mime, bool $gd_only = false ) {
		require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
		require_once ABSPATH . WPINC . '/class-wp-image-editor-gd.php';
		require_once ABSPATH . WPINC . '/class-wp-image-editor-imagick.php';
		require_once __DIR__ . '/class-image-editor-gd.php';
		require_once __DIR__ . '/class-image-editor-imagick.php';

		$filter = static function ( $editors ) use ( $compression, $output_mime, $gd_only ) {
			$result = array();
			foreach ( $editors as $editor ) {
				if ( $gd_only && 'WP_Image_Editor_GD' !== $editor ) {
					continue;
				}
				// Core's codec probes require an already-available native extension.
				if ( ! is_callable( array( $editor, 'test' ) ) || ! $editor::test() ||
					! is_callable( array( $editor, 'supports_mime_type' ) ) || ! $editor::supports_mime_type( $output_mime ) ) {
					continue;
				}
				if ( 'standard' === $compression ) {
					$result[] = 'WP_Image_Editor_GD' === $editor && in_array( $output_mime, array( 'image/avif', 'image/webp' ), true ) ? Image_Editor_GD::class : $editor;
					continue;
				}
				if ( 'WP_Image_Editor_GD' === $editor ) {
					if ( 'lossless' === $compression && 'image/webp' === $output_mime && ! defined( 'IMG_WEBP_LOSSLESS' ) ) {
						continue;
					}
					$result[] = Image_Editor_GD::class;
				} elseif ( 'WP_Image_Editor_Imagick' === $editor ) {
					if ( 'lossy' === $compression && 'image/webp' === $output_mime && ! Image_Editor_Imagick::supports_lossy_webp_quality() ) {
						continue;
					}
					$result[] = Image_Editor_Imagick::class;
				}
			}
			return $result;
		};
		add_filter( 'wp_image_editors', $filter, PHP_INT_MAX );
		try {
			$editor = wp_get_image_editor( $path, 'standard' === $compression ? array() : array( 'methods' => array( 'imagefilex_set_quality' ) ) );
		} finally {
			remove_filter( 'wp_image_editors', $filter, PHP_INT_MAX );
		}
		if ( is_wp_error( $editor ) ) {
			if ( 'standard' === $compression ) {
				return new \WP_Error( 'ozdemag_imagefilex_compression_editor', __( 'No available image editor supports the requested output format. Enable the appropriate encoder in GD or Imagick, or choose another format.', 'ozd-imagefilex' ) );
			}
			return new \WP_Error( 'ozdemag_imagefilex_compression_editor', __( 'No compatible GD or Imagick encoder is available for the selected format and compression mode. Lossless WebP with GD requires PHP 8.1 or later. Some ImageMagick builds ignore lossy WebP quality and are excluded. Enable a compatible encoder or try another format or standard conversion.', 'ozd-imagefilex' ) );
		}
		if ( 'standard' !== $compression ) {
			$editor->imagefilex_compression = $compression;
		}
		return $editor;
	}

	/**
	 * Verify the actual WebP image chunk, including VP8X files with profiles.
	 *
	 * @param string $path Validated local output path.
	 * @return bool
	 */
	private function is_lossless_webp( string $path ): bool {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A bounded local codec-header inspection; WP_Filesystem cannot seek.
		$handle = fopen( $path, 'rb' );
		if ( ! $handle ) {
			return false;
		}
		try {
			$size   = (int) wp_filesize( $path );
			$offset = 12;
			while ( $offset + 8 <= $size ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fseek -- Seeking through validated local RIFF chunks.
				if ( 0 !== fseek( $handle, $offset ) ) {
					return false;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Reading only a bounded local RIFF chunk header.
				$header = fread( $handle, 8 );
				if ( 8 !== strlen( $header ) ) {
					return false;
				}
				$chunk  = substr( $header, 0, 4 );
				$length = unpack( 'Vlength', substr( $header, 4, 4 ) )['length'];
				if ( $length <= 0 || $length > $size - $offset - 8 ) {
					return false;
				}
				if ( 'VP8L' === $chunk || 'VP8 ' === $chunk ) {
					return 'VP8L' === $chunk;
				}
				$offset += 8 + $length + ( $length % 2 );
			}
			return false;
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local inspection handle on every path.
			fclose( $handle );
		}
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
		if ( ! $canvas ) {
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $source );
			}
			return new \WP_Error( 'ozdemag_imagefilex_memory_limit', __( 'The server does not have enough memory to convert the transparent image to JPEG. Reduce the image size or enable Imagick.', 'ozd-imagefilex' ) );
		}
		$white  = imagecolorallocate( $canvas, 255, 255, 255 );
		imagefilledrectangle( $canvas, 0, 0, $width, $height, $white );
		imagealphablending( $canvas, true );
		imagecopy( $canvas, $source, 0, 0, 0, 0, $width, $height );
		if ( PHP_VERSION_ID < 80000 ) {
			imagedestroy( $source );
		}

		$temporary = Temporary_Files::create( 'png' );
		if ( is_wp_error( $temporary ) ) {
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $canvas );
			}
			return $temporary;
		}
		if ( ! $temporary || ! imagepng( $canvas, $temporary, 6 ) ) {
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $canvas );
			}
			wp_delete_file( $temporary );
			return '';
		}
		if ( PHP_VERSION_ID < 80000 ) {
			imagedestroy( $canvas );
		}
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
			return Temporary_Files::create( $format );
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
