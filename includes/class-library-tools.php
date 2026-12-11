<?php
/**
 * Paged Media Library listing and per-attachment regeneration endpoints.
 *
 * @package OZD_ImageFileX
 */

namespace Ozdemag\ImageFileX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps each request bounded while allowing the browser to process any total.
 */
class Library_Tools {

	/**
	 * Register authenticated administration endpoints.
	 */
	public function __construct() {
		add_action( 'wp_ajax_ozdemag_imagefilex_library', array( $this, 'ajax_library' ) );
		add_action( 'wp_ajax_ozdemag_imagefilex_regenerate', array( $this, 'ajax_regenerate' ) );
	}

	/**
	 * Return one page from a stable upper-ID snapshot of image attachments.
	 *
	 * @param int $after Last listed attachment ID.
	 * @param int $upper Snapshot upper ID; zero starts a snapshot.
	 * @return array|\WP_Error
	 */
	public function list_images( int $after = 0, int $upper = 0 ) {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'upload_files' ) ) {
			return new \WP_Error( 'ozdemag_imagefilex_library_permission', __( 'Only administrators can list and process the entire Media Library.', 'ozd-imagefilex' ) );
		}
		global $wpdb;
		// This bounded query intentionally excludes trash and fixes the snapshot before outputs are inserted.
		if ( 0 === $upper ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A bounded keyset snapshot avoids loading every attachment ID.
			$upper = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status NOT IN ('trash', 'auto-draft') AND post_mime_type LIKE 'image/%'" );
			if ( $wpdb->last_error ) {
				return new \WP_Error( 'ozdemag_imagefilex_library_query', __( 'The Media Library could not be read. No batch was started.', 'ozd-imagefilex' ) );
			}
		}
		$total = null;
		if ( 0 === $after ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Count once per initial page, not on every subsequent keyset page.
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status NOT IN ('trash', 'auto-draft') AND post_mime_type LIKE %s AND ID <= %d", 'image/%', $upper ) );
			if ( $wpdb->last_error ) {
				return new \WP_Error( 'ozdemag_imagefilex_library_query', __( 'The Media Library could not be read. No batch was started.', 'ozd-imagefilex' ) );
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Twenty rows per request; the next request uses the last ID rather than OFFSET.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_mime_type FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status NOT IN ('trash', 'auto-draft') AND post_mime_type LIKE %s AND ID > %d AND ID <= %d ORDER BY ID ASC LIMIT 20", 'image/%', $after, $upper ) );
		if ( $wpdb->last_error ) {
			return new \WP_Error( 'ozdemag_imagefilex_library_query', __( 'The Media Library could not be read. No batch was started.', 'ozd-imagefilex' ) );
		}
		$items = array();
		foreach ( $rows as $row ) {
			$path    = get_attached_file( (int) $row->ID );
			$items[] = array(
				'id'    => (int) $row->ID,
				'name'  => $path ? wp_basename( $path ) : $row->post_title,
				'title' => $row->post_title,
				'mime'  => $row->post_mime_type,
			);
			$after   = (int) $row->ID;
		}
		return array(
			'items' => $items,
			'upper' => $upper,
			'after' => $after,
			'total' => $total,
			'done'  => count( $items ) < 20 || $after >= $upper,
		);
	}

	/**
	 * Validate the standard plugin nonce and processing capability.
	 */
	private function verify_request(): void {
		check_ajax_referer( 'ozdemag_imagefilex_action', 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'ozd-imagefilex' ) ), 403 );
		}
	}

	/**
	 * Read the next page of the library snapshot.
	 */
	public function ajax_library(): void {
		$this->verify_request();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by verify_request() above.
		$after = isset( $_POST['after'] ) ? absint( wp_unslash( $_POST['after'] ) ) : 0;
		$upper = isset( $_POST['upper'] ) ? absint( wp_unslash( $_POST['upper'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$result = $this->list_images( $after, $upper );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 'ozdemag_imagefilex_library_permission' === $result->get_error_code() ? 403 : 500 );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Regenerate one attachment, protected against simultaneous regeneration.
	 */
	public function ajax_regenerate(): void {
		$this->verify_request();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by verify_request() above.
		$id   = isset( $_POST['attachment_id'] ) ? absint( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		$mode = isset( $_POST['mode'] ) && is_string( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'missing';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact size identifiers are allowlisted against server-registered keys; normalizing them would break valid mixed-case names.
		$sizes = isset( $_POST['sizes'] ) && is_array( $_POST['sizes'] ) ? array_values( array_intersect( array_filter( wp_unslash( $_POST['sizes'] ), 'is_string' ), array_keys( wp_get_registered_image_subsizes() ) ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to edit this image.', 'ozd-imagefilex' ) ) );
		}
		$key   = 'ozdemag_imagefilex_regenerate_lock_' . $id;
		$token = wp_generate_uuid4();
		$lock  = array(
			'token'   => $token,
			'expires' => time() + 10 * MINUTE_IN_SECONDS,
		);
		$old   = get_option( $key );
		if ( is_array( $old ) && (int) $old['expires'] < time() ) {
			$this->release_lock( $key, $old );
		}
		if ( ! add_option( $key, $lock, '', false ) ) {
			wp_send_json_error( array( 'message' => __( 'This image is being regenerated by another request. Try it again later.', 'ozd-imagefilex' ) ) );
		}
		try {
			$processor = new Thumbnail_Regenerator();
			$result    = $processor->process( $id, $mode, $sizes );
		} catch ( \Throwable $exception ) {
			$result = new \WP_Error( 'ozdemag_imagefilex_regenerate_failed', __( 'The server could not regenerate this image. Check the server error log.', 'ozd-imagefilex' ) );
		} finally {
			$this->release_lock( $key, $lock );
		}
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Remove only the observed lock, never a newer owner's lock.
	 *
	 * @param string $key  Option name.
	 * @param array  $lock Observed token and expiry.
	 */
	private function release_lock( string $key, array $lock ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Conditional deletion is required for atomic lock ownership; delete_option() cannot compare the stored value.
		$wpdb->delete(
			$wpdb->options,
			array(
				'option_name'  => $key,
				'option_value' => maybe_serialize( $lock ),
			),
			array( '%s', '%s' )
		);
		wp_cache_delete( $key, 'options' );
	}

	/**
	 * Render the registered-size regeneration interface.
	 */
	public static function render_regeneration_form(): void {
		$sizes = wp_get_registered_image_subsizes();
		?>
		<section class="ozdemag-card" aria-labelledby="ozdemag-regenerate-title">
			<h2 id="ozdemag-regenerate-title"><?php esc_html_e( 'Regenerate Image Sizes', 'ozd-imagefilex' ); ?></h2>
			<p><?php esc_html_e( 'Rebuild the sizes registered by WordPress, the active theme, and plugins for existing Media Library images. Original files and attachment IDs are preserved. Old thumbnail files are not deleted.', 'ozd-imagefilex' ); ?></p>
			<form id="ozdemag-imagefilex-regenerate-form">
				<fieldset>
					<legend><?php esc_html_e( 'Images to process', 'ozd-imagefilex' ); ?></legend>
					<label><input type="radio" name="scope" value="selected" checked> <?php esc_html_e( 'Selected Media Library images', 'ozd-imagefilex' ); ?></label>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
						<label><input type="radio" name="scope" value="all"> <?php esc_html_e( 'Entire Media Library (no total image limit)', 'ozd-imagefilex' ); ?></label>
					<?php endif; ?>
				</fieldset>
				<p><button type="button" id="ozdemag-regenerate-select" class="button"><?php esc_html_e( 'Choose images', 'ozd-imagefilex' ); ?></button> <span id="ozdemag-regenerate-selection" role="status"></span></p>
				<input type="hidden" name="attachment_ids" id="ozdemag-regenerate-ids" value="">
				<div class="ozdemag-library-preview" hidden></div>
				<p><label for="ozdemag-regenerate-mode"><?php esc_html_e( 'Regeneration mode', 'ozd-imagefilex' ); ?></label>
				<select id="ozdemag-regenerate-mode" name="mode"><option value="missing"><?php esc_html_e( 'Create missing or incorrectly sized thumbnails only', 'ozd-imagefilex' ); ?></option><option value="all"><?php esc_html_e( 'Regenerate all selected sizes', 'ozd-imagefilex' ); ?></option></select></p>
				<fieldset>
					<legend><?php esc_html_e( 'Registered image sizes', 'ozd-imagefilex' ); ?></legend>
					<?php foreach ( $sizes as $name => $size ) : ?>
						<p><label><input type="checkbox" name="sizes[]" value="<?php echo esc_attr( $name ); ?>" checked> <?php echo esc_html( $name . ' — ' . $size['width'] . ' × ' . $size['height'] . ' — ' . ( $size['crop'] ? __( 'Crop', 'ozd-imagefilex' ) : __( 'Proportional', 'ozd-imagefilex' ) ) ); ?></label></p>
					<?php endforeach; ?>
				</fieldset>
				<p class="description"><?php esc_html_e( 'Smaller source images are not enlarged. A dimension of 0 means proportional sizing. If crop rules changed without changing dimensions, choose regeneration of all selected sizes. CSS-only theme dimensions cannot be detected automatically.', 'ozd-imagefilex' ); ?></p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Start regeneration', 'ozd-imagefilex' ); ?></button></p>
			</form>
			<div id="ozdemag-regenerate-result" class="ozdemag-result" tabindex="-1"></div>
		</section>
		<?php
	}
}
