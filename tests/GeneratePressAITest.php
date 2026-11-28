<?php

use PHPUnit\Framework\TestCase;
use SiteAgent\Abilities;
use SiteAgent\Audit;
use SiteAgent\Config;
use SiteAgent\GeneratePress_AI;
use SiteAgent\Permissions;
use SiteAgent\Scopes;

require_once __DIR__ . '/stubs/generatepress-ai.php';

final class GeneratePressAITest extends TestCase {
	/**
	 * Abilities this test registered.
	 *
	 * @var string[]
	 */
	private $registered = array();

	protected function setUp(): void {
		wp_set_current_user( 1 );
		delete_option( Audit::OPTION );
		$this->configure( array( 'generatepress_ai' => true ) );
		$this->registered = site_agent_stub_generatepress_ai();
	}

	protected function tearDown(): void {
		foreach ( $this->registered as $name ) {
			WP_Abilities_Registry::get_instance()->unregister( $name );
		}
		update_option( Config::OPTION, Config::defaults(), false );
		wp_set_current_user( 0 );
	}

	private function configure( array $groups ): void {
		update_option( Config::OPTION, array_merge( Config::defaults(), array( 'enabled' => true ), $groups ), false );
	}

	private function server( string $id = 'site-agent' ) {
		return new class( $id ) {
			private $id;

			public function __construct( string $id ) {
				$this->id = $id;
			}

			public function get_server_id() {
				return $this->id;
			}
		};
	}

	public function test_the_group_is_opt_in_and_listed_everywhere_groups_are(): void {
		$this->assertFalse( Config::defaults()['generatepress_ai'] );
		$this->assertContains( 'generatepress_ai', Scopes::GROUPS );
		$this->assertSame( array(), SiteAgent\Adapter_Bridge::allowed(), 'No plugin runs on Site Agent\'s adapter until one is chosen.' );
		$this->assertSame( count( GeneratePress_AI::SERVED ), count( array_unique( GeneratePress_AI::SERVED ) ) );
		foreach ( GeneratePress_AI::SERVED as $name ) {
			$this->assertStringStartsWith( GeneratePress_AI::PREFIX, $name );
		}
	}

	public function test_its_tools_group_lets_generatepress_ai_use_the_adapter(): void {
		$this->assertSame( array( 'generatepress-ai' ), GeneratePress_AI::bridged() );
		$this->assertContains( 'generatepress-ai', SiteAgent\Adapter_Bridge::effective(), 'GeneratePress AI never sees an adapter it cannot use.' );
		$this->configure( array() );
		$this->assertSame( array(), GeneratePress_AI::bridged() );
		$this->assertNotContains( 'generatepress-ai', SiteAgent\Adapter_Bridge::effective() );
	}

	public function test_only_listed_abilities_generatepress_ai_opens_to_mcp_are_served(): void {
		$this->assertTrue( GeneratePress_AI::available() );
		$this->assertTrue( Config::group_available( 'generatepress_ai' ) );
		$names = GeneratePress_AI::names();
		$this->assertContains( 'generatepress-ai/get-capabilities', $names );
		$this->assertNotContains( 'generatepress-ai/inspect-content', $names, 'GeneratePress AI decides MCP exposure.' );
		$this->assertNotContains( 'generatepress-ai/site-agent-test-rogue', $names );
	}

	public function test_tool_definitions_are_built_inside_generatepress_ais_hook(): void {
		$inside = GeneratePress_AI::build(
			static function () {
				return GeneratePress_AI_Ability::$building;
			}
		);
		$this->assertTrue( $inside );
		$this->assertFalse( GeneratePress_AI_Ability::$building, 'The flag is restored afterwards.' );
		$ability = wp_get_ability( 'generatepress-ai/get-capabilities' );
		$this->assertArrayHasKey( 'anyOf', $ability->get_input_schema(), 'Validation keeps the full schema.' );
	}

	public function test_the_switch_decides_access_and_visibility(): void {
		$tool  = static function ( string $name ) {
			return new class( $name ) {
				private $name;

				public function __construct( string $name ) {
					$this->name = $name;
				}

				public function get( string $key ) {
					return 'name' === $key ? $this->name : null;
				}
			};
		};
		$tools = array( $tool( 'generatepress-ai-get-capabilities' ), $tool( 'site-agent-site-context' ) );
		$this->assertCount( 2, Abilities::visible_tools( $tools, $this->server() ) );
		$this->assertCount( 2, Abilities::visible_tools( $tools, $this->server( 'generatepress-ai' ) ), 'Other servers are left alone.' );
		$this->configure( array() );
		$visible = Abilities::visible_tools( $tools, $this->server() );
		$this->assertSame( array( 'site-agent-site-context' ), array_map( static fn( $t ) => $t->get( 'name' ), $visible ) );
		wp_set_current_user( 0 );
		$this->configure( array( 'generatepress_ai' => true ) );
		$this->assertFalse( Permissions::allowed( 'generatepress_ai' ), 'Signed-out requests never pass.' );
	}

	public function test_calls_are_limited_and_audited_by_post(): void {
		$args = array(
			'post_id' => 42,
			'blocks'  => 'Private layout',
		);
		// GeneratePress AI's own server is never gated or audited by Site Agent.
		$this->assertSame( $args, GeneratePress_AI::before_call( $args, 'generatepress-ai-preview-content-edit', null, $this->server( 'generatepress-ai' ) ) );
		$this->assertSame( array(), get_option( Audit::OPTION, array() ) );

		$this->assertSame( $args, GeneratePress_AI::before_call( $args, 'generatepress-ai-preview-content-edit', null, $this->server() ) );
		GeneratePress_AI::after_call( array( 'preview_token' => 'secret' ), $args, 'generatepress-ai-preview-content-edit', null, $this->server() );
		$rows = get_option( Audit::OPTION, array() );
		$this->assertSame( 'generatepress-ai/preview-content-edit', end( $rows )['tool'] );
		$this->assertSame( '#42', end( $rows )['target'] );
		$this->assertStringNotContainsString( 'Private layout', (string) wp_json_encode( $rows ) );
		$this->assertStringNotContainsString( 'secret', (string) wp_json_encode( $rows ) );

		$this->configure( array() );
		$denied = GeneratePress_AI::before_call( $args, 'generatepress-ai-apply-staged-change', null, $this->server() );
		$this->assertSame( 'site_agent_forbidden', $denied->get_error_code() );
		$rows = get_option( Audit::OPTION, array() );
		$this->assertSame( 'denied', end( $rows )['error'] );
	}
}
