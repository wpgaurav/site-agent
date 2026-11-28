<?php

use PHPUnit\Framework\TestCase;
use SiteAgent\Clients;
use SiteAgent\Companion;

/** The AI app companion that ships inside the plugin and downloads for this site. */
final class CompanionTest extends TestCase {
	public function test_the_package_points_at_this_site_and_carries_no_credentials(): void {
		$this->assertTrue( Companion::available() );
		$files    = Companion::files();
		$endpoint = untrailingslashit( rest_url( 'site-agent/v1/mcp' ) );
		$this->assertArrayHasKey( 'site-agent/plugin.json', $files );
		$this->assertArrayHasKey( 'site-agent/.codex-plugin/plugin.json', $files );
		$this->assertArrayHasKey( 'site-agent/skills/wordpress-assistant/SKILL.md', $files );
		$this->assertStringContainsString( 'GNU GENERAL PUBLIC LICENSE', $files['site-agent/LICENSE'], 'The same files as the release companion.' );
		$mcp = json_decode( $files['site-agent/mcp.json'], true );
		$this->assertSame( $endpoint, $mcp['mcpServers']['site-agent']['url'] );
		$this->assertStringContainsString( $endpoint, $files['site-agent/skills/wordpress-assistant/SKILL.md'] );
		$this->assertStringContainsString( $endpoint, $files['site-agent/skills/wordpress-assistant/references/connection.md'] );
		foreach ( $files as $name => $contents ) {
			$this->assertStringStartsWith( 'site-agent/', $name );
			$this->assertStringNotContainsString( Companion::SOURCE_ENDPOINT, $contents, $name . ' still names the source site.' );
			$this->assertDoesNotMatchRegularExpression( '/Authorization"\s*:|application[_ ]password"\s*:/i', $contents, $name );
		}
		$this->assertSame( SITE_AGENT_VERSION, json_decode( $files['site-agent/plugin.json'], true )['version'] );
	}

	public function test_the_zip_holds_every_file_under_one_root(): void {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$path = wp_tempnam( 'site-agent-companion-test.zip' );
		try {
			$this->assertTrue( Companion::build( $path ) );
			$zip = new ZipArchive();
			$this->assertTrue( $zip->open( $path ) );
			$names = array();
			for ( $index = 0; $index < $zip->numFiles; $index++ ) {
				$names[] = $zip->getNameIndex( $index );
			}
			$this->assertSame( array_keys( Companion::files() ), $names );
			$this->assertSame( Companion::files()['site-agent/mcp.json'], $zip->getFromName( 'site-agent/mcp.json' ) );
			$zip->close();
		} finally {
			wp_delete_file( $path );
		}
		$this->assertSame( 'site-agent-companion-' . SITE_AGENT_VERSION . '.zip', Companion::filename() );
		$this->assertStringContainsString( '_wpnonce=', Companion::download_url() );
	}

	public function test_connection_instructions_name_this_site(): void {
		$endpoint = rest_url( 'site-agent/v1/mcp' );
		$snippets = Clients::snippets( $endpoint );
		$this->assertSame( array( 'claude', 'claude-code', 'chatgpt', 'cursor', 'codex', 'generic' ), array_column( $snippets, 'key' ) );
		foreach ( $snippets as $snippet ) {
			$this->assertStringContainsString( $endpoint, $snippet['snippet'] );
		}
		$this->assertMatchesRegularExpression( '/^site-agent(-[a-z0-9-]+)?$/', Clients::server_name() );
		$this->assertLessThanOrEqual( 31, strlen( Clients::server_name() ) );
	}
}
