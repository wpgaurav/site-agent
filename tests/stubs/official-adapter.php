<?php
// Stand-in for the official MCP Adapter plugin's class: Site Agent only checks that it exists.
namespace WP\MCP\Core;

final class McpAdapter {
	public const VERSION = '0.7.0';

	public static function instance(): self {
		return new self();
	}
}
