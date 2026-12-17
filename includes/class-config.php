<?php
/**
 * Configuration with opt-in defaults.
 *
 * @package SiteAgent
 */

namespace SiteAgent;

defined( 'ABSPATH' ) || exit;

/** Configuration with opt-in defaults. */
final class Config {
	const OPTION = 'site_agent_settings';
	/** Groups that read or change code and respect WordPress's file modification constants. */
	const CODE_GROUPS = array( 'file_read', 'file_write', 'php_execute', 'cli_execute' );
	/** Groups that can run or change executable code. */
	const EXECUTION_GROUPS = array( 'file_write', 'php_execute', 'cli_execute' );

	public static function defaults(): array {
		return array(
			'enabled'           => false,
			'url_auth'          => false,
			// OAuth is the recommended way to connect, so it is on whenever Site Agent itself is enabled.
			'oauth'             => true,
			// Rank Math's bundled MCP sign-in server answers the site-root OAuth discovery addresses.
			'rank_math_mcp_off' => false,
			'content_write'     => false,
			'file_read'         => false,
			'file_write'        => false,
			'php_execute'       => false,
			'cli_execute'       => false,
			'bricks'            => false,
			'core_support'      => false,
			'core_forms'        => false,
			'core_commerce'     => false,
			'core_tables'       => false,
			'generatepress_ai'  => false,
			'fluent_crm'        => false,
			'fluent_cart'       => false,
			'fluent_community'  => false,
			'fluent_player'     => false,
			'acf'               => false,
			'rank_math'         => false,
			'unblock'           => false,
			'audit_enabled'     => true,
			'delete_data'       => false,
		);
	}

	public static function get(): array {
		// Re-read at authorization time so disabling access revokes running CLI sessions.
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$clean = array();
		foreach ( self::defaults() as $key => $default ) {
			$clean[ $key ] = isset( $input[ $key ] ) && in_array( $input[ $key ], array( true, 1, '1' ), true );
		}
		return $clean;
	}

	public static function locked(): bool {
		return defined( 'SITE_AGENT_DISABLED' ) && SITE_AGENT_DISABLED;
	}

	public static function code_locked(): bool {
		return ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT )
			|| ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
	}

	/** SITE_AGENT_ALLOW_EXECUTION set to false in wp-config.php blocks code-changing tools on this site. */
	public static function execution_blocked(): bool {
		return defined( 'SITE_AGENT_ALLOW_EXECUTION' ) && ! SITE_AGENT_ALLOW_EXECUTION;
	}

	/** Whether wp-config.php constants (and, for plugin tool groups, the active plugin) leave a tool group usable, independent of the settings screen. */
	public static function group_available( string $group ): bool {
		if ( 'bricks' === $group && ! Bricks::available() ) {
			return false;
		}
		if ( 'core_support' === $group && ! Core_Support::available() ) {
			return false;
		}
		if ( 'core_forms' === $group && ! Core_Forms::available() ) {
			return false;
		}
		if ( 'core_commerce' === $group && ! Core_Commerce::available() ) {
			return false;
		}
		if ( 'core_tables' === $group && ! Core_Tables::available() ) {
			return false;
		}
		if ( 'generatepress_ai' === $group && ! GeneratePress_AI::available() ) {
			return false;
		}
		if ( isset( Router::PARTNERS[ $group ] ) && ! Router::available( $group ) ) {
			return false;
		}
		if ( in_array( $group, self::CODE_GROUPS, true ) && self::code_locked() ) {
			return false;
		}
		return ! ( in_array( $group, self::EXECUTION_GROUPS, true ) && self::execution_blocked() );
	}
}
