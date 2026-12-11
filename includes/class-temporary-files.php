<?php
/**
 * Site-isolated private storage for generated downloads.
 *
 * @package OZD_ImageFileX
 */

namespace Ozdemag\ImageFileX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps temporary outputs outside known web roots and reserves files atomically.
 */
final class Temporary_Files {

	/**
	 * Find a private directory for this installation and multisite blog.
	 *
	 * @return string|\WP_Error
	 */
	public static function directory() {
		$candidates = array( get_temp_dir() );
		if ( function_exists( 'sys_get_temp_dir' ) ) {
			$candidates[] = sys_get_temp_dir();
		}
		$candidates[] = ini_get( 'upload_tmp_dir' );
		$roots        = array( ABSPATH, WP_CONTENT_DIR );
		if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) && is_string( $_SERVER['DOCUMENT_ROOT'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Server path is canonicalized; it is never rendered or used as an output directory.
			$roots[] = $_SERVER['DOCUMENT_ROOT'];
		}
		$site = substr( hash( 'sha256', wp_normalize_path( ABSPATH ) . '|' . get_current_blog_id() ), 0, 32 );
		foreach ( array_unique( array_filter( $candidates ) ) as $candidate ) {
			$base = realpath( $candidate );
			if ( ! $base || ! is_dir( $base ) || ! wp_is_writable( $base ) ) {
				continue;
			}
			$public = false;
			foreach ( $roots as $root ) {
				$root = realpath( $root );
				if ( $root && self::within( $base, $root ) ) {
					$public = true;
					break;
				}
			}
			if ( $public ) {
				continue;
			}
			$directory = trailingslashit( $base ) . 'ozdemag-imagefilex-' . $site;
			if ( is_link( $directory ) ) {
				continue;
			}
			if ( ! is_dir( $directory ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.PHP.NoSilencedErrors.Discouraged -- Native mkdir applies private permissions at creation, without a public-permission window.
				if ( ! @mkdir( $directory, 0700 ) && ! is_dir( $directory ) ) {
					continue;
				}
			}
			$real = realpath( $directory );
			if ( is_link( $directory ) || ! $real || ! self::within( $real, $base ) || ! wp_is_writable( $real ) ) {
				continue;
			}
			if ( '\\' !== DIRECTORY_SEPARATOR ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.PHP.NoSilencedErrors.Discouraged -- Downloads must not be readable by other operating-system accounts.
				if ( ! @chmod( $real, 0700 ) ) {
					continue;
				}
				clearstatcache( true, $real );
				if ( 0700 !== ( fileperms( $real ) & 0777 ) ) {
					continue;
				}
			}
			return trailingslashit( $real );
		}
		return self::error();
	}

	/**
	 * Reserve a random output file before the encoder or ZIP writer uses it.
	 *
	 * @param string $extension Allowed generated-file extension.
	 * @return string|\WP_Error
	 */
	public static function create( string $extension ) {
		if ( ! in_array( $extension, array( 'png', 'jpg', 'webp', 'avif', 'zip' ), true ) ) {
			return self::error();
		}
		$directory = self::directory();
		if ( is_wp_error( $directory ) ) {
			return $directory;
		}
		for ( $attempt = 0; $attempt < 5; ++$attempt ) {
			$path = $directory . wp_generate_password( 48, false, false ) . '.' . $extension;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- Exclusive creation prevents concurrent requests from sharing an output file.
			$handle = @fopen( $path, 'x+b' );
			if ( ! $handle ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Release the exclusive reservation handle before the image encoder opens it.
			fclose( $handle );
			if ( '\\' !== DIRECTORY_SEPARATOR ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.PHP.NoSilencedErrors.Discouraged -- Enforce private file permissions inside the private directory.
				if ( ! @chmod( $path, 0600 ) ) {
					wp_delete_file( $path );
					return self::error();
				}
			}
			return $path;
		}
		return self::error();
	}

	/**
	 * Remove only expired files belonging to the current site.
	 */
	public static function cleanup(): void {
		$directory = self::directory();
		if ( is_wp_error( $directory ) ) {
			return;
		}
		$files = glob( $directory . '*' );
		if ( ! is_array( $files ) ) {
			return;
		}
		$cutoff = time() - ( 2 * HOUR_IN_SECONDS );
		foreach ( $files as $file ) {
			if ( ! is_link( $file ) && is_file( $file ) && filemtime( $file ) < $cutoff ) {
				// Do not delete an archive or lock while its writer holds the lock.
				if ( 'lock' === pathinfo( $file, PATHINFO_EXTENSION ) ) {
					self::cleanup_lock( $file, $cutoff );
					continue;
				}
				$lock_path = $file . '.lock';
				if ( is_link( $lock_path ) ) {
					continue;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- Shared cleanup/writer lock prevents deletion during ZIP append.
				$lock = @fopen( $lock_path, 'c' );
				if ( ! $lock ) {
					continue;
				}
				if ( flock( $lock, LOCK_EX | LOCK_NB ) ) {
					clearstatcache( true, $file );
					if ( ! is_link( $file ) && is_file( $file ) && filemtime( $file ) < $cutoff ) {
						wp_delete_file( $file );
					}
					flock( $lock, LOCK_UN );
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Release the local cleanup lock.
				fclose( $lock );
			}
		}
	}

	/**
	 * Retire an expired idle lock whose output is no longer present.
	 *
	 * @param string $path Lock path in the current site's private directory.
	 * @param int    $cutoff Expiry timestamp.
	 */
	private static function cleanup_lock( string $path, int $cutoff ): void {
		// The bounded request-order lock set must keep stable inodes across all requests.
		if ( 0 === strpos( wp_basename( $path ), 'archive-' ) || is_link( $path ) || is_file( substr( $path, 0, -5 ) ) ) {
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- Check the existing advisory lock before removing it.
		$lock = @fopen( $path, 'r+' );
		if ( ! $lock ) {
			return;
		}
		if ( flock( $lock, LOCK_EX | LOCK_NB ) ) {
			clearstatcache( true, $path );
			$expired = is_file( $path ) && filemtime( $path ) < $cutoff;
			flock( $lock, LOCK_UN );
		} else {
			$expired = false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Windows requires closing before unlinking.
		fclose( $lock );
		if ( $expired ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Compare canonical paths using directory boundaries, including on Windows.
	 *
	 * @param string $path Candidate path.
	 * @param string $root Root path.
	 * @return bool
	 */
	private static function within( string $path, string $root ): bool {
		$path = wp_normalize_path( $path );
		$root = wp_normalize_path( $root );
		if ( '\\' === DIRECTORY_SEPARATOR ) {
			$path = strtolower( $path );
			$root = strtolower( $root );
		}
		return $path === $root || 0 === strpos( $path, trailingslashit( $root ) );
	}

	/**
	 * Return one translatable error without disclosing server paths.
	 *
	 * @return \WP_Error
	 */
	private static function error(): \WP_Error {
		return new \WP_Error( 'ozdemag_imagefilex_private_temp', __( 'A private temporary directory outside the web root is required. Ask your hosting provider to configure a writable system temporary directory.', 'ozd-imagefilex' ) );
	}
}
