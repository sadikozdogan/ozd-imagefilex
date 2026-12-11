<?php
/**
Plugin Name: OZD ImageFileX - Image Converter & Text Graphics
 * Plugin URI:  https://www.imagefilex.com.tr/
 * Description: Image conversion, optimization, lossy and lossless compression, resizing, social media, local PDF-to-image, and text-to-image tools for the WordPress Media Library.
 * Version:     1.2.0
 * Author:      Sadık Özdoğan
 * Author URI:  https://www.sadikozdogan.com/
 * License:     GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: ozd-imagefilex
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 7.4
 *
 * @package OZD_ImageFileX
 *
 * OZD ImageFileX is free software: you can redistribute it and/or modify it
 * under the terms of the GNU General Public License as published by the Free
 * Software Foundation, either version 2 of the License, or (at your option)
 * any later version. The combined distribution with PDF.js uses the GPLv3 option;
 * see THIRD-PARTY-LICENSES.txt for independent components.
 *
 * OZD ImageFileX is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY
 * or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for
 * more details.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OZDEMAG_IMAGEFILEX_VERSION', '1.2.0' );
define( 'OZDEMAG_IMAGEFILEX_FILE', __FILE__ );
define( 'OZDEMAG_IMAGEFILEX_DIR', plugin_dir_path( __FILE__ ) );
define( 'OZDEMAG_IMAGEFILEX_URL', plugin_dir_url( __FILE__ ) );

require_once OZDEMAG_IMAGEFILEX_DIR . 'includes/class-temporary-files.php';
require_once OZDEMAG_IMAGEFILEX_DIR . 'includes/class-image-processor.php';
require_once OZDEMAG_IMAGEFILEX_DIR . 'includes/class-text-image-processor.php';
require_once OZDEMAG_IMAGEFILEX_DIR . 'includes/class-storage.php';
require_once OZDEMAG_IMAGEFILEX_DIR . 'includes/class-thumbnail-regenerator.php';
require_once OZDEMAG_IMAGEFILEX_DIR . 'includes/class-library-tools.php';
require_once OZDEMAG_IMAGEFILEX_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( '\\Ozdemag\\ImageFileX\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\\Ozdemag\\ImageFileX\\Plugin', 'deactivate' ) );

\Ozdemag\ImageFileX\Plugin::instance();
