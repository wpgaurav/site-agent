<?php
/**
 * The AI app companion, packaged for this site on download.
 *
 * @package SiteAgent
 */

namespace SiteAgent;

defined( 'ABSPATH' ) || exit;

/**
 * The companion (companion/site-agent) packages Site Agent for AI app hosts that install plugin
 * packages, such as ChatGPT and Codex: its listing, icon, MCP connection and a WordPress workflow
 * skill. The source names gauravtiwari.org's endpoint, so an administrator's download rewrites
 * that address in every text file to this site's endpoint. It carries no credentials: the app
 * signs in with OAuth, or the user adds an Application Password in the app.
 */
final class Companion {
	const ACTION = 'site_agent_companion';
	/** The endpoint the source files name. */
	const SOURCE_ENDPOINT = 'https://gauravtiwari.org/wp-json/site-agent/v1/mcp';
	/** Files rewritten with this site's endpoint. */
	const TEXT = array( 'json', 'md' );

	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'download' ) );
	}

	public static function source(): string {
		return SITE_AGENT_DIR . 'companion/site-agent/';
	}

	/** The companion ships with the plugin and the server can write a ZIP. */
	public static function available(): bool {
		return is_readable( self::source() . 'plugin.json' )
			&& ( class_exists( 'ZipArchive' ) || is_readable( ABSPATH . 'wp-admin/includes/class-pclzip.php' ) );
	}

	public static function download_url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
	}

	public static function filename(): string {
		return 'site-agent-companion-' . SITE_AGENT_VERSION . '.zip';
	}

	/**
	 * The package's files: path inside the ZIP => contents.
	 *
	 * @return array<string, string>
	 */
	public static function files(): array {
		$source = self::source();
		$files  = array();
		if ( ! is_dir( $source ) ) {
			return $files;
		}
		$endpoint = untrailingslashit( rest_url( 'site-agent/v1/mcp' ) );
		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $source, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || $file->isLink() ) {
				continue;
			}
			$relative = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $source ) ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading bundled plugin files from local disk.
			$contents = (string) file_get_contents( $file->getPathname() );
			if ( in_array( strtolower( $file->getExtension() ), self::TEXT, true ) ) {
				$contents = str_replace( self::SOURCE_ENDPOINT, $endpoint, $contents );
			}
			$files[ 'site-agent/' . $relative ] = $contents;
		}
		// The plugin's license, as the release build adds it.
		if ( is_readable( SITE_AGENT_DIR . 'LICENSE' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a bundled plugin file from local disk.
			$files['site-agent/LICENSE'] = (string) file_get_contents( SITE_AGENT_DIR . 'LICENSE' );
		}
		ksort( $files );
		return $files;
	}

	/**
	 * Write the package to a ZIP file.
	 *
	 * @return true|\WP_Error
	 */
	public static function build( string $path ) {
		$files = self::files();
		if ( ! $files ) {
			return new \WP_Error( 'site_agent_companion_missing', __( 'The companion files are not in this copy of Site Agent.', 'site-agent' ) );
		}
		if ( class_exists( 'ZipArchive' ) ) {
			$zip = new \ZipArchive();
			if ( true !== $zip->open( $path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
				return new \WP_Error( 'site_agent_companion_zip', __( 'The companion package could not be written.', 'site-agent' ) );
			}
			foreach ( $files as $name => $contents ) {
				$zip->addFromString( $name, $contents );
			}
			return $zip->close() ? true : new \WP_Error( 'site_agent_companion_zip', __( 'The companion package could not be written.', 'site-agent' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
		$entries = array();
		foreach ( $files as $name => $contents ) {
			$entries[] = array(
				PCLZIP_ATT_FILE_NAME    => $name,
				PCLZIP_ATT_FILE_CONTENT => $contents,
			);
		}
		$archive = new \PclZip( $path );
		return 0 !== $archive->create( $entries ) ? true : new \WP_Error( 'site_agent_companion_zip', __( 'The companion package could not be written.', 'site-agent' ) );
	}

	/** Send this site's companion package to an administrator. */
	public static function download(): void {
		if ( ! Permissions::administrator() ) {
			wp_die( esc_html__( 'Only administrators can download the Site Agent companion.', 'site-agent' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$path   = wp_tempnam( 'site-agent-companion.zip' );
		$result = self::build( $path );
		if ( is_wp_error( $result ) ) {
			wp_delete_file( $path );
			wp_die( esc_html( $result->get_error_message() ) );
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . self::filename() . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streaming a temporary file this request created.
		readfile( $path );
		wp_delete_file( $path );
		exit;
	}
}
