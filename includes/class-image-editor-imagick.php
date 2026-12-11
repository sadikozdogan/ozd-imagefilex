<?php
/**
 * Request-local Imagick compression settings.
 *
 * @package OZD_ImageFileX
 */

namespace Ozdemag\ImageFileX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps WordPress loading, resizing, saving and permissions intact.
 */
class Image_Editor_Imagick extends \WP_Image_Editor_Imagick {

	/**
	 * Detect native builds that silently ignore lossy WebP quality.
	 *
	 * Some ImageMagick 6 releases omit the WebP quality assignment. Probe the
	 * installed codec rather than relying on versions that may be backported.
	 * No source images or files are used; the result is cached for this request.
	 *
	 * @return bool
	 */
	public static function supports_lossy_webp_quality(): bool {
		static $supported = null;
		if ( null !== $supported ) {
			return $supported;
		}
		$supported = false;
		try {
			$canvas = new \Imagick();
			$canvas->newImage( 32, 32, new \ImagickPixel( 'white' ) );
			$pixels = array();
			for ( $index = 0; $index < 3072; ++$index ) {
				$pixels[] = ( ( $index * 73 ) + ( $index * $index * 19 ) ) % 256;
			}
			$canvas->importImagePixels( 0, 0, 32, 32, 'RGB', \Imagick::PIXEL_CHAR, $pixels );
			$blobs = array();
			foreach ( array( 20, 90 ) as $quality ) {
				$encoder = clone $canvas;
				try {
					$encoder->setImageFormat( 'WEBP' );
					$encoder->setOption( 'webp:lossless', 'false' );
					$encoder->setImageCompressionQuality( $quality );
					$encoder->setCompressionQuality( $quality );
					$blobs[] = $encoder->getImageBlob();
				} finally {
					$encoder->clear();
				}
			}
			$supported = '' !== $blobs[0] && '' !== $blobs[1] && $blobs[0] !== $blobs[1];
		} catch ( \Throwable $exception ) {
			$supported = false;
		} finally {
			if ( isset( $canvas ) ) {
				$canvas->clear();
			}
		}
		return $supported;
	}

	/**
	 * Compression mode for this editor instance only.
	 *
	 * @var string
	 */
	public $imagefilex_compression = 'standard';

	/**
	 * Keep explicit quality across core output-format changes.
	 *
	 * @var int|null
	 */
	private $imagefilex_quality = null;

	/**
	 * Preserve the requested quality when core switches the output MIME type.
	 *
	 * @param int|null $quality Compression quality.
	 * @param array    $dims    Optional dimensions (WordPress 6.8+).
	 * @return true|\WP_Error
	 */
	public function set_quality( $quality = null, $dims = array() ) {
		if ( null === $quality && null !== $this->imagefilex_quality ) {
			$quality = $this->imagefilex_quality;
		}
		$result = parent::set_quality( $quality, $dims );
		if ( ! is_wp_error( $result ) && null !== $this->imagefilex_quality ) {
			try {
				$this->image->setImageCompressionQuality( $this->imagefilex_quality );
				$this->image->setCompressionQuality( $this->imagefilex_quality );
				if ( 'lossy' === $this->imagefilex_compression ) {
					$this->image->setOption( 'webp:lossless', 'false' );
				}
			} catch ( \Exception $exception ) {
				return new \WP_Error( 'ozdemag_imagefilex_quality', $exception->getMessage() );
			}
		}
		return $result;
	}

	/**
	 * Set quality for the output codec, including conversion from other formats.
	 *
	 * @param int $quality Quality from 1 to 100.
	 * @return true|\WP_Error
	 */
	public function imagefilex_set_quality( $quality ) {
		$this->imagefilex_quality = $quality;
		return $this->set_quality( $quality );
	}
	/**
	 * Apply encoder options immediately before the WordPress save routine.
	 *
	 * @param \Imagick    $image     Image instance.
	 * @param string|null $filename  Destination path.
	 * @param string|null $mime_type Output MIME type.
	 * @return array|\WP_Error
	 */
	protected function _save( $image, $filename = null, $mime_type = null ) { // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Must match the WordPress parent method.
		try {
			if ( 'image/webp' === $mime_type ) {
				$this->image->setOption( 'webp:lossless', 'lossless' === $this->imagefilex_compression ? 'true' : 'false' );
				$this->image->setOption( 'webp:exact', 'true' );
			} elseif ( 'image/png' === $mime_type && 'lossless' === $this->imagefilex_compression ) {
				$this->image->setOption( 'png:compression-level', '9' );
				$this->image->setOption( 'png:compression-filter', '5' );
			}
			return parent::_save( $image, $filename, $mime_type );
		} catch ( \Exception $exception ) {
			return new \WP_Error( 'ozdemag_imagefilex_compression', $exception->getMessage() );
		}
	}
}
