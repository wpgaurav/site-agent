<?php
// Stand-in for GeneratePress AI: its ability class, which publishes input schemas without root
// combinators only while tool definitions are built, and abilities in its category.
if ( ! defined( 'GENERATEPRESS_AI_VERSION' ) ) {
	define( 'GENERATEPRESS_AI_VERSION', '1.0.0' );
}

if ( ! class_exists( 'GeneratePress_AI_Ability', false ) ) {
	class GeneratePress_AI_Ability extends WP_Ability {
		/** @var bool */
		public static $building = false;

		public static function build_tool_definitions( callable $callback ) {
			$previous       = self::$building;
			self::$building = true;
			try {
				return $callback();
			} finally {
				self::$building = $previous;
			}
		}

		public function get_input_schema(): array {
			$schema = parent::get_input_schema();
			if ( self::$building ) {
				unset( $schema['anyOf'], $schema['oneOf'], $schema['allOf'] );
			}
			return $schema;
		}
	}
}

/**
 * Register the stand-in category and abilities: served and public, served and closed, and one Site Agent never serves.
 *
 * @return string[] Names registered by this call.
 */
function site_agent_stub_generatepress_ai(): array {
	if ( ! WP_Ability_Categories_Registry::get_instance()->is_registered( 'generatepress-ai' ) ) {
		WP_Ability_Categories_Registry::get_instance()->register(
			'generatepress-ai',
			array(
				'label'       => 'GeneratePress AI',
				'description' => 'Stand-in GeneratePress AI abilities.',
			)
		);
	}
	$registered = array();
	foreach ( array(
		'generatepress-ai/get-capabilities'      => true,
		'generatepress-ai/inspect-content'       => false,
		'generatepress-ai/site-agent-test-rogue' => true,
	) as $name => $public ) {
		if ( wp_has_ability( $name ) ) {
			continue;
		}
		WP_Abilities_Registry::get_instance()->register(
			$name,
			array(
				'label'               => $name,
				'description'         => 'Stand-in for ' . $name . '.',
				'category'            => 'generatepress-ai',
				'ability_class'       => 'GeneratePress_AI_Ability',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'sections' => array( 'type' => 'array' ),
						'post_id'  => array( 'type' => 'integer' ),
					),
					'anyOf'                => array(
						array( 'required' => array( 'sections' ) ),
						array( 'required' => array( 'post_id' ) ),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => static function () {
					return array( 'sections' => array( 'blocks' ) );
				},
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'meta'                => array( 'mcp' => array( 'public' => $public ) ),
			)
		);
		$registered[] = $name;
	}
	return $registered;
}
