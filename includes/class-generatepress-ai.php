<?php
/**
 * GeneratePress AI's own abilities, served through Site Agent's MCP server.
 *
 * @package SiteAgent
 */

namespace SiteAgent;

defined( 'ABSPATH' ) || exit;

/**
 * GeneratePress AI registers its abilities under generatepress-ai/: the GenerateBlocks build
 * contract, blueprints, patterns, drafts, Global Styles, design tokens, fonts, menus, forms,
 * overlays, block conditions, site settings, media, staged content edits and GeneratePress
 * support evidence. Site Agent serves the ones listed here as direct tools (generatepress-ai-*)
 * behind the GeneratePress AI tools group, per-password limits and the audit history.
 *
 * GeneratePress AI keeps its own license, capability and staged-change checks: it registers
 * nothing without an active license and GenerateBlocks, new pages and posts are drafts, and edits
 * to existing content are staged previews that apply only with the preview token and explicit
 * approval. Its support tools query GeneratePress's own support service.
 *
 * The list is fixed, so a later ability, or one another plugin registers under the same prefix,
 * never reaches a connection that approved this group for what it does today. Abilities that the
 * installed GeneratePress AI does not register, such as the GeneratePress theme and GP Premium
 * ones on a site without them, are simply not served.
 */
final class GeneratePress_AI {
	const PREFIX   = 'generatepress-ai/';
	const CATEGORY = 'generatepress-ai';
	/** Oldest GeneratePress AI release whose abilities match this list. */
	const MIN_VERSION = '1.0.0';
	/** GeneratePress AI's ability class. Its tool-definition hook removes root schema combinators that the Claude API rejects. */
	const ABILITY = 'GeneratePress_AI_Ability';
	/** The abilities served, all in GeneratePress AI's own category. */
	const SERVED = array(
		// Build contract, blueprints and patterns.
		'generatepress-ai/get-capabilities',
		'generatepress-ai/validate-blueprint',
		'generatepress-ai/compile-blueprint',
		'generatepress-ai/get-pattern-tags',
		'generatepress-ai/search-patterns',
		'generatepress-ai/list-pattern-libraries',
		'generatepress-ai/create-draft-from-pattern',
		'generatepress-ai/create-pattern',
		'generatepress-ai/list-dynamic-tags',
		'generatepress-ai/list-placeholders',
		'generatepress-ai/use-placeholder',
		// Drafts, existing content and staged changes.
		'generatepress-ai/create-draft',
		'generatepress-ai/find-posts',
		'generatepress-ai/inspect-content',
		'generatepress-ai/list-editable-text',
		'generatepress-ai/locate-blocks',
		'generatepress-ai/render-content',
		'generatepress-ai/preview-content-edit',
		'generatepress-ai/preview-publish',
		'generatepress-ai/list-revisions',
		'generatepress-ai/preview-restore-revision',
		'generatepress-ai/list-changes',
		'generatepress-ai/apply-staged-change',
		'generatepress-ai/discard-staged-change',
		// Global Styles and design tokens.
		'generatepress-ai/get-style-capabilities',
		'generatepress-ai/list-global-classes',
		'generatepress-ai/compile-global-style',
		'generatepress-ai/create-global-style',
		'generatepress-ai/preview-global-style-update',
		'generatepress-ai/preview-global-style-status-change',
		'generatepress-ai/preview-global-style-restore',
		'generatepress-ai/preview-global-style-trash',
		'generatepress-ai/organize-global-styles',
		'generatepress-ai/list-design-tokens',
		'generatepress-ai/get-design-token-usage',
		'generatepress-ai/preview-design-token-changes',
		// Fonts.
		'generatepress-ai/list-fonts',
		'generatepress-ai/search-google-fonts',
		'generatepress-ai/install-google-font',
		'generatepress-ai/activate-font-library',
		// Menus, templates, placement and site structure.
		'generatepress-ai/list-menus',
		'generatepress-ai/list-menu-items',
		'generatepress-ai/create-menu',
		'generatepress-ai/preview-menu-update',
		'generatepress-ai/get-template-context',
		'generatepress-ai/place-content',
		'generatepress-ai/get-page-layout',
		'generatepress-ai/preview-layout-update',
		'generatepress-ai/get-template-assignment',
		'generatepress-ai/preview-template-assignment',
		'generatepress-ai/setup-site-structure',
		// Forms, overlays, conditions and editor access.
		'generatepress-ai/compile-form',
		'generatepress-ai/create-form',
		'generatepress-ai/list-overlays',
		'generatepress-ai/get-overlay',
		'generatepress-ai/compile-overlay',
		'generatepress-ai/create-overlay',
		'generatepress-ai/activate-overlays',
		'generatepress-ai/list-overlay-conditions',
		'generatepress-ai/preview-menu-overlay',
		'generatepress-ai/list-conditions',
		'generatepress-ai/create-condition',
		'generatepress-ai/list-editor-access',
		'generatepress-ai/create-editor-access-profile',
		'generatepress-ai/preview-editor-access-profile-update',
		// Site settings, terms and media.
		'generatepress-ai/get-site-settings',
		'generatepress-ai/preview-site-settings-update',
		'generatepress-ai/list-terms',
		'generatepress-ai/create-term',
		'generatepress-ai/import-media',
		'generatepress-ai/upload-media',
		// GeneratePress support evidence, read from GeneratePress's support service.
		'generatepress-ai/get-support-context',
		'generatepress-ai/search-support-evidence',
		'generatepress-ai/grep-support-evidence',
		'generatepress-ai/read-support-evidence',
		'generatepress-ai/diff-support-evidence',
	);
	/** Arguments that name what a call works on, recorded as the audit target. */
	const TARGETS = array(
		'post_id' => '#',
		'menu_id' => 'menu ',
		'id'      => '#',
	);

	/**
	 * Start times of tool calls in this request, keyed by tool name.
	 *
	 * @var array<string, float>
	 */
	private static $started = array();

	/** A supported GeneratePress AI is active. Whether it registers abilities depends on its license and GenerateBlocks. */
	public static function available(): bool {
		return function_exists( 'wp_get_abilities' ) && defined( 'GENERATEPRESS_AI_VERSION' )
			&& version_compare( (string) GENERATEPRESS_AI_VERSION, self::MIN_VERSION, '>=' );
	}

	/**
	 * GeneratePress AI's plugin directory while its tools group is on, so its own MCP server can run on
	 * Site Agent's adapter too. Without it, GeneratePress AI sees the adapter but never registers, and
	 * its screen reports that the adapter started first.
	 *
	 * @return string[]
	 */
	public static function bridged(): array {
		$config = Config::get();
		return ! empty( $config['generatepress_ai'] ) && Config::group_available( 'generatepress_ai' ) ? array( 'generatepress-ai' ) : array();
	}

	/**
	 * The served abilities registered on this site, in GeneratePress AI's category and public for MCP, sorted by name.
	 *
	 * @return string[]
	 */
	public static function names(): array {
		if ( ! self::available() ) {
			return array();
		}
		$names = array();
		foreach ( wp_get_abilities() as $ability ) {
			$meta = $ability->get_meta();
			if ( in_array( $ability->get_name(), self::SERVED, true ) && self::CATEGORY === $ability->get_category() && ! empty( $meta['mcp']['public'] ) ) {
				$names[] = $ability->get_name();
			}
		}
		sort( $names );
		return $names;
	}

	/**
	 * Build tool definitions the way GeneratePress AI does for its own server, so its input
	 * schemas reach clients without root combinators. Other tools are unaffected.
	 *
	 * @param callable $callback Builds the server.
	 * @return mixed
	 */
	public static function build( callable $callback ) {
		if ( class_exists( self::ABILITY, false ) && is_callable( array( self::ABILITY, 'build_tool_definitions' ) ) ) {
			return call_user_func( array( self::ABILITY, 'build_tool_definitions' ), $callback );
		}
		return $callback();
	}

	/** Whether a tool on Site Agent's server is one of GeneratePress AI's. */
	private static function is_tool( string $tool_name, $server ): bool {
		return is_object( $server ) && method_exists( $server, 'get_server_id' ) && 'site-agent' === $server->get_server_id()
			&& 0 === strpos( $tool_name, 'generatepress-ai-' );
	}

	/** The ability behind a tool name, as the adapter derives tool names from ability names. */
	private static function ability_for_tool( string $tool_name ): string {
		return self::PREFIX . substr( $tool_name, strlen( 'generatepress-ai-' ) );
	}

	/**
	 * Enforce the GeneratePress AI tools group and per-password limits before a GeneratePress AI tool runs.
	 *
	 * @param mixed  $args      Tool arguments.
	 * @param string $tool_name Tool name.
	 * @param mixed  $tool      MCP tool.
	 * @param mixed  $server    MCP server.
	 * @return mixed
	 */
	public static function before_call( $args, $tool_name, $tool, $server ) {
		if ( ! is_string( $tool_name ) || ! self::is_tool( $tool_name, $server ) ) {
			return $args;
		}
		$start = microtime( true );
		if ( ! Permissions::allowed( 'generatepress_ai' ) ) {
			Audit::record( self::ability_for_tool( $tool_name ), false, $start, array( 'error' => 'denied' ) );
			return new \WP_Error( 'site_agent_forbidden', __( 'This tool is disabled or you do not have permission to use it.', 'site-agent' ) );
		}
		self::$started[ $tool_name ] = $start;
		return $args;
	}

	/**
	 * Record GeneratePress AI tool calls in the audit history, with the post or menu as the target.
	 *
	 * @param mixed  $result    Tool result.
	 * @param mixed  $args      Tool arguments.
	 * @param string $tool_name Tool name.
	 * @param mixed  $tool      MCP tool.
	 * @param mixed  $server    MCP server.
	 * @return mixed
	 */
	public static function after_call( $result, $args, $tool_name, $tool, $server ) {
		if ( ! is_string( $tool_name ) || ! self::is_tool( $tool_name, $server ) || ! isset( self::$started[ $tool_name ] ) ) {
			return $result;
		}
		$started = self::$started[ $tool_name ];
		unset( self::$started[ $tool_name ] );
		$target = '';
		foreach ( self::TARGETS as $key => $label ) {
			if ( is_array( $args ) && isset( $args[ $key ] ) && is_scalar( $args[ $key ] ) && (int) $args[ $key ] > 0 ) {
				$target = $label . (int) $args[ $key ];
				break;
			}
		}
		Audit::record(
			self::ability_for_tool( $tool_name ),
			! is_wp_error( $result ),
			$started,
			array(
				'target' => $target,
				'error'  => is_wp_error( $result ) ? $result->get_error_code() : '',
			)
		);
		return $result;
	}
}
