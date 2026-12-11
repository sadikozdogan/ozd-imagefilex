<?php
/**
 * Request-local GD compression settings.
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
class Image_Editor_GD extends \WP_Image_Editor_GD {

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
		if ( ! is_wp_error( $result ) && 'lossy' === $this->imagefilex_compression && null !== $quality ) {
			$this->quality = $quality;
		}
		return $result;
	}

	/**
	 * Supply codec-specific arguments without changing global quality filters.
	 *
	 * @param string   $filename  Destination path.
	 * @param callable $callback Encoder callback.
	 * @param array    $arguments Encoder arguments.
	 * @return bool
	 */
	protected function make_image( $filename, $callback, $arguments ) {
		if ( in_array( $callback, array( 'imageavif', 'imagewebp' ), true ) &&
			function_exists( 'imageistruecolor' ) && ! imageistruecolor( $arguments[0] ) ) {
			if ( ! imagepalettetotruecolor( $arguments[0] ) ) {
				return false;
			}
			imagesavealpha( $arguments[0], true );
		}

		if ( 'lossless' === $this->imagefilex_compression ) {
			if ( 'imagepng' === $callback ) {
				$arguments[2] = 9;
			} elseif ( 'imagewebp' === $callback ) {
				if ( ! defined( 'IMG_WEBP_LOSSLESS' ) ) {
					return false;
				}
				$arguments[2] = IMG_WEBP_LOSSLESS;
			}
		} elseif ( 'lossy' === $this->imagefilex_compression && 'imagewebp' === $callback ) {
			// Core preserves lossless WebP sources even when a quality was supplied.
			$arguments[2] = $this->quality;
		}

		return parent::make_image( $filename, $callback, $arguments );
	}

	/**
	 * Set lossy quality explicitly even for lossless WebP input.
	 *
	 * @param int $quality Quality from 1 to 100.
	 * @return true|\WP_Error
	 */
	public function imagefilex_set_quality( $quality ) {
		$this->imagefilex_quality = $quality;
		return $this->set_quality( $quality );
	}
}
