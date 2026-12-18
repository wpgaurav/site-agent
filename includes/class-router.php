<?php
/**
 * Other plugins' own MCP tools, served through two router tools each on Site Agent's server.
 *
 * @package SiteAgent
 */

namespace SiteAgent;

defined( 'ABSPATH' ) || exit;

/**
 * Some plugins ship their own MCP tools: FluentCRM, FluentCart, FluentCommunity and FluentPlayer
 * each run an MCP server of their own, and ACF, Rank Math and Unblock register MCP-public abilities. Site
 * Agent gives each plugin two tools on its own endpoint, <slug>-read and <slug>-write, so one
 * connection reaches all of them without hundreds of tool definitions. A tool takes an action and
 * its arguments; the help action returns the plugin's own instructions, one line per action, and
 * the input schema of the actions an agent asks for.
 *
 * The actions come from the plugin's own MCP: its server when it runs on Site Agent's adapter (its
 * instructions, its tool list and its filters), otherwise its abilities marked public for MCP. So
 * the plugin's own MCP switch, permission checks and ability list decide what is served, and a
 * plugin whose MCP is off serves nothing. Site Agent adds its tools group, OAuth consent,
 * per-password limits and the audit history.
 */
final class Router {
	/**
	 * Plugins served this way, keyed by Site Agent tools group.
	 *
	 * Plugin directory names decide availability; the server is the plugin's own MCP server ID; the
	 * summary is what a model reads to choose the plugin, in plain English.
	 */
	const PARTNERS = array(
		'fluent_crm'       => array(
			'slug'    => 'fluent-crm',
			'title'   => 'FluentCRM',
			'plugins' => array( 'fluent-crm' ),
			'server'  => 'fluent-crm',
			'prefix'  => 'fluent-crm/',
			'people'  => true,
			'summary' => 'FluentCRM: contacts (subscribers), tags, lists, companies, email campaigns, automations and, with FluentCampaign Pro, email sequences. Use it for subscribers, marketing email and CRM contact data. Some actions email real people.',
		),
		'fluent_cart'      => array(
			'slug'    => 'fluent-cart',
			'title'   => 'FluentCart',
			'plugins' => array( 'fluent-cart' ),
			'server'  => 'fluent-cart',
			'prefix'  => 'fluent-cart/',
			'people'  => true,
			'summary' => 'FluentCart: store orders, products, customers, subscriptions, licenses, coupons, transactions, refunds and sales reports. Use it for the online store, payments and revenue. Refunds move real money.',
		),
		'fluent_community' => array(
			'slug'    => 'fluent-community',
			'title'   => 'FluentCommunity',
			'plugins' => array( 'fluent-community' ),
			'server'  => 'fluent-community',
			'prefix'  => 'fluent-community/',
			'people'  => true,
			'summary' => 'FluentCommunity: spaces, feed posts and comments, reactions, members and profiles, courses and lessons, moderation and community insights. Posts and comments are read by real members.',
		),
		'fluent_player'    => array(
			'slug'    => 'fluent-player',
			'title'   => 'FluentPlayer',
			'plugins' => array( 'fluent-player' ),
			'server'  => 'fluent-player',
			'prefix'  => 'fluent-player/',
			'people'  => false,
			'summary' => 'FluentPlayer: media, playlists, presets, layers, overlays, subtitles, timed content and analytics for the video and audio player.',
		),
		'acf'              => array(
			'slug'    => 'acf',
			'title'   => 'ACF',
			'plugins' => array( 'advanced-custom-fields-pro', 'advanced-custom-fields' ),
			'server'  => '',
			'prefix'  => 'acf/',
			'people'  => false,
			'summary' => 'Advanced Custom Fields: field groups, custom post types and taxonomies, and the posts and terms of the types ACF registers, with their field values.',
		),
		'rank_math'        => array(
			'slug'    => 'rank-math',
			'title'   => 'Rank Math SEO',
			'plugins' => array( 'seo-by-rank-math' ),
			'server'  => '',
			'prefix'  => 'rank-math/',
			'people'  => false,
			'summary' => 'Rank Math SEO: site SEO audits and fixes, post SEO meta and scores, schema, links, sitemaps, redirections, 404 logs, AI visibility and SEO settings.',
		),
		'unblock'          => array(
			'slug'    => 'unblock',
			'title'   => 'Unblock',
			'plugins' => array( 'unblock' ),
			'server'  => '',
			'prefix'  => 'unblock/',
			'people'  => false,
			'summary' => 'Unblock: build and edit pages, posts and templates as blocks written in HTML and Twig. Read a block tree with bid block IDs, CSS and rendered HTML; insert, replace, move and remove blocks; and manage patterns, templates, terms, custom post types, taxonomies, field groups, global styles, fonts, media, SEO and site settings, with undo. Call get-instructions on unblock-read before writing blocks. Where Unblock names a tool unblock-<action>, or mcp-adapter-execute-ability with ability_name unblock/<action>, pass that action to unblock-read or unblock-write. A write by post_id or template_id is saved at once, and on a published post or a template it changes the live site.',
		),
	);
	/** Arguments that name what a call works on, recorded as the audit target. */
	const TARGETS = array( 'id', 'post_id', 'template_id', 'contact_id', 'subscriber_id', 'order_id', 'product_id', 'customer_id', 'term_id', 'space_id', 'media_id' );
	/** The protocol revision used to read tool definitions. */
	const REVISION = '2025-11-25';

	/**
	 * Actions per served plugin for this request, keyed by group.
	 *
	 * @var array<string, array{server: object|null, actions: array<string, array>, aliases: array<string, string>}>
	 */
	private static $catalog = array();

	/**
	 * Start times of router calls in this request, keyed by tool name.
	 *
	 * @var array<string, float>
	 */
	private static $started = array();

	/** Whether a plugin served this way is active. */
	public static function available( string $group ): bool {
		if ( ! isset( self::PARTNERS[ $group ] ) || ! function_exists( 'wp_get_abilities' ) ) {
			return false;
		}
		foreach ( self::PARTNERS[ $group ]['plugins'] as $plugin ) {
			if ( Adapter_Bridge::plugin_active( $plugin ) ) {
				return true;
			}
		}
		return false;
	}

	/** Whether a group is switched on and usable on this site. */
	private static function served( string $group ): bool {
		$config = Config::get();
		return ! empty( $config[ $group ] ) && Config::group_available( $group );
	}

	/**
	 * Plugin directories whose own MCP server Site Agent reads, because their tools group is on.
	 *
	 * @return string[]
	 */
	public static function bridged(): array {
		$plugins = array();
		foreach ( self::PARTNERS as $group => $partner ) {
			if ( '' !== $partner['server'] && self::served( $group ) ) {
				$plugins = array_merge( $plugins, $partner['plugins'] );
			}
		}
		return $plugins;
	}

	/** The group a router tool belongs to, or an empty string. */
	public static function group_for_tool( string $tool_name ): string {
		foreach ( self::PARTNERS as $group => $partner ) {
			if ( $partner['slug'] . '-read' === $tool_name || $partner['slug'] . '-write' === $tool_name ) {
				return $group;
			}
		}
		return '';
	}

	/**
	 * Read each served plugin's actions and build its router tools. Runs while Site Agent creates its server.
	 *
	 * @param object $adapter Site Agent's adapter, where plugins' own servers already exist.
	 * @return array<int, object> MCP tools.
	 */
	public static function tools( $adapter ): array {
		self::$catalog = array();
		$tools         = array();
		$schema        = Vendor\WP\McpSchema\Schemas::create()->forVersion( self::REVISION );
		foreach ( self::PARTNERS as $group => $partner ) {
			if ( ! self::served( $group ) ) {
				continue;
			}
			$entry = self::read( $partner, $adapter, $schema );
			if ( ! $entry['actions'] ) {
				continue;
			}
			self::$catalog[ $group ] = $entry;
			foreach ( array( 'read', 'write' ) as $access ) {
				if ( ! self::names( $group, $access ) ) {
					continue;
				}
				$tool = Vendor\WP\MCP\Domain\Tools\McpTool::fromArray( self::definition( $group, $access ) );
				if ( ! is_wp_error( $tool ) ) {
					$tools[] = $tool;
				}
			}
		}
		return $tools;
	}

	/**
	 * A plugin's actions, from its own server when it runs on the adapter, else its MCP-public abilities.
	 *
	 * @param array  $partner Partner definition.
	 * @param object $adapter MCP adapter.
	 * @param object $schema  Protocol schema.
	 * @return array{server: object|null, instructions: string, actions: array<string, array>, aliases: array<string, string>}
	 */
	private static function read( array $partner, $adapter, $schema ): array {
		$server = '' !== $partner['server'] && is_object( $adapter ) && method_exists( $adapter, 'get_server' ) ? $adapter->get_server( $partner['server'] ) : null;
		$tools  = array();
		if ( is_object( $server ) ) {
			try {
				foreach ( array_keys( (array) $server->get_tools( $schema ) ) as $name ) {
					$tool = $server->get_mcp_tool( (string) $name );
					if ( $tool ) {
						$tools[] = $tool;
					}
				}
			} catch ( \Throwable $exception ) {
				$tools = array();
			}
		} elseif ( '' === $partner['server'] || Fluent_Hub::product_enabled( $partner['server'] ) ) {
			// Not on Site Agent's adapter: its MCP-public abilities, only while its own MCP switch is on.
			$server = null;
			foreach ( wp_get_abilities() as $ability ) {
				$meta = $ability->get_meta();
				if ( 0 !== strpos( $ability->get_name(), $partner['prefix'] ) || empty( $meta['mcp']['public'] ) ) {
					continue;
				}
				$tool = Vendor\WP\MCP\Domain\Tools\McpTool::fromAbility( $ability );
				if ( ! is_wp_error( $tool ) ) {
					$tools[] = $tool;
				}
			}
		} else {
			$server = null;
		}
		$actions = array();
		$aliases = array();
		foreach ( $tools as $tool ) {
			try {
				$record = json_decode( (string) wp_json_encode( $tool->get_protocol_record( $schema ) ), true );
			} catch ( \Throwable $exception ) {
				continue;
			}
			$name    = $tool->get_name();
			$meta    = $tool->get_adapter_meta();
			$ability = isset( $meta['ability'] ) ? (string) $meta['ability'] : '';
			$short   = false !== strpos( $ability, '/' ) ? substr( $ability, strpos( $ability, '/' ) + 1 ) : $name;
			if ( isset( $actions[ $short ] ) ) {
				$short = $name;
			}
			$actions[ $short ] = array(
				'tool'        => $tool,
				'name'        => $name,
				'ability'     => '' !== $ability ? $ability : $partner['prefix'] . $short,
				'access'      => ! empty( $record['annotations']['readOnlyHint'] ) ? 'read' : 'write',
				'description' => (string) ( $record['description'] ?? '' ),
				'input'       => $record['inputSchema'] ?? array( 'type' => 'object' ),
			);
			// Agents read full tool and ability names in instructions and results; every form works.
			$aliases[ $short ] = $short;
			$aliases[ $name ]  = $short;
			if ( '' !== $ability ) {
				$aliases[ $ability ] = $short;
			}
		}
		ksort( $actions );
		return array(
			'server'       => $server,
			'instructions' => $server ? (string) $server->get_server_description() : '',
			'actions'      => $actions,
			'aliases'      => $aliases,
		);
	}

	/**
	 * Action names on one router tool.
	 *
	 * @return string[]
	 */
	private static function names( string $group, string $access ): array {
		$names = array();
		foreach ( self::$catalog[ $group ]['actions'] ?? array() as $short => $action ) {
			if ( $access === $action['access'] ) {
				$names[] = $short;
			}
		}
		return $names;
	}

	/** The router tool's definition. */
	private static function definition( string $group, string $access ): array {
		$partner = self::PARTNERS[ $group ];
		$other   = 'read' === $access ? 'write' : 'read';
		$lines   = array( $partner['summary'], '' );
		if ( 'read' === $access ) {
			$lines[] = 'Read-only actions: ' . implode( ', ', self::names( $group, 'read' ) ) . '.';
		} else {
			$lines[] = 'Actions that change data: ' . implode( ', ', self::names( $group, 'write' ) ) . '.';
			$lines[] = 'Some delete data' . ( $partner['people'] ? ' or reach real people' : '' ) . ': follow the rules help returns, and ask the user before any of those.';
		}
		if ( self::names( $group, $other ) ) {
			$lines[] = ( 'read' === $other ? 'Read-only' : 'Write' ) . ' actions are on ' . $partner['slug'] . '-' . $other . '.';
		}
		$lines[] = '';
		$lines[] = 'Before the first ' . $partner['title'] . ' call in a conversation, call action "help" for its rules and one line per action. Then call help with "arguments": {"actions": ["<action>", ...]} for the input schema of the actions you will use, and pass an action\'s input in "arguments".';
		$title   = $partner['title'] . ( 'read' === $access ? ' (read)' : ' (write)' );
		return array(
			'name'        => $partner['slug'] . '-' . $access,
			'title'       => $title,
			'description' => implode( "\n", $lines ),
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'action'    => array(
						'type'        => 'string',
						'description' => 'An action listed in this tool\'s description, or "help".',
					),
					'arguments' => array(
						'type'                 => 'object',
						'description'          => 'The action\'s input, as help describes it. For help: omit it for the rules and the action list, or pass {"actions": ["<action>", ...]} (or ["all"]) for full definitions.',
						'additionalProperties' => true,
					),
				),
				'required'   => array( 'action' ),
			),
			'annotations' => 'read' === $access
				? array(
					'title'           => $title,
					'readOnlyHint'    => true,
					'destructiveHint' => false,
					'idempotentHint'  => true,
					'openWorldHint'   => false,
				)
				: array(
					'title'           => $title,
					'readOnlyHint'    => false,
					'destructiveHint' => true,
					'idempotentHint'  => false,
					'openWorldHint'   => (bool) $partner['people'],
				),
			'handler'     => static function ( $args ) use ( $group, $access ) {
				return self::run( $group, $access, $args );
			},
			// Site Agent's server admits administrators only; the group and password limits are checked before each call.
			'permission'  => array( Permissions::class, 'administrator' ),
		);
	}

	/**
	 * Run a router action, or help.
	 *
	 * @param string $group  Tools group.
	 * @param string $access read or write.
	 * @param mixed  $args   Router tool arguments.
	 * @return mixed
	 */
	public static function run( string $group, string $access, $args ) {
		if ( ! isset( self::$catalog[ $group ] ) ) {
			return self::error( 'unavailable', 'This plugin\'s tools are not available on this server right now.' );
		}
		$partner = self::PARTNERS[ $group ];
		$tool    = $partner['slug'] . '-' . $access;
		$args    = is_array( $args ) ? $args : array();
		$extra   = array_values( array_diff( array_map( 'strval', array_keys( $args ) ), array( 'action', 'arguments' ) ) );
		$action  = isset( $args['action'] ) && is_string( $args['action'] ) ? trim( $args['action'] ) : '';
		if ( $extra ) {
			return self::error( 'misplaced_arguments', $tool . ' takes only "action" and "arguments". Move ' . implode( ', ', $extra ) . ' into "arguments".' );
		}
		$input = self::arguments( $args );
		if ( null === $input ) {
			return self::error( 'invalid_arguments', '"arguments" must be a JSON object with the action\'s input.' );
		}
		if ( '' === $action ) {
			return self::error( 'missing_action', 'Pass "action": one of the actions listed on ' . $tool . ', or "help".' );
		}
		if ( 'help' === $action ) {
			return self::help( $group, $access, $input );
		}
		$entry = self::$catalog[ $group ];
		if ( ! isset( $entry['aliases'][ $action ] ) ) {
			return self::error( 'unknown_action', '"' . $action . '" is not a ' . $partner['title'] . ' action. Allowed: help, ' . implode( ', ', self::names( $group, $access ) ) . '.' );
		}
		$definition = $entry['actions'][ $entry['aliases'][ $action ] ];
		if ( $definition['access'] !== $access ) {
			return self::error( 'wrong_tool', '"' . $action . '" is on ' . $partner['slug'] . '-' . $definition['access'] . '. Call that tool with the same action and arguments.' );
		}
		$mcp_tool   = $definition['tool'];
		$permission = $mcp_tool->check_permission( $input );
		if ( true !== $permission ) {
			return is_wp_error( $permission ) ? $permission : self::error( 'permission_denied', 'Your user may not run this action.' );
		}
		$server = $entry['server'];
		if ( $server ) {
			// The plugin's own per-tool filters, as its own server runs them.
			$input = apply_filters( 'mcp_adapter_pre_tool_call', $input, $definition['name'], $mcp_tool, $server );
			if ( is_wp_error( $input ) ) {
				return $input;
			}
		}
		$result = 'unblock' === $group && 'write' === $access
			? Unblock_Content_Guard::run( $definition['ability'], $input, static fn() => $mcp_tool->execute( $input ) )
			: $mcp_tool->execute( $input );
		return $server ? apply_filters( 'mcp_adapter_tool_call_result', $result, $input, $definition['name'], $mcp_tool, $server ) : $result;
	}

	/**
	 * The action's input: an empty array when none was sent, null when "arguments" is not an object.
	 *
	 * @param array $args Router tool arguments.
	 * @return array|null
	 */
	private static function arguments( array $args ) {
		if ( ! isset( $args['arguments'] ) ) {
			return array();
		}
		$input = $args['arguments'];
		// Models often send the object as a JSON string; the intent is clear.
		if ( is_string( $input ) ) {
			$input = json_decode( $input, true );
		} elseif ( is_object( $input ) ) {
			$input = json_decode( (string) wp_json_encode( $input ), true );
		}
		if ( ! is_array( $input ) ) {
			return null;
		}
		return $input && array_keys( $input ) === range( 0, count( $input ) - 1 ) ? null : $input;
	}

	/**
	 * The plugin's rules and its action index, or the full definitions of the actions asked for.
	 *
	 * @param string $group  Tools group.
	 * @param string $access read or write.
	 * @param array  $input  Help arguments.
	 * @return array
	 */
	private static function help( string $group, string $access, array $input ): array {
		$partner = self::PARTNERS[ $group ];
		$entry   = self::$catalog[ $group ];
		$asked   = isset( $input['actions'] ) ? array_values( array_filter( (array) $input['actions'], 'is_string' ) ) : array();
		$out     = array(
			'plugin'  => $partner['title'],
			'tool'    => $partner['slug'] . '-' . $access,
			'summary' => $partner['summary'],
		);
		if ( '' !== $entry['instructions'] ) {
			$out['instructions'] = $entry['instructions'];
		}
		if ( ! $asked ) {
			$out['actions'] = array();
			foreach ( self::names( $group, $access ) as $short ) {
				$out['actions'][] = array(
					'action'      => $short,
					'description' => self::first_sentence( $entry['actions'][ $short ]['description'] ),
				);
			}
			$out['next'] = 'Call help with {"actions": ["<action>"]} for the input schema before you run an action.';
			return $out;
		}
		$wanted  = in_array( 'all', $asked, true ) ? self::names( $group, $access ) : array();
		$unknown = array();
		foreach ( $asked as $name ) {
			if ( 'all' === $name ) {
				continue;
			}
			if ( isset( $entry['aliases'][ $name ] ) ) {
				$wanted[] = $entry['aliases'][ $name ];
			} else {
				$unknown[] = $name;
			}
		}
		$out['definitions'] = array();
		foreach ( array_unique( $wanted ) as $short ) {
			$action               = $entry['actions'][ $short ];
			$out['definitions'][] = array(
				'action'       => $short,
				'tool'         => $partner['slug'] . '-' . $action['access'],
				'description'  => $action['description'],
				'input_schema' => $action['input'],
			);
		}
		if ( $unknown ) {
			$out['unknown_actions'] = $unknown;
		}
		return $out;
	}

	private static function first_sentence( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/', ' ', $text ) );
		if ( preg_match( '/^(.{20,300}?[.!?])(\s|$)/u', $text, $match ) ) {
			return $match[1];
		}
		return mb_substr( $text, 0, 300 );
	}

	private static function error( string $reason, string $message ): \WP_Error {
		return new \WP_Error( 'site_agent_router_' . $reason, $message );
	}

	/** Lines for Site Agent's server instructions, one per served plugin. */
	public static function instructions(): string {
		$lines = array();
		foreach ( self::$catalog as $group => $entry ) {
			$partner = self::PARTNERS[ $group ];
			$tools   = array();
			foreach ( array( 'read', 'write' ) as $access ) {
				if ( self::names( $group, $access ) ) {
					$tools[] = $partner['slug'] . '-' . $access;
				}
			}
			$lines[] = implode( ' and ', $tools ) . ' run ' . $partner['title'] . '\'s own MCP tools';
		}
		if ( ! $lines ) {
			return '';
		}
		return ' ' . implode( '; ', $lines ) . '. Call each with action "help" first, then pass an action and its arguments; ask the user before an action that deletes data, moves money or reaches real people.';
	}

	/**
	 * Enforce the plugin's tools group and per-password limits before a router call.
	 *
	 * @param mixed  $args      Tool arguments.
	 * @param string $tool_name Tool name.
	 * @param mixed  $tool      MCP tool.
	 * @param mixed  $server    MCP server.
	 * @return mixed
	 */
	public static function before_call( $args, $tool_name, $tool, $server ) {
		$group = is_string( $tool_name ) && self::on_site_agent( $server ) ? self::group_for_tool( $tool_name ) : '';
		if ( '' === $group ) {
			return $args;
		}
		$start = microtime( true );
		if ( ! Permissions::allowed( $group ) ) {
			Audit::record( self::ability( $group, $args ), false, $start, array( 'error' => 'denied' ) );
			return new \WP_Error( 'site_agent_forbidden', __( 'This tool is disabled or you do not have permission to use it.', 'site-agent' ) );
		}
		self::$started[ $tool_name ] = $start;
		return $args;
	}

	/**
	 * Record router calls in the audit history, with the action as the tool. Help calls are not recorded.
	 *
	 * @param mixed  $result    Tool result.
	 * @param mixed  $args      Tool arguments.
	 * @param string $tool_name Tool name.
	 * @param mixed  $tool      MCP tool.
	 * @param mixed  $server    MCP server.
	 * @return mixed
	 */
	public static function after_call( $result, $args, $tool_name, $tool, $server ) {
		if ( ! is_string( $tool_name ) || ! isset( self::$started[ $tool_name ] ) || ! self::on_site_agent( $server ) ) {
			return $result;
		}
		$started = self::$started[ $tool_name ];
		unset( self::$started[ $tool_name ] );
		$group = self::group_for_tool( $tool_name );
		if ( '' === $group || ( is_array( $args ) && 'help' === ( $args['action'] ?? '' ) ) ) {
			return $result;
		}
		$input  = is_array( $args ) ? self::arguments( $args ) : array();
		$target = '';
		foreach ( self::TARGETS as $key ) {
			if ( is_array( $input ) && isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) && (int) $input[ $key ] > 0 ) {
				$target = '#' . (int) $input[ $key ];
				break;
			}
		}
		Audit::record(
			self::ability( $group, $args ),
			! is_wp_error( $result ),
			$started,
			array(
				'target' => $target,
				'error'  => is_wp_error( $result ) ? $result->get_error_code() : '',
			)
		);
		return $result;
	}

	/** The ability an action runs, for the audit history. */
	private static function ability( string $group, $args ): string {
		$action = is_array( $args ) && isset( $args['action'] ) && is_string( $args['action'] ) ? $args['action'] : '';
		$entry  = self::$catalog[ $group ] ?? null;
		if ( $entry && isset( $entry['aliases'][ $action ] ) ) {
			return $entry['actions'][ $entry['aliases'][ $action ] ]['ability'];
		}
		return self::PARTNERS[ $group ]['prefix'] . sanitize_key( $action );
	}

	private static function on_site_agent( $server ): bool {
		return is_object( $server ) && method_exists( $server, 'get_server_id' ) && 'site-agent' === $server->get_server_id();
	}

	/**
	 * Served plugins and their action counts in this request, for the Fluent hub state.
	 *
	 * @return array<string, int>
	 */
	public static function counts(): array {
		$counts = array();
		foreach ( self::$catalog as $group => $entry ) {
			$counts[ $group ] = count( $entry['actions'] );
		}
		return $counts;
	}
}
