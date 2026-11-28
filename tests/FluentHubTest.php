<?php

use PHPUnit\Framework\TestCase;
use SiteAgent\Adapter_Bridge;
use SiteAgent\Config;
use SiteAgent\Fluent_Hub;

if ( ! function_exists( 'fluentcrm_get_option' ) ) {
	/** Stand-in for FluentCRM's settings reader. */
	function fluentcrm_get_option( $key, $fallback = '' ) {
		return $GLOBALS['site_agent_test_fluentcrm'][ $key ] ?? $fallback;
	}
}
if ( ! function_exists( 'fluentcrm_update_option' ) ) {
	/** Stand-in for FluentCRM's settings writer. */
	function fluentcrm_update_option( $key, $value ) {
		$GLOBALS['site_agent_test_fluentcrm'][ $key ] = $value;
	}
}

/** Site Agent answering FluentHub's published filters for Fluent plugins' MCP screens. */
final class FluentHubTest extends TestCase {
	/** @var callable */
	private $plugins;

	/** @var callable */
	private $handlers;

	/** @var bool */
	public static $cart_on = false;

	protected function setUp(): void {
		wp_set_current_user( 1 );
		$GLOBALS['site_agent_test_fluentcrm'] = array( 'mcp_enabled' => 'no' );
		self::$cart_on                        = false;
		$this->configure( array() );
		$this->plugins = static function () {
			return array( 'site-agent/site-agent.php', 'fluent-crm/fluent-crm.php', 'fluent-cart/fluent-cart.php' );
		};
		$this->handlers = static function ( $handlers ) {
			$handlers['fluent-cart'] = array(
				'get_enabled' => static function () {
					return FluentHubTest::$cart_on;
				},
				'set_enabled' => static function ( $enabled ) {
					FluentHubTest::$cart_on = (bool) $enabled;
					return true;
				},
			);
			return $handlers;
		};
		add_filter( 'pre_option_active_plugins', $this->plugins );
		add_filter( 'fluent_kit/mcp_toggle_handlers', $this->handlers );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_option_active_plugins', $this->plugins );
		remove_filter( 'fluent_kit/mcp_toggle_handlers', $this->handlers );
		update_option( Config::OPTION, Config::defaults(), false );
		wp_set_current_user( 0 );
	}

	private function configure( array $groups ): void {
		update_option( Config::OPTION, array_merge( Config::defaults(), array( 'enabled' => true ), $groups ), false );
	}

	public function test_the_state_follows_the_plugins_own_switch_and_its_tools_group(): void {
		$state = Fluent_Hub::state( null, 'fluent-crm' );
		$this->assertSame( 1, $state['version'] );
		$this->assertFalse( $state['ready'] );
		$this->assertSame( 'off', $state['hub']['reason'], 'The FluentCRM tools group is off.' );
		$this->assertSame( 'hub_off', $state['sign_in']['reason'] );
		$this->assertStringEndsWith( '/site-agent/v1/mcp', $state['hub']['endpoint_url'] );
		$this->assertSame( array( 'fluent-crm', 'fluent-cart' ), array_column( $state['products'], 'slug' ) );
		$this->assertTrue( $state['can_manage'] );
		$this->assertNotEmpty( array_column( $state['clients'], 'snippet' ) );

		$this->configure( array( 'fluent_crm' => true ) );
		$this->assertFalse( Fluent_Hub::state( null, 'fluent-crm' )['ready'], 'FluentCRM\'s own MCP switch is off.' );
		$GLOBALS['site_agent_test_fluentcrm']['mcp_enabled'] = 'yes';
		$state = Fluent_Hub::state( null, 'fluent-crm' );
		$this->assertTrue( $state['ready'] );
		$this->assertTrue( $state['products'][0]['served'] );

		$this->assertSame( array( 'from' => 'FluentHub' ), Fluent_Hub::state( array( 'from' => 'FluentHub' ), 'fluent-crm' ), 'Another hub\'s answer wins.' );
		$this->assertFalse( Fluent_Hub::state( null, 'fluent-support' )['product']['known'] );
	}

	public function test_turning_on_needs_an_administrator_and_an_enabled_site_agent(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 'capability', Fluent_Hub::enable( null, 'fluent-crm', 'hub' )['reason'] );
		wp_set_current_user( 1 );
		update_option( Config::OPTION, Config::defaults(), false );
		$refused = Fluent_Hub::enable( null, 'fluent-crm', 'hub' );
		$this->assertSame( 'product_refused', $refused['reason'] );
		$this->assertFalse( Config::get()['enabled'], 'A Fluent screen never switches Site Agent on.' );
	}

	public function test_turning_on_the_hub_and_a_plugin(): void {
		$done = Fluent_Hub::enable( null, 'fluent-crm', 'hub' );
		$this->assertSame( 'done', $done['status'] );
		$this->assertTrue( Config::get()['fluent_crm'] );
		$this->assertTrue( Config::get()['fluent_cart'], 'Like the hub switch: every Fluent plugin Site Agent can serve.' );
		$this->assertFalse( Config::get()['php_execute'], 'Nothing else changes.' );
		$this->assertSame( 1, $done['state']['version'] );

		$this->configure( array() );
		$cart = Fluent_Hub::enable( null, 'fluent-crm', 'fluent-cart' );
		$this->assertSame( 'done', $cart['status'] );
		$this->assertTrue( self::$cart_on, 'FluentCart\'s own switch handler ran.' );
		$this->assertTrue( Config::get()['fluent_cart'] );
		$this->assertFalse( Config::get()['fluent_crm'] );

		$this->assertSame( 'done', Fluent_Hub::enable( null, 'fluent-cart', 'fluent-crm' )['status'] );
		$this->assertSame( 'yes', $GLOBALS['site_agent_test_fluentcrm']['mcp_enabled'], 'FluentCRM\'s own switch is turned on.' );
		$this->assertSame( 'unknown_product', Fluent_Hub::enable( null, 'fluent-crm', 'fluent-support' )['reason'] );
		$this->assertSame( 'not_active', Fluent_Hub::enable( null, 'fluent-crm', 'fluent-player' )['reason'] );
	}

	public function test_fluent_screens_name_site_agent_instead_of_another_plugin(): void {
		$this->assertSame( 'Manage connections in Site Agent', Fluent_Hub::text( 'Manage connections in FluentHub', 'Manage connections in FluentHub' ) );
		$this->assertSame( 'FluentCRM is switched off in the Site Agent MCP server.', Fluent_Hub::text( 'FluentCRM is switched off in the FluentHub MCP server.', 'FluentCRM is switched off in the FluentHub MCP server.' ) );
		$this->assertStringContainsString( 'Tools > Site Agent', Fluent_Hub::text( 'x', 'FluentCart MCP is enabled but no MCP adapter was found. Install FluentHub (recommended) or the MCP Adapter plugin, on WordPress 6.9+.' ) );
		$this->assertSame( 'Install FluentHub', Fluent_Hub::text( 'Install FluentHub', 'Install FluentHub' ), 'Install buttons keep their own action and words.' );
		$this->assertSame( 'Kontakte', Fluent_Hub::text( 'Kontakte', 'Contacts' ) );
	}

	public function test_the_adapter_choice_is_names_or_automatic(): void {
		$this->assertSame( array( Adapter_Bridge::AUTOMATIC ), Adapter_Bridge::sanitize( array( 'fluent-crm', '*' ) ) );
		$this->assertSame( array( 'a-plugin', 'b-plugin' ), Adapter_Bridge::sanitize( array( 'b-plugin', 'a-plugin', 'a-plugin', 'Not A Slug', 7 ) ) );
		$this->configure( array( 'fluent_crm' => true ) );
		$this->assertContains( 'fluent-crm', Adapter_Bridge::effective(), 'Site Agent reads FluentCRM\'s own server while its tools are on.' );
	}
}
