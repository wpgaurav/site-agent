<?php

use PHPUnit\Framework\TestCase;
use SiteAgent\Config;
use SiteAgent\OAuth;
use SiteAgent\Unblock;

/** Site Agent answering Unblock's AI client panel instead of the MCP Adapter plugin. */
final class UnblockTest extends TestCase {
	/** @var callable */
	private $plugins;

	protected function setUp(): void {
		wp_set_current_user( 1 );
		$this->plugins = static function () {
			return array( 'site-agent/site-agent.php', 'unblock/unblock.php' );
		};
		add_filter( 'pre_option_active_plugins', $this->plugins );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_option_active_plugins', $this->plugins );
		update_option( Config::OPTION, Config::defaults(), false );
		wp_set_current_user( 0 );
	}

	private function configure( array $groups ): void {
		update_option( Config::OPTION, array_merge( Config::defaults(), array( 'enabled' => true ), $groups ), false );
	}

	/** What Unblock 1.2 passes when the MCP Adapter plugin is missing. */
	private function unblock_data(): array {
		return array(
			'version'       => '1.2.0',
			'canUseAiMcp'   => true,
			'mcpAdapter'    => array(
				'status'     => 'missing',
				'canInstall' => true,
			),
			'mcpConnection' => array(
				'url'             => rest_url( 'mcp/mcp-adapter-default-server' ),
				'path'            => ABSPATH,
				'user'            => 'site_agent_admin',
				'name'            => 'wp-example',
				'isLocal'         => true,
				'canUsePasswords' => true,
				'passwordsUrl'    => admin_url( 'profile.php#application-passwords-section' ),
			),
			'mcpOAuth'      => array(
				'url'          => rest_url( 'mcp/unblock' ),
				'metadataUrl'  => '',
				'discoveryUrl' => '',
				'rewriteRules' => array( 'apache' => 'RewriteRule ...' ),
				'missing'      => array( 'adapter' ),
			),
		);
	}

	public function test_the_panel_leads_to_site_agent_while_it_serves_unblock(): void {
		$this->configure(
			array(
				'unblock' => true,
				'oauth'   => true,
			)
		);
		$this->assertTrue( Unblock::serving() );
		$data = apply_filters( Unblock::FILTER, $this->unblock_data() );

		$this->assertSame( 'active', $data['mcpAdapter']['status'], 'No MCP Adapter install prompt.' );
		$this->assertFalse( $data['mcpAdapter']['canInstall'] );
		$this->assertSame( OAuth::resource(), $data['mcpConnection']['url'] );
		$this->assertStringStartsWith( 'site-agent', $data['mcpConnection']['name'] );
		$this->assertFalse( $data['mcpConnection']['isLocal'], 'Local mode runs the MCP Adapter plugin\'s CLI server.' );
		$this->assertSame( 'site_agent_admin', $data['mcpConnection']['user'], 'Unblock\'s other connection details stay.' );
		$this->assertSame( OAuth::resource(), $data['mcpOAuth']['url'] );
		$this->assertSame( OAuth::resource_metadata_url(), $data['mcpOAuth']['metadataUrl'] );
		$this->assertSame( OAuth::server_metadata_url(), $data['mcpOAuth']['discoveryUrl'] );
		$this->assertSame( array(), $data['mcpOAuth']['rewriteRules'] );
		$this->assertSame( 'local' === wp_get_environment_type() || is_ssl() ? array() : array( 'https' ), $data['mcpOAuth']['missing'] );
		$this->assertSame( '1.2.0', $data['version'], 'Nothing else changes.' );
	}

	public function test_oauth_switched_off_keeps_the_panel_but_not_oauth(): void {
		$this->configure(
			array(
				'unblock' => true,
				'oauth'   => false,
			)
		);
		$data = apply_filters( Unblock::FILTER, $this->unblock_data() );
		$this->assertSame( 'active', $data['mcpAdapter']['status'] );
		$this->assertNotEmpty( $data['mcpOAuth']['missing'], 'Unblock offers OAuth only when nothing is missing.' );
	}

	public function test_unblock_is_left_alone_when_site_agent_does_not_serve_it(): void {
		$original = $this->unblock_data();

		$this->configure( array() );
		$this->assertSame( $original, apply_filters( Unblock::FILTER, $original ), 'The Unblock tools group is off by default.' );

		update_option( Config::OPTION, array_merge( Config::defaults(), array( 'unblock' => true ) ), false );
		$this->assertSame( $original, apply_filters( Unblock::FILTER, $original ), 'Site Agent itself is off.' );

		$this->configure( array( 'unblock' => true ) );
		wp_set_current_user( 0 );
		$this->assertSame( $original, apply_filters( Unblock::FILTER, $original ), 'Only administrators connect through Site Agent.' );

		wp_set_current_user( 1 );
		remove_filter( 'pre_option_active_plugins', $this->plugins );
		$this->assertSame( $original, apply_filters( Unblock::FILTER, $original ), 'Unblock is not active.' );
		add_filter( 'pre_option_active_plugins', $this->plugins );

		$no_mcp                = $original;
		$no_mcp['canUseAiMcp'] = false;
		$no_mcp['mcpAdapter']  = null;
		$this->assertSame( $no_mcp, apply_filters( Unblock::FILTER, $no_mcp ), 'Users Unblock keeps from MCP see no change.' );
	}
}
