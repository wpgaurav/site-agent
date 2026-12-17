<?php
// Loads WordPress with chosen Site Agent settings and plugins written for the official MCP Adapter,
// drives the MCP servers in-process and prints what each client sees as JSON. Settings are never
// saved, and the audit history is put back as it was.
$root = getenv( 'SITE_AGENT_WP_DIR' );
if ( ! $root || ! is_file( $root . '/.site-agent-test-install' ) || empty( $argv[1] ) ) {
	exit( 1 );
}
$settings = json_decode( base64_decode( $argv[1] ), true );
// official: the MCP Adapter plugin is loaded too. generatepress-ai: a GeneratePress AI stand-in is active.
// fluent: a FluentCRM stand-in runs its own MCP server. acf and unblock: ACF and Unblock stand-ins register MCP-public abilities.
$scenario = (string) ( $settings['_scenario'] ?? '' );
// Plugin directory names allowed on Site Agent's adapter. The consumer below lives in Site Agent's directory.
$plugins = (array) ( $settings['_plugins'] ?? array() );
unset( $settings['_scenario'], $settings['_plugins'] );
if ( 'generatepress-ai' === $scenario ) {
	// GeneratePress AI defines its version when it loads, before abilities register.
	define( 'GENERATEPRESS_AI_VERSION', '1.0.0' );
}
// Stand-in plugins count as active; WordPress skips their missing files.
$active = array( 'site-agent/site-agent.php' );
if ( 'fluent' === $scenario ) {
	$active[] = 'fluent-crm/fluent-crm.php';
	/** FluentCRM's settings reader, with its MCP switch on. */
	function fluentcrm_get_option( $key, $fallback = '' ) {
		return 'mcp_enabled' === $key ? 'yes' : $fallback;
	}
}
if ( 'acf' === $scenario ) {
	$active[] = 'advanced-custom-fields-pro/acf.php';
}
if ( 'unblock' === $scenario ) {
	$active[] = 'unblock/unblock.php';
}
if ( 'official' === $scenario ) {
	spl_autoload_register(
		static function ( $class_name ) {
			if ( 'WP\\MCP\\Core\\McpAdapter' === $class_name ) {
				require __DIR__ . '/stubs/official-adapter.php';
			}
		}
	);
}
define( 'WP_USE_THEMES', false );
$_SERVER['HTTP_HOST']   = 'localhost:8943';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$GLOBALS['site_agent_consumer'] = array(
	'created'  => null,
	'filtered' => array(),
);

/** A filter set before WordPress loads. */
function site_agent_consumer_hook( callable $callback ): array {
	return array(
		10 => array(
			array(
				'function'      => $callback,
				'accepted_args' => 1,
			),
		),
	);
}

/** The stand-in plugins: what GeneratePress AI, FluentCRM, ACF and similar plugins do with the official adapter. */
function site_agent_consumer_register( string $scenario ): void {
	$stand_in   = in_array( $scenario, array( 'fluent', 'acf', 'unblock' ), true );
	$categories = array(
		'fluent'  => 'fluent-crm',
		'acf'     => 'acf-field-management',
		'unblock' => 'unblock-pages',
	);
	$category   = $categories[ $scenario ] ?? 'acf-field-management';
	$prefix     = 'acf' === $scenario || ! $stand_in ? 'acf/' : ( 'fluent' === $scenario ? 'fluent-crm/' : 'unblock/' );
	add_action(
		'wp_abilities_api_categories_init',
		static function () use ( $stand_in, $category ) {
			wp_register_ability_category(
				'site-agent-consumer',
				array(
					'label'       => 'Consumer',
					'description' => 'A plugin built for the official MCP Adapter.',
				)
			);
			if ( $stand_in ) {
				wp_register_ability_category(
					$category,
					array(
						'label'       => 'Stand-in',
						'description' => 'A plugin with its own MCP tools.',
					)
				);
			}
		}
	);
	add_action(
		'wp_abilities_api_init',
		static function () use ( $scenario, $stand_in, $category, $prefix ) {
			if ( 'generatepress-ai' === $scenario ) {
				require_once __DIR__ . '/stubs/generatepress-ai.php';
				site_agent_stub_generatepress_ai();
			}
			wp_register_ability(
				'site-agent-consumer/echo',
				array(
					'label'               => 'Echo',
					'description'         => 'Returns its input.',
					'category'            => 'site-agent-consumer',
					'input_schema'        => array(
						'type'                 => 'object',
						'properties'           => array( 'text' => array( 'type' => 'string' ) ),
						'additionalProperties' => false,
					),
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => static function ( $input ) {
						return array( 'echo' => (string) ( $input['text'] ?? '' ) );
					},
					'permission_callback' => static function () {
						return current_user_can( 'manage_options' );
					},
					'meta'                => array( 'mcp' => array( 'public' => true ) ),
				)
			);
			$all   = array(
				'fluent'  => array( 'list-contacts' => true, 'add-contact' => false ),
				'acf'     => array( 'list-deal-posts' => true, 'register-field-group' => false ),
				'unblock' => array( 'get-context' => true, 'insert-blocks' => false ),
			);
			$names = $all[ $scenario ] ?? $all['acf'];
			foreach ( $stand_in ? $names : array() as $name => $readonly ) {
				wp_register_ability(
					$prefix . $name,
					array(
						'label'               => $name,
						'description'         => 'Stand-in ' . $name . '. It works on real data.',
						'category'            => $category,
						'input_schema'        => array(
							'type'       => 'object',
							'properties' => array(
								'contact_id' => array( 'type' => 'integer' ),
								'email'      => array( 'type' => 'string' ),
							),
						),
						'output_schema'       => array( 'type' => 'object' ),
						'execute_callback'    => static function ( $input ) use ( $name ) {
							return array(
								'ran'   => $name,
								'input' => $input,
							);
						},
						'permission_callback' => static function () {
							return current_user_can( 'manage_options' );
						},
						'meta'                => array(
							'mcp'         => array( 'public' => true ),
							'annotations' => array( 'readonly' => $readonly ),
						),
					)
				);
			}
		}
	);
	add_action(
		'mcp_adapter_init',
		static function ( $adapter ) use ( $scenario ) {
			if ( 'fluent' === $scenario ) {
				// FluentCRM's own server, which Site Agent reads for its router tools.
				$adapter->create_server(
					'fluent-crm',
					'fluent-crm',
					'mcp',
					'FluentCRM MCP Server',
					'Start: call list-contacts first. Ask before emailing a contact.',
					'1.0.0',
					array( 'WP\\MCP\\Transport\\HttpTransport' ),
					'WP\\MCP\\Infrastructure\\ErrorHandling\\ErrorLogMcpErrorHandler',
					'WP\\MCP\\Infrastructure\\Observability\\NullMcpObservabilityHandler',
					array( 'fluent-crm/list-contacts', 'fluent-crm/add-contact' )
				);
			}
			$GLOBALS['site_agent_consumer']['created'] = $adapter->create_server(
				'site-agent-consumer',
				'site-agent-consumer',
				'mcp',
				'Consumer',
				'A plugin built for the official MCP Adapter.',
				'1.0.0',
				array( 'WP\\MCP\\Transport\\HttpTransport' ),
				'WP\\MCP\\Infrastructure\\ErrorHandling\\ErrorLogMcpErrorHandler',
				'WP\\MCP\\Infrastructure\\Observability\\NullMcpObservabilityHandler',
				array( 'site-agent-consumer/echo' )
			);
		}
	);
	add_filter(
		'mcp_adapter_tools_list',
		static function ( $tools, $server ) {
			$GLOBALS['site_agent_consumer']['filtered'][] = $server->get_server_id();
			return $tools;
		},
		10,
		2
	);
}

// Hooks set before WordPress loads, so the settings apply from plugins_loaded on.
$GLOBALS['wp_filter'] = array(
	'pre_option_site_agent_settings'        => site_agent_consumer_hook(
		static function () use ( $settings ) {
			return array_merge( array( 'audit_enabled' => false ), $settings );
		}
	),
	'pre_option_site_agent_adapter_plugins' => site_agent_consumer_hook(
		static function () use ( $plugins ) {
			return $plugins;
		}
	),
	'pre_option_active_plugins'             => site_agent_consumer_hook(
		static function () use ( $active ) {
			return $active;
		}
	),
	'plugins_loaded'                        => array(
		// Like Rank Math's MCP package, which checks for the adapter at priority 0.
		0  => array(
			array(
				'function'      => static function () {
					$GLOBALS['site_agent_consumer']['early'] = class_exists( 'WP\\MCP\\Core\\McpAdapter' );
				},
				'accepted_args' => 1,
			),
		),
		30 => array(
			array(
				'function'      => static function () use ( $scenario ) {
					site_agent_consumer_register( $scenario );
				},
				'accepted_args' => 1,
			),
		),
	),
);
require $root . '/wp-load.php';
wp_set_current_user( 1 );

/**
 * Initialize an MCP session on a route, list its tools, and make the given calls.
 *
 * @param string       $route REST route.
 * @param array|string $calls Tool calls as [name, arguments], or one tool name.
 * @return array
 */
function site_agent_consumer_session( string $route, $calls = array() ): array {
	$rpc     = static function ( string $method, array $params, string $session ) use ( $route ) {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_header( 'Accept', 'application/json, text/event-stream' );
		if ( '' !== $session ) {
			$request->set_header( 'Mcp-Session-Id', $session );
			$request->set_header( 'MCP-Protocol-Version', '2025-11-25' );
		}
		$request->set_body(
			wp_json_encode(
				array(
					'jsonrpc' => '2.0',
					'id'      => 1,
					'method'  => $method,
					'params'  => (object) $params,
				)
			)
		);
		return rest_do_request( $request );
	};
	$init    = $rpc(
		'initialize',
		array(
			'protocolVersion' => '2025-11-25',
			'capabilities'    => (object) array(),
			'clientInfo'      => array(
				'name'    => 'qa',
				'version' => '1',
			),
		),
		''
	);
	$session = (string) ( $init->get_headers()['Mcp-Session-Id'] ?? '' );
	$out     = array(
		'status' => $init->get_status(),
		'tools'  => array(),
	);
	if ( '' === $session ) {
		return $out;
	}
	$list         = $rpc( 'tools/list', array(), $session );
	$data         = json_decode( (string) wp_json_encode( $list->get_data() ), true );
	$out['tools'] = array_column( (array) ( $data['result']['tools'] ?? array() ), 'name' );
	foreach ( (array) ( $data['result']['tools'] ?? array() ) as $tool ) {
		$out['schemas'][ $tool['name'] ] = array_keys( (array) ( $tool['inputSchema'] ?? array() ) );
		$out['annotations'][ $tool['name'] ] = $tool['annotations'] ?? array();
	}
	$out['instructions'] = (string) ( json_decode( (string) wp_json_encode( $init->get_data() ), true )['result']['instructions'] ?? '' );
	if ( is_string( $calls ) ) {
		$calls = '' === $calls ? array() : array( array( $calls, 0 === strpos( $calls, 'generatepress-ai-' ) ? array( 'post_id' => 5 ) : array( 'text' => 'hello' ) ) );
	}
	foreach ( $calls as $index => $call ) {
		$result                 = $rpc(
			'tools/call',
			array(
				'name'      => $call[0],
				'arguments' => (object) $call[1],
			),
			$session
		);
		$out['calls'][ $index ] = json_decode( (string) wp_json_encode( $result->get_data() ), true );
	}
	if ( isset( $out['calls'][0] ) ) {
		$out['call'] = $out['calls'][0];
	}
	SiteAgent\Vendor\WP\MCP\Transport\Infrastructure\SessionManager::delete_session( get_current_user_id(), $session );
	return $out;
}

$official   = 'WP\\MCP\\Core\\McpAdapter';
$site_calls = 'generatepress-ai' === $scenario ? 'generatepress-ai-get-capabilities' : array();
if ( 'fluent' === $scenario ) {
	$site_calls = array(
		array( 'fluent-crm-read', array( 'action' => 'help' ) ),
		array(
			'fluent-crm-read',
			array(
				'action'    => 'help',
				'arguments' => array( 'actions' => array( 'add-contact' ) ),
			),
		),
		array( 'fluent-crm-read', array( 'action' => 'list-contacts' ) ),
		array( 'fluent-crm-read', array( 'action' => 'add-contact' ) ),
		array(
			'fluent-crm-write',
			array(
				'action'    => 'fluent-crm-add-contact',
				'arguments' => array(
					'contact_id' => 7,
					'email'      => 'private@example.test',
				),
			),
		),
		array(
			'fluent-crm-write',
			array(
				'action' => 'add-contact',
				'email'  => 'x@example.test',
			),
		),
	);
}
if ( 'acf' === $scenario ) {
	$site_calls = array(
		array( 'acf-read', array( 'action' => 'help' ) ),
		array(
			'acf-read',
			array(
				'action'    => 'list-deal-posts',
				'arguments' => '{"contact_id": 3}',
			),
		),
	);
}
if ( 'unblock' === $scenario ) {
	$site_calls = array(
		array( 'unblock-read', array( 'action' => 'help' ) ),
		array(
			'unblock-read',
			array(
				'action'    => 'unblock/get-context',
				'arguments' => array( 'contact_id' => 5 ),
			),
		),
		array(
			'unblock-write',
			array(
				'action'    => 'unblock-insert-blocks',
				'arguments' => array( 'post_id' => 12 ),
			),
		),
	);
}
// The audit history is put back afterwards, so the fixture keeps what it had.
$audit = get_option( SiteAgent\Audit::OPTION, null );
delete_option( SiteAgent\Audit::OPTION );
$report = array(
	'bridge'   => SiteAgent\Adapter_Bridge::active(),
	'state'    => SiteAgent\Adapter_Bridge::state(),
	'official' => class_exists( $official ),
	'version'  => defined( $official . '::VERSION' ) ? constant( $official . '::VERSION' ) : '',
	'constant' => defined( 'WP_MCP_VERSION' ) ? WP_MCP_VERSION : '',
	'methods'  => class_exists( $official ) && is_callable( array( $official, 'instance' ) ) && method_exists( $official, 'create_server' ) && method_exists( $official, 'get_server' ),
	'consumer' => site_agent_consumer_session( '/site-agent-consumer/mcp', 'site-agent-consumer-echo' ),
	'site'     => site_agent_consumer_session( '/site-agent/v1/mcp', $site_calls ),
	'servers'  => SiteAgent\Adapter_Bridge::servers(),
);
$report['audit'] = array_values( (array) get_option( SiteAgent\Audit::OPTION, array() ) );
$report['hub']   = apply_filters( 'fluent_kit/mcp_hub_state', null, 'fluent-crm' );
if ( null === $audit ) {
	delete_option( SiteAgent\Audit::OPTION );
} else {
	update_option( SiteAgent\Audit::OPTION, $audit, false );
}
$report['early']    = ! empty( $GLOBALS['site_agent_consumer']['early'] );
$report['created']  = is_wp_error( $GLOBALS['site_agent_consumer']['created'] ) ? $GLOBALS['site_agent_consumer']['created']->get_error_code() : is_object( $GLOBALS['site_agent_consumer']['created'] );
$report['filtered'] = array_values( array_unique( $GLOBALS['site_agent_consumer']['filtered'] ) );
echo 'REPORT=' . wp_json_encode( $report );
