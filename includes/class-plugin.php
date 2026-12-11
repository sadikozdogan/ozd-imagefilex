<?php
/**
 * Main plugin controller.
 *
 * @package OZD_ImageFileX
 */

namespace Ozdemag\ImageFileX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates the plugin's WordPress administration features.
 */
final class Plugin {

	/**
	 * Shared plugin instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance;

	/**
	 * Get the shared plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register WordPress hooks.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_locale' ), 0 );
		new Library_Tools();
		add_action( 'wp_ajax_ozdemag_imagefilex_archive', array( new Storage(), 'ajax_archive' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_action( 'wp_ajax_ozdemag_imagefilex_convert', array( $this, 'ajax_convert' ) );
		add_action( 'wp_ajax_ozdemag_imagefilex_text_image', array( $this, 'ajax_text_image' ) );
		add_action( 'admin_post_ozdemag_imagefilex_download', array( $this, 'download' ) );
		add_filter( 'media_row_actions', array( $this, 'media_row_action' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( OZDEMAG_IMAGEFILEX_FILE ), array( $this, 'plugin_action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'plugin_row_meta' ), 10, 2 );
		add_action( 'ozdemag_imagefilex_cleanup', array( __CLASS__, 'cleanup_temp_files' ) );
	}

	/** Load bundled Turkish without switching the site's or user's locale. */
	public function load_locale(): void {
		$domain = 'ozd-imagefilex';
		$language = get_option( 'ozdemag_imagefilex_language', 'site' );
		if ( 'en_US' === $language ) {
			unload_textdomain( $domain );
			add_filter(
				'pre_load_textdomain',
				static function ( $loaded, $requested_domain ) use ( $domain ) {
					return $domain === $requested_domain ? false : $loaded;
				},
				10,
				2
			);
			return;
		}
		if ( 'tr_TR' === $language || 'tr_TR' === determine_locale() ) {
			// Load the official pack first; bundled strings fill any remaining gaps.
			$filename = $domain . '-tr_TR.mo';
			load_textdomain( $domain, WP_LANG_DIR . '/plugins/' . $filename );
			load_textdomain( $domain, OZDEMAG_IMAGEFILEX_DIR . 'languages/' . $filename );
		}
	}

	/**
	 * Register plugin settings.
	 */
	public function register_settings(): void {
		register_setting(
			'ozdemag_imagefilex_settings',
			'ozdemag_imagefilex_language',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_language' ),
				'default'           => 'site',
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Sanitize the selected plugin language.
	 *
	 * @param mixed $value Submitted language value.
	 * @return string
	 */
	public function sanitize_language( $value ): string {
		$value = is_string( $value ) ? sanitize_text_field( $value ) : 'site';
		return in_array( $value, array( 'site', 'tr_TR', 'en_US' ), true ) ? $value : 'site';
	}

	/**
	 * Schedule temporary-file cleanup on activation.
	 */
	public static function activate(): void {
		if ( ! wp_next_scheduled( 'ozdemag_imagefilex_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ozdemag_imagefilex_cleanup' );
		}
	}

	/**
	 * Remove the cleanup schedule on deactivation.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'ozdemag_imagefilex_cleanup' );
	}

	/**
	 * Delete expired temporary plugin files.
	 */
	public static function cleanup_temp_files(): void {
		Temporary_Files::cleanup();
	}

	/**
	 * Register the administration menu.
	 */
	public function admin_menu(): void {
		add_menu_page(
			__( 'OZD ImageFileX', 'ozd-imagefilex' ),
			__( 'OZD ImageFileX', 'ozd-imagefilex' ),
			'upload_files',
			'ozd-imagefilex',
			array( $this, 'render_admin_page' ),
			'dashicons-format-image',
			58
		);
	}

	/**
	 * Load assets on the plugin administration screen.
	 *
	 * @param string $hook Current administration page hook.
	 */
	public function admin_assets( string $hook ): void {
		if ( 'toplevel_page_ozd-imagefilex' !== $hook ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style(
			'ozdemag-imagefilex-admin',
			OZDEMAG_IMAGEFILEX_URL . 'assets/css/admin.css',
			array(),
			OZDEMAG_IMAGEFILEX_VERSION . '-' . filemtime( OZDEMAG_IMAGEFILEX_DIR . 'assets/css/admin.css' )
		);
		wp_enqueue_script(
			'ozdemag-imagefilex-admin',
			OZDEMAG_IMAGEFILEX_URL . 'assets/js/admin.js',
			array(),
			OZDEMAG_IMAGEFILEX_VERSION . '-' . filemtime( OZDEMAG_IMAGEFILEX_DIR . 'assets/js/admin.js' ),
			true
		);
		wp_enqueue_script(
			'ozdemag-imagefilex-library',
			OZDEMAG_IMAGEFILEX_URL . 'assets/js/library-tools.js',
			array( 'ozdemag-imagefilex-admin' ),
			OZDEMAG_IMAGEFILEX_VERSION . '-' . filemtime( OZDEMAG_IMAGEFILEX_DIR . 'assets/js/library-tools.js' ),
			true
		);
		wp_enqueue_script(
			'ozdemag-imagefilex-tabs',
			OZDEMAG_IMAGEFILEX_URL . 'assets/js/tabs.js',
			array( 'ozdemag-imagefilex-library', 'ozdemag-imagefilex-pdf' ),
			OZDEMAG_IMAGEFILEX_VERSION . '-' . filemtime( OZDEMAG_IMAGEFILEX_DIR . 'assets/js/tabs.js' ),
			true
		);
		wp_enqueue_script(
			'ozdemag-imagefilex-pdf',
			OZDEMAG_IMAGEFILEX_URL . 'assets/js/pdf-tool.js',
			array( 'ozdemag-imagefilex-library' ),
			OZDEMAG_IMAGEFILEX_VERSION,
			true
		);
		wp_localize_script(
			'ozdemag-imagefilex-pdf',
			'ozdemagImageFileXPdf',
			array(
				'pdfModule'   => OZDEMAG_IMAGEFILEX_URL . 'assets/vendor/pdfjs/pdf.module.js?v=6.5.438',
				'worker'      => OZDEMAG_IMAGEFILEX_URL . 'assets/vendor/pdfjs/pdf.worker.module.js?v=6.5.438',
				'vendor'      => OZDEMAG_IMAGEFILEX_URL . 'assets/vendor/pdfjs/',
				'zipModule'   => OZDEMAG_IMAGEFILEX_URL . 'assets/vendor/fflate/fflate.module.js?v=0.8.4',
				'loading'     => __( 'Opening the PDF…', 'ozd-imagefilex' ),
				/* translators: 1: current PDF page, 2: total PDF pages. */
				'progress'    => __( 'Converting page %1$d of %2$d…', 'ozd-imagefilex' ),
				/* translators: 1: page number, 2: width in pixels, 3: height in pixels. */
				'pageDownload' => __( 'Download page %1$d (%2$d × %3$d pixels)', 'ozd-imagefilex' ),
				/* translators: 1: number of page images generated. */
				'done'        => __( 'Conversion complete: %1$d page images are ready.', 'ozd-imagefilex' ),
				'fileLimit'   => __( 'Select a PDF file no larger than 32 MB.', 'ozd-imagefilex' ),
				'invalidPdf'  => __( 'This file does not appear to be a PDF.', 'ozd-imagefilex' ),
				'sameOrigin'  => __( 'The PDF tool requires its assets to be served from this WordPress site.', 'ozd-imagefilex' ),
				'pageLimit'   => __( 'Use a PDF with 1 to 25 pages.', 'ozd-imagefilex' ),
				'pageError'   => __( 'A page could not be rendered at the selected size.', 'ozd-imagefilex' ),
				'outputLimit' => __( 'Output exceeds 64 MB. Try JPEG or a smaller size.', 'ozd-imagefilex' ),
				'password'    => __( 'Password-protected PDFs are not supported. Use an unlocked copy.', 'ozd-imagefilex' ),
				'cancelled'   => __( 'PDF conversion cancelled.', 'ozd-imagefilex' ),
				'failed'      => __( 'This PDF could not be converted. Try a readable PDF and a current browser.', 'ozd-imagefilex' ),
				'zip'         => __( 'Download all pages as ZIP', 'ozd-imagefilex' ),
				'zipReady'    => __( 'ZIP archive is ready.', 'ozd-imagefilex' ),
				'zipError'    => __( 'The ZIP could not be generated. Download each page separately.', 'ozd-imagefilex' ),
			)
		);
		wp_localize_script(
			'ozdemag-imagefilex-admin',
			'ozdemagImageFileX',
			array(
				'tabLoading'   => __( 'Loading tab…', 'ozd-imagefilex' ),
				'tooManyFiles' => __( 'Select up to 30 images per request. Split larger uploads.', 'ozd-imagefilex' ),
				'tabFailed'    => __( 'The tab could not be loaded. Your current tool is unchanged. Select the tab to try again.', 'ozd-imagefilex' ),
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'ozdemag_imagefilex_action' ),
				'choose'       => __( 'Choose images', 'ozd-imagefilex' ),
				'use'          => __( 'Use selected images', 'ozd-imagefilex' ),
				/* translators: %d: Number of selected images. */
				'selected'     => __( '%d image selected.', 'ozd-imagefilex' ),
				'working'      => __( 'Processing images…', 'ozd-imagefilex' ),
				'creating'     => __( 'Creating image…', 'ozd-imagefilex' ),
				'failed'       => __( 'The operation could not be completed.', 'ozd-imagefilex' ),
				'textFailed'   => __( 'The image could not be created.', 'ozd-imagefilex' ),
				'editMedia'    => __( 'Edit media item', 'ozd-imagefilex' ),
				'downloadFile' => __( 'Download file', 'ozd-imagefilex' ),
				'downloadZip'  => __( 'Download ZIP file', 'ozd-imagefilex' ),
				'errorLabel'   => __( 'Error:', 'ozd-imagefilex' ),
				'library'      => array(
					'loading'            => __( 'Reading the Media Library…', 'ozd-imagefilex' ),
					/* translators: %d: Total number of images in this library snapshot. */
					'preview'            => __( '%d images. This preview shows 20 per page; processing includes the entire snapshot.', 'ozd-imagefilex' ),
					'previous'           => __( 'Previous page', 'ozd-imagefilex' ),
					'next'               => __( 'Next page', 'ozd-imagefilex' ),
					'file'               => __( 'Image', 'ozd-imagefilex' ),
					'format'             => __( 'Format', 'ozd-imagefilex' ),
					'result'             => __( 'Result', 'ozd-imagefilex' ),
					'details'            => __( 'Details and links', 'ozd-imagefilex' ),
					'progress'           => __( 'Batch progress', 'ozd-imagefilex' ),
					'pause'              => __( 'Pause after current image', 'ozd-imagefilex' ),
					'stopping'           => __( 'Finishing the current image before pausing…', 'ozd-imagefilex' ),
					'newJob'             => __( 'Unlock settings for a new job', 'ozd-imagefilex' ),
					'errorsOnly'         => __( 'Show failed images only', 'ozd-imagefilex' ),
					'keepOpen'           => __( 'Keep this page open. Images are processed sequentially with no total library limit. Pause and resume work on this page; reloading or leaving the page loses the queue. New output copies are excluded from the current snapshot. When downloading, successful images are also collected in a ZIP in small batches. Download the ZIP before returning to the initial screen.', 'ozd-imagefilex' ),
					/* translators: 1: Processed images, 2: Total images, 3: Successful images, 4: Failed images, 5: Progress percentage. */
					'summary'            => __( '%1$d / %2$d processed (%5$d%%). Successful: %3$d. Failed: %4$d.', 'ozd-imagefilex' ),
					'complete'           => __( 'Batch image conversion is complete.', 'ozd-imagefilex' ),
					'completeErrors'     => __( 'Batch image conversion finished with errors. Review the failed images and their reasons below.', 'ozd-imagefilex' ),
					'back'               => __( 'Return to ImageFileX', 'ozd-imagefilex' ),
					'individual'         => __( 'Continue with individual downloads', 'ozd-imagefilex' ),
					'zipSkipped'         => __( 'ZIP creation was skipped. Use the individual download links; they expire 30 minutes after each image is converted.', 'ozd-imagefilex' ),
					'archivePaused'      => __( 'Conversion is paused to protect pending downloads. Retry preparing the ZIP, then resume, or continue with individual downloads.', 'ozd-imagefilex' ),
					'prepareZip'         => __( 'Prepare ZIP download', 'ozd-imagefilex' ),
					'preparingZip'       => __( 'Preparing the ZIP. Keep this page open…', 'ozd-imagefilex' ),
					'zipReady'           => __( 'The ZIP contains the successfully converted images. Download links expire after 30 minutes. Returning clears this result screen.', 'ozd-imagefilex' ),
					'zipFailed'          => __( 'The ZIP could not be prepared. Individual download links remain available. Try preparing the ZIP again before the links expire.', 'ozd-imagefilex' ),
					'completeSingle'     => __( 'Image conversion is complete.', 'ozd-imagefilex' ),
					'failedSingle'       => __( 'Image conversion failed. Review the error below.', 'ozd-imagefilex' ),
					'completeRegenerate' => __( 'Image size regeneration is complete.', 'ozd-imagefilex' ),
					'failedRegenerate'   => __( 'Image size regeneration finished with errors. Review the details below.', 'ozd-imagefilex' ),
					'working'            => __( 'Processing…', 'ozd-imagefilex' ),
					'paused'             => __( 'Paused.', 'ozd-imagefilex' ),
					'resume'             => __( 'Resume remaining images', 'ozd-imagefilex' ),
					'success'            => __( 'Successful', 'ozd-imagefilex' ),
					'error'              => __( 'Failed', 'ozd-imagefilex' ),
					'choose'             => __( 'Choose at least one Media Library image.', 'ozd-imagefilex' ),
					'sizes'              => __( 'Select at least one registered image size.', 'ozd-imagefilex' ),
					'unconfirmed'        => __( 'The server response could not be confirmed. This image may have been partially processed. Check its result before retrying; no automatic retry was made.', 'ozd-imagefilex' ),
				),
			)
		);
	}

	/**
	 * Add a tools link to the plugin action links.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function plugin_action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=ozd-imagefilex' ) ) . '">' . esc_html__( 'Open tools', 'ozd-imagefilex' ) . '</a>' );
		return $links;
	}

	/**
	 * Add documentation links to the plugin row.
	 *
	 * @param array  $links Existing metadata links.
	 * @param string $file  Plugin basename.
	 * @return array
	 */
	public function plugin_row_meta( array $links, string $file ): array {
		if ( plugin_basename( OZDEMAG_IMAGEFILEX_FILE ) !== $file ) {
			return $links;
		}
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=ozd-imagefilex&tab=docs' ) ) . '">' . esc_html__( 'Documentation', 'ozd-imagefilex' ) . '</a>';
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=ozd-imagefilex&tab=support' ) ) . '">' . esc_html__( 'Support', 'ozd-imagefilex' ) . '</a>';
		if ( current_user_can( 'manage_options' ) ) {
			$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=ozd-imagefilex&tab=settings' ) ) . '">' . esc_html__( 'Settings', 'ozd-imagefilex' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Add a conversion action to image attachments.
	 *
	 * @param array    $actions Existing attachment actions.
	 * @param \WP_Post $post    Attachment post.
	 * @return array
	 */
	public function media_row_action( array $actions, \WP_Post $post ): array {
		if ( wp_attachment_is_image( $post->ID ) && current_user_can( 'upload_files' ) && current_user_can( 'edit_post', $post->ID ) ) {
			$actions['ozdemag_imagefilex'] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url(
					add_query_arg(
						array(
							'page'          => 'ozd-imagefilex',
							'attachment_id' => $post->ID,
						),
						admin_url( 'admin.php' )
					)
				),
				esc_html__( 'Convert with OZD ImageFileX', 'ozd-imagefilex' )
			);
		}
		return $actions;
	}

	/**
	 * Render the main administration page.
	 */
	public function render_admin_page(): void {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ozd-imagefilex' ) );
		}

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The tab parameter only selects read-only page content.
		$tab          = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'convert';
		$allowed_tabs = array( 'convert', 'bulk', 'regenerate', 'social', 'text', 'pdf', 'system', 'help', 'docs', 'support' );
		if ( current_user_can( 'manage_options' ) ) {
			$allowed_tabs[] = 'settings';
		}
		if ( ! in_array( $tab, $allowed_tabs, true ) ) {
			$tab = 'convert';
		}
		?>
		<div class="wrap ozdemag-imagefilex-wrap">
			<h1><?php esc_html_e( 'OZD ImageFileX', 'ozd-imagefilex' ); ?></h1>
			<p><?php esc_html_e( 'Use ImageFileX image tools with the WordPress Media Library.', 'ozd-imagefilex' ); ?></p>

			<nav class="nav-tab-wrapper" role="tablist" aria-orientation="horizontal" aria-label="<?php esc_attr_e( 'OZD ImageFileX tools', 'ozd-imagefilex' ); ?>">
				<?php
				$tabs = array(
					'convert'    => __( 'Single Image Conversion', 'ozd-imagefilex' ),
					'bulk'       => __( 'Bulk Image Conversion', 'ozd-imagefilex' ),
					'regenerate' => __( 'Regenerate Image Sizes', 'ozd-imagefilex' ),
					'social'     => __( 'Social Media', 'ozd-imagefilex' ),
					'text'       => __( 'Text to Image', 'ozd-imagefilex' ),
					'pdf'        => __( 'PDF to Image', 'ozd-imagefilex' ),
					'system'     => __( 'System Status', 'ozd-imagefilex' ),
					'help'       => __( 'Help', 'ozd-imagefilex' ),
					'docs'       => __( 'Documentation', 'ozd-imagefilex' ),
					'support'    => __( 'Support', 'ozd-imagefilex' ),
				);
				if ( current_user_can( 'manage_options' ) ) {
					$tabs['settings'] = __( 'Settings', 'ozd-imagefilex' );
				}
				foreach ( $tabs as $key => $label ) {
					$url = add_query_arg(
						array(
							'page' => 'ozd-imagefilex',
							'tab'  => $key,
						),
						admin_url( 'admin.php' )
					);
					printf(
						'<a class="nav-tab %1$s" href="%2$s"%4$s role="tab" id="ozdemag-tab-%5$s" aria-controls="ozdemag-panel-%5$s" aria-selected="%6$s" tabindex="%7$s">%3$s</a>',
						$tab === $key ? 'nav-tab-active' : '',
						esc_url( $url ),
						esc_html( $label ),
						$tab === $key ? ' aria-current="page"' : '',
						esc_attr( $key ),
						$tab === $key ? 'true' : 'false',
						$tab === $key ? '0' : '-1'
					);
				}
				?>
			</nav>
			<p id="ozdemag-tab-status" class="screen-reader-text" role="status" aria-live="polite"></p>
			<?php foreach ( array_keys( $tabs ) as $panel_key ) : ?>
				<?php if ( $panel_key !== $tab ) : ?>
					<div role="tabpanel" id="ozdemag-panel-<?php echo esc_attr( $panel_key ); ?>" aria-labelledby="ozdemag-tab-<?php echo esc_attr( $panel_key ); ?>" tabindex="0" hidden></div>
				<?php endif; ?>
			<?php endforeach; ?>
			<div role="tabpanel" id="ozdemag-panel-<?php echo esc_attr( $tab ); ?>" aria-labelledby="ozdemag-tab-<?php echo esc_attr( $tab ); ?>" tabindex="0">
			<?php
			if ( 'system' === $tab ) {
				$this->render_system_status();
			} elseif ( 'regenerate' === $tab ) {
				Library_Tools::render_regeneration_form();
			} elseif ( 'text' === $tab ) {
				$this->render_text_form();
			} elseif ( 'pdf' === $tab ) {
				$this->render_pdf_form();
			} elseif ( in_array( $tab, array( 'help', 'docs', 'support' ), true ) ) {
				$this->render_help_page( $tab );
			} elseif ( 'settings' === $tab ) {
				$this->render_settings_page();
			} else {
				$this->render_convert_form( 'social' === $tab, 'convert' !== $tab );
			}
			?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the conversion or social-media form.
	 *
	 * @param bool $social Whether to show social-media presets.
	 * @param bool $bulk   Whether multiple sources can be selected.
	 */
	private function render_convert_form( bool $social, bool $bulk = true ): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The attachment ID only preselects an item in this read-only form.
		$initial_id = isset( $_GET['attachment_id'] ) ? absint( wp_unslash( $_GET['attachment_id'] ) ) : 0;
		if ( $initial_id && ( ! wp_attachment_is_image( $initial_id ) || ! current_user_can( 'edit_post', $initial_id ) ) ) {
			$initial_id = 0;
		}
		?>
		<section class="ozdemag-card" aria-labelledby="ozdemag-tool-title">
			<h2 id="ozdemag-tool-title"><?php echo esc_html( $social ? __( 'Prepare for social media', 'ozd-imagefilex' ) : ( $bulk ? __( 'Convert multiple images', 'ozd-imagefilex' ) : __( 'Convert one image', 'ozd-imagefilex' ) ) ); ?></h2>
			<form id="ozdemag-imagefilex-convert-form" method="post" enctype="multipart/form-data" data-conversion-mode="<?php echo $bulk ? 'bulk' : 'single'; ?>">
				<input type="hidden" name="conversion_mode" value="<?php echo $bulk ? 'bulk' : 'single'; ?>">
				<fieldset>
					<legend><?php esc_html_e( 'Image source', 'ozd-imagefilex' ); ?></legend>
					<label><input type="radio" name="source_type" value="media" checked> <?php esc_html_e( 'Select from Media Library', 'ozd-imagefilex' ); ?></label>
					<label><input type="radio" name="source_type" value="upload"> <?php esc_html_e( 'Upload from computer', 'ozd-imagefilex' ); ?></label>
					<?php if ( $bulk && current_user_can( 'manage_options' ) ) : ?>
						<label><input type="radio" name="source_type" value="all"> <?php esc_html_e( 'Entire Media Library (no total image limit)', 'ozd-imagefilex' ); ?></label>
					<?php endif; ?>
				</fieldset>

				<div id="ozdemag-media-source">
					<button type="button" class="button" id="ozdemag-select-media"><?php esc_html_e( 'Open Media Library', 'ozd-imagefilex' ); ?></button>
					<input type="hidden" name="attachment_ids" id="ozdemag-attachment-ids" value="<?php echo esc_attr( $initial_id ); ?>">
					<p id="ozdemag-media-selection" class="description" role="status" aria-live="polite"><?php echo esc_html( $initial_id ? __( '1 image selected from the Media Library.', 'ozd-imagefilex' ) : __( 'No image selected yet.', 'ozd-imagefilex' ) ); ?></p>
				</div>

				<div id="ozdemag-upload-source" hidden>
					<label for="ozdemag-upload-files"><?php esc_html_e( 'Images', 'ozd-imagefilex' ); ?></label>
					<input type="file" id="ozdemag-upload-files" name="images[]" accept="image/jpeg,image/png,image/webp,image/gif,image/avif" <?php echo $bulk ? 'multiple' : ''; ?>>
					<p class="description"><?php echo esc_html( $bulk ? __( 'Up to 30 images per request; maximum 20 MB per file.', 'ozd-imagefilex' ) : __( 'Choose one image, up to 20 MB. Use Bulk Image Conversion for multiple files.', 'ozd-imagefilex' ) ); ?></p>
				</div>

				<div class="ozdemag-library-preview" hidden></div>
				<p class="description"><?php echo esc_html( $bulk ? __( 'Media Library selections have no total image limit. Up to 30 selected images use the existing request and ZIP workflow; larger selections and the entire library use sequential requests with per-image results. Conversion creates new copies; existing page URLs are not replaced.', 'ozd-imagefilex' ) : __( 'Select one image from the Media Library or upload one file. Conversion creates a new copy and preserves the original.', 'ozd-imagefilex' ) ); ?></p>

				<?php if ( $social ) : ?>
					<label for="ozdemag-social-preset"><?php esc_html_e( 'Preset size', 'ozd-imagefilex' ); ?></label>
					<select id="ozdemag-social-preset">
						<option value="1080x1080"><?php esc_html_e( 'Instagram post — 1080×1080', 'ozd-imagefilex' ); ?></option>
						<option value="1080x1920"><?php esc_html_e( 'Instagram story/Reels — 1080×1920', 'ozd-imagefilex' ); ?></option>
						<option value="1080x1350"><?php esc_html_e( 'Instagram portrait post — 1080×1350', 'ozd-imagefilex' ); ?></option>
						<option value="1200x630"><?php esc_html_e( 'Facebook post — 1200×630', 'ozd-imagefilex' ); ?></option>
						<option value="820x312"><?php esc_html_e( 'Facebook cover — 820×312', 'ozd-imagefilex' ); ?></option>
						<option value="1200x628"><?php esc_html_e( 'Facebook event cover — 1200×628', 'ozd-imagefilex' ); ?></option>
						<option value="1200x1200"><?php esc_html_e( 'LinkedIn square post — 1200×1200', 'ozd-imagefilex' ); ?></option>
						<option value="1200x627"><?php esc_html_e( 'LinkedIn post — 1200×627', 'ozd-imagefilex' ); ?></option>
						<option value="1584x396"><?php esc_html_e( 'LinkedIn profile banner — 1584×396', 'ozd-imagefilex' ); ?></option>
					</select>
				<?php endif; ?>

				<div class="ozdemag-grid">
					<p><label for="ozdemag-format"><?php esc_html_e( 'Output format', 'ozd-imagefilex' ); ?></label><select id="ozdemag-format" name="format"><option value="original"><?php esc_html_e( 'Keep source format', 'ozd-imagefilex' ); ?></option><option value="webp" selected>WebP</option><option value="jpg">JPEG</option><option value="png">PNG</option><option value="avif">AVIF</option></select></p>
					<p><label for="ozdemag-width"><?php esc_html_e( 'Width', 'ozd-imagefilex' ); ?></label><input type="number" id="ozdemag-width" name="width" min="0" max="4096" value="0"></p>
					<p><label for="ozdemag-height"><?php esc_html_e( 'Height', 'ozd-imagefilex' ); ?></label><input type="number" id="ozdemag-height" name="height" min="0" max="4096" value="0"></p>
					<p><label for="ozdemag-compression"><?php esc_html_e( 'Compression mode', 'ozd-imagefilex' ); ?></label><select id="ozdemag-compression" name="compression" aria-describedby="ozdemag-compression-help"><option value="standard"><?php esc_html_e( 'Standard conversion (existing behavior)', 'ozd-imagefilex' ); ?></option><option value="lossy"><?php esc_html_e( 'Lossy compression', 'ozd-imagefilex' ); ?></option><option value="lossless"><?php esc_html_e( 'Lossless compression', 'ozd-imagefilex' ); ?></option></select></p>
					<p><label for="ozdemag-quality"><?php esc_html_e( 'Quality', 'ozd-imagefilex' ); ?></label><input type="number" id="ozdemag-quality" aria-describedby="ozdemag-compression-help" name="quality" min="1" max="100" value="90"></p>
					<p><label for="ozdemag-resize-mode"><?php esc_html_e( 'Resize method', 'ozd-imagefilex' ); ?></label><select id="ozdemag-resize-mode" name="resize_mode"><option value="scale"><?php esc_html_e( 'Scale while preserving aspect ratio', 'ozd-imagefilex' ); ?></option><option value="crop"><?php esc_html_e( 'Crop to target dimensions', 'ozd-imagefilex' ); ?></option></select></p>
					<p><label for="ozdemag-output-action"><?php esc_html_e( 'Result action', 'ozd-imagefilex' ); ?></label><select id="ozdemag-output-action" name="output_action"><option value="library"><?php esc_html_e( 'Save to Media Library', 'ozd-imagefilex' ); ?></option><option value="download"><?php esc_html_e( 'Download to computer', 'ozd-imagefilex' ); ?></option><option value="both"><?php esc_html_e( 'Save and download', 'ozd-imagefilex' ); ?></option></select></p>
				</div>
				<p id="ozdemag-compression-help" class="description"><?php esc_html_e( 'Lossy: JPEG, WebP, or AVIF; lower quality usually creates smaller files. Lossless: PNG or WebP; quality is ignored. Lossless WebP with GD requires PHP 8.1 or later. Compression preserves the processed pixels, not the original file bytes or metadata; resizing, cropping, orientation, and color conversion can change pixels. File size may increase.', 'ozd-imagefilex' ); ?></p>
				<p class="description"><?php esc_html_e( 'Set width or height to 0 to calculate it automatically. Leave both at 0 to keep the dimensions. Scale fits inside the requested dimensions without enlarging smaller images. Original files are never overwritten.', 'ozd-imagefilex' ); ?></p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Start conversion', 'ozd-imagefilex' ); ?></button></p>
			</form>
			<div id="ozdemag-convert-result" class="ozdemag-result" role="status" aria-live="polite" tabindex="-1"></div>
		</section>
		<?php
	}

	/**
	 * Render the text-to-image form.
	 */
	private function render_text_form(): void {
		?>
		<section class="ozdemag-card" aria-labelledby="ozdemag-text-title">
			<h2 id="ozdemag-text-title"><?php esc_html_e( 'Create image from text', 'ozd-imagefilex' ); ?></h2>
			<form id="ozdemag-imagefilex-text-form" method="post">
				<p><label for="ozdemag-text-content"><?php esc_html_e( 'Text to display in the image', 'ozd-imagefilex' ); ?></label><textarea id="ozdemag-text-content" name="text" rows="8" maxlength="3000" required></textarea></p>
				<div class="ozdemag-grid">
					<p><label for="ozdemag-text-width"><?php esc_html_e( 'Width', 'ozd-imagefilex' ); ?></label><input id="ozdemag-text-width" name="width" type="number" min="320" max="2048" value="1200"></p>
					<p><label for="ozdemag-text-height"><?php esc_html_e( 'Height', 'ozd-imagefilex' ); ?></label><input id="ozdemag-text-height" name="height" type="number" min="320" max="2048" value="630"></p>
					<p><label for="ozdemag-font-family"><?php esc_html_e( 'Font family', 'ozd-imagefilex' ); ?></label><select id="ozdemag-font-family" name="font_family"><option value="dejavu">DejaVu Sans</option><option value="noto">Noto Sans</option><option value="open-sans">Open Sans</option></select></p>
					<p><label for="ozdemag-font-weight"><?php esc_html_e( 'Font weight', 'ozd-imagefilex' ); ?></label><select id="ozdemag-font-weight" name="font_weight"><option value="regular"><?php esc_html_e( 'Regular', 'ozd-imagefilex' ); ?></option><option value="bold"><?php esc_html_e( 'Bold', 'ozd-imagefilex' ); ?></option></select></p>
					<p><label for="ozdemag-font-size"><?php esc_html_e( 'Font size', 'ozd-imagefilex' ); ?></label><input id="ozdemag-font-size" name="font_size" type="number" min="12" max="240" value="48"></p>
					<p><label for="ozdemag-text-padding"><?php esc_html_e( 'Padding', 'ozd-imagefilex' ); ?></label><input id="ozdemag-text-padding" name="padding" type="number" min="0" max="400" value="60"></p>
					<p><label for="ozdemag-line-height"><?php esc_html_e( 'Line height (%)', 'ozd-imagefilex' ); ?></label><input id="ozdemag-line-height" name="line_height" type="number" min="100" max="250" value="135"></p>
					<p><label for="ozdemag-text-quality"><?php esc_html_e( 'Output quality', 'ozd-imagefilex' ); ?></label><input id="ozdemag-text-quality" name="quality" type="number" min="1" max="100" value="90"></p>
					<p><label for="ozdemag-text-align"><?php esc_html_e( 'Horizontal alignment', 'ozd-imagefilex' ); ?></label><select id="ozdemag-text-align" name="align"><option value="left"><?php esc_html_e( 'Left', 'ozd-imagefilex' ); ?></option><option value="center" selected><?php esc_html_e( 'Center', 'ozd-imagefilex' ); ?></option><option value="right"><?php esc_html_e( 'Right', 'ozd-imagefilex' ); ?></option></select></p>
					<p><label for="ozdemag-vertical-align"><?php esc_html_e( 'Vertical alignment', 'ozd-imagefilex' ); ?></label><select id="ozdemag-vertical-align" name="vertical_align"><option value="top"><?php esc_html_e( 'Top', 'ozd-imagefilex' ); ?></option><option value="center" selected><?php esc_html_e( 'Center', 'ozd-imagefilex' ); ?></option><option value="bottom"><?php esc_html_e( 'Bottom', 'ozd-imagefilex' ); ?></option></select></p>
					<p><label for="ozdemag-background"><?php esc_html_e( 'Background color', 'ozd-imagefilex' ); ?></label><input id="ozdemag-background" name="background" type="color" value="#ffffff"></p>
					<p><label for="ozdemag-foreground"><?php esc_html_e( 'Text color', 'ozd-imagefilex' ); ?></label><input id="ozdemag-foreground" name="foreground" type="color" value="#111827"></p>
					<p><label for="ozdemag-text-format"><?php esc_html_e( 'Output format', 'ozd-imagefilex' ); ?></label><select id="ozdemag-text-format" name="format"><option value="png">PNG</option><option value="jpg">JPEG</option><option value="webp">WebP</option><option value="avif">AVIF</option></select></p>
					<p><label for="ozdemag-text-action"><?php esc_html_e( 'Result action', 'ozd-imagefilex' ); ?></label><select id="ozdemag-text-action" name="output_action"><option value="library"><?php esc_html_e( 'Save to Media Library', 'ozd-imagefilex' ); ?></option><option value="download"><?php esc_html_e( 'Download to computer', 'ozd-imagefilex' ); ?></option><option value="both"><?php esc_html_e( 'Save and download', 'ozd-imagefilex' ); ?></option></select></p>
				</div>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Create image', 'ozd-imagefilex' ); ?></button></p>
			</form>
			<div id="ozdemag-text-result" class="ozdemag-result" role="status" aria-live="polite" tabindex="-1"></div>
		</section>
		<?php
	}

	/** Render the local PDF tool using the existing admin card and tabs. */
	private function render_pdf_form(): void {
		?>
		<section class="ozdemag-card" aria-labelledby="ozdemag-pdf-title">
			<h2 id="ozdemag-pdf-title"><?php esc_html_e( 'PDF to Image', 'ozd-imagefilex' ); ?></h2>
			<p id="ozdemag-pdf-limits"><?php esc_html_e( 'Files are processed in your browser and are not uploaded. Use one PDF up to 32 MB and 25 pages. The combined images may not exceed 64 MB.', 'ozd-imagefilex' ); ?></p>
			<noscript><p><?php esc_html_e( 'PDF conversion requires JavaScript.', 'ozd-imagefilex' ); ?></p></noscript>
			<form id="ozdemag-imagefilex-pdf-form" method="post">
				<p><label for="ozdemag-pdf-file"><?php esc_html_e( 'PDF file', 'ozd-imagefilex' ); ?></label><input id="ozdemag-pdf-file" type="file" accept=".pdf,application/pdf" aria-describedby="ozdemag-pdf-limits" required></p>
				<div class="ozdemag-grid">
					<p><label for="ozdemag-pdf-format"><?php esc_html_e( 'Output format', 'ozd-imagefilex' ); ?></label><select id="ozdemag-pdf-format"><option value="png">PNG</option><option value="jpg">JPEG</option></select></p>
					<p><label for="ozdemag-pdf-edge"><?php esc_html_e( 'Long edge in pixels', 'ozd-imagefilex' ); ?></label><select id="ozdemag-pdf-edge"><option value="1200">1200</option><option value="1800" selected>1800</option><option value="2400">2400</option></select></p>
				</div>
				<p>
					<button type="submit" id="ozdemag-pdf-start" class="button button-primary" disabled><?php esc_html_e( 'Convert PDF to images', 'ozd-imagefilex' ); ?></button>
					<button type="button" id="ozdemag-pdf-cancel" class="button" hidden><?php esc_html_e( 'Cancel PDF conversion', 'ozd-imagefilex' ); ?></button>
				</p>
			</form>
			<p id="ozdemag-pdf-status" role="status" aria-live="polite" aria-atomic="true"></p>
			<section id="ozdemag-pdf-results" aria-labelledby="ozdemag-pdf-results-title" class="ozdemag-result" tabindex="-1" hidden>
				<h3 id="ozdemag-pdf-results-title"><?php esc_html_e( 'PDF page downloads', 'ozd-imagefilex' ); ?></h3>
				<ol id="ozdemag-pdf-pages"></ol>
				<button id="ozdemag-pdf-zip" type="button" class="button" hidden><?php esc_html_e( 'Download all pages as ZIP', 'ozd-imagefilex' ); ?></button>
			</section>
		</section>
		<?php
	}

	/**
	 * Render image-library capability information.
	 */
	private function render_system_status(): void {
		$text_backend = false;
		if ( function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagettftext' ) ) {
			$text_backend = 'GD + FreeType';
		} elseif ( class_exists( 'Imagick' ) && class_exists( 'ImagickDraw' ) ) {
			$text_backend = 'Imagick';
		}
		$checks = array(
			'PHP'                                          => PHP_VERSION,
			'GD'                                           => extension_loaded( 'gd' ),
			'Imagick'                                      => class_exists( 'Imagick' ),
			'WebP'                                         => function_exists( 'imagewebp' ) || class_exists( 'Imagick' ),
			'AVIF'                                         => function_exists( 'imageavif' ) || ( class_exists( 'Imagick' ) && in_array( 'AVIF', \Imagick::queryFormats( 'AVIF' ), true ) ),
			'FreeType'                                     => function_exists( 'imagettftext' ),
			'EXIF'                                         => function_exists( 'exif_read_data' ),
			'ZipArchive'                                   => class_exists( 'ZipArchive' ),
			__( 'Text-to-image engine', 'ozd-imagefilex' ) => $text_backend,
		);
		?>
		<section class="ozdemag-card" aria-labelledby="ozdemag-system-title"><h2 id="ozdemag-system-title"><?php esc_html_e( 'System Status', 'ozd-imagefilex' ); ?></h2><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Feature', 'ozd-imagefilex' ); ?></th><th><?php esc_html_e( 'Status', 'ozd-imagefilex' ); ?></th></tr></thead><tbody>
		<?php
		foreach ( $checks as $name => $value ) :
			?>
			<tr><th scope="row"><?php echo esc_html( $name ); ?></th><td><?php echo is_bool( $value ) ? esc_html( $value ? __( 'Available', 'ozd-imagefilex' ) : __( 'Unavailable', 'ozd-imagefilex' ) ) : esc_html( $value ); ?></td></tr><?php endforeach; ?>
		</tbody></table></section>
		<?php
	}

	/**
	 * Render help, documentation, or support content.
	 *
	 * @param string $tab Current help tab.
	 */
	private function render_help_page( string $tab ): void {
		$external_help    = 'https://www.imagefilex.com.tr/sayfa.php?sayfa=yardim';
		$external_faq     = 'https://www.imagefilex.com.tr/sayfa.php?sayfa=sss';
		$external_contact = 'https://www.imagefilex.com.tr/sayfa.php?sayfa=iletisim';
		?>
		<section class="ozdemag-card" aria-labelledby="ozdemag-imagefilex-help-title">
			<p><?php esc_html_e( 'Use Single Image Conversion for one file and Bulk Image Conversion for multiple files or the entire Media Library. Other tools, documentation, and support have their own tabs above.', 'ozd-imagefilex' ); ?></p>
			<?php if ( 'help' === $tab ) : ?>
				<h2 id="ozdemag-imagefilex-help-title"><?php esc_html_e( 'OZD ImageFileX Help', 'ozd-imagefilex' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'Select images from the Media Library or upload files from your computer.', 'ozd-imagefilex' ); ?></li>
					<li><?php esc_html_e( 'Choose the output format, quality, and width and height when needed.', 'ozd-imagefilex' ); ?></li>
					<li><?php esc_html_e( 'Choose whether to preserve the aspect ratio or crop to the target dimensions.', 'ozd-imagefilex' ); ?></li>
					<li><?php esc_html_e( 'Save the result to the Media Library, download it, or do both.', 'ozd-imagefilex' ); ?></li>
				</ol>
				<p><a class="button" href="<?php echo esc_url( $external_help ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the ImageFileX help page', 'ozd-imagefilex' ); ?></a></p>
			<?php elseif ( 'docs' === $tab ) : ?>
				<h2 id="ozdemag-imagefilex-help-title"><?php esc_html_e( 'Documentation', 'ozd-imagefilex' ); ?></h2>
				<h3><?php esc_html_e( 'Image conversion', 'ozd-imagefilex' ); ?></h3>
				<p><?php esc_html_e( 'You can create JPEG, PNG, WebP and, when supported by the server, AVIF output. A dimension left at zero is calculated from the original image. When both dimensions are entered, scale mode fits within the target without enlarging. Crop mode fills the exact size from the center and may enlarge a small source.', 'ozd-imagefilex' ); ?></p>
				<h3><?php esc_html_e( 'Bulk processing and social media', 'ozd-imagefilex' ); ?></h3>
				<p><?php esc_html_e( 'Direct uploads and selections of up to 30 images use the existing request and ZIP workflow. Larger Media Library selections and the entire library are processed sequentially without a total image limit, with per-image downloads and a combined ZIP of successful outputs. Use Regenerate Image Sizes to rebuild registered WordPress and theme sizes for existing attachments.', 'ozd-imagefilex' ); ?></p>
				<h3><?php esc_html_e( 'Text to image', 'ozd-imagefilex' ); ?></h3>
				<p><?php esc_html_e( 'Font family, weight, color, padding, line height, and horizontal and vertical alignment controls are available. GD with FreeType or Imagick is sufficient for processing.', 'ozd-imagefilex' ); ?></p>
				<h3><?php esc_html_e( 'PDF to Image', 'ozd-imagefilex' ); ?></h3>
				<p><?php esc_html_e( 'Select a local PDF, choose PNG or JPEG and a long edge. Download pages in order or together as a ZIP. The PDF is not uploaded or saved to the Media Library.', 'ozd-imagefilex' ); ?></p>
				<p><a class="button" href="<?php echo esc_url( $external_faq ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open ImageFileX frequently asked questions', 'ozd-imagefilex' ); ?></a></p>
			<?php else : ?>
				<h2 id="ozdemag-imagefilex-help-title"><?php esc_html_e( 'Support', 'ozd-imagefilex' ); ?></h2>
				<p><?php esc_html_e( 'When reporting an issue, include your WordPress and PHP versions, the image libraries shown on the System Status screen, the source file format, and the settings you used.', 'ozd-imagefilex' ); ?></p>
				<p><?php esc_html_e( 'The plugin does not send your files to ImageFileX. The external help site receives an ordinary browser request only when you open a link.', 'ozd-imagefilex' ); ?></p>
				<p><a class="button button-primary" href="<?php echo esc_url( $external_contact ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the ImageFileX contact page', 'ozd-imagefilex' ); ?></a></p>
				<p><a href="https://wordpress.org/support/plugin/ozd-imagefilex/"><?php esc_html_e( 'WordPress.org support forum', 'ozd-imagefilex' ); ?></a></p>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Render plugin language settings.
	 */
	private function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage these settings.', 'ozd-imagefilex' ) );
		}

		$language = get_option( 'ozdemag_imagefilex_language', 'site' );
		?>
		<section class="ozdemag-card" aria-labelledby="ozdemag-imagefilex-settings-title">
			<h2 id="ozdemag-imagefilex-settings-title"><?php esc_html_e( 'Language Settings', 'ozd-imagefilex' ); ?></h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'ozdemag_imagefilex_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ozdemag-imagefilex-language"><?php esc_html_e( 'Plugin language', 'ozd-imagefilex' ); ?></label></th>
						<td>
							<select id="ozdemag-imagefilex-language" name="ozdemag_imagefilex_language">
								<option value="site" <?php selected( $language, 'site' ); ?>><?php esc_html_e( 'Use the WordPress language', 'ozd-imagefilex' ); ?></option>
								<option value="tr_TR" <?php selected( $language, 'tr_TR' ); ?>><?php esc_html_e( 'Turkish', 'ozd-imagefilex' ); ?></option>
								<option value="en_US" <?php selected( $language, 'en_US' ); ?>><?php esc_html_e( 'English', 'ozd-imagefilex' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'This setting changes only OZD ImageFileX. Choose the WordPress language to follow the language selected for the current WordPress user or site.', 'ozd-imagefilex' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save Changes', 'ozd-imagefilex' ) ); ?>
			</form>
		</section>
		<?php
	}

	/**
	 * Verify the AJAX nonce and current-user capability.
	 */
	private function verify_ajax(): void {
		check_ajax_referer( 'ozdemag_imagefilex_action', 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'ozd-imagefilex' ) ), 403 );
		}
	}

	/**
	 * Convert images submitted through the administration interface.
	 */
	public function ajax_convert(): void {
		$this->verify_ajax();
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- The request nonce is verified immediately above.
		$processor   = new Image_Processor();
		$storage     = new Storage();
		$sources     = array();
		$source_type = isset( $_POST['source_type'] ) ? sanitize_key( wp_unslash( $_POST['source_type'] ) ) : 'media';
		if ( ! in_array( $source_type, array( 'media', 'upload' ), true ) ) {
			$source_type = 'media';
		}

		if ( 'upload' === $source_type ) {
			$sent = isset( $_POST['selected_files_count'] ) ? absint( $_POST['selected_files_count'] ) : 0;
			$received = isset( $_FILES['images']['name'] ) && is_array( $_FILES['images']['name'] ) ? count( $_FILES['images']['name'] ) : 0;
			if ( $sent > 30 || $received > 30 || ( $sent && $sent !== $received ) ) {
				wp_send_json_error( array( 'message' => __( 'The server did not receive all selected images. Split the upload into smaller groups and try again.', 'ozd-imagefilex' ) ) );
			}
		}

		if ( 'media' === $source_type ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every comma-separated ID is normalized with absint below.
			$ids = isset( $_POST['attachment_ids'] ) ? array_filter( array_map( 'absint', explode( ',', wp_unslash( $_POST['attachment_ids'] ) ) ) ) : array();
			foreach ( array_slice( $ids, 0, 30 ) as $id ) {
				$path = get_attached_file( $id );
				if ( $path && wp_attachment_is_image( $id ) && current_user_can( 'edit_post', $id ) ) {
					$sources[] = array(
						'path' => $path,
						'name' => wp_basename( $path ),
					);
				}
			}
		} elseif ( isset( $_FILES['images']['name'] ) && is_array( $_FILES['images']['name'] ) ) {
			$count = min( 30, count( $_FILES['images']['name'] ) );
			for ( $i = 0; $i < $count; $i++ ) {
				if (
					isset( $_FILES['images']['error'][ $i ], $_FILES['images']['tmp_name'][ $i ], $_FILES['images']['name'][ $i ] ) &&
					UPLOAD_ERR_OK === (int) $_FILES['images']['error'][ $i ] &&
                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PHP's temporary upload path is verified by is_uploaded_file().
					is_uploaded_file( $_FILES['images']['tmp_name'][ $i ] )
				) {
					$sources[] = array(
                        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PHP's validated temporary upload path must remain unchanged.
						'path' => $_FILES['images']['tmp_name'][ $i ],
						'name' => sanitize_file_name( $_FILES['images']['name'][ $i ] ),
					);
				}
			}
		}

		if ( isset( $_POST['conversion_mode'] ) && 'single' === sanitize_key( wp_unslash( $_POST['conversion_mode'] ) ) && 1 !== count( $sources ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose exactly one image, or use Bulk Image Conversion for multiple images.', 'ozd-imagefilex' ) ) );
		}

		if ( empty( $sources ) ) {
			wp_send_json_error( array( 'message' => __( 'No valid image was found for conversion.', 'ozd-imagefilex' ) ) );
		}
		if ( 'upload' === $source_type && $received !== count( $sources ) ) {
			wp_send_json_error( array( 'message' => __( 'The server did not receive all selected images. Split the upload into smaller groups and try again.', 'ozd-imagefilex' ) ) );
		}

		$options = array(
			'format'        => isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : 'webp',
			'width'         => isset( $_POST['width'] ) ? absint( wp_unslash( $_POST['width'] ) ) : 0,
			'height'        => isset( $_POST['height'] ) ? absint( wp_unslash( $_POST['height'] ) ) : 0,
			'compression'   => isset( $_POST['compression'] ) ? sanitize_key( wp_unslash( $_POST['compression'] ) ) : 'standard',
			'quality'       => isset( $_POST['quality'] ) ? absint( wp_unslash( $_POST['quality'] ) ) : 90,
			'resize_mode'   => isset( $_POST['resize_mode'] ) ? sanitize_key( wp_unslash( $_POST['resize_mode'] ) ) : 'scale',
			'output_action' => isset( $_POST['output_action'] ) ? sanitize_key( wp_unslash( $_POST['output_action'] ) ) : 'library',
		);
		if ( ! in_array( $options['output_action'], array( 'library', 'download', 'both' ), true ) ) {
			$options['output_action'] = 'library';
		}

		$items          = array();
		$download_paths = array();
		$download_names = array();
		foreach ( $sources as $source ) {
			$result = $processor->process( $source['path'], $source['name'], $options );
			if ( is_wp_error( $result ) ) {
				$items[] = array(
					'success' => false,
					'name'    => $source['name'],
					'message' => $result->get_error_message(),
				);
				continue;
			}
			$item                  = array(
				'success' => true,
				'name'    => $result['filename'],
				'width'   => $result['width'],
				'height'  => $result['height'],
			);
			$change                = $result['saved_percent'];
			$item['source_size']   = $result['source_size'];
			$item['output_size']   = $result['output_size'];
			$item['saved_percent'] = $change;
			/* translators: 1: Original file size, 2: Output file size, 3: Percentage change. */
			$size_template        = $change >= 0 ? __( '%1$s → %2$s (%3$s%% smaller)', 'ozd-imagefilex' ) : __( '%1$s → %2$s (%3$s%% larger)', 'ozd-imagefilex' );
			$item['size_message'] = sprintf( $size_template, size_format( $result['source_size'], 2 ), size_format( $result['output_size'], 2 ), number_format_i18n( abs( $change ), 2 ) );
			if ( in_array( $options['output_action'], array( 'library', 'both' ), true ) ) {
				$attachment_id = $storage->register_attachment( $result['path'] );
				if ( is_wp_error( $attachment_id ) ) {
					if ( 'library' === $options['output_action'] ) {
						wp_delete_file( $result['path'] );
					}
					$item['success'] = false;
					$item['message'] = $attachment_id->get_error_message();
				} else {
					$item['attachment_id'] = $attachment_id;
					$item['edit_url']      = get_edit_post_link( $attachment_id, 'raw' );
				}
			}
			if ( in_array( $options['output_action'], array( 'download', 'both' ), true ) ) {
				$download_paths[] = $result['path'];
				$download_names[] = $result['filename'];
			}
			$items[] = $item;
		}

		$download_url    = '';
		$download_is_zip = false;
		if ( count( $download_paths ) === 1 && count( $sources ) === 1 ) {
			$download_url = $storage->create_download( $download_paths[0], 'download' === $options['output_action'], $download_names[0] );
		} elseif ( count( $download_paths ) > 0 ) {
			$download_url    = $storage->create_zip_download( $download_paths, 'download' === $options['output_action'], $download_names );
			$download_is_zip = '' !== $download_url;
			if ( '' === $download_url ) {
				$path_index = 0;
				foreach ( $items as $index => $item ) {
					if ( isset( $item['width'], $download_paths[ $path_index ] ) ) {
						$items[ $index ]['download_url'] = $storage->create_download( $download_paths[ $path_index ], 'download' === $options['output_action'], $download_names[ $path_index ] );
						++$path_index;
					}
				}
			}
		}

		$failed = count(
			array_filter(
				$items,
				static function ( $item ) {
					return empty( $item['success'] );
				}
			)
		);
		if ( 1 === count( $sources ) ) {
			$message = $failed ? __( 'Image conversion failed. Review the error below.', 'ozd-imagefilex' ) : __( 'Image conversion is complete.', 'ozd-imagefilex' );
		} else {
			$message = $failed ? __( 'Batch image conversion finished with errors. Review the failed images and their reasons below.', 'ozd-imagefilex' ) : __( 'Batch image conversion is complete.', 'ozd-imagefilex' );
		}
		wp_send_json_success(
			array(
				'message'         => $message,
				'items'           => $items,
				'download_url'    => $download_url,
				'download_is_zip' => $download_is_zip,
				'download_notice' => $download_paths && '' === $download_url ? __( 'The ZIP could not be prepared. Individual download links remain available. Try preparing the ZIP again before the links expire.', 'ozd-imagefilex' ) : '',
			)
		);
        // phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Create an image from submitted text options.
	 */
	public function ajax_text_image(): void {
		$this->verify_ajax();
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- The request nonce is verified immediately above.
		$processor = new Text_Image_Processor();
		$storage   = new Storage();
		$options   = wp_unslash( $_POST );
		$result    = $processor->process( $options );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$action = isset( $_POST['output_action'] ) ? sanitize_key( wp_unslash( $_POST['output_action'] ) ) : 'library';
		if ( ! in_array( $action, array( 'library', 'download', 'both' ), true ) ) {
			$action = 'library';
		}
		$data = array( 'message' => __( 'The image was created.', 'ozd-imagefilex' ) );
		if ( in_array( $action, array( 'library', 'both' ), true ) ) {
			$id = $storage->register_attachment( $result['path'] );
			if ( is_wp_error( $id ) ) {
				if ( 'library' === $action ) {
					wp_delete_file( $result['path'] );
				}
				wp_send_json_error( array( 'message' => $id->get_error_message() ) );
			} else {
				$data['edit_url'] = get_edit_post_link( $id, 'raw' );
			}
		}
		if ( in_array( $action, array( 'download', 'both' ), true ) ) {
			$data['download_url'] = $storage->create_download( $result['path'], 'download' === $action, 'metinden-gorsel-imagefilex.' . pathinfo( $result['path'], PATHINFO_EXTENSION ) );
		}
		wp_send_json_success( $data );
        // phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Stream a protected generated-file download.
	 */
	public function download(): void {
		if ( ! is_user_logged_in() || ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'You do not have permission to download this file.', 'ozd-imagefilex' ), '', array( 'response' => 403 ) );
		}
		( new Storage() )->stream_download();
	}
}
