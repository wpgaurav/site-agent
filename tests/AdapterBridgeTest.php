<?php

use PHPUnit\Framework\TestCase;

/**
 * Plugins written for the official MCP Adapter, such as GeneratePress AI, against Site Agent's adapter.
 * Each case runs WordPress in a separate process, because the adapter and its hooks start once per request.
 */
final class AdapterBridgeTest extends TestCase {
	private function run_case( array $settings ): array {
		$output = array();
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/adapter-consumer.php' ) . ' ' . escapeshellarg( base64_encode( (string) wp_json_encode( $settings ) ) ) . ' 2>&1', $output );
		$text = implode( "\n", $output );
		$this->assertSame( 1, preg_match( '/REPORT=(\{.*\})/', $text, $match ), $text );
		return json_decode( $match[1], true );
	}

	public function test_a_plugin_built_for_the_official_adapter_runs_its_own_server_on_site_agent(): void {
		$report = $this->run_case(
			array(
				'enabled'  => true,
				'_plugins' => array( 'site-agent' ),
			)
		);
		$this->assertTrue( $report['bridge'] );
		$this->assertSame( 'active', $report['state'] );
		// What GeneratePress AI checks before it registers its server.
		$this->assertTrue( $report['official'] );
		$this->assertTrue( $report['methods'] );
		$this->assertTrue( version_compare( $report['version'], '0.6.1', '>=' ) );
		$this->assertSame( $report['version'], $report['constant'], 'Plugins that read WP_MCP_VERSION see the same adapter.' );
		$this->assertTrue( $report['early'], 'Plugins that check at plugins_loaded priority 0 find it.' );
		$this->assertTrue( $report['created'], 'create_server() accepts the official class names.' );
		$this->assertSame( 200, $report['consumer']['status'] );
		$this->assertSame( array( 'site-agent-consumer-echo' ), $report['consumer']['tools'] );
		$this->assertSame( array( 'echo' => 'hello' ), $report['consumer']['call']['result']['structuredContent'] );
		$this->assertSame( array( 'site-agent-consumer' ), array_keys( $report['servers'] ) );
		// Site Agent's server is unchanged: no consumer tools, and unprefixed filters never reach it.
		$this->assertNotContains( 'site-agent-consumer-echo', $report['site']['tools'] );
		$this->assertSame( array( 'site-agent-consumer' ), $report['filtered'] );
		$this->assertNotContains( 'mcp-adapter-execute-ability', $report['site']['tools'] );
	}

	public function test_only_chosen_plugins_create_servers(): void {
		$report = $this->run_case(
			array(
				'enabled'  => true,
				'_plugins' => array( 'some-other-plugin' ),
			)
		);
		$this->assertTrue( $report['bridge'] );
		$this->assertFalse( $report['created'], 'A plugin nobody chose is never called.' );
		$this->assertSame( 404, $report['consumer']['status'] );
		$this->assertSame( array(), $report['servers'] );
	}

	public function test_the_bridge_is_off_by_default(): void {
		$report = $this->run_case( array( 'enabled' => true ) );
		$this->assertFalse( $report['bridge'] );
		$this->assertSame( 'off', $report['state'] );
		$this->assertFalse( $report['official'], 'The official class names stay unknown.' );
		$this->assertSame( '', $report['constant'] );
		$this->assertFalse( $report['early'] );
		$this->assertSame( 404, $report['consumer']['status'] );
		$this->assertSame( 200, $report['site']['status'] );
	}

	public function test_the_bridge_waits_for_site_agent_to_be_enabled(): void {
		$report = $this->run_case( array( '_plugins' => array( 'site-agent' ) ) );
		$this->assertFalse( $report['bridge'] );
		$this->assertSame( 'site_agent_off', $report['state'] );
		$this->assertFalse( $report['official'] );
		$this->assertSame( 404, $report['consumer']['status'] );
	}

	public function test_the_official_adapter_plugin_keeps_its_place(): void {
		$report = $this->run_case(
			array(
				'enabled'   => true,
				'_plugins'  => array( 'site-agent' ),
				'_scenario' => 'official',
			)
		);
		$this->assertFalse( $report['bridge'] );
		$this->assertSame( 'official', $report['state'] );
		$this->assertFalse( $report['methods'], 'The official class is the stand-in, not Site Agent\'s copy.' );
		$this->assertSame( 200, $report['site']['status'], 'Site Agent keeps its own scoped adapter.' );
	}

	public function test_automatic_allows_every_plugin_whose_mcp_is_on(): void {
		$report = $this->run_case(
			array(
				'enabled'  => true,
				'_plugins' => array( '*' ),
			)
		);
		$this->assertTrue( $report['bridge'] );
		$this->assertTrue( $report['created'] );
		$this->assertSame( 200, $report['consumer']['status'] );
	}

	public function test_a_plugins_own_server_reaches_site_agent_as_two_router_tools(): void {
		$report = $this->run_case(
			array(
				'enabled'       => true,
				'fluent_crm'    => true,
				'audit_enabled' => true,
				'_scenario'     => 'fluent',
				// The stand-in's code lives in Site Agent's directory; FluentCRM itself is allowed by its tools group.
				'_plugins'      => array( 'site-agent' ),
			)
		);
		$tools = $report['site']['tools'];
		$this->assertContains( 'fluent-crm-read', $tools );
		$this->assertContains( 'fluent-crm-write', $tools );
		$this->assertSame( array(), preg_grep( '/^fluent-crm-(list|add)-/', $tools ), 'Actions stay behind the router tools.' );
		$this->assertContains( 'fluent-crm', array_keys( $report['servers'] ), 'Its tools group lets FluentCRM create its own server.' );
		$this->assertTrue( $report['site']['annotations']['fluent-crm-read']['readOnlyHint'] );
		$this->assertTrue( $report['site']['annotations']['fluent-crm-write']['openWorldHint'], 'FluentCRM reaches real people.' );
		$this->assertStringContainsString( 'fluent-crm-read and fluent-crm-write', $report['site']['instructions'] );

		$calls = array_column( $report['site']['calls'], 'result' );
		$help  = $calls[0]['structuredContent'];
		$this->assertSame( 'Start: call list-contacts first. Ask before emailing a contact.', $help['instructions'], 'help carries the plugin\'s own server instructions.' );
		$this->assertSame( array( 'list-contacts' ), array_column( $help['actions'], 'action' ) );
		$definition = $calls[1]['structuredContent']['definitions'][0];
		$this->assertSame( 'fluent-crm-write', $definition['tool'] );
		$this->assertArrayHasKey( 'contact_id', $definition['input_schema']['properties'] );
		$this->assertSame( 'list-contacts', $calls[2]['structuredContent']['ran'] );
		$this->assertTrue( $calls[3]['isError'], 'A write action is refused on the read tool.' );
		$this->assertStringContainsString( 'fluent-crm-write', $calls[3]['content'][0]['text'] );
		$this->assertSame( 7, $calls[4]['structuredContent']['input']['contact_id'], 'The full tool name works as the action.' );
		$this->assertTrue( $calls[5]['isError'], 'Input beside the action is refused, not run with defaults.' );

		$rows = array_column( $report['audit'], null, 'target' );
		$this->assertSame( 'fluent-crm/add-contact', $rows['#7']['tool'] );
		$this->assertStringNotContainsString( 'private@example.test', (string) wp_json_encode( $report['audit'] ) );
		$this->assertNotContains( 'fluent-crm/help', array_column( $report['audit'], 'tool' ), 'help calls are not recorded.' );

		$hub = $report['hub'];
		$this->assertSame( 1, $hub['version'] );
		$this->assertTrue( $hub['ready'] );
		$this->assertStringEndsWith( '/site-agent/v1/mcp', $hub['hub']['endpoint_url'] );
		$this->assertTrue( $hub['products'][0]['served'] );
	}

	public function test_a_plugin_without_its_own_server_is_served_from_its_mcp_abilities(): void {
		$report = $this->run_case(
			array(
				'enabled'   => true,
				'acf'       => true,
				'_scenario' => 'acf',
			)
		);
		$this->assertFalse( $report['bridge'], 'No adapter is needed for abilities alone.' );
		$this->assertContains( 'acf-read', $report['site']['tools'] );
		$calls = array_column( $report['site']['calls'], 'result' );
		$this->assertArrayNotHasKey( 'instructions', $calls[0]['structuredContent'] );
		$this->assertSame( 3, $calls[1]['structuredContent']['input']['contact_id'], 'Arguments sent as a JSON string are read.' );
		$this->assertNull( $report['hub'], 'ACF has no Fluent MCP screen.' );

		$off = $this->run_case(
			array(
				'enabled'   => true,
				'_scenario' => 'acf',
			)
		);
		$this->assertNotContains( 'acf-read', $off['site']['tools'], 'The group is off by default.' );
	}

	public function test_unblock_is_served_from_its_mcp_abilities_under_every_name_it_uses(): void {
		$report = $this->run_case(
			array(
				'enabled'       => true,
				'unblock'       => true,
				'audit_enabled' => true,
				'_scenario'     => 'unblock',
			)
		);
		$this->assertFalse( $report['bridge'], 'No adapter is needed for abilities alone.' );
		$this->assertContains( 'unblock-read', $report['site']['tools'] );
		$this->assertContains( 'unblock-write', $report['site']['tools'] );
		$this->assertStringContainsString( 'unblock-read', $report['site']['instructions'] );
		$calls = array_column( $report['site']['calls'], 'result' );
		$this->assertSame( array( 'get-context' ), array_column( $calls[0]['structuredContent']['actions'], 'action' ) );
		$this->assertSame( 'get-context', $calls[1]['structuredContent']['ran'], 'The ability name works as the action.' );
		$this->assertSame( 'insert-blocks', $calls[2]['structuredContent']['ran'], 'Unblock\'s own tool name works as the action.' );
		$rows = array_column( $report['audit'], null, 'target' );
		$this->assertSame( 'unblock/insert-blocks', $rows['#12']['tool'] );

		$off = $this->run_case(
			array(
				'enabled'   => true,
				'_scenario' => 'unblock',
			)
		);
		$this->assertNotContains( 'unblock-read', $off['site']['tools'], 'The group is off by default.' );
	}

	public function test_generatepress_ai_tools_reach_site_agent_with_published_schemas(): void {
		$report = $this->run_case(
			array(
				'enabled'          => true,
				'generatepress_ai' => true,
				'_scenario'        => 'generatepress-ai',
			)
		);
		$tools = $report['site']['tools'];
		$this->assertContains( 'generatepress-ai-get-capabilities', $tools );
		$this->assertNotContains( 'generatepress-ai-inspect-content', $tools, 'GeneratePress AI decides what is public for MCP.' );
		$this->assertNotContains( 'generatepress-ai-site-agent-test-rogue', $tools, 'Only listed abilities are served.' );
		$this->assertNotContains( 'anyOf', $report['site']['schemas']['generatepress-ai-get-capabilities'], 'Root combinators are removed the way GeneratePress AI removes them.' );
		$this->assertSame( array( 'blocks' ), $report['site']['call']['result']['structuredContent']['sections'] );
		$this->assertStringContainsString( 'generatepress-ai-get-capabilities', $report['site']['instructions'] );

		$closed = $this->run_case(
			array(
				'enabled'   => true,
				'_scenario' => 'generatepress-ai',
			)
		);
		$this->assertSame( array(), preg_grep( '/^generatepress-ai-/', $closed['site']['tools'] ), 'The group is off by default.' );
	}
}
