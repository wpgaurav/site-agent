<?php
/**
 * Site Agent as the one MCP URL that Fluent plugins' own MCP screens recommend.
 *
 * @package SiteAgent
 */

namespace SiteAgent;

defined( 'ABSPATH' ) || exit;

/**
 * FluentCRM, FluentCart, FluentCommunity and FluentPlayer each have an MCP settings screen that
 * leads with "FluentHub": one URL for every Fluent plugin, with sign-in through WordPress. They
 * read that connection only through FluentHub's published filters (fluent_kit/mcp_hub_state and
 * fluent_kit/mcp_hub_enable, contract version 1), never its classes.
 *
 * While FluentHub itself is not active, Site Agent answers those filters, so each screen shows
 * Site Agent's endpoint, its OAuth sign-in and its connected apps instead of asking for another
 * plugin, and their FluentHub wording names Site Agent. The served tools are Site Agent's router
 * tools for each plugin (see Router), behind that plugin's own MCP switch and its Site Agent tools
 * group. "Turn on" from a Fluent screen switches on those tools groups, or the plugin's own MCP,
 * for an administrator. It never switches Site Agent itself on, never turns anything off, and
 * never changes OAuth.
 */
final class Fluent_Hub {
	/** FluentHub's plugin directory. When it is active it is the hub, and Site Agent stays out of the way. */
	const TOOLKIT = 'fluent-toolkit';
	/** Text domains whose FluentHub wording names Site Agent while it is the hub. */
	const DOMAINS = array( 'fluent-crm', 'fluent-cart', 'fluent-community', 'fluent-player', 'fluentcampaign-pro', 'fluent-cart-pro', 'fluent-community-pro', 'fluent-player-pro' );
	/** Hub card wording that only needs the hub's name changed. */
	const RENAME = array(
		'FluentHub',
		'FluentHub %s',
		'FluentHub sign-in',
		'Open FluentHub',
		'Manage connections in FluentHub',
		'Turn on FluentHub sign-in',
		'Sign-in is switched off in FluentHub.',
		'The FluentHub MCP server is off. A site administrator can turn it on.',
		'The FluentHub MCP server is on.',
		'FluentHub does not know this plugin.',
		'FluentHub is not active on this site.',
		'FluentHub is active',
		'FluentHub is active, so this switch also appears on its MCP page.',
		'FluentHub can give AI apps one URL for this site, with sign-in through WordPress and no password to copy. Its MCP server is off.',
		'FluentHub needs a newer MCP adapter before this can be turned on.',
		'FluentHub needs a newer MCP adapter for it.',
		'It is not ready on this site yet. Reload this page, or check FluentHub.',
	);

	/** Answer FluentHub's filters while FluentHub is not active and a Fluent plugin Site Agent serves is. */
	public static function init(): void {
		if ( defined( 'FLUENT_TOOLKIT_VERSION' ) || Adapter_Bridge::plugin_active( self::TOOLKIT ) || ! self::groups() ) {
			return;
		}
		add_filter( 'fluent_kit/mcp_hub_state', array( self::class, 'state' ), 10, 2 );
		add_filter( 'fluent_kit/mcp_hub_enable', array( self::class, 'enable' ), 10, 3 );
		foreach ( self::DOMAINS as $domain ) {
			add_filter( 'gettext_' . $domain, array( self::class, 'text' ), 10, 2 );
		}
	}

	/**
	 * Fluent plugins Site Agent can serve that are active, keyed by their MCP slug, with their tools group.
	 *
	 * @return array<string, string>
	 */
	private static function groups(): array {
		$groups = array();
		foreach ( Router::PARTNERS as $group => $partner ) {
			if ( '' !== $partner['server'] && Router::available( $group ) ) {
				$groups[ $partner['slug'] ] = $group;
			}
		}
		return $groups;
	}

	/** Whether a Fluent plugin's own MCP switch is on. */
	private static function product_enabled( string $slug ): bool {
		if ( 'fluent-crm' === $slug ) {
			// FluentCRM's switch, which FluentHub reads directly too.
			return function_exists( 'fluentcrm_get_option' ) && 'yes' === fluentcrm_get_option( 'mcp_enabled', 'yes' );
		}
		$handler = self::handlers()[ $slug ] ?? null;
		if ( is_array( $handler ) && isset( $handler['get_enabled'] ) && is_callable( $handler['get_enabled'] ) ) {
			return (bool) call_user_func( $handler['get_enabled'] );
		}
		foreach ( self::announced() as $product ) {
			if ( $slug === ( $product['slug'] ?? '' ) ) {
				return ! empty( $product['mcp_enabled'] );
			}
		}
		return false;
	}

	/**
	 * Products' own switch handlers, as they offer them to FluentHub.
	 *
	 * @return array<string, mixed>
	 */
	private static function handlers(): array {
		$handlers = apply_filters( 'fluent_kit/mcp_toggle_handlers', array() ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- FluentHub's published hook.
		return is_array( $handlers ) ? $handlers : array();
	}

	/**
	 * Products as they announce themselves to FluentHub.
	 *
	 * @return array<int, array>
	 */
	private static function announced(): array {
		$products = apply_filters( 'fluent_kit/mcp_products', array() ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- FluentHub's published hook.
		return array_values( array_filter( is_array( $products ) ? $products : array(), 'is_array' ) );
	}

	/** A Fluent plugin's MCP-public tools, counted from its abilities. */
	private static function tools_count( string $group ): int {
		$prefix = Router::PARTNERS[ $group ]['prefix'];
		$count  = 0;
		foreach ( function_exists( 'wp_get_abilities' ) ? wp_get_abilities() : array() as $ability ) {
			$meta = $ability->get_meta();
			if ( 0 === strpos( $ability->get_name(), $prefix ) && ! empty( $meta['mcp']['public'] ) ) {
				++$count;
			}
		}
		return $count;
	}

	/** The name an AI app gives this site's Site Agent connection; it carries the site address, so two sites differ. */
	private static function server_name(): string {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$key  = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', (string) preg_replace( '/^www\./', '', $host ) ), '-' );
		if ( strlen( $key ) > 20 ) {
			$key = rtrim( substr( $key, 0, 13 ), '-' ) . '-' . substr( md5( $host ), 0, 6 );
		}
		return '' === $key ? 'site-agent' : 'site-agent-' . $key;
	}

	/**
	 * Connection instructions per AI app, with the endpoint alone: each app signs in with OAuth.
	 *
	 * @return array<int, array{key: string, label: string, note: string, snippet: string}>
	 */
	private static function clients( string $endpoint ): array {
		$name = self::server_name();
		return array(
			array(
				'key'     => 'claude',
				'label'   => 'Claude',
				'note'    => __( 'Claude, Claude Desktop and Claude mobile: add a custom connector, then sign in to WordPress when Claude asks.', 'site-agent' ),
				'snippet' => "Settings > Connectors > Add custom connector\n\nName: {$name}\nURL:  {$endpoint}",
			),
			array(
				'key'     => 'claude-code',
				'label'   => 'Claude Code',
				'note'    => __( 'Run this, then sign in to WordPress from /mcp in Claude Code.', 'site-agent' ),
				'snippet' => "claude mcp add --transport http {$name} {$endpoint}",
			),
			array(
				'key'     => 'chatgpt',
				'label'   => 'ChatGPT',
				'note'    => __( 'Create a connector with OAuth authentication, then sign in to WordPress when ChatGPT asks.', 'site-agent' ),
				'snippet' => "Settings > Apps & Connectors > Create\n\nName:           {$name}\nMCP Server URL: {$endpoint}\nAuthentication: OAuth",
			),
			array(
				'key'     => 'cursor',
				'label'   => 'Cursor',
				'note'    => __( 'Add this to mcp.json. Cursor opens the WordPress sign-in page.', 'site-agent' ),
				'snippet' => (string) wp_json_encode( array( 'mcpServers' => array( $name => array( 'url' => $endpoint ) ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
			),
			array(
				'key'     => 'codex',
				'label'   => 'Codex',
				'note'    => __( 'Add this to ~/.codex/config.toml, then run codex mcp login with the same name.', 'site-agent' ),
				'snippet' => "[mcp_servers.{$name}]\nurl = \"{$endpoint}\"",
			),
			array(
				'key'     => 'generic',
				'label'   => __( 'Other apps', 'site-agent' ),
				'note'    => __( 'Any MCP app with Streamable HTTP and OAuth sign-in can connect with the URL alone.', 'site-agent' ),
				'snippet' => "URL:     {$endpoint}\nSign-in: OAuth 2.1 (the app opens a WordPress sign-in page)",
			),
		);
	}

	/**
	 * FluentHub's state for a Fluent plugin's MCP screen, with Site Agent as the hub.
	 *
	 * @param mixed  $state Another hub's answer, or null.
	 * @param string $slug  The asking plugin's MCP slug.
	 * @return mixed
	 */
	public static function state( $state, $slug = '' ) {
		if ( null !== $state ) {
			return $state;
		}
		$slug      = is_string( $slug ) ? $slug : '';
		$groups    = self::groups();
		$config    = Config::get();
		$on        = ! Config::locked() && ! empty( $config['enabled'] );
		$supported = function_exists( 'wp_register_ability' ) && is_readable( SITE_AGENT_DIR . 'runtime/autoload.php' );
		$group     = $groups[ $slug ] ?? '';
		$enabled   = $on && '' !== $group && ! empty( $config[ $group ] ) && Config::group_available( $group );
		$https     = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
		$local     = 'local' === wp_get_environment_type();
		$oauth     = ! empty( $config['oauth'] );
		$sign_in   = $enabled && $oauth && ( $https || $local );
		$admin     = Permissions::administrator();
		$endpoint  = rest_url( 'site-agent/v1/mcp' );
		if ( ! $supported ) {
			$sign_in_reason = 'hub_unavailable';
		} elseif ( ! $enabled ) {
			$sign_in_reason = 'hub_off';
		} elseif ( ! $oauth ) {
			$sign_in_reason = 'off';
		} else {
			// Site Agent refuses remote connections over plain HTTP.
			$sign_in_reason = $https || $local ? '' : 'https_required';
		}
		$products = array();
		foreach ( $groups as $product_slug => $product_group ) {
			$product_on = self::product_enabled( $product_slug );
			$served     = $on && ! empty( $config[ $product_group ] ) && Config::group_available( $product_group ) && $product_on;
			$products[] = array(
				'slug'        => $product_slug,
				'name'        => Router::PARTNERS[ $product_group ]['title'],
				'active'      => true,
				'mcp_enabled' => $product_on,
				'included'    => true,
				'served'      => $served,
				'tools_count' => self::tools_count( $product_group ),
				'can_enable'  => $admin && $on && ! $served,
			);
		}
		$served = '' !== $group && self::product_enabled( $slug ) && $enabled;
		return array(
			'version'          => 1,
			'ready'            => $sign_in && $served,
			'hub'              => array(
				'enabled'      => $enabled,
				'supported'    => $supported,
				'reason'       => $supported ? ( $enabled ? '' : 'off' ) : 'adapter_missing',
				'endpoint_url' => $endpoint,
				'server_name'  => self::server_name(),
			),
			'sign_in'          => array(
				'enabled'   => $oauth,
				'available' => $sign_in,
				'reason'    => $sign_in_reason,
				'https'     => $https,
			),
			'product'          => array(
				'known'    => '' !== $group,
				'included' => '' !== $group,
			),
			'user_can_connect' => $admin,
			'can_manage'       => $admin,
			'manage_url'       => admin_url( 'tools.php?page=site-agent' ),
			'profile_url'      => admin_url( 'tools.php?page=site-agent#site-agent-oauth' ),
			'clients'          => self::clients( $endpoint ),
			'products'         => $products,
		);
	}

	/**
	 * Turn on, from a Fluent plugin's MCP screen, Site Agent's tools for Fluent plugins ("hub") or one plugin's own MCP.
	 *
	 * @param mixed  $result  Another hub's answer, or null.
	 * @param string $product The asking plugin's MCP slug.
	 * @param string $target  "hub", or the MCP slug of the plugin to turn on.
	 * @return mixed
	 */
	public static function enable( $result, $product = '', $target = 'hub' ) {
		if ( null !== $result ) {
			return $result;
		}
		$product = is_string( $product ) ? $product : '';
		$target  = is_string( $target ) && '' !== $target ? $target : 'hub';
		$done    = static function () use ( $product ) {
			return array(
				'status' => 'done',
				'reason' => '',
				'state'  => self::state( null, $product ),
			);
		};
		if ( ! Permissions::administrator() ) {
			return array(
				'status' => 'forbidden',
				'reason' => 'capability',
			);
		}
		$config = Config::get();
		if ( Config::locked() || empty( $config['enabled'] ) ) {
			return array(
				'status'  => 'forbidden',
				'reason'  => 'product_refused',
				'message' => __( 'Site Agent is off. Turn it on under Tools > Site Agent first; this button then turns on its tools for your Fluent plugins.', 'site-agent' ),
			);
		}
		$groups = self::groups();
		if ( 'hub' === $target ) {
			// Like the hub's own switch: every Fluent plugin that has MCP switched on becomes reachable.
			foreach ( $groups as $group ) {
				$config[ $group ] = true;
			}
			update_option( Config::OPTION, Config::sanitize( $config ), false );
			return $done();
		}
		if ( ! isset( $groups[ $target ] ) ) {
			return array(
				'status' => 'unavailable',
				'reason' => isset( array_column( Router::PARTNERS, 'slug', 'slug' )[ $target ] ) ? 'not_active' : 'unknown_product',
			);
		}
		if ( ! self::product_enabled( $target ) ) {
			$turned = self::turn_on( $target );
			if ( true !== $turned ) {
				return $turned;
			}
		}
		$config[ $groups[ $target ] ] = true;
		update_option( Config::OPTION, Config::sanitize( $config ), false );
		return $done();
	}

	/**
	 * Run a plugin's own MCP switch handler, so its own permission rule runs too.
	 *
	 * @return true|array The refusal in FluentHub's result shape.
	 */
	private static function turn_on( string $slug ) {
		if ( 'fluent-crm' === $slug ) {
			if ( ! function_exists( 'fluentcrm_update_option' ) ) {
				return array(
					'status' => 'unavailable',
					'reason' => 'no_handler',
				);
			}
			fluentcrm_update_option( 'mcp_enabled', 'yes' );
			return true;
		}
		$handler = self::handlers()[ $slug ] ?? null;
		if ( ! is_array( $handler ) || ! isset( $handler['set_enabled'] ) || ! is_callable( $handler['set_enabled'] ) ) {
			return array(
				'status' => 'unavailable',
				'reason' => 'no_handler',
			);
		}
		$outcome = call_user_func( $handler['set_enabled'], true );
		if ( is_wp_error( $outcome ) || false === $outcome ) {
			return array(
				'status'  => 'forbidden',
				'reason'  => 'product_refused',
				'message' => is_wp_error( $outcome ) ? $outcome->get_error_message() : '',
			);
		}
		return true;
	}

	/**
	 * Name Site Agent where Fluent plugins' MCP screens name FluentHub, and point their adapter
	 * prompts at Site Agent instead of another plugin.
	 *
	 * @param string $translation Translated text.
	 * @param string $text        Source text.
	 * @return string
	 */
	public static function text( $translation, $text = '' ) {
		if ( ! is_string( $text ) || ( false === strpos( $text, 'FluentHub' ) && false === strpos( $text, 'MCP adapter' ) ) ) {
			return $translation;
		}
		$rewrites = self::rewrites();
		if ( isset( $rewrites[ $text ] ) ) {
			return $rewrites[ $text ];
		}
		if ( in_array( $text, self::RENAME, true )
			|| preg_match( '/^\S+ is switched off in the FluentHub MCP server\.$/', $text )
			|| 0 === strpos( $text, 'This makes every Fluent plugin that has MCP switched on reachable through one URL' )
		) {
			return str_replace( 'FluentHub', 'Site Agent', (string) $translation );
		}
		return $translation;
	}

	/**
	 * Fluent plugins' "install another plugin for MCP" prompts, rewritten to Site Agent's setting.
	 *
	 * @return array<string, string>
	 */
	private static function rewrites(): array {
		$crm = __( 'FluentCRM ships AI agent tools. Site Agent already includes the MCP adapter: turn on FluentCRM tools under Tools > Site Agent to use them.', 'site-agent' );
		return array(
			'FluentCart MCP is enabled but no MCP adapter was found. Install FluentHub (recommended) or the MCP Adapter plugin, on WordPress 6.9+.' => __( 'FluentCart MCP is on, but FluentCart is not using an MCP adapter yet. Site Agent includes one: turn on FluentCart tools under Tools > Site Agent.', 'site-agent' ),
			'FluentCart speaks to AI agents through the MCP adapter bundled with FluentHub (WordPress 6.9+). The endpoint will not respond until it is installed and active.' => __( 'FluentCart speaks to AI agents through an MCP adapter. Site Agent includes one: turn on FluentCart tools under Tools > Site Agent.', 'site-agent' ),
			'FluentCRM ships AI agent tools, but they only become available once an MCP adapter is installed and active. FluentCampaign Pro can install FluentHub, which includes the bundled adapter.' => $crm,
			'FluentCRM ships AI agent tools, but they only become available once FluentHub is installed and active.' => $crm,
			'The AI agent tools become available once FluentHub is installed and active.' => __( 'The AI agent tools become available once FluentCommunity tools are on under Tools > Site Agent.', 'site-agent' ),
			'Install FluentHub (or the MCP Adapter plugin) so AI clients can connect.' => __( 'Turn on FluentPlayer tools under Tools > Site Agent so AI clients can connect.', 'site-agent' ),
			'FluentHub is required' => __( 'Site Agent tools are off', 'site-agent' ),
		);
	}
}
