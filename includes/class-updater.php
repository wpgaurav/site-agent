<?php
/**
 * FluentCart updates through native WordPress upgrader hooks.
 *
 * @package SiteAgent
 */

namespace SiteAgent;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Hashing extracted package files on local disk.
/** Refresh protected package URLs before downloads and verify extracted identity. */
final class Updater {
	const CACHE = 'site_agent_update_metadata';
	/** The public release (version and changelog, never a package), looked up without a license. */
	const RELEASE = 'site_agent_update_release';
	/** The plugin's Update URI host. WordPress calls update_plugins_{host} once per update check. */
	const HOST = 'gauravtiwari.org';
	/** Seconds to remember a failed update request so an unreachable store cannot stall admin pages. */
	const FAILURE_TTL = 900;
	/**
	 * Base64 Ed25519 public key that release packages must be signed with (bin/release-key.php).
	 * Empty disables signature enforcement. Once set, bin/build.sh refuses to build unsigned packages.
	 */
	const PUBLIC_KEY = '';
	const SIGNATURE  = 'signature.json';

	/**
	 * Guard against recursive metadata requests.
	 *
	 * @var bool
	 */
	private static $fetching = false;

	public static function init(): void {
		add_filter( 'update_plugins_' . self::HOST, array( self::class, 'update' ), 10, 3 );
		add_filter( 'plugins_api', array( self::class, 'information' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( self::class, 'download' ), 10, 4 );
		add_filter( 'upgrader_source_selection', array( self::class, 'source' ), 10, 4 );
		add_filter( 'auto_update_plugin', array( self::class, 'auto_update' ), 20, 2 );
		add_action( 'in_plugin_update_message-' . plugin_basename( SITE_AGENT_FILE ), array( self::class, 'row_message' ), 10, 2 );
		add_action( 'delete_site_transient_update_plugins', array( self::class, 'clear_cache' ) );
	}

	public static function clear_cache(): void {
		delete_transient( self::CACHE );
		delete_transient( self::RELEASE );
	}

	/** Why an offered update has no package, shown wherever WordPress lists it. */
	public static function license_message(): string {
		return __( 'Activate your Site Agent license to update. Add your key under Tools > Site Agent > License and updates.', 'site-agent' );
	}

	/**
	 * Validate a store answer as a Site Agent release.
	 *
	 * @param mixed $response Decoded store response.
	 * @return array|\WP_Error
	 */
	private static function validated( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$version = (string) ( $response['new_version'] ?? '' );
		if ( 'site-agent' !== ( $response['slug'] ?? '' ) || ( isset( $response['product_id'] ) && License::PRODUCT_ID !== (int) $response['product_id'] ) || ! preg_match( '/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/D', $version ) ) {
			return new \WP_Error( 'site_agent_update_identity', __( 'The update metadata does not identify a Site Agent release.', 'site-agent' ) );
		}
		// Keep only expected metadata. Never cache echoed credentials from a server.
		return array_intersect_key( $response, array_flip( array( 'new_version', 'slug', 'product_id', 'requires', 'requires_php', 'tested', 'sections', 'icons', 'banners', 'license_status' ) ) );
	}

	/**
	 * The latest public release, looked up without a license so unlicensed sites still see new
	 * versions. Sends only the product ID and installed version. Never carries a package.
	 *
	 * @return array|\WP_Error|null
	 */
	public static function release() {
		if ( self::$fetching ) {
			return null;
		}
		$cached = get_transient( self::RELEASE );
		if ( is_array( $cached ) && ( $cached['version'] ?? '' ) === SITE_AGENT_VERSION ) {
			if ( isset( $cached['error'] ) ) {
				return new \WP_Error( (string) $cached['error'], __( 'The update server could not be reached recently. WordPress will try again later.', 'site-agent' ) );
			}
			return $cached['data'];
		}
		self::$fetching = true;
		try {
			$data = self::validated( License::request( 'get_license_version', array(), false ) );
			if ( is_wp_error( $data ) ) {
				set_transient(
					self::RELEASE,
					array(
						'version' => SITE_AGENT_VERSION,
						'error'   => $data->get_error_code(),
					),
					self::FAILURE_TTL
				);
				return $data;
			}
			$data['package'] = '';
			set_transient(
				self::RELEASE,
				array(
					'version' => SITE_AGENT_VERSION,
					'data'    => $data,
				),
				4 * HOUR_IN_SECONDS
			);
			return $data;
		} finally {
			self::$fetching = false;
		}
	}

	/**
	 * The release to show: licensed metadata when this site has an update license, else the public one.
	 *
	 * @return array|\WP_Error|null
	 */
	public static function offer() {
		return License::credentials() ? self::metadata() : self::release();
	}

	/** The R2 bucket FluentCart serves licensed packages from, on the store's Cloudflare account. */
	const PACKAGE_BUCKET_HOST = 'gauravtiwari-org-fluentcart.a6f90b6ea3dd1ee17fbca66a01108b5c.r2.cloudflarestorage.com';

	public static function package_allowed( string $url ): bool {
		$parts = wp_parse_url( $url );
		if ( ! $parts || 'https' !== ( $parts['scheme'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) || ( isset( $parts['port'] ) && 443 !== $parts['port'] ) ) {
			return false;
		}
		$host = strtolower( $parts['host'] ?? '' );
		// The store's own bucket only: R2 bucket names are unique per account, so pin the account too.
		return in_array( $host, array( 'gauravtiwari.org', self::PACKAGE_BUCKET_HOST ), true );
	}

	public static function metadata( bool $force = false ) {
		$credentials = License::credentials();
		if ( ! $credentials || self::$fetching ) {
			return null;
		}
		$identity = hash( 'sha256', home_url( '/' ) . wp_json_encode( $credentials ) . SITE_AGENT_VERSION );
		$cached   = get_transient( self::CACHE );
		$current  = is_array( $cached ) && ( $cached['identity'] ?? '' ) === $identity;
		if ( ! $force && $current ) {
			if ( isset( $cached['error'] ) ) {
				return new \WP_Error( (string) $cached['error'], __( 'The update server could not be reached recently. WordPress will try again later.', 'site-agent' ) );
			}
			return $cached['data'];
		}
		self::$fetching = true;
		try {
			$response = License::request( 'get_license_version', $credentials );
			// A forced refresh runs while WordPress is in maintenance mode. On the store's own site that
			// request gets HTTP 503, so keep the metadata validated by the update check instead.
			if ( is_wp_error( $response ) && $force && $current && isset( $cached['data'] ) ) {
				return $cached['data'];
			}
			$data = self::validated( $response );
			if ( is_wp_error( $data ) ) {
				set_transient(
					self::CACHE,
					array(
						'identity' => $identity,
						'error'    => $data->get_error_code(),
					),
					self::FAILURE_TTL
				);
				return $data;
			}
			$package         = (string) ( $response['package'] ?? $response['download_link'] ?? '' );
			$data['package'] = 'valid' === ( $response['license_status'] ?? '' ) && self::package_allowed( $package ) ? $package : '';
			set_transient(
				self::CACHE,
				array(
					'identity' => $identity,
					'data'     => $data,
				),
				3 * HOUR_IN_SECONDS
			);
			return $data;
		} finally {
			self::$fetching = false;
		}
	}

	/**
	 * Answer WordPress's update check for this plugin's Update URI host.
	 *
	 * A newer release is always listed. Without a valid license its package is empty and its
	 * upgrade notice says how to get one; download() and auto_update() refuse to install it.
	 *
	 * @param mixed  $update      Update data from another handler, or false.
	 * @param array  $plugin_data Plugin headers.
	 * @param string $plugin_file Plugin basename.
	 * @return mixed
	 */
	public static function update( $update, $plugin_data, $plugin_file ) {
		unset( $plugin_data );
		if ( plugin_basename( SITE_AGENT_FILE ) !== $plugin_file ) {
			return $update;
		}
		$data = self::offer();
		if ( ! $data || is_wp_error( $data ) ) {
			return $update;
		}
		$newer = version_compare( $data['new_version'], SITE_AGENT_VERSION, '>' );
		$entry = array(
			'slug'         => 'site-agent',
			'version'      => $newer ? $data['new_version'] : SITE_AGENT_VERSION,
			'url'          => License::PRODUCT,
			'package'      => $newer ? (string) ( $data['package'] ?? '' ) : '',
			'requires'     => $data['requires'] ?? '6.9',
			'requires_php' => $data['requires_php'] ?? '8.0',
			'tested'       => $data['tested'] ?? '',
			'icons'        => $data['icons'] ?? array(),
			'banners'      => $data['banners'] ?? array(),
		);
		if ( $newer && '' === $entry['package'] ) {
			$entry['upgrade_notice'] = self::license_message();
		}
		return $entry;
	}

	/**
	 * Never queue an automatic update that has no package.
	 *
	 * @param bool|null $update Whether to update.
	 * @param object    $item   Update offer.
	 * @return bool|null
	 */
	public static function auto_update( $update, $item ) {
		if ( is_object( $item ) && ( $item->plugin ?? '' ) === plugin_basename( SITE_AGENT_FILE ) && empty( $item->package ) ) {
			return false;
		}
		return $update;
	}

	/**
	 * Add the license line under the Plugins screen's "Automatic update is unavailable" row.
	 *
	 * @param array  $plugin_data Plugin data.
	 * @param object $response    Update offer.
	 */
	public static function row_message( $plugin_data, $response ): void {
		unset( $plugin_data );
		if ( ! is_object( $response ) || ! empty( $response->package ) ) {
			return;
		}
		printf(
			' %s',
			wp_kses(
				sprintf(
					/* translators: %s: License and updates screen URL. */
					__( '<a href="%s">Activate your Site Agent license</a> to update.', 'site-agent' ),
					esc_url( Admin::url( 'license' ) )
				),
				array( 'a' => array( 'href' => true ) )
			)
		);
	}

	public static function information( $result, string $action, $args ) {
		if ( 'plugin_information' !== $action || 'site-agent' !== ( $args->slug ?? '' ) ) {
			return $result;
		}
		$data = self::offer();
		if ( ! $data || is_wp_error( $data ) ) {
			return $result;
		}
		return (object) array(
			'name'          => 'Site Agent',
			'slug'          => 'site-agent',
			'version'       => $data['new_version'],
			'author'        => 'Gaurav Tiwari',
			'homepage'      => License::PRODUCT,
			'requires'      => $data['requires'] ?? '6.9',
			'requires_php'  => $data['requires_php'] ?? '8.0',
			'download_link' => (string) ( $data['package'] ?? '' ),
			'sections'      => array(
				'description' => wp_kses_post( $data['sections']['description'] ?? '' ),
				'changelog'   => wp_kses_post( $data['sections']['changelog'] ?? '' ),
			),
			'icons'         => $data['icons'] ?? array(),
			'banners'       => $data['banners'] ?? array(),
		);
	}

	public static function download( $reply, string $package, $upgrader, array $extra ) {
		if ( false !== $reply || ( $extra['plugin'] ?? '' ) !== plugin_basename( SITE_AGENT_FILE ) ) {
			return $reply;
		}
		if ( ! License::credentials() ) {
			return new \WP_Error( 'site_agent_license_required', self::license_message() );
		}
		$data = self::metadata( true );
		if ( is_array( $data ) && empty( $data['package'] ) && version_compare( $data['new_version'], SITE_AGENT_VERSION, '>' ) ) {
			return new \WP_Error( 'site_agent_license_required', self::license_message() );
		}
		if ( ! $data || is_wp_error( $data ) || empty( $data['package'] ) || ! version_compare( $data['new_version'], SITE_AGENT_VERSION, '>' ) ) {
			return new \WP_Error( 'site_agent_update_unavailable', __( 'A licensed Site Agent update is not available. Check the update license and try again.', 'site-agent' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = self::fetch_package( $data['package'] );
		return is_wp_error( $file ) ? new \WP_Error( 'site_agent_update_download', __( 'The Site Agent update could not be downloaded. Try again.', 'site-agent' ) ) : $file;
	}

	/**
	 * Download a package to a temporary file. Every hop, the first URL and each redirect, must be
	 * an allowed package host: download_url() would follow redirects anywhere after the first.
	 *
	 * @return string|\WP_Error Temporary file path.
	 */
	public static function fetch_package( string $url ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		for ( $hop = 0; $hop < 3; ++$hop ) {
			if ( ! self::package_allowed( $url ) ) {
				return new \WP_Error( 'site_agent_update_host', __( 'The update package is not hosted where Site Agent updates come from.', 'site-agent' ) );
			}
			$file = wp_tempnam( 'site-agent-update.zip' );
			if ( ! $file ) {
				return new \WP_Error( 'site_agent_update_download', __( 'The Site Agent update could not be downloaded. Try again.', 'site-agent' ) );
			}
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 120,
					'redirection'         => 0,
					'stream'              => true,
					'filename'            => $file,
					'limit_response_size' => 64 * MB_IN_BYTES,
				)
			);
			$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			if ( 200 === $status ) {
				return $file;
			}
			wp_delete_file( $file );
			$location = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_header( $response, 'location' );
			if ( ! in_array( $status, array( 301, 302, 303, 307, 308 ), true ) || '' === $location ) {
				return new \WP_Error( 'site_agent_update_download', __( 'The Site Agent update could not be downloaded. Try again.', 'site-agent' ) );
			}
			$url = \WP_Http::make_absolute_url( $location, $url );
		}
		return new \WP_Error( 'site_agent_update_download', __( 'The Site Agent update could not be downloaded. Try again.', 'site-agent' ) );
	}

	public static function source( $source, string $remote, $upgrader, array $extra ) {
		if ( ( $extra['plugin'] ?? '' ) !== plugin_basename( SITE_AGENT_FILE ) || ! is_string( $source ) ) {
			return $source;
		}
		$main = trailingslashit( $source ) . 'site-agent.php';
		$data = self::metadata();
		if ( ! is_file( $main ) || ! $data || is_wp_error( $data ) ) {
			return new \WP_Error( 'site_agent_update_package', __( 'The update does not contain a valid Site Agent plugin.', 'site-agent' ) );
		}
		$header = get_file_data(
			$main,
			array(
				'name'    => 'Plugin Name',
				'version' => 'Version',
			)
		);
		if ( 'Site Agent' !== $header['name'] || $header['version'] !== $data['new_version'] || ! version_compare( $header['version'], SITE_AGENT_VERSION, '>' ) ) {
			return new \WP_Error( 'site_agent_update_package', __( 'The extracted package does not match the offered Site Agent release.', 'site-agent' ) );
		}
		if ( '' !== self::PUBLIC_KEY ) {
			$verified = self::verify_package( $source, $header['version'], self::PUBLIC_KEY );
			if ( is_wp_error( $verified ) ) {
				return $verified;
			}
		}
		return $source;
	}

	/**
	 * The signed message: a format line, the version, then "sha256  path" lines sorted by path.
	 * bin/sign-package.php builds the same message.
	 *
	 * @param string                $version Release version.
	 * @param array<string, string> $files   SHA-256 hashes keyed by relative path.
	 */
	public static function package_message( string $version, array $files ): string {
		ksort( $files, SORT_STRING );
		$lines = array( 'site-agent-package-v1', $version );
		foreach ( $files as $path => $hash ) {
			$lines[] = $hash . '  ' . $path;
		}
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Verify that an extracted package is exactly the set of files signed for this version.
	 *
	 * @return true|\WP_Error
	 */
	public static function verify_package( string $directory, string $version, string $public_key ) {
		$fail     = new \WP_Error( 'site_agent_update_signature', __( 'The update package signature is missing or invalid, so it was not installed.', 'site-agent' ) );
		$manifest = trailingslashit( $directory ) . self::SIGNATURE;
		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) || ! is_file( $manifest ) || filesize( $manifest ) > 1048576 ) {
			return $fail;
		}
		$data = json_decode( (string) file_get_contents( $manifest ), true );
		if ( ! is_array( $data ) || ( $data['version'] ?? '' ) !== $version || ! isset( $data['files'], $data['signature'] ) || ! is_array( $data['files'] ) || ! is_string( $data['signature'] ) ) {
			return $fail;
		}
		// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding a signature and public key, never code.
		$signature = base64_decode( $data['signature'], true );
		$key       = base64_decode( $public_key, true );
		// phpcs:enable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! is_string( $signature ) || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $signature ) || ! is_string( $key ) || SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen( $key ) ) {
			return $fail;
		}
		if ( ! sodium_crypto_sign_verify_detached( $signature, self::package_message( $version, $data['files'] ), $key ) ) {
			return $fail;
		}
		$found = array();
		$root  = strlen( trailingslashit( $directory ) );
		$items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $directory, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $items as $item ) {
			$relative = str_replace( '\\', '/', substr( $item->getPathname(), $root ) );
			if ( $item->isLink() ) {
				return $fail;
			}
			if ( $item->isFile() && self::SIGNATURE !== $relative ) {
				$found[ $relative ] = hash_file( 'sha256', $item->getPathname() );
			}
		}
		ksort( $found, SORT_STRING );
		$expected = $data['files'];
		ksort( $expected, SORT_STRING );
		return $found === $expected ? true : $fail;
	}
}
