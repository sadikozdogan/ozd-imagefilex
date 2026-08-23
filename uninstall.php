<?php
/**
 * Uninstall routine for OZD ImageFileX.
 *
 * @package OZD_ImageFileX
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'ozdemag_imagefilex_cleanup' );
delete_option( 'ozdemag_imagefilex_language' );

// OZD ImageFileX does not store persistent options.
