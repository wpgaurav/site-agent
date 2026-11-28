<?php
/**
 * Connection instructions for AI apps.
 *
 * @package SiteAgent
 */

namespace SiteAgent;

defined( 'ABSPATH' ) || exit;

/** Per-app instructions for connecting to this site's endpoint with OAuth sign-in. */
final class Clients {
	/** The name an AI app gives this site's connection; it carries the site address, so two sites differ. */
	public static function server_name(): string {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$key  = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', (string) preg_replace( '/^www\./', '', $host ) ), '-' );
		if ( strlen( $key ) > 20 ) {
			$key = rtrim( substr( $key, 0, 13 ), '-' ) . '-' . substr( md5( $host ), 0, 6 );
		}
		return '' === $key ? 'site-agent' : 'site-agent-' . $key;
	}

	/**
	 * Instructions per AI app, with the endpoint alone: each app signs in with OAuth.
	 *
	 * @return array<int, array{key: string, label: string, note: string, snippet: string}>
	 */
	public static function snippets( string $endpoint ): array {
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
}
