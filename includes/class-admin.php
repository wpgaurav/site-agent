<?php
/**
 * Tools > Site Agent: status, settings, connections, plugins, activity and license.
 *
 * @package SiteAgent
 */

namespace SiteAgent;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Ui helpers escape every value they receive; markup passed between them is built here from escaped parts.

/** Tools > Site Agent, in sections: Overview, Tools, Connections, Plugins, Activity and License. */
final class Admin {
	const PAGE = 'site-agent';
	/** Settings groups, one per form, so saving one section never resets another. */
	const GROUPS = array( 'site_agent', 'site_agent_plugins', 'site_agent_scopes' );

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'settings' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_site_agent_license', array( self::class, 'license_action' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SITE_AGENT_FILE ), array( self::class, 'action_links' ) );
		foreach ( self::GROUPS as $group ) {
			add_filter(
				'option_page_capability_' . $group,
				static function () {
					return is_multisite() ? 'manage_network_options' : 'manage_options';
				}
			);
		}
		Companion::init();
	}

	public static function action_links( $links ): array {
		$links = is_array( $links ) ? $links : array();
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'site-agent' ) . '</a>' );
		return $links;
	}

	/** The screen's address, for a section. */
	public static function url( string $tab = '' ): string {
		$url = admin_url( 'tools.php?page=' . self::PAGE );
		return '' === $tab || 'overview' === $tab ? $url : add_query_arg( 'tab', $tab, $url );
	}

	private static function tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Selects a read-only view.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		return isset( self::tabs()[ $tab ] ) ? $tab : 'overview';
	}

	/**
	 * Sections: label, icon and introduction.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	private static function tabs(): array {
		return array(
			'overview'    => array( __( 'Overview', 'site-agent' ), 'layout-dashboard', __( 'Connect AI apps directly to this WordPress site. Site Agent has no hosted proxy and sends no telemetry.', 'site-agent' ) ),
			'tools'       => array( __( 'Tools', 'site-agent' ), 'adjustments', __( 'Choose what connected AI apps can do here. Everything stays off until you turn it on.', 'site-agent' ) ),
			'connections' => array( __( 'Connections', 'site-agent' ), 'plug-connected', __( 'Apps you approved, limits for Application Passwords, and connecting without OAuth.', 'site-agent' ) ),
			'plugins'     => array( __( 'Plugins', 'site-agent' ), 'package', __( 'Plugins that need the MCP Adapter, and plugins Site Agent has guides for.', 'site-agent' ) ),
			'activity'    => array( __( 'Activity', 'site-agent' ), 'activity', __( 'The last 100 tool calls, without content, code, arguments or secrets.', 'site-agent' ) ),
			'license'     => array( __( 'License and updates', 'site-agent' ), 'license', __( 'Activate the free license for automatic updates. Every tool keeps working without one.', 'site-agent' ) ),
		);
	}

	public static function assets( string $hook ): void {
		if ( 'tools_page_site-agent' !== $hook || ! Permissions::administrator() ) {
			return;
		}
		wp_enqueue_style( 'site-agent-admin', plugins_url( 'assets/admin.css', SITE_AGENT_FILE ), array(), SITE_AGENT_VERSION );
		wp_enqueue_script( 'site-agent-admin', plugins_url( 'assets/admin.js', SITE_AGENT_FILE ), array(), SITE_AGENT_VERSION, true );
		wp_localize_script( 'site-agent-admin', 'SiteAgentAdmin', array( 'copied' => __( 'Copied', 'site-agent' ) ) );
		if ( 'connections' !== self::tab() ) {
			return;
		}
		wp_enqueue_script( 'site-agent-auth-converter', plugins_url( 'assets/admin-auth-converter.js', SITE_AGENT_FILE ), array(), SITE_AGENT_VERSION, true );
		wp_localize_script(
			'site-agent-auth-converter',
			'SiteAgentAuthConverter',
			array(
				'generated'          => __( 'Token generated. Copy the value you need into your MCP client.', 'site-agent' ),
				'required'           => __( 'Enter your WordPress username and Application Password.', 'site-agent' ),
				'username'           => __( 'A Basic authentication username cannot contain a colon.', 'site-agent' ),
				'copied'             => __( 'Copied to clipboard.', 'site-agent' ),
				'copy_failed'        => __( 'Clipboard access is unavailable. Show the token, select it and copy it manually.', 'site-agent' ),
				'cleared'            => __( 'Credentials and generated token cleared.', 'site-agent' ),
				'show'               => __( 'Show token', 'site-agent' ),
				'hide'               => __( 'Hide token', 'site-agent' ),
				'url_auth'           => (bool) Config::get()['url_auth'],
				// wp_localize_script() turns booleans into strings.
				'app_passwords'      => wp_is_application_passwords_available_for_user( wp_get_current_user() ) ? 'yes' : 'no',
				'testing'            => __( 'Testing the connection…', 'site-agent' ),
				/* translators: %d: number of tools. */
				'test_ok'            => __( 'Connected. %d tools are available to this password.', 'site-agent' ),
				'test_url_ok'        => __( 'The authenticated URL also works.', 'site-agent' ),
				'test_url_failed'    => __( 'The authenticated URL did not connect.', 'site-agent' ),
				'test_credentials'   => __( 'WordPress rejected this username or Application Password.', 'site-agent' ),
				'test_disabled'      => __( 'Application Passwords are disabled on this site or for this account.', 'site-agent' ),
				'test_stripped'      => __( 'WordPress received no credentials, so the server is removing the Authorization header. Enable URL authentication, or ask your host to pass the Authorization header to PHP.', 'site-agent' ),
				'test_administrator' => __( 'This account is not an administrator (or super administrator on multisite).', 'site-agent' ),
				'test_https'         => __( 'WordPress does not detect HTTPS, so connections are refused. See the HTTPS check on the Overview.', 'site-agent' ),
				'test_missing'       => __( 'The MCP endpoint is not registered. Enable Site Agent and at least one tool, then save.', 'site-agent' ),
				'test_network'       => __( 'The test request could not reach the endpoint.', 'site-agent' ),
				/* translators: %d: HTTP status code. */
				'test_failed'        => __( 'The connection failed with HTTP %d.', 'site-agent' ),
			)
		);
	}

	public static function menu(): void {
		add_management_page( __( 'Site Agent', 'site-agent' ), __( 'Site Agent', 'site-agent' ), is_multisite() ? 'manage_network_options' : 'manage_options', self::PAGE, array( self::class, 'render' ) );
	}

	public static function settings(): void {
		register_setting(
			'site_agent',
			Config::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Config::class, 'sanitize' ),
				'default'           => Config::defaults(),
				'show_in_rest'      => false,
			)
		);
		register_setting(
			'site_agent_plugins',
			Adapter_Bridge::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Adapter_Bridge::class, 'sanitize' ),
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
		register_setting(
			'site_agent_scopes',
			Scopes::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Scopes::class, 'sanitize' ),
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Settings switches with labels and descriptions.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function controls(): array {
		$cli = sprintf(
			/* translators: %d: seconds. */
			__( 'Run foreground WP-CLI commands with a %d-second limit. This grants full developer access, including code execution and database changes.', 'site-agent' ),
			Developer::cli_timeout()
		);
		return array(
			'enabled'           => array( __( 'Enable Site Agent', 'site-agent' ), __( 'Allow authenticated administrators to connect and use the tools selected below.', 'site-agent' ) ),
			'rank_math_mcp_off' => array( __( 'Stop Rank Math\'s MCP sign-in server', 'site-agent' ), __( 'Rank Math (and WP Rocket) include an MCP sign-in server, on by default, that answers this site\'s root /.well-known OAuth addresses. Some AI apps, such as Antigravity, look there first, find Rank Math\'s server instead of Site Agent\'s, and fail to connect. Turn this on to switch that server off so those addresses lead to Site Agent. Rank Math tools on Site Agent keep working; only clients connected to Rank Math\'s own MCP server lose access.', 'site-agent' ) ),
			'url_auth'          => array( __( 'URL authentication', 'site-agent' ), __( 'Allow Base64-encoded username and Application Password credentials in the MCP endpoint auth query parameter. The password is only encoded, and URLs can be recorded in client history, chats and server logs. Use OAuth connections instead whenever the client supports them.', 'site-agent' ) ),
			'oauth'             => array( __( 'OAuth connections (recommended)', 'site-agent' ), __( 'On by default. Let MCP clients that support OAuth, such as Claude and ChatGPT connectors, connect by signing in here. An administrator approves each client on a consent screen and picks its tool groups. Clients get one-hour access tokens and refresh tokens that end after 30 days without use. No password is shared with the client.', 'site-agent' ) ),
			'content_write'     => array( __( 'Content writes', 'site-agent' ), __( 'Create drafts, edit posts or pages, set terms, featured images and SEO fields, and import media. Edits to live posts are staged as autosaves unless a status is passed explicitly.', 'site-agent' ) ),
			'file_read'         => array( __( 'Source inspection', 'site-agent' ), __( 'Read plugin, theme and must-use plugin source files. Source files can contain sensitive data.', 'site-agent' ) ),
			'file_write'        => array( __( 'Source editing', 'site-agent' ), __( 'Create, overwrite, move or delete plugin and theme files, including PHP. PHP changes that cause a fatal error are reverted when the site can be checked.', 'site-agent' ) ),
			'php_execute'       => array( __( 'PHP execution', 'site-agent' ), __( 'Run PHP inside WordPress with the server process privileges. This is not a sandbox and can modify files, the database, and Site Agent itself.', 'site-agent' ) ),
			'cli_execute'       => array( __( 'WP-CLI execution', 'site-agent' ), $cli ),
			'bricks'            => array( __( 'Bricks tools', 'site-agent' ), __( 'Serve Bricks Builder\'s own abilities (Bricks 2.4 or later, with AI/MCP enabled in Bricks > Settings > AI): its fast-path tools directly and the rest through one dispatcher. They can change pages, templates, global classes, variables, theme styles and Bricks settings. Bricks\' own switches and permission checks still apply, and its PHP ability also needs PHP execution.', 'site-agent' ) ),
			'core_support'      => array( __( 'Core Support tools', 'site-agent' ), __( 'Serve Core Support\'s own abilities: check for new tickets, customer replies and feature requests so an assistant can tell you about them, read tickets, send team alerts, and add, move, publish or decline roadmap items. Core Support\'s own capability checks still apply. Nothing here replies to customers. Successful read-only checks stay out of the audit history, so a scheduled watch never crowds it.', 'site-agent' ) ),
			'core_forms'        => array( __( 'Core Forms tools', 'site-agent' ), __( 'Create, edit, duplicate, publish and trash Core Forms forms, build fields with Core Forms\' own renderer, change messages, settings and the ordered action list, rehearse submissions, send a real test of one action, and read or triage entries. Every change goes through Core Forms\' REST API with its permission checks, form version checks and revisions. Stored action and setting secrets are never shown to the assistant.', 'site-agent' ) ),
			'core_commerce'     => array( __( 'Core Commerce tools', 'site-agent' ), __( 'Serve Core Commerce\'s own abilities (Core Forms\' Licensing and Client Invoices modules): products, plans, releases, orders, licenses, activations, subscriptions, payment routing and client invoices. Some can email customers, issue or void invoices, record payments or change licenses; each says when to ask you first. Core Commerce\'s own capability checks still apply.', 'site-agent' ) ),
			'core_tables'       => array( __( 'Core Tables tools', 'site-agent' ), __( 'Serve Core Tables\' own abilities: find, read, create, edit, publish, embed, export and import tables, and with Core Tables 1.3 manage revisions, trash, refresh sources and appearance defaults. Core Tables\' own capability checks and its AI settings still apply: only what Core Tables > Settings opens to MCP (read, and write for changes) is served.', 'site-agent' ) ),
			'generatepress_ai'  => array( __( 'GeneratePress AI tools', 'site-agent' ), __( 'Serve GeneratePress AI\'s own abilities: build and edit GeneratePress and GenerateBlocks pages, patterns and layouts, Global Styles, design tokens, fonts, menus, forms, overlays, block conditions, site settings and media, and answer GeneratePress support questions from its support service. GeneratePress AI\'s license, capability and approval checks still apply: new pages and posts are drafts, and edits to existing content are staged previews that apply only after approval.', 'site-agent' ) ),
			'fluent_crm'        => array( __( 'FluentCRM tools', 'site-agent' ), __( 'Serve FluentCRM\'s own MCP tools as fluent-crm-read and fluent-crm-write: contacts, tags, lists, companies, campaigns, automations and, with FluentCampaign Pro, sequences. Site Agent reads FluentCRM\'s own MCP server, so FluentCRM\'s MCP switch, tool list and permission checks decide what is served. Some actions email contacts.', 'site-agent' ) ),
			'fluent_cart'       => array( __( 'FluentCart tools', 'site-agent' ), __( 'Serve FluentCart\'s own MCP tools as fluent-cart-read and fluent-cart-write: orders, products, customers, subscriptions, licenses, coupons, refunds and reports. Site Agent reads FluentCart\'s own MCP server, so its MCP switch (Settings > Features & addon > MCP), tool list and permission checks decide what is served. Refunds move real money.', 'site-agent' ) ),
			'fluent_community'  => array( __( 'FluentCommunity tools', 'site-agent' ), __( 'Serve FluentCommunity\'s own MCP tools as fluent-community-read and fluent-community-write: spaces, posts, comments, members, courses and moderation. Site Agent reads FluentCommunity\'s own MCP server, so its MCP switch, tool list and permission checks decide what is served. Posts and comments are read by real members.', 'site-agent' ) ),
			'fluent_player'     => array( __( 'FluentPlayer tools', 'site-agent' ), __( 'Serve FluentPlayer\'s own MCP tools as fluent-player-read and fluent-player-write: media, playlists, presets, layers, subtitles and analytics. Site Agent reads FluentPlayer\'s own MCP server, so its MCP switch, tool list and permission checks decide what is served.', 'site-agent' ) ),
			'acf'               => array( __( 'ACF tools', 'site-agent' ), __( 'Serve the abilities ACF opens to MCP as acf-read and acf-write: field groups, custom post types and taxonomies, and the posts and terms of the types ACF registers. ACF\'s own settings and permission checks decide what is served.', 'site-agent' ) ),
			'rank_math'         => array( __( 'Rank Math tools', 'site-agent' ), __( 'Serve the abilities Rank Math opens to MCP as rank-math-read and rank-math-write: SEO audits and fixes, post SEO meta, schema, links, sitemaps, redirections, 404 logs, AI visibility and SEO settings. Rank Math\'s own permission checks decide what is served; its separate MCP sign-in server is not used.', 'site-agent' ) ),
			'unblock'           => array( __( 'Unblock tools', 'site-agent' ), __( 'Serve the abilities Unblock opens to MCP as unblock-read and unblock-write: block trees, blocks written as HTML and Twig, CSS, posts, patterns, templates, content types, field groups, global styles, fonts, media, SEO and site settings, with undo. Unblock\'s own permission checks decide what is served. Writes by post or template ID are saved at once. Unblock\'s AI client panel then connects to Site Agent instead of asking for the MCP Adapter plugin.', 'site-agent' ) ),
			'audit_enabled'     => array( __( 'Audit history', 'site-agent' ), __( 'Keep the last 100 tool calls: time, user ID, tool, target (post ID, file path or WP-CLI command name), Application Password name, result and duration. Content, code, other arguments, outputs, IP addresses and credential secrets are not logged.', 'site-agent' ) ),
			'delete_data'       => array( __( 'Delete data on uninstall', 'site-agent' ), __( 'Remove Site Agent settings, password limits, audit history and the update license when deleting the plugin.', 'site-agent' ) ),
		);
	}

	/** Switches grouped by card: access, content and developer tools, plugin tools, and data. */
	const SECTIONS = array(
		'access'    => array( 'enabled', 'oauth', 'rank_math_mcp_off', 'url_auth' ),
		'developer' => array( 'content_write', 'file_read', 'file_write', 'php_execute', 'cli_execute' ),
		'plugins'   => array( 'bricks', 'core_support', 'core_forms', 'core_commerce', 'core_tables', 'generatepress_ai', 'fluent_crm', 'fluent_cart', 'fluent_community', 'fluent_player', 'acf', 'rank_math', 'unblock' ),
		'data'      => array( 'audit_enabled', 'delete_data' ),
	);
	/** Switches that grant code execution, or put credentials in URLs. */
	const DANGEROUS = array( 'url_auth', 'file_write', 'php_execute', 'cli_execute' );
	/** Switches whose description opens with "Not recommended." in red. */
	const NOT_RECOMMENDED = array( 'url_auth' );

	public static function render(): void {
		if ( ! Permissions::administrator() ) {
			wp_die( esc_html__( 'Site Agent requires site administration rights, or super administrator rights on multisite.', 'site-agent' ) );
		}
		$tab    = self::tab();
		$tabs   = self::tabs();
		$config = Config::get();
		if ( Config::locked() ) {
			$status = Ui::badge( __( 'Locked', 'site-agent' ), 'red', 'lock' );
		} elseif ( ! empty( $config['enabled'] ) ) {
			$status = Ui::badge( __( 'On', 'site-agent' ), 'green', 'circle-check' );
		} else {
			$status = Ui::badge( __( 'Off', 'site-agent' ), 'muted' );
		}
		$actions = 'license' === $tab
			? Ui::link( __( 'Get a free update license', 'site-agent' ), License::PRODUCT, 'external-link', '', true )
			: $status . Ui::link( __( 'Product page', 'site-agent' ), License::PRODUCT, 'external-link', '', true );
		Ui::open( $tabs[ $tab ][0], $tabs[ $tab ][2], $tabs[ $tab ][1], $actions );
		$items = array();
		foreach ( $tabs as $key => $item ) {
			$items[ $key ] = array( $item[0], $item[1], self::url( $key ) );
		}
		echo Ui::nav( $items, $tab );
		echo self::notices( $tab );
		call_user_func( array( self::class, 'view_' . $tab ), $config );
		Ui::close();
	}

	/** Results of the last action, and warnings that apply to every section. */
	private static function notices( string $tab ): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only notices after nonce-checked actions.
		$alerts = array();
		if ( isset( $_GET['settings-updated'] ) ) {
			$alerts[] = Ui::alert( __( 'Settings saved.', 'site-agent' ), 'success' );
		}
		if ( isset( $_GET['oauth_revoked'] ) ) {
			$alerts[] = Ui::alert( __( 'Access revoked. The client must sign in again to reconnect.', 'site-agent' ), 'success' );
		}
		if ( isset( $_GET['oauth_clients_removed'] ) ) {
			$alerts[] = Ui::alert( __( 'Client registration cleanup completed. Removed clients must register and sign in again.', 'site-agent' ), 'success' );
		}
		$license = isset( $_GET['license_result'] ) ? sanitize_key( wp_unslash( $_GET['license_result'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( 'success' === $license ) {
			$alerts[] = Ui::alert( __( 'The license operation completed.', 'site-agent' ), 'success' );
		} elseif ( '' !== $license ) {
			$alerts[] = Ui::alert( __( 'The license operation failed. Verify the license and server connection, then try again. Previous credentials are retained on network errors.', 'site-agent' ), 'danger' );
		}
		if ( Config::locked() ) {
			$alerts[] = Ui::alert( __( 'SITE_AGENT_DISABLED is active. All Site Agent access is disabled.', 'site-agent' ), 'warning' );
		}
		if ( in_array( $tab, array( 'overview', 'tools' ), true ) ) {
			if ( Config::code_locked() ) {
				$alerts[] = Ui::alert( __( 'WordPress file modification or editing is disabled. Source inspection, source editing, PHP, and WP-CLI tools are blocked.', 'site-agent' ), 'warning' );
			}
			if ( Config::execution_blocked() ) {
				$alerts[] = Ui::alert( __( 'SITE_AGENT_ALLOW_EXECUTION is false in wp-config.php. Source editing, PHP, and WP-CLI tools are blocked on this site.', 'site-agent' ), 'warning' );
			}
			foreach ( self::connection_warnings( Config::get() ) as $message ) {
				$alerts[] = Ui::alert( $message, 'warning' );
			}
		}
		return $alerts ? '<div class="sa-alerts">' . implode( '', $alerts ) . '</div>' : '';
	}

	/**
	 * Warnings when connections bypass OAuth: OAuth off, URL authentication on, or recent calls
	 * made with an Application Password.
	 *
	 * @param array<string, mixed> $config Settings.
	 * @return string[]
	 */
	private static function connection_warnings( array $config ): array {
		if ( empty( $config['enabled'] ) ) {
			return array();
		}
		$messages = array();
		if ( empty( $config['oauth'] ) ) {
			$messages[] = __( 'OAuth connections are off, so clients can only connect with an Application Password. Turn OAuth connections on under Tools; it is the recommended way to connect.', 'site-agent' );
		}
		if ( ! empty( $config['url_auth'] ) ) {
			$messages[] = __( 'URL authentication is on. A password in a URL is only encoded and can be recorded in client history, chats and server logs. Reconnect those clients with OAuth, then turn URL authentication off and revoke their Application Passwords.', 'site-agent' );
		}
		$since  = time() - 30 * DAY_IN_SECONDS;
		$labels = array();
		foreach ( (array) get_option( Audit::OPTION, array() ) as $row ) {
			if ( is_array( $row ) && in_array( $row['via'] ?? '', array( 'header', 'url' ), true ) && strtotime( (string) ( $row['time'] ?? '' ) ) >= $since ) {
				$labels[ (string) ( $row['credential'] ?? '' ) ] = true;
			}
		}
		if ( $labels ) {
			$names      = array_filter( array_keys( $labels ) );
			$messages[] = sprintf(
				/* translators: %s: Application Password names. */
				__( 'Tool calls in the last 30 days used Application Passwords (%s). Reconnect those clients with OAuth if they support it, then revoke the passwords in your profile.', 'site-agent' ),
				$names ? implode( ', ', $names ) : __( 'unnamed', 'site-agent' )
			);
		}
		return $messages;
	}

	/* ------------------------------------------------------------------ Overview */

	private static function view_overview( array $config ): void {
		$endpoint = untrailingslashit( rest_url( 'site-agent/v1/mcp' ) );
		$intro    = '';
		if ( empty( $config['enabled'] ) && ! Config::locked() ) {
			$intro = Ui::alert( __( 'Site Agent is off, so AI apps cannot connect yet. Turn it on, and the tools you want, on the Tools tab.', 'site-agent' ), 'info' ) . '<br>';
		}
		$apps = '<div class="sa-apps">';
		foreach ( Clients::snippets( $endpoint ) as $index => $client ) {
			$id    = 'sa-app-' . $client['key'];
			$apps .= '<details class="sa-app"' . ( 0 === $index ? ' open' : '' ) . '><summary>' . esc_html( $client['label'] ) . '</summary><div class="sa-app-body">'
				. '<p class="sa-hint">' . esc_html( $client['note'] ) . '</p><pre id="' . esc_attr( $id ) . '">' . esc_html( $client['snippet'] ) . '</pre>'
				. '<div>' . Ui::button( __( 'Copy', 'site-agent' ), 'copy', 'is-small', 'button', ' data-sa-copy="' . esc_attr( $id ) . '"' ) . '</div></div></details>';
		}
		$apps   .= '</div>';
		$connect = Ui::card(
			__( 'Connect an AI app', 'site-agent' ),
			Ui::body( $intro . '<div class="sa-field"><label class="sa-label" for="sa-endpoint">' . esc_html__( 'Endpoint', 'site-agent' ) . '</label>' . Ui::copy( 'sa-endpoint', $endpoint, __( 'Endpoint', 'site-agent' ) ) . '<p class="sa-hint">' . esc_html__( 'Add this URL to your AI app with no credentials. The app opens a WordPress sign-in and consent page, where you choose the tool groups it may use.', 'site-agent' ) . '</p></div>' ) . Ui::body( $apps ),
			'plug-connected',
			__( 'Sign in through WordPress. No password to copy.', 'site-agent' ),
			'',
			'<span class="sa-small sa-muted">' . esc_html__( 'Remote connections need HTTPS. An app that cannot sign in with OAuth can use an Application Password instead.', 'site-agent' ) . '</span>' . Ui::link( __( 'Connections', 'site-agent' ), self::url( 'connections' ), 'plug-connected', 'is-small' )
		);
		echo '<div class="sa-columns"><div class="sa-stack">' . $connect . self::diagnostics_card() . '</div><div class="sa-stack">' . self::status_card( $config ) . self::companion_card() . '</div></div>';
	}

	private static function status_card( array $config ): string {
		$groups = 0;
		foreach ( array_merge( self::SECTIONS['developer'], self::SECTIONS['plugins'] ) as $group ) {
			$groups += ! empty( $config[ $group ] ) && Config::group_available( $group ) ? 1 : 0;
		}
		$apps = count( OAuth::grants( get_current_user_id() ) );
		$grid = Ui::datagrid(
			array(
				__( 'Site Agent', 'site-agent' )     => Config::locked() ? Ui::badge( __( 'Locked', 'site-agent' ), 'red' ) : ( ! empty( $config['enabled'] ) ? Ui::badge( __( 'On', 'site-agent' ), 'green', 'circle-check' ) : Ui::badge( __( 'Off', 'site-agent' ) ) ),
				__( 'OAuth sign-in', 'site-agent' )  => ! empty( $config['oauth'] ) ? Ui::badge( __( 'On', 'site-agent' ), 'green' ) : Ui::badge( __( 'Off', 'site-agent' ), 'yellow' ),
				__( 'Tool groups on', 'site-agent' ) => esc_html( (string) $groups ),
				__( 'Your apps', 'site-agent' )      => esc_html( (string) $apps ),
				__( 'Version', 'site-agent' )        => esc_html( SITE_AGENT_VERSION ),
			)
		);
		return Ui::card( __( 'Status', 'site-agent' ), Ui::body( $grid ), 'activity', '', '', Ui::link( __( 'Change tools', 'site-agent' ), self::url( 'tools' ), 'adjustments', 'is-small' ) );
	}

	private static function companion_card(): string {
		$body   = '<div class="sa-prose"><p>' . esc_html__( 'For AI apps that install plugin packages, such as ChatGPT and Codex: Site Agent\'s listing and icon, the connection to this site, and a WordPress workflow skill that guides the assistant.', 'site-agent' ) . '</p>'
			. '<p class="sa-hint">' . esc_html__( 'The download points at this site\'s endpoint and contains no credentials. The app signs in with OAuth.', 'site-agent' ) . '</p></div>';
		$footer = Companion::available()
			? '<span class="sa-small sa-muted">' . esc_html( Companion::filename() ) . '</span>' . Ui::link( __( 'Download', 'site-agent' ), Companion::download_url(), 'download', 'sa-primary' )
			: '<span class="sa-small sa-muted">' . esc_html__( 'This server cannot build ZIP files, or the companion is missing from this copy.', 'site-agent' ) . '</span>';
		return Ui::card( __( 'AI app companion', 'site-agent' ), Ui::body( $body ), 'robot', '', '', $footer );
	}

	private static function diagnostics_card(): string {
		$icons = array(
			'ok'      => array( 'circle-check', __( 'OK', 'site-agent' ) ),
			'warning' => array( 'alert-triangle', __( 'Warning', 'site-agent' ) ),
			'error'   => array( 'circle-x', __( 'Problem', 'site-agent' ) ),
		);
		$rows  = '';
		foreach ( Diagnostics::checks() as $check ) {
			$status = isset( $icons[ $check['status'] ] ) ? $check['status'] : 'warning';
			$rows  .= '<div class="sa-check-row is-' . esc_attr( $status ) . '">' . Ui::icon( $icons[ $status ][0] ) . '<div><p><strong>' . esc_html( $check['label'] ) . '</strong><span class="screen-reader-text"> (' . esc_html( $icons[ $status ][1] ) . ')</span></p><p class="sa-hint">' . esc_html( $check['detail'] ) . '</p></div></div>';
		}
		return Ui::card( __( 'Diagnostics', 'site-agent' ), Ui::body( $rows ), 'stethoscope', __( 'Server checks for common connection problems.', 'site-agent' ) );
	}

	/* ------------------------------------------------------------------ Tools */

	private static function view_tools( array $config ): void {
		$controls = self::controls();
		$switches = static function ( array $keys ) use ( $controls, $config ): string {
			$html = '<div class="sa-switches">';
			foreach ( $keys as $key ) {
				$hint   = in_array( $key, self::NOT_RECOMMENDED, true ) ? '' : $controls[ $key ][1];
				$note   = in_array( $key, self::NOT_RECOMMENDED, true ) ? '<span class="sa-hint">' . Ui::not_recommended( $controls[ $key ][1] ) . '</span>' : '';
				$toggle = Ui::toggle( 'sa-' . $key, Config::OPTION . '[' . $key . ']', ! empty( $config[ $key ] ), $controls[ $key ][0], $hint, $note . self::group_note( $key ) );
				$html  .= in_array( $key, self::DANGEROUS, true ) ? str_replace( 'class="sa-switch"', 'class="sa-switch is-danger"', $toggle ) : $toggle;
			}
			return $html . '</div>';
		};
		$active   = array();
		$inactive = array();
		foreach ( self::SECTIONS['plugins'] as $key ) {
			if ( Config::group_available( $key ) ) {
				$active[] = $key;
			} else {
				$inactive[] = $key;
			}
		}
		$plugins = $active ? $switches( $active ) : '<p class="sa-muted">' . esc_html__( 'None of the plugins Site Agent can serve is active on this site.', 'site-agent' ) . '</p>';
		if ( $inactive ) {
			$plugins .= '</div><div class="sa-card-body"><details class="sa-disclosure"><summary>' . esc_html(
				sprintf(
					/* translators: %d: number of plugins. */
					_n( '%d plugin not active on this site', '%d plugins not active on this site', count( $inactive ), 'site-agent' ),
					count( $inactive )
				)
			) . '</summary>' . $switches( $inactive ) . '</details>';
		}
		echo '<form method="post" action="options.php" class="sa-stack">';
		settings_fields( 'site_agent' );
		echo Ui::card( __( 'Access', 'site-agent' ), Ui::body( $switches( self::SECTIONS['access'] ) ), 'key', __( 'Who can connect, and how they sign in.', 'site-agent' ) );
		echo Ui::card( __( 'Content and developer tools', 'site-agent' ), Ui::body( $switches( self::SECTIONS['developer'] ) ), 'code', __( 'Switches marked with a red dot can run or change code. They are entry points, not isolation boundaries: use a backed-up staging site for developer tools.', 'site-agent' ) );
		echo Ui::card( __( 'Plugin tools', 'site-agent' ), Ui::body( $plugins ), 'package', __( 'Each serves that plugin\'s own abilities, with its own permission checks.', 'site-agent' ) );
		echo Ui::card(
			__( 'History and data', 'site-agent' ),
			Ui::body( $switches( self::SECTIONS['data'] ) ),
			'database',
			'',
			'',
			'<span class="sa-small sa-muted">' . esc_html__( 'For an emergency stop, set SITE_AGENT_DISABLED to true in wp-config.php.', 'site-agent' ) . '</span>' . Ui::button( __( 'Save changes', 'site-agent' ), 'check', 'sa-primary' )
		);
		echo '</form>';
	}

	/** Why a tools group cannot be used on this site, under its switch. */
	private static function group_note( string $key ): string {
		$note = '';
		if ( 'rank_math_mcp_off' === $key ) {
			return OAuth::foreign_server_present() ? '' : Ui::badge( __( 'Not needed here', 'site-agent' ) ) . '<span class="sa-hint">' . esc_html__( 'No active plugin on this site includes that MCP sign-in server.', 'site-agent' ) . '</span>';
		}
		if ( 'bricks' === $key && ! Config::group_available( $key ) ) {
			$note = __( 'Bricks abilities are not active. They need the Bricks theme 2.4 or later with AI/MCP enabled in Bricks > Settings > AI.', 'site-agent' );
		} elseif ( 'core_support' === $key && ! Config::group_available( $key ) ) {
			$note = __( 'Core Support is not active, or this version of it has no abilities yet.', 'site-agent' );
		} elseif ( 'core_forms' === $key && ! Config::group_available( $key ) ) {
			$note = __( 'Core Forms 5.1 or later is not active.', 'site-agent' );
		} elseif ( 'core_commerce' === $key && ! Config::group_available( $key ) ) {
			$note = __( 'Core Forms with Core Commerce abilities is not active.', 'site-agent' );
		} elseif ( 'core_tables' === $key && ! Config::group_available( $key ) ) {
			$note = __( 'Core Tables is not active.', 'site-agent' );
		} elseif ( 'core_tables' === $key && ! Core_Tables::names() ) {
			return Ui::badge( __( 'Closed in Core Tables', 'site-agent' ), 'yellow', 'alert-triangle' ) . '<span class="sa-hint">' . esc_html__( 'Turn on MCP read access, and write access for changes, in Core Tables > Settings.', 'site-agent' ) . '</span>';
		} elseif ( 'generatepress_ai' === $key && ! Config::group_available( $key ) ) {
			$note = __( 'GeneratePress AI 1.0 or later is not active.', 'site-agent' );
		} elseif ( 'generatepress_ai' === $key && ! GeneratePress_AI::names() ) {
			return Ui::badge( __( 'No abilities yet', 'site-agent' ), 'yellow', 'alert-triangle' ) . '<span class="sa-hint">' . esc_html__( 'GeneratePress AI needs an active GeneratePress One license and GenerateBlocks 2.3 or later.', 'site-agent' ) . '</span>';
		} elseif ( isset( Router::PARTNERS[ $key ] ) && ! Config::group_available( $key ) ) {
			/* translators: %s: plugin name. */
			$note = sprintf( __( '%s is not active.', 'site-agent' ), Router::PARTNERS[ $key ]['title'] );
		} elseif ( ! Config::group_available( $key ) ) {
			return Ui::badge( __( 'Blocked by wp-config.php', 'site-agent' ), 'red', 'lock' );
		}
		return '' === $note ? '' : Ui::badge( __( 'Unavailable', 'site-agent' ) ) . '<span class="sa-hint">' . esc_html( $note ) . '</span>';
	}

	/* ------------------------------------------------------------------ Connections */

	private static function view_connections( array $config ): void {
		echo '<div class="sa-stack">' . self::oauth_card() . self::scopes_card() . self::password_card( $config ) . '</div>';
	}

	/** OAuth discovery details and the current user's connected clients, with revoke buttons. */
	private static function oauth_card(): string {
		$grants  = OAuth::grants( get_current_user_id() );
		$clients = OAuth::clients();
		if ( $grants ) {
			$rows = '';
			foreach ( array_reverse( $grants, true ) as $grant_id => $grant ) {
				$client = OAuth::client( (string) $grant['client_id'] );
				$rows  .= '<tr><td><strong>' . esc_html( $client ? $client['client_name'] : __( 'Removed client', 'site-agent' ) ) . '</strong></td><td>' . esc_html( $grant['groups'] ? implode( ', ', $grant['groups'] ) : __( 'Read only', 'site-agent' ) ) . '</td><td class="sa-nowrap">'
					. esc_html( wp_date( 'M j, Y', (int) $grant['created'] ) ) . '</td><td class="sa-nowrap">' . esc_html( $grant['last_used'] ? wp_date( 'M j, Y H:i', (int) $grant['last_used'] ) : __( 'Not yet', 'site-agent' ) ) . '</td><td class="sa-actions-cell">'
					. Ui::post_form( 'site_agent_oauth_revoke', 'site_agent_oauth_revoke', array( 'grant' => $grant_id ), ' class="sa-inline"' ) . Ui::button( __( 'Revoke', 'site-agent' ), 'x', 'sa-danger is-small' ) . '</form></td></tr>';
			}
			$body = '<div class="sa-table-wrap"><table class="sa-table"><thead><tr><th>' . esc_html__( 'App', 'site-agent' ) . '</th><th>' . esc_html__( 'Tool groups', 'site-agent' ) . '</th><th>' . esc_html__( 'Connected', 'site-agent' ) . '</th><th>' . esc_html__( 'Last used', 'site-agent' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'site-agent' ) . '</span></th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
		} else {
			$body = Ui::empty_state( 'plug-connected', __( 'No apps connected yet', 'site-agent' ), __( 'Add the endpoint from the Overview to an AI app. After you approve it on the sign-in page, it appears here.', 'site-agent' ) );
		}
		$registered = '';
		foreach ( $clients as $client_id => $client ) {
			$registered .= '<tr><td><strong>' . esc_html( $client['client_name'] ) . '</strong><br><code>' . esc_html( $client_id ) . '</code></td><td>' . ( empty( $client['used'] ) ? Ui::badge( __( 'Not yet approved', 'site-agent' ), 'yellow' ) : Ui::badge( __( 'Approved', 'site-agent' ), 'green' ) ) . '</td><td class="sa-nowrap">'
				. esc_html( empty( $client['used'] ) ? __( 'Not yet', 'site-agent' ) : wp_date( 'M j, Y H:i', (int) $client['used'] ) ) . '</td><td class="sa-actions-cell">'
				. Ui::post_form( 'site_agent_oauth_remove_client', 'site_agent_oauth_remove_client', array( 'client' => $client_id ), ' class="sa-inline"' ) . Ui::button( __( 'Remove', 'site-agent' ), 'trash', 'sa-danger is-small' ) . '</form></td></tr>';
		}
		$details = '<details class="sa-disclosure"><summary>' . esc_html(
			sprintf(
				/* translators: 1: registered applications, 2: limit. */
				__( 'Registered applications (%1$d of %2$d)', 'site-agent' ),
				count( $clients ),
				OAuth::MAX_CLIENTS
			)
		) . '</summary><div class="sa-prose"><p class="sa-hint">' . esc_html__( 'Public registrations reserve a slot before anyone signs in. Unapproved registrations expire after one day when the registration limit is reached. Clear them here to free slots immediately. Approved applications are kept until you explicitly remove them; removing an application ends its access for every account on this site.', 'site-agent' ) . '</p>'
			. '<div>' . Ui::post_form( 'site_agent_oauth_remove_client', 'site_agent_oauth_remove_client', array( 'client' => 'unused' ), ' class="sa-inline"' ) . Ui::button( __( 'Remove unapproved registrations', 'site-agent' ), 'trash', 'is-small' ) . '</form></div>'
			. ( $registered ? '<div class="sa-table-wrap"><table class="sa-table"><thead><tr><th>' . esc_html__( 'Application', 'site-agent' ) . '</th><th>' . esc_html__( 'Status', 'site-agent' ) . '</th><th>' . esc_html__( 'Last used', 'site-agent' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'site-agent' ) . '</span></th></tr></thead><tbody>' . $registered . '</tbody></table></div>' : '' )
			. '</div></details>';
		$discovery = Ui::datagrid(
			array(
				__( 'Endpoint', 'site-agent' )             => '<code>' . esc_html( OAuth::resource() ) . '</code>',
				__( 'Authorization server', 'site-agent' ) => '<code>' . esc_html( OAuth::issuer() ) . '</code>',
			)
		);
		return Ui::card(
			__( 'OAuth apps', 'site-agent' ),
			( $grants ? $body : Ui::body( $body ) ) . Ui::body( $discovery ) . Ui::body( $details ),
			'plug-connected',
			__( 'Apps you approved on the sign-in page, for your account. Tools switches still apply.', 'site-agent' ),
			'',
			'<span class="sa-small sa-muted">' . esc_html__( 'Turning off OAuth connections stops every OAuth app at once without deleting connections. Revoking removes a connection for good.', 'site-agent' ) . '</span>'
		);
	}

	/** Per-Application-Password limits for the current user's passwords. */
	private static function scopes_card(): string {
		if ( ! wp_is_application_passwords_available_for_user( wp_get_current_user() ) ) {
			return '';
		}
		$passwords = \WP_Application_Passwords::get_user_application_passwords( get_current_user_id() );
		$subtitle  = __( 'Limit each password, for example content only for a chat app and developer tools for a local coding agent. A limit only narrows the Tools switches; read-only content tools stay available to every administrator password.', 'site-agent' );
		if ( ! $passwords ) {
			return Ui::card( __( 'Application Password limits', 'site-agent' ), Ui::body( Ui::empty_state( 'key', __( 'No Application Passwords', 'site-agent' ), __( 'You have none yet. OAuth apps need none.', 'site-agent' ) ) ), 'lock', $subtitle );
		}
		$scopes = Scopes::all();
		$labels = self::controls();
		ob_start();
		settings_fields( 'site_agent_scopes' );
		$fields = (string) ob_get_clean();
		$rows   = '';
		foreach ( $passwords as $password ) {
			$uuid    = (string) $password['uuid'];
			$name    = Scopes::OPTION . '[' . $uuid . ']';
			$limited = isset( $scopes[ $uuid ] );
			$checks  = '';
			foreach ( Scopes::GROUPS as $group ) {
				$checks .= Ui::check( $name . '[groups][]', $group, $limited && in_array( $group, $scopes[ $uuid ], true ), $labels[ $group ][0] );
			}
			$rows .= '<div class="sa-card-body"><input type="hidden" name="' . esc_attr( Scopes::OPTION . '[__shown][]' ) . '" value="' . esc_attr( $uuid ) . '">'
				. '<div class="sa-cluster" style="justify-content:space-between;margin-bottom:12px"><strong>' . esc_html( $password['name'] ) . '</strong><span class="sa-small sa-muted">'
				. esc_html(
					sprintf(
						/* translators: %s: date. */
						__( 'Last used: %s', 'site-agent' ),
						$password['last_used'] ? wp_date( get_option( 'date_format' ), (int) $password['last_used'] ) : __( 'Never', 'site-agent' )
					)
				) . '</span></div>'
				. '<div class="sa-switches">' . Ui::toggle( 'sa-limit-' . $uuid, $name . '[limited]', $limited, __( 'Limit this password to the groups ticked below', 'site-agent' ) ) . '</div>'
				. '<div class="sa-check-grid" style="margin-top:12px">' . $checks . '</div></div>';
		}
		return '<form method="post" action="options.php">' . $fields . Ui::card(
			__( 'Application Password limits', 'site-agent' ),
			$rows,
			'lock',
			$subtitle,
			'',
			Ui::link( __( 'Manage passwords in your profile', 'site-agent' ), admin_url( 'profile.php#application-passwords-section' ), 'key', 'is-small' ) . Ui::button( __( 'Save limits', 'site-agent' ), 'check', 'sa-primary' )
		) . '</form>';
	}

	/** Connecting with an Application Password: warning, steps, converter and the URL option. */
	private static function password_card( array $config ): string {
		$endpoint   = rest_url( 'site-agent/v1/mcp' );
		$connection = array(
			'mcpServers' => array(
				'site-agent' => array(
					'url'     => $endpoint,
					'headers' => array( 'Authorization' => 'Basic BASE64_OF_USERNAME_COLON_APPLICATION_PASSWORD' ),
				),
			),
		);
		$profile    = admin_url( 'profile.php#application-passwords-section' );
		$steps      = '<div class="sa-prose">' . Ui::alert( __( 'Use an Application Password only for a client that cannot sign in with OAuth. It acts as your account until you revoke it, every client configuration that holds it can leak it, and a password in a URL can also end up in history, chats and server logs. OAuth tokens expire, can be limited per client, and never reveal a password.', 'site-agent' ), 'warning' )
			. '<ol class="sa-steps"><li><a href="' . esc_url( $profile ) . '">' . esc_html__( 'Create a dedicated WordPress Application Password in your profile, one per client.', 'site-agent' ) . '</a></li>'
			. '<li>' . esc_html__( 'Generate its Authorization value below, then use the endpoint in a client that supports Streamable HTTP and a custom Authorization header. Keep the client configuration private, and limit the password\'s tools above.', 'site-agent' ) . '</li></ol>'
			. '<p class="sa-hint">' . esc_html__( 'Remote connections require HTTPS. Plain HTTP is accepted only when WordPress identifies the installation as local.', 'site-agent' ) . '</p></div>';
		$converter  = '<form id="site-agent-auth-converter" autocomplete="off" class="sa-fields">'
			. '<p class="sa-hint">' . esc_html__( 'Enter a dedicated WordPress Application Password, not your account password. Conversion happens in this browser. Site Agent does not submit or store these credentials; Test connection sends them only to this site\'s MCP endpoint.', 'site-agent' ) . '</p>'
			. '<div class="sa-field"><label class="sa-label" for="site-agent-auth-username">' . esc_html__( 'WordPress username', 'site-agent' ) . '</label><input id="site-agent-auth-username" class="sa-control" type="text" value="' . esc_attr( wp_get_current_user()->user_login ) . '" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="60" required></div>'
			. '<div class="sa-field"><label class="sa-label" for="site-agent-auth-password">' . esc_html__( 'Application Password', 'site-agent' ) . '</label><input id="site-agent-auth-password" class="sa-control is-code" type="password" autocomplete="new-password" spellcheck="false" maxlength="256" required><p class="sa-hint">' . esc_html__( 'You can paste the password with its spaces. The converter removes them.', 'site-agent' ) . '</p></div>'
			. '<div class="sa-cluster">' . Ui::button( __( 'Generate token', 'site-agent' ), 'key', 'sa-primary' ) . Ui::button( __( 'Clear credentials', 'site-agent' ), 'x', '', 'button', ' id="site-agent-auth-clear"' ) . '</div>'
			. '<div id="site-agent-auth-result" class="sa-fields" hidden><div class="sa-field"><label class="sa-label" for="site-agent-auth-token">' . esc_html__( 'Base64 token', 'site-agent' ) . '</label><input id="site-agent-auth-token" class="sa-control is-code" type="password" readonly autocomplete="off" spellcheck="false" aria-describedby="site-agent-auth-help"></div>'
			. '<div class="sa-cluster">' . Ui::button( __( 'Show token', 'site-agent' ), 'eye', 'is-small', 'button', ' id="site-agent-auth-show" aria-pressed="false"' )
			. Ui::button( __( 'Copy Base64 token', 'site-agent' ), 'copy', 'is-small', 'button', ' data-site-agent-copy="token"' )
			. Ui::button( __( 'Copy Authorization value', 'site-agent' ), 'copy', 'is-small', 'button', ' data-site-agent-copy="authorization"' )
			. Ui::button( __( 'Copy MCP configuration', 'site-agent' ), 'copy', 'is-small', 'button', ' data-site-agent-copy="configuration"' )
			. Ui::button( __( 'Copy authenticated endpoint', 'site-agent' ), 'copy', 'is-small', 'button', ' data-site-agent-copy="endpoint"' . disabled( empty( $config['url_auth'] ), true, false ) )
			. Ui::button( __( 'Test connection', 'site-agent' ), 'test-pipe', 'is-small', 'button', ' id="site-agent-auth-test"' ) . '</div>'
			. '<p id="site-agent-auth-help" class="sa-hint">' . esc_html__( 'The Authorization value includes the Basic prefix. The MCP configuration includes your endpoint and generated value. Base64 is reversible, so keep the token and configuration private.', 'site-agent' ) . '</p></div>'
			. '<p id="site-agent-auth-status" role="status" aria-live="polite"></p>'
			. '<noscript><p>' . esc_html__( 'Enable JavaScript to use the credential converter.', 'site-agent' ) . '</p></noscript></form>';
		$example    = '<div class="sa-field"><p class="sa-label">' . esc_html__( 'MCP configuration', 'site-agent' ) . '</p><pre id="site-agent-connection-config">' . esc_html( (string) wp_json_encode( $connection, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</pre></div>';
		$url_guide  = '<details class="sa-disclosure" id="site-agent-url-auth-guide"><summary>' . esc_html__( 'Connect with an authenticated URL', 'site-agent' ) . '</summary><div class="sa-prose">'
			. '<p>' . esc_html__( 'If your MCP client cannot send a custom Authorization header, include your credentials in the endpoint URL instead.', 'site-agent' ) . '</p>'
			. '<ol class="sa-steps"><li>' . esc_html__( 'Turn on Site Agent and URL authentication under Tools, select the tools you need, then save.', 'site-agent' ) . '</li>'
			. '<li><a href="' . esc_url( $profile ) . '">' . esc_html__( 'Create a dedicated Application Password in your administrator profile.', 'site-agent' ) . '</a></li>'
			. '<li>' . esc_html__( 'Enter your WordPress username and that Application Password in the converter above. Click Generate token, then Copy authenticated endpoint.', 'site-agent' ) . '</li>'
			. '<li>' . esc_html__( 'Paste the copied URL into your client as a Streamable HTTP MCP endpoint. The client must retain the auth query parameter on every request; a separate Authorization header is not required.', 'site-agent' ) . '</li></ol>'
			. '<p class="sa-hint">' . esc_html__( 'Example format only: BASE64_TOKEN is a placeholder for the encoded username:application-password value. The copy button generates and URL-encodes it for you.', 'site-agent' ) . '</p>'
			. '<pre><code>' . esc_html( add_query_arg( 'auth', 'BASE64_TOKEN', $endpoint ) ) . '</code></pre>'
			. Ui::alert( __( 'Base64 is reversible. This URL contains credentials and may appear in browser history, client configuration or server logs. Site Agent removes it from the request before other plugins run their late logging, but earlier server logs can still record it. Use a dedicated Application Password and clear the converter after copying.', 'site-agent' ), 'warning', __( 'Keep the complete URL private.', 'site-agent' ) )
			. '<p class="sa-hint">' . esc_html__( 'To stop URL-based connections, turn off URL authentication and save. To revoke this credential everywhere, revoke its Application Password in your profile; existing MCP sessions cannot bypass revocation.', 'site-agent' ) . '</p></div></details>';
		return Ui::card(
			__( 'Connect with an Application Password', 'site-agent' ),
			Ui::body( $steps ) . Ui::body( $converter ) . Ui::body( $example ) . Ui::body( $url_guide ),
			'key',
			'',
			'',
			'',
			'',
			Ui::not_recommended( __( 'For apps that cannot sign in with OAuth.', 'site-agent' ) )
		);
	}

	/* ------------------------------------------------------------------ Plugins */

	private static function view_plugins( array $config ): void {
		unset( $config );
		echo '<div class="sa-stack">' . self::adapter_card() . self::skills_card() . '</div>';
	}

	/** Plugins that may run their own MCP servers on Site Agent's adapter, and what that does on this site. */
	private static function adapter_card(): string {
		$allowed   = Adapter_Bridge::allowed();
		$automatic = Adapter_Bridge::automatic();
		$consumers = Adapter_Bridge::consumers();
		$bridged   = Adapter_Bridge::implied();
		foreach ( $automatic ? array() : $allowed as $slug ) {
			if ( ! isset( $consumers[ $slug ] ) ) {
				/* translators: %s: plugin directory name. */
				$consumers[ $slug ] = sprintf( __( '%s (not asking right now)', 'site-agent' ), $slug );
			}
		}
		$state = Adapter_Bridge::state();
		$body  = '<div class="sa-prose"><p>' . esc_html__( 'Some plugins, such as GeneratePress AI, need the official MCP Adapter plugin to connect AI apps. Site Agent already includes that adapter, so you can let chosen plugins run their own MCP servers on it instead of installing a second copy.', 'site-agent' ) . '</p>'
			. '<p class="sa-hint">' . esc_html__( 'Each server keeps that plugin\'s own address, sign-in and permission checks; Site Agent\'s tool groups, connection limits and audit history do not apply to it. The adapter\'s general-purpose default server stays off, and plugins you do not choose never create a server. This works only while Site Agent is on and the MCP Adapter plugin is not active.', 'site-agent' ) . '</p></div>';
		if ( 'official' === $state ) {
			$body .= '<br>' . Ui::alert( __( 'The MCP Adapter plugin, or a plugin that bundles it, is loaded, so other plugins use that. Site Agent keeps its own adapter.', 'site-agent' ), 'info' );
		} elseif ( 'site_agent_off' === $state ) {
			$body .= '<br>' . Ui::alert( __( 'Waiting: Site Agent is off, so its adapter is not running.', 'site-agent' ), 'warning' );
		}
		$choices = '<div class="sa-switches"><label class="sa-switch" for="sa-adapter-automatic"><input type="checkbox" id="sa-adapter-automatic" name="' . esc_attr( Adapter_Bridge::OPTION . '[]' ) . '" value="' . esc_attr( Adapter_Bridge::AUTOMATIC ) . '"' . checked( $automatic, true, false ) . '><span class="sa-switch-text"><strong>'
			. esc_html__( 'Automatic', 'site-agent' ) . '</strong><span class="sa-hint">' . esc_html__( 'Every plugin whose own MCP is switched on. Turn this off to choose plugins one by one.', 'site-agent' ) . '</span></span></label></div>';
		if ( $consumers ) {
			$tiles = '';
			foreach ( $consumers as $slug => $name ) {
				$tiles .= Ui::check( Adapter_Bridge::OPTION . '[]', $slug, $automatic || in_array( $slug, $allowed, true ), $name, $automatic );
			}
			$choices .= '<fieldset class="sa-checks" style="margin-top:16px"><legend>' . esc_html__( 'Or only these', 'site-agent' ) . '</legend><div class="sa-check-grid">' . $tiles . '</div></fieldset>';
		} else {
			$choices .= '<p class="sa-hint" style="margin-top:12px">' . esc_html__( 'No active plugin is waiting for the MCP Adapter right now.', 'site-agent' ) . '</p>';
		}
		if ( $bridged ) {
			$choices .= '<p class="sa-hint" style="margin-top:12px">' . esc_html(
				sprintf(
					/* translators: %s: plugin directory names. */
					__( 'Also allowed while their Site Agent tools are on: %s.', 'site-agent' ),
					implode( ', ', $bridged )
				)
			) . '</p>';
		}
		$running = '';
		if ( 'active' === $state ) {
			// Servers are created while REST routes register, as they are for a real request.
			rest_get_server();
			$rows = array();
			foreach ( Adapter_Bridge::servers() as $server ) {
				$rows[] = array(
					'icon'  => 'server',
					'title' => $server['name'],
					'hint'  => $server['url'],
					'end'   => Ui::badge( __( 'Running', 'site-agent' ), 'green' ),
				);
			}
			$running = $rows ? '<div class="sa-card-body" style="padding:0">' . Ui::rows( $rows ) . '</div>' : Ui::body( '<p class="sa-hint">' . esc_html__( 'No allowed plugin has created an MCP server yet.', 'site-agent' ) . '</p>' );
		}
		ob_start();
		settings_fields( 'site_agent_plugins' );
		$fields = (string) ob_get_clean();
		return '<form method="post" action="options.php">' . $fields . Ui::card(
			__( 'MCP Adapter compatibility', 'site-agent' ),
			Ui::body( $body ) . Ui::body( $choices ) . $running,
			'server',
			__( 'Plugins that need the official MCP Adapter can use Site Agent\'s.', 'site-agent' ),
			'',
			Ui::button( __( 'Save changes', 'site-agent' ), 'check', 'sa-primary' )
		) . '</form>';
	}

	/** Plugins with bundled or registered skills, with links and their state on this site. */
	private static function skills_card(): string {
		$rows = array();
		foreach ( Skills::partners() as $partner ) {
			if ( 'active' === $partner['state'] ) {
				$end = $partner['skills']
					? Ui::badge( implode( ', ', $partner['skills'] ), 'green', 'circle-check' )
					: Ui::badge( __( 'Active, no skill yet', 'site-agent' ), 'yellow' );
			} elseif ( 'installed' === $partner['state'] ) {
				$end = '<a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . Ui::badge( __( 'Installed, not active', 'site-agent' ) ) . '</a>';
			} else {
				$end = Ui::badge( __( 'Not installed', 'site-agent' ) );
			}
			$rows[] = array(
				'icon'  => 'package',
				'title' => $partner['name'],
				'hint'  => $partner['does'],
				'url'   => $partner['url'],
				'end'   => $end,
			);
		}
		return Ui::card(
			__( 'Plugin guides', 'site-agent' ),
			'<div class="sa-card-body" style="padding:0">' . Ui::rows( $rows ) . '</div>',
			'file-text',
			__( 'Workflow guides agents read with list-skills and get-skill. Active plugins can add their own. Guides never turn tools on.', 'site-agent' )
		);
	}

	/* ------------------------------------------------------------------ Activity */

	private static function view_activity( array $config ): void {
		$rows = '';
		foreach ( array_reverse( (array) get_option( Audit::OPTION, array() ) ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$error      = (string) ( $row['error'] ?? '' );
			$credential = trim( ( (string) ( $row['credential'] ?? '' ) ) . ( empty( $row['via'] ) ? '' : ' (' . $row['via'] . ')' ) );
			if ( ! empty( $row['success'] ) ) {
				$result = Ui::badge( __( 'Success', 'site-agent' ), 'green' );
			} elseif ( 'denied' === $error ) {
				$result = Ui::badge( __( 'Denied', 'site-agent' ), 'yellow' );
			} else {
				$result = Ui::badge( trim( __( 'Failed', 'site-agent' ) . ( '' === $error ? '' : ': ' . $error ) ), 'red' );
			}
			$rows .= '<tr><td class="sa-nowrap">' . esc_html( (string) ( $row['time'] ?? '' ) ) . '</td><td><code>' . esc_html( (string) ( $row['tool'] ?? '' ) ) . '</code></td><td>' . esc_html( (string) ( $row['target'] ?? '' ) ) . '</td><td>'
				. esc_html( (string) ( $row['user_id'] ?? '' ) ) . '</td><td>' . esc_html( $credential ) . '</td><td>' . $result . '</td></tr>';
		}
		$body = $rows
			? '<div class="sa-table-wrap"><table class="sa-table"><thead><tr><th>' . esc_html__( 'Time (UTC)', 'site-agent' ) . '</th><th>' . esc_html__( 'Tool', 'site-agent' ) . '</th><th>' . esc_html__( 'Target', 'site-agent' ) . '</th><th>' . esc_html__( 'User ID', 'site-agent' ) . '</th><th>' . esc_html__( 'Credential', 'site-agent' ) . '</th><th>' . esc_html__( 'Result', 'site-agent' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
			: Ui::body( Ui::empty_state( 'activity', __( 'No tool calls yet', 'site-agent' ), empty( $config['audit_enabled'] ) ? __( 'Audit history is off. Turn it on under Tools to keep the last 100 calls.', 'site-agent' ) : __( 'Calls from connected apps appear here.', 'site-agent' ) ) );
		echo Ui::card(
			__( 'Recent tool calls', 'site-agent' ),
			$body,
			'history',
			__( 'Newest first. Content, code, other arguments, outputs, IP addresses and credential secrets are not recorded.', 'site-agent' ),
			'',
			'<span class="sa-small sa-muted">' . esc_html__( 'This history is an operational aid, not a tamper-proof security log.', 'site-agent' ) . '</span>'
		);
	}

	/* ------------------------------------------------------------------ License and updates */

	public static function license_action(): void {
		if ( ! Permissions::administrator() ) {
			wp_die( esc_html__( 'You cannot manage the Site Agent update license.', 'site-agent' ) );
		}
		check_admin_referer( 'site_agent_license' );
		$operation = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		if ( 'activate' === $operation ) {
			$key    = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
			$result = License::activate( $key );
		} elseif ( 'check' === $operation ) {
			$result = License::check();
		} elseif ( 'disconnect' === $operation ) {
			$result = License::disconnect();
		} else {
			$result = new \WP_Error( 'invalid_operation' );
		}
		wp_safe_redirect( add_query_arg( 'license_result', is_wp_error( $result ) ? 'failed' : 'success', self::url( 'license' ) ) );
		exit;
	}

	private static function view_license( array $config ): void {
		unset( $config );
		$state = License::state();
		$form  = Ui::post_form( 'site_agent_license', 'site_agent_license' );
		if ( ! $state ) {
			$field = '<div class="sa-fields"><div class="sa-field"><label class="sa-label" for="site-agent-license-key">' . esc_html__( 'License key', 'site-agent' ) . ' <span aria-hidden="true" style="color:var(--sa-red)">*</span></label>'
				. '<input class="sa-control is-code" type="password" id="site-agent-license-key" name="license_key" autocomplete="off" spellcheck="false" maxlength="256" required aria-describedby="site-agent-license-key-hint">'
				. '<p class="sa-hint" id="site-agent-license-key-hint">' . esc_html__( 'Find the key in your free Site Agent checkout. Activating sends your license key, site URL, plugin version, WordPress version and PHP version to gauravtiwari.org. Credentials are encrypted and bound to this site.', 'site-agent' ) . '</p></div></div>';
			echo $form . Ui::card( __( 'Activate license', 'site-agent' ), Ui::body( $field ), 'key', '', '', Ui::button( __( 'Activate license', 'site-agent' ), 'key', 'sa-primary', 'submit', ' name="operation" value="activate"' ) ) . '</form>';
		} else {
			$usable  = (bool) License::credentials();
			$expires = (string) ( $state['expires'] ?? '' );
			if ( ! $usable ) {
				$status = Ui::badge( __( 'Reconnect required', 'site-agent' ), 'yellow', 'alert-triangle' );
			} elseif ( 'valid' === ( $state['status'] ?? '' ) ) {
				$status = Ui::badge( __( 'Active', 'site-agent' ), 'green', 'circle-check' );
			} else {
				$status = Ui::badge( __( 'Inactive', 'site-agent' ), 'red' );
			}
			$grid = Ui::datagrid(
				array(
					__( 'Status', 'site-agent' )      => $status,
					__( 'License', 'site-agent' )     => esc_html( '•••• ' . ( $state['suffix'] ?? '' ) ),
					__( 'Plan', 'site-agent' )        => esc_html( '' !== (string) ( $state['plan'] ?? '' ) ? (string) $state['plan'] : __( 'Free', 'site-agent' ) ),
					__( 'Valid until', 'site-agent' ) => esc_html( '' === $expires || 'lifetime' === $expires ? __( 'Lifetime', 'site-agent' ) : $expires ),
				)
			);
			if ( ! $usable ) {
				$grid .= '<br>' . Ui::alert( __( 'This site was copied or its encryption key changed. Disconnect the local copy, then activate for this site.', 'site-agent' ), 'warning' );
			}
			$footer = '<span class="sa-small sa-muted">' . esc_html(
				sprintf(
					/* translators: %s: plugin version. */
					__( 'Installed version %s', 'site-agent' ),
					SITE_AGENT_VERSION
				)
			) . '</span><div class="sa-cluster">' . ( $usable ? Ui::button( __( 'Check license', 'site-agent' ), 'refresh', '', 'submit', ' name="operation" value="check"' ) : '' )
				. Ui::button( __( 'Disconnect license', 'site-agent' ), 'x', 'sa-danger', 'submit', ' name="operation" value="disconnect"' ) . '</div>';
			echo $form . Ui::card( __( 'License', 'site-agent' ), Ui::body( $grid ), 'license', '', '', $footer ) . '</form>';
		}
		$rows = array(
			array(
				'icon'  => 'history',
				'title' => __( 'Changelog', 'site-agent' ),
				'hint'  => __( 'What changed in each version.', 'site-agent' ),
				'url'   => License::STORE . 'changelogs/site-agent/',
			),
			array(
				'icon'  => 'map',
				'title' => __( 'Roadmap', 'site-agent' ),
				'hint'  => __( 'What is planned and in progress. Suggest a feature or vote on one.', 'site-agent' ),
				'url'   => License::STORE . 'roadmap/site-agent/',
			),
			array(
				'icon'  => 'file-text',
				'title' => __( 'Documentation', 'site-agent' ),
				'hint'  => __( 'Setup, tool groups and connecting AI apps.', 'site-agent' ),
				'url'   => License::PRODUCT,
			),
			array(
				'icon'  => 'brand-github',
				'title' => __( 'Source code', 'site-agent' ),
				'hint'  => __( 'Releases and the full source on GitHub.', 'site-agent' ),
				'url'   => 'https://github.com/wpgaurav/site-agent',
			),
			array(
				'icon'  => 'lifebuoy',
				'title' => __( 'Customer support', 'site-agent' ),
				'hint'  => __( 'Downloads, licenses, and help from a person.', 'site-agent' ),
				'url'   => License::STORE . 'support/',
			),
		);
		echo '<div style="margin-top:20px">' . Ui::card( __( 'Updates and help', 'site-agent' ), Ui::rows( $rows ), 'lifebuoy', __( 'On GauravTiwari.org.', 'site-agent' ) ) . '</div>';
	}
}
