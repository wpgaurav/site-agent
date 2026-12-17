<?php
/**
 * Unblock's AI client screen, answered by Site Agent while it serves Unblock.
 *
 * @package SiteAgent
 */

namespace SiteAgent;

defined( 'ABSPATH' ) || exit;

/**
 * Unblock's "Work with your AI client" panel asks for the official MCP Adapter plugin until
 * mcp-adapter/mcp-adapter.php is active, then shows connection settings for that plugin's
 * default server and Unblock's own OAuth server. While Site Agent serves Unblock (Site Agent on,
 * the Unblock tools group on, and an administrator viewing), Site Agent answers the panel through
 * Unblock's documented `unblock/admin/localize_script` filter instead: the adapter counts as
 * present, so there is no install prompt, and the panel's connection settings and OAuth sign-in
 * point at Site Agent's endpoint, where Unblock's abilities are unblock-read and unblock-write.
 *
 * Unblock's local mode runs the MCP Adapter plugin's own WP-CLI server, which Site Agent does not
 * provide, so the site is not reported as local and the panel offers OAuth or an application
 * password. Nothing else Unblock sends to its editor changes, and nothing changes while Site Agent
 * does not serve Unblock.
 */
final class Unblock {
	/** Site Agent's tools group for Unblock, a Router partner. */
	const GROUP = 'unblock';
	/** Unblock's filter for the data its editor scripts read. */
	const FILTER = 'unblock/admin/localize_script';

	public static function init(): void {
		add_filter( self::FILTER, array( self::class, 'screen' ), 20 );
	}

	/** Whether Site Agent serves Unblock to the current user. */
	public static function serving(): bool {
		$config = Config::get();
		return ! Config::locked() && ! empty( $config['enabled'] ) && ! empty( $config[ self::GROUP ] )
			&& Config::group_available( self::GROUP ) && Permissions::administrator();
	}

	/**
	 * Answer Unblock's MCP panel with Site Agent's endpoint.
	 *
	 * @param mixed $data Data Unblock passes to its editor scripts.
	 * @return mixed
	 */
	public static function screen( $data ) {
		if ( ! is_array( $data ) || empty( $data['canUseAiMcp'] ) || ! self::serving() ) {
			return $data;
		}
		$data['mcpAdapter']    = array(
			'status'     => 'active',
			'canInstall' => false,
		);
		$connection            = isset( $data['mcpConnection'] ) && is_array( $data['mcpConnection'] ) ? $data['mcpConnection'] : array();
		$data['mcpConnection'] = array_merge(
			$connection,
			array(
				'url'     => OAuth::resource(),
				'name'    => Clients::server_name(),
				'isLocal' => false,
			)
		);
		$data['mcpOAuth']      = array(
			'url'          => OAuth::resource(),
			'metadataUrl'  => OAuth::resource_metadata_url(),
			'discoveryUrl' => OAuth::server_metadata_url(),
			'rewriteRules' => array(),
			'missing'      => self::missing(),
		);
		return $data;
	}

	/**
	 * Why OAuth sign-in is unavailable, in Unblock's terms. Unblock shows the reasons it knows
	 * (https) and offers OAuth only when the list is empty.
	 *
	 * @return string[]
	 */
	private static function missing(): array {
		if ( ! ( is_ssl() || 'local' === wp_get_environment_type() ) ) {
			return array( 'https' );
		}
		return OAuth::enabled() ? array() : array( 'site_agent_oauth_off' );
	}
}
