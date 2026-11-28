<?php
/**
 * Lets chosen plugins written for the official MCP Adapter plugin run on Site Agent's adapter.
 *
 * @package SiteAgent
 */

namespace SiteAgent;

defined( 'ABSPATH' ) || exit;

/**
 * Site Agent bundles the official WordPress MCP Adapter under its own namespace
 * (SiteAgent\Vendor\WP\MCP) and hook prefix (site_agent_mcp_adapter_), so it never
 * clashes with another copy. Plugins such as GeneratePress AI look for the official
 * adapter instead: the WP\MCP\Core\McpAdapter class and the mcp_adapter_init action.
 *
 * When an administrator allows plugins here (chosen ones, or automatically every
 * plugin whose own MCP is on), or turns on a Site Agent tools group that reads a
 * plugin's own MCP server, Site Agent is enabled, and no official adapter is loaded,
 * this answers to those names: each WP\MCP\* or WP\McpSchema\* class resolves to
 * Site Agent's copy when first used, and mcp_adapter_init fires with Site Agent's
 * adapter for the allowed plugins' callbacks only, so a plugin nobody chose never
 * creates a server. The unprefixed per-server
 * filters reach those servers and never Site Agent's own, and the adapter's
 * general-purpose default server stays off, so nothing here widens Site Agent's tools.
 *
 * A server another plugin creates this way keeps that plugin's address, sign-in and
 * permission checks. Site Agent's tool groups, connection limits and audit history do
 * not apply to it.
 */
final class Adapter_Bridge {
	/** Plugin directory names allowed to create servers on Site Agent's adapter, or AUTOMATIC. */
	const OPTION = 'site_agent_adapter_plugins';
	/** Stored instead of names: every plugin that asks for the adapter, which a plugin does when its own MCP is on. */
	const AUTOMATIC = '*';
	/** The official adapter's class. Present when the MCP Adapter plugin, or a plugin bundling it, is loaded. */
	const ADAPTER = 'WP\\MCP\\Core\\McpAdapter';
	/** The official adapter's init action. */
	const INIT = 'mcp_adapter_init';
	/** Namespaces answered from Site Agent's scoped copy. */
	const PREFIXES = array( 'WP\\MCP\\', 'WP\\McpSchema\\' );
	const SCOPED   = 'SiteAgent\\Vendor\\';
	const SLUG     = '/^[a-z0-9][a-z0-9._-]{0,99}$/';
	/**
	 * Per-server filters passed on to their unprefixed names: argument count, then the server's position.
	 */
	const SERVER_FILTERS = array(
		'initialize_response'  => array( 3, 1 ),
		'tools_list'           => array( 3, 1 ),
		'pre_tool_call'        => array( 4, 3 ),
		'tool_call_result'     => array( 5, 4 ),
		'resources_list'       => array( 3, 1 ),
		'pre_resource_read'    => array( 4, 3 ),
		'resource_read_result' => array( 5, 4 ),
		'prompts_list'         => array( 3, 1 ),
		'pre_prompt_get'       => array( 4, 3 ),
		'prompt_get_result'    => array( 5, 4 ),
	);

	/**
	 * Whether the bridge is answering for the official adapter in this request.
	 *
	 * @var bool
	 */
	private static $active = false;

	/**
	 * Plugins whose callbacks were held back from mcp_adapter_init in this request.
	 *
	 * @var string[]
	 */
	private static $held = array();

	/**
	 * Active plugin directories by plugin directory name, resolved through symbolic links.
	 *
	 * @var array<string, string>|null
	 */
	private static $plugin_dirs = null;

	/**
	 * The active plugin list the directories were read from.
	 *
	 * @var string
	 */
	private static $plugin_dirs_key = '';

	/**
	 * The stored choice: plugin directory names, or array( AUTOMATIC ).
	 *
	 * @return string[]
	 */
	public static function allowed(): array {
		return self::sanitize( get_option( self::OPTION, array() ) );
	}

	/** Whether every plugin that asks for the adapter is allowed. */
	public static function automatic(): bool {
		return array( self::AUTOMATIC ) === self::allowed();
	}

	/**
	 * Plugins allowed in this request: the stored choice, and those whose own server a Site Agent tools group reads.
	 *
	 * @return string[]
	 */
	public static function effective(): array {
		$allowed = self::allowed();
		if ( array( self::AUTOMATIC ) === $allowed ) {
			return $allowed;
		}
		return array_values( array_unique( array_merge( $allowed, self::implied() ) ) );
	}

	/**
	 * Plugins allowed because their Site Agent tools group is on: Fluent plugins whose own servers Site
	 * Agent reads, and GeneratePress AI, so a plugin whose tools you turned on never sees the adapter
	 * without being able to use it.
	 *
	 * @return string[]
	 */
	public static function implied(): array {
		return array_values( array_unique( array_merge( Router::bridged(), GeneratePress_AI::bridged() ) ) );
	}

	/**
	 * Keep valid, unique plugin directory names, or AUTOMATIC alone.
	 *
	 * @param mixed $input Submitted or stored list.
	 * @return string[]
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		if ( in_array( self::AUTOMATIC, $input, true ) ) {
			return array( self::AUTOMATIC );
		}
		$clean = array();
		foreach ( $input as $slug ) {
			if ( is_string( $slug ) && preg_match( self::SLUG, $slug ) ) {
				$clean[] = $slug;
			}
		}
		$clean = array_values( array_unique( $clean ) );
		sort( $clean );
		return $clean;
	}

	/**
	 * Start the bridge after Site Agent's runtime is loaded, when plugins are allowed and no official adapter is loaded.
	 *
	 * Runs early on plugins_loaded, before plugins that check for the adapter there. Plugins load
	 * before plugins_loaded, so an official copy's autoloader is already registered: class_exists()
	 * finds it, and this autoloader, appended after it, never answers for it.
	 */
	public static function init(): void {
		if ( self::$active || ! self::effective() || class_exists( self::ADAPTER ) ) {
			return;
		}
		if ( ! class_exists( self::SCOPED . self::ADAPTER ) ) {
			return;
		}
		spl_autoload_register( array( self::class, 'alias' ) );
		self::$active = true;
		// FluentCRM, FluentCart, FluentCommunity and others also read the official plugin's version constant.
		if ( ! defined( 'WP_MCP_VERSION' ) ) {
			define( 'WP_MCP_VERSION', constant( self::SCOPED . self::ADAPTER . '::VERSION' ) );
		}
		// Before Site Agent's own server, which reads the servers these plugins create.
		add_action( 'site_agent_mcp_adapter_init', array( self::class, 'announce' ), 5 );
		add_filter( 'site_agent_mcp_adapter_default_transport_permission_user_capability', array( self::class, 'transport_capability' ), 10, 2 );
		foreach ( self::SERVER_FILTERS as $hook => $shape ) {
			add_filter(
				'site_agent_mcp_adapter_' . $hook,
				static function ( ...$args ) use ( $hook, $shape ) {
					return self::relay( $hook, $args, $shape[1] );
				},
				10,
				$shape[0]
			);
		}
	}

	/** Whether Site Agent's adapter is answering for the official one in this request. */
	public static function active(): bool {
		return self::$active;
	}

	/**
	 * Resolve an official adapter class name to Site Agent's copy.
	 *
	 * @param string $class_name Requested class, interface or trait.
	 */
	public static function alias( $class_name ): void {
		if ( ! is_string( $class_name ) ) {
			return;
		}
		foreach ( self::PREFIXES as $prefix ) {
			if ( 0 !== strpos( $class_name, $prefix ) ) {
				continue;
			}
			$scoped = self::SCOPED . $class_name;
			if ( class_exists( $scoped ) || interface_exists( $scoped ) || trait_exists( $scoped ) ) {
				class_alias( $scoped, $class_name );
			}
			return;
		}
	}

	/**
	 * Fire the official adapter's init action for the allowed plugins, so they create their servers.
	 *
	 * @param object $adapter Site Agent's adapter.
	 */
	public static function announce( $adapter ): void {
		global $wp_filter;
		$allowed   = self::effective();
		$automatic = array( self::AUTOMATIC ) === $allowed;
		if ( isset( $wp_filter[ self::INIT ] ) && $wp_filter[ self::INIT ] instanceof \WP_Hook ) {
			$callbacks = $wp_filter[ self::INIT ]->callbacks;
			foreach ( $callbacks as $priority => $entries ) {
				foreach ( $entries as $entry ) {
					$origin = self::origin( $entry['function'] );
					// Automatic covers plugins only: never a theme or must-use plugin.
					if ( $automatic ? '' === $origin : ! in_array( $origin, $allowed, true ) ) {
						remove_action( self::INIT, $entry['function'], $priority );
						self::$held[] = $origin;
					}
				}
			}
		}
		/**
		 * The official MCP Adapter's init action, fired with Site Agent's adapter.
		 *
		 * @param object $adapter MCP adapter.
		 */
		do_action( self::INIT, $adapter );
	}

	/**
	 * The transport capability for servers created without a permission callback. Site Agent's server has its own.
	 *
	 * @param mixed $capability Capability.
	 * @param mixed $context    HTTP request context.
	 * @return mixed
	 */
	public static function transport_capability( $capability, $context ) {
		return apply_filters( 'mcp_adapter_default_transport_permission_user_capability', $capability, $context );
	}

	/**
	 * Pass a per-server filter to its unprefixed name, except on Site Agent's own server.
	 *
	 * @param string $hook     Filter name without its prefix.
	 * @param array  $args     Filter arguments.
	 * @param int    $position Position of the server in the arguments.
	 * @return mixed
	 */
	private static function relay( string $hook, array $args, int $position ) {
		$server = $args[ $position ] ?? null;
		if ( is_object( $server ) && method_exists( $server, 'get_server_id' ) && 'site-agent' === $server->get_server_id() ) {
			return $args[0];
		}
		return apply_filters_ref_array( 'mcp_adapter_' . $hook, $args );
	}

	/**
	 * The plugin directory name that defines a callback, or an empty string for themes, must-use plugins and core.
	 *
	 * @param mixed $callback Hook callback.
	 */
	public static function origin( $callback ): string {
		try {
			if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
				$callback = explode( '::', $callback, 2 );
			}
			if ( is_array( $callback ) && 2 === count( $callback ) ) {
				$class      = is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0];
				$reflection = new \ReflectionMethod( $class, (string) $callback[1] );
			} elseif ( $callback instanceof \Closure || is_string( $callback ) ) {
				$reflection = new \ReflectionFunction( $callback );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$reflection = new \ReflectionMethod( $callback, '__invoke' );
			} else {
				return '';
			}
		} catch ( \ReflectionException $exception ) {
			return '';
		}
		$file = (string) $reflection->getFileName();
		if ( '' === $file ) {
			return '';
		}
		$real = realpath( $file );
		$file = wp_normalize_path( false !== $real ? $real : $file );
		foreach ( self::plugin_dirs() as $slug => $dir ) {
			if ( 0 === strpos( $file, $dir . '/' ) ) {
				return $slug;
			}
		}
		return '';
	}

	/** Whether a plugin, by directory name, is active. */
	public static function plugin_active( string $slug ): bool {
		return isset( self::plugin_dirs()[ $slug ] );
	}

	/**
	 * Active plugins' directories, keyed by directory name.
	 *
	 * @return array<string, string>
	 */
	private static function plugin_dirs(): array {
		$plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$key = md5( (string) wp_json_encode( $plugins ) );
		if ( null !== self::$plugin_dirs && $key === self::$plugin_dirs_key ) {
			return self::$plugin_dirs;
		}
		self::$plugin_dirs_key = $key;
		self::$plugin_dirs     = array();
		foreach ( $plugins as $plugin ) {
			$slug = dirname( (string) $plugin );
			if ( '.' === $slug || '' === $slug ) {
				continue;
			}
			$dir                        = WP_PLUGIN_DIR . '/' . $slug;
			$real                       = realpath( $dir );
			self::$plugin_dirs[ $slug ] = untrailingslashit( wp_normalize_path( false !== $real ? $real : $dir ) );
		}
		return self::$plugin_dirs;
	}

	/**
	 * Plugins that wait for the official adapter on this request, keyed by directory name, with their names.
	 *
	 * @return array<string, string>
	 */
	public static function consumers(): array {
		global $wp_filter;
		$origins = self::$held;
		if ( isset( $wp_filter[ self::INIT ] ) && $wp_filter[ self::INIT ] instanceof \WP_Hook ) {
			foreach ( $wp_filter[ self::INIT ]->callbacks as $entries ) {
				foreach ( $entries as $entry ) {
					$origins[] = self::origin( $entry['function'] );
				}
			}
		}
		$slugs = array();
		foreach ( $origins as $slug ) {
			if ( '' !== $slug && 'site-agent' !== $slug ) {
				$slugs[ $slug ] = $slug;
			}
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$names = array();
		foreach ( get_plugins() as $file => $data ) {
			$names[ dirname( $file ) ] = (string) $data['Name'];
		}
		$out = array();
		foreach ( $slugs as $slug ) {
			$out[ $slug ] = $names[ $slug ] ?? $slug;
		}
		asort( $out );
		return $out;
	}

	/**
	 * Why the bridge is or is not answering, for the settings screen.
	 *
	 * @return string One of active, official, off, site_agent_off.
	 */
	public static function state(): string {
		if ( self::$active ) {
			return 'active';
		}
		if ( class_exists( self::ADAPTER ) ) {
			return 'official';
		}
		return self::effective() ? 'site_agent_off' : 'off';
	}

	/**
	 * Servers allowed plugins created on Site Agent's adapter in this request, keyed by server ID.
	 *
	 * The adapter creates servers while REST routes register, so this is empty before then.
	 *
	 * @return array<string, array{name: string, url: string}>
	 */
	public static function servers(): array {
		if ( ! self::$active || ! did_action( self::INIT ) ) {
			return array();
		}
		$adapter = call_user_func( array( self::SCOPED . self::ADAPTER, 'instance' ) );
		$servers = array();
		foreach ( (array) $adapter->get_servers() as $id => $server ) {
			if ( 'site-agent' === $id || ! is_object( $server ) ) {
				continue;
			}
			$servers[ (string) $id ] = array(
				'name' => (string) $server->get_server_name(),
				'url'  => rest_url( trim( (string) $server->get_server_route_namespace(), '/' ) . '/' . trim( (string) $server->get_server_route(), '/' ) ),
			);
		}
		return $servers;
	}
}
