<?php
/**
 * Text-to-image processor.
 *
 * @package OZD_ImageFileX
 */

namespace Ozdemag\ImageFileX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates images from text with GD or Imagick.
 */
final class Text_Image_Processor {

	/**
	 * Create an image from validated options.
	 *
	 * @param array $options Raw request options.
	 * @return array|\WP_Error
	 */
	public function process( array $options ) {
		$config = $this->validate_options( $options );
		if ( is_wp_error( $config ) ) {
			return $config;
		}

		if ( $this->gd_available() && $this->gd_supports_format( $config['format'] ) ) {
			return $this->process_with_gd( $config );
		}
		if ( $this->imagick_available() ) {
			return $this->process_with_imagick( $config );
		}

		return new \WP_Error(
			'ozdemag_imagefilex_image_library_missing',
			__( 'GD with FreeType or Imagick must be available on the server to create images from text.', 'ozd-imagefilex' )
		);
	}

	/**
	 * Validate and normalize text-image options.
	 *
	 * @param array $options Raw options.
	 * @return array|\WP_Error
	 */
	private function validate_options( array $options ) {
		$text          = sanitize_textarea_field( $options['text'] ?? '' );
		$text_length   = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
		$width         = absint( $options['width'] ?? 1200 );
		$height        = absint( $options['height'] ?? 630 );
		$font_size     = absint( $options['font_size'] ?? 48 );
		$padding       = absint( $options['padding'] ?? 60 );
		$line_height   = absint( $options['line_height'] ?? 135 );
		$quality       = absint( $options['quality'] ?? 90 );
		$format        = sanitize_key( $options['format'] ?? 'png' );
		$output_action = sanitize_key( $options['output_action'] ?? 'library' );
		$family        = sanitize_key( $options['font_family'] ?? 'dejavu' );
		$weight        = sanitize_key( $options['font_weight'] ?? 'regular' );
		$align         = sanitize_key( $options['align'] ?? 'center' );
		$vertical      = sanitize_key( $options['vertical_align'] ?? 'center' );
		$background    = $this->sanitize_color( $options['background'] ?? '#ffffff' );
		$foreground    = $this->sanitize_color( $options['foreground'] ?? '#111827' );

		if ( '' === trim( $text ) || $text_length > 3000 ) {
			return new \WP_Error( 'ozdemag_imagefilex_invalid_text', __( 'Text must be between 1 and 3,000 characters.', 'ozd-imagefilex' ) );
		}
		if ( $width < 320 || $width > 2048 || $height < 320 || $height > 2048 || ( $width * $height ) > 4194304 ) {
			return new \WP_Error( 'ozdemag_imagefilex_invalid_canvas', __( 'Image dimensions must be between 320 and 2,048 pixels and cannot exceed 4,194,304 pixels in total.', 'ozd-imagefilex' ) );
		}
		if ( $font_size < 12 || $font_size > 240 ) {
			return new \WP_Error( 'ozdemag_imagefilex_invalid_font_size', __( 'Font size must be between 12 and 240 pixels.', 'ozd-imagefilex' ) );
		}
		if ( $padding > 400 || ( $padding * 2 ) >= $width || ( $padding * 2 ) >= $height ) {
			return new \WP_Error( 'ozdemag_imagefilex_invalid_padding', __( 'The padding value is not suitable for the image dimensions.', 'ozd-imagefilex' ) );
		}
		if ( $line_height < 100 || $line_height > 250 ) {
			return new \WP_Error( 'ozdemag_imagefilex_invalid_line_height', __( 'Line height must be between 100% and 250%.', 'ozd-imagefilex' ) );
		}
		if ( ! in_array( $format, array( 'png', 'jpg', 'webp', 'avif' ), true ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_invalid_format', __( 'An invalid output format was selected.', 'ozd-imagefilex' ) );
		}
		if ( ! in_array( $output_action, array( 'library', 'download', 'both' ), true ) ) {
			$output_action = 'library';
		}
		if ( ! in_array( $align, array( 'left', 'center', 'right' ), true ) ) {
			$align = 'center';
		}
		if ( ! in_array( $vertical, array( 'top', 'center', 'bottom' ), true ) ) {
			$vertical = 'center';
		}
		if ( ! in_array( $weight, array( 'regular', 'bold' ), true ) ) {
			$weight = 'regular';
		}
		if ( false === $background || false === $foreground ) {
			return new \WP_Error( 'ozdemag_imagefilex_invalid_color', __( 'One of the color values is invalid.', 'ozd-imagefilex' ) );
		}

		$fonts        = array(
			'dejavu'    => array( 'regular' => OZDEMAG_IMAGEFILEX_DIR . 'assets/fonts/DejaVuSans.ttf' ),
			'noto'      => array(
				'regular' => OZDEMAG_IMAGEFILEX_DIR . 'assets/fonts/NotoSans-Regular.ttf',
				'bold'    => OZDEMAG_IMAGEFILEX_DIR . 'assets/fonts/NotoSans-Bold.ttf',
			),
			'open-sans' => array(
				'regular' => OZDEMAG_IMAGEFILEX_DIR . 'assets/fonts/OpenSans-Regular.ttf',
				'bold'    => OZDEMAG_IMAGEFILEX_DIR . 'assets/fonts/OpenSans-Bold.ttf',
			),
		);
		$family_fonts = $fonts[ $family ] ?? $fonts['dejavu'];
		$font         = $family_fonts[ $weight ] ?? $family_fonts['regular'];
		if ( ! is_readable( $font ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_font_missing', __( 'The selected font file cannot be read.', 'ozd-imagefilex' ) );
		}

		return array(
			'text'           => $text,
			'width'          => $width,
			'height'         => $height,
			'font_size'      => $font_size,
			'font'           => $font,
			'padding'        => $padding,
			'line_height'    => $line_height,
			'quality'        => max( 1, min( 100, $quality ) ),
			'format'         => $format,
			'output_action'  => $output_action,
			'align'          => $align,
			'vertical_align' => $vertical,
			'background'     => $background,
			'foreground'     => $foreground,
		);
	}

	/**
	 * Create the image with GD.
	 *
	 * @param array $config Validated image configuration.
	 * @return array|\WP_Error
	 */
	private function process_with_gd( array $config ) {
		$image = imagecreatetruecolor( $config['width'], $config['height'] );
		if ( ! $image ) {
			return new \WP_Error( 'ozdemag_imagefilex_canvas_failed', __( 'The image canvas could not be created.', 'ozd-imagefilex' ) );
		}

		$background = $this->hex_to_rgb( $config['background'] );
		$foreground = $this->hex_to_rgb( $config['foreground'] );
		$bg_color   = imagecolorallocate( $image, $background[0], $background[1], $background[2] );
		$fg_color   = imagecolorallocate( $image, $foreground[0], $foreground[1], $foreground[2] );
		imagefilledrectangle( $image, 0, 0, $config['width'], $config['height'], $bg_color );

		$measure = static function ( string $line ) use ( $config ): int {
			$box = imagettfbbox( $config['font_size'], 0, $config['font'], $line );
			return is_array( $box ) ? abs( $box[2] - $box[0] ) : 0;
		};
		$lines   = $this->wrap_text( $config['text'], $measure, $config['width'] - ( $config['padding'] * 2 ) );
		if ( ! $this->lines_fit( $lines, $measure, $config['width'] - ( $config['padding'] * 2 ) ) ) {
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $image );
			}
			return new \WP_Error( 'ozdemag_imagefilex_text_width_overflow', __( 'A long word in the text does not fit within the selected width.', 'ozd-imagefilex' ) );
		}
		$layout = $this->layout( $config, $lines );
		if ( is_wp_error( $layout ) ) {
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $image );
			}
			return $layout;
		}

		foreach ( $lines as $index => $line ) {
			$x = $this->horizontal_position( $config, $measure( $line ) );
			$y = $layout['baseline'] + ( $index * $layout['line_step'] );
			imagettftext( $image, $config['font_size'], 0, $x, $y, $fg_color, $config['font'], $line );
		}

		$path = $this->destination_path( $config['format'], $config['output_action'] );
		if ( is_wp_error( $path ) ) {
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $image );
			}
			return $path;
		}
		try {
			$written = $this->write_gd( $image, $path, $config );
		} catch ( \Throwable $exception ) {
			$written = false;
		} finally {
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $image );
			}
		}
		if ( ! $written && is_file( $path ) ) {
			wp_delete_file( $path );
		}
		return $written ? array(
			'path'    => $path,
			'backend' => 'GD',
		) : new \WP_Error( 'ozdemag_imagefilex_write_failed', __( 'The image file could not be created. The selected format might not be supported by the server.', 'ozd-imagefilex' ) );
	}

	/**
	 * Create the image with Imagick.
	 *
	 * @param array $config Validated image configuration.
	 * @return array|\WP_Error
	 */
	private function process_with_imagick( array $config ) {
		try {
			$image = new \Imagick();
			$image->newImage( $config['width'], $config['height'], new \ImagickPixel( $config['background'] ) );
			$draw = new \ImagickDraw();
			$draw->setFont( $config['font'] );
			$draw->setFontSize( $config['font_size'] );
			$draw->setFillColor( new \ImagickPixel( $config['foreground'] ) );

			$measure = static function ( string $line ) use ( $image, $draw ): int {
				$metrics = $image->queryFontMetrics( $draw, $line );
				return isset( $metrics['textWidth'] ) ? (int) ceil( $metrics['textWidth'] ) : 0;
			};
			$lines   = $this->wrap_text( $config['text'], $measure, $config['width'] - ( $config['padding'] * 2 ) );
			if ( ! $this->lines_fit( $lines, $measure, $config['width'] - ( $config['padding'] * 2 ) ) ) {
				$image->clear();
				return new \WP_Error( 'ozdemag_imagefilex_text_width_overflow', __( 'A long word in the text does not fit within the selected width.', 'ozd-imagefilex' ) );
			}
			$layout = $this->layout( $config, $lines );
			if ( is_wp_error( $layout ) ) {
				$image->clear();
				return $layout;
			}

			foreach ( $lines as $index => $line ) {
				$x = $this->horizontal_position( $config, $measure( $line ) );
				$y = $layout['baseline'] + ( $index * $layout['line_step'] );
				$image->annotateImage( $draw, $x, $y, 0, $line );
			}

			$path = $this->destination_path( $config['format'], $config['output_action'] );
			if ( is_wp_error( $path ) ) {
				$image->clear();
				return $path;
			}
			$image->setImageFormat( 'jpg' === $config['format'] ? 'jpeg' : $config['format'] );
			$image->setImageCompressionQuality( $config['quality'] );
			$image->stripImage();
			$written = $image->writeImage( $path );
			$image->clear();
			if ( ! $written && is_file( $path ) ) {
				wp_delete_file( $path );
			}
			return $written ? array(
				'path'    => $path,
				'backend' => 'Imagick',
			) : new \WP_Error( 'ozdemag_imagefilex_write_failed', __( 'Imagick could not create the image file.', 'ozd-imagefilex' ) );
		} catch ( \Throwable $exception ) {
			if ( isset( $path ) && is_string( $path ) && is_file( $path ) ) {
				wp_delete_file( $path );
			}
			return new \WP_Error( 'ozdemag_imagefilex_imagick_failed', __( 'The Imagick operation could not be completed. Check the server format support.', 'ozd-imagefilex' ) );
		}
	}

	/**
	 * Calculate vertical text layout values.
	 *
	 * @param array $config Validated image configuration.
	 * @param array $lines  Wrapped text lines.
	 * @return array
	 */
	private function layout( array $config, array $lines ) {
		$line_step   = max( 1, (int) round( $config['font_size'] * ( $config['line_height'] / 100 ) ) );
		$text_height = ( ( count( $lines ) - 1 ) * $line_step ) + $config['font_size'];
		if ( $text_height > $config['height'] - ( $config['padding'] * 2 ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_text_overflow', __( 'The text does not fit the image with the selected dimensions and font size.', 'ozd-imagefilex' ) );
		}
		if ( 'top' === $config['vertical_align'] ) {
			$baseline = $config['padding'] + $config['font_size'];
		} elseif ( 'bottom' === $config['vertical_align'] ) {
			$baseline = $config['height'] - $config['padding'] - $text_height + $config['font_size'];
		} else {
			$baseline = (int) floor( ( $config['height'] - $text_height ) / 2 ) + $config['font_size'];
		}
		return array(
			'line_step' => $line_step,
			'baseline'  => $baseline,
		);
	}

	/**
	 * Calculate a line's horizontal position.
	 *
	 * @param array $config     Validated image configuration.
	 * @param int   $line_width Rendered line width.
	 * @return int
	 */
	private function horizontal_position( array $config, int $line_width ): int {
		if ( 'left' === $config['align'] ) {
			return $config['padding'];
		}
		if ( 'right' === $config['align'] ) {
			return max( $config['padding'], $config['width'] - $config['padding'] - $line_width );
		}
		return max( $config['padding'], (int) floor( ( $config['width'] - $line_width ) / 2 ) );
	}

	/**
	 * Wrap text to the configured content width.
	 *
	 * @param string   $text      Text to wrap.
	 * @param callable $measure   Text-width callback.
	 * @param int      $max_width Maximum line width.
	 * @return array
	 */
	private function wrap_text( string $text, callable $measure, int $max_width ): array {
		$lines = array();
		foreach ( preg_split( '/\R/u', $text ) as $paragraph ) {
			$words   = preg_split( '/\s+/u', trim( $paragraph ), -1, PREG_SPLIT_NO_EMPTY );
			$current = '';
			if ( empty( $words ) ) {
				$lines[] = '';
				continue;
			}
			foreach ( $words as $word ) {
				$test = '' === $current ? $word : $current . ' ' . $word;
				if ( '' !== $current && $measure( $test ) > $max_width ) {
					$lines[] = $current;
					$current = $word;
				} else {
					$current = $test;
				}
			}
			$lines[] = $current;
		}
		return $lines;
	}

	/**
	 * Write a GD image in the requested output format.
	 *
	 * @param resource|\GdImage $image  GD image resource or object.
	 * @param string            $path   Destination path.
	 * @param array             $config Validated image configuration.
	 * @return bool
	 */
	private function write_gd( $image, string $path, array $config ): bool {
		if ( 'png' === $config['format'] ) {
			return imagepng( $image, $path, max( 0, min( 9, (int) round( ( 100 - $config['quality'] ) * 0.09 ) ) ) );
		}
		if ( 'jpg' === $config['format'] ) {
			return imagejpeg( $image, $path, $config['quality'] );
		}
		if ( 'webp' === $config['format'] && function_exists( 'imagewebp' ) ) {
			return imagewebp( $image, $path, $config['quality'] );
		}
		if ( 'avif' === $config['format'] && function_exists( 'imageavif' ) ) {
			return imageavif( $image, $path, $config['quality'] );
		}
		return false;
	}

	/**
	 * Determine whether every wrapped line fits the canvas.
	 *
	 * @param array    $lines     Wrapped text lines.
	 * @param callable $measure   Text-width callback.
	 * @param int      $max_width Maximum line width.
	 * @return bool
	 */
	private function lines_fit( array $lines, callable $measure, int $max_width ): bool {
		foreach ( $lines as $line ) {
			if ( $measure( $line ) > $max_width ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Build a unique destination path for the generated image.
	 *
	 * @param string $format        Output format.
	 * @param string $output_action Requested result action.
	 * @return string|\WP_Error
	 */
	private function destination_path( string $format, string $output_action ) {
		if ( 'download' === $output_action ) {
			return Temporary_Files::create( $format );
		}
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_upload_dir', $uploads['error'] );
		}
		$filename = wp_unique_filename( $uploads['path'], 'metinden-gorsel-imagefilex.' . $format );
		return trailingslashit( $uploads['path'] ) . $filename;
	}

	/**
	 * Check the requested codec before choosing GD over Imagick.
	 *
	 * @param string $format Requested output format.
	 * @return bool
	 */
	private function gd_supports_format( string $format ): bool {
		$encoders = array(
			'png'  => array( 'imagepng', 'PNG Support' ),
			'jpg'  => array( 'imagejpeg', 'JPEG Support' ),
			'webp' => array( 'imagewebp', 'WebP Support' ),
			'avif' => array( 'imageavif', 'AVIF Support' ),
		);
		if ( ! isset( $encoders[ $format ] ) || ! function_exists( $encoders[ $format ][0] ) ) {
			return false;
		}
		$info = gd_info();
		return ! empty( $info[ $encoders[ $format ][1] ] );
	}

	/**
	 * Determine whether GD and FreeType are available.
	 *
	 * @return bool
	 */
	private function gd_available(): bool {
		return function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagettftext' ) && function_exists( 'imagettfbbox' );
	}

	/**
	 * Determine whether the required Imagick classes are available.
	 *
	 * @return bool
	 */
	private function imagick_available(): bool {
		return class_exists( '\\Imagick' ) && class_exists( '\\ImagickDraw' ) && class_exists( '\\ImagickPixel' );
	}

	/**
	 * Sanitize a hexadecimal color value.
	 *
	 * @param string $value Submitted color value.
	 * @return string
	 */
	private function sanitize_color( string $value ) {
		$color = sanitize_hex_color( $value );
		return $color && 7 === strlen( $color ) ? strtolower( $color ) : false;
	}

	/**
	 * Convert a hexadecimal color to RGB components.
	 *
	 * @param string $value Hexadecimal color value.
	 * @return array
	 */
	private function hex_to_rgb( string $value ): array {
		$value = ltrim( $value, '#' );
		return array( hexdec( substr( $value, 0, 2 ) ), hexdec( substr( $value, 2, 2 ) ), hexdec( substr( $value, 4, 2 ) ) );
	}
}
