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

// Remove abandoned per-attachment locks; retain every media file and its metadata.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- This uninstall-only list is needed to invalidate each option's cache through delete_option().
$ozdemag_imagefilex_locks = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'ozdemag_imagefilex_regenerate_lock_' ) . '%' ) );
foreach ( $ozdemag_imagefilex_locks as $ozdemag_imagefilex_lock ) {
	delete_option( $ozdemag_imagefilex_lock );
}
