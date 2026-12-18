<?php
/**
 * Regression coverage for Unblock's post serializer (PR #27).
 *
 * @package SiteAgent
 */

use PHPUnit\Framework\TestCase;
use SiteAgent\Router;

/** Use real Gutenberg parsing, the server registry and WordPress persistence, not the Unblock plugin. */
final class UnblockContentGuardTest extends TestCase {
	private const BLOCKS = array(
		'fluent-cart/products',
		'fluent-cart/shopapp-product-loop',
		'fluent-cart/product-image',
		'fluent-cart/product-title',
		'fluent-cart/price-range',
	);
	private const PARAGRAPH = '<!-- wp:paragraph --><p>Before</p><!-- /wp:paragraph -->';

	private $posts = array();
	private $registered = array();
	private $catalog;
	private $original_catalog;
	private $user;

	protected function setUp(): void {
		$this->user = get_current_user_id();
		wp_set_current_user( 1 );
		$this->catalog = new ReflectionProperty( Router::class, 'catalog' );
		$this->catalog->setAccessible( true );
		$this->original_catalog = $this->catalog->getValue();
		foreach ( self::BLOCKS as $name ) {
			// Reproduce the FluentCart registration gap: its editor knows these attrs, PHP does not.
			$this->assertFalse( WP_Block_Type_Registry::get_instance()->is_registered( $name ) );
			register_block_type( $name, array( 'attributes' => array() ) );
			$this->registered[] = $name;
		}
	}

	protected function tearDown(): void {
		$this->catalog->setValue( null, $this->original_catalog );
		foreach ( $this->posts as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( $this->registered as $name ) {
			unregister_block_type( $name );
		}
		wp_set_current_user( $this->user );
	}

	private function create( string $content, string $type = 'page' ): int {
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_title'   => 'Unblock regression fixture',
					'post_status'  => 'draft',
					'post_type'    => $type,
					'post_content' => $content,
				)
			),
			true
		);
		$this->assertIsInt( $id );
		$this->posts[] = $id;
		return $id;
	}

	private function catalog_content(): string {
		return '<!-- wp:fluent-cart/products {"per_page":12,"filters":["category","price"],"enable_filter":true} -->'
			. '<!-- wp:fluent-cart/shopapp-product-loop {"inside_product_info":false} -->'
			. '<!-- wp:fluent-cart/product-image {"inside_product_info":true} /-->'
			. '<!-- wp:fluent-cart/product-title {"inside_product_info":true} /-->'
			. '<!-- /wp:fluent-cart/shopapp-product-loop -->'
			. '<!-- wp:fluent-cart/price-range {"label":"Price","active":false} /-->'
			. '<!-- /wp:fluent-cart/products -->';
	}

	/** Stand-in serializer: keep only the attrs registered by the server. */
	private function strip( array $blocks ): array {
		foreach ( $blocks as &$block ) {
			$type = WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] ?? '' );
			$block['attrs'] = array_intersect_key( $block['attrs'] ?? array(), $type ? $type->get_attributes() : array() );
			$block['innerBlocks'] = $this->strip( $block['innerBlocks'] );
		}
		return $blocks;
	}

	/** Stand-in partner tool; exercise Router's real dispatch, permission and alias handling. */
	private function route( string $action, string $alias, array $input, callable $execute, string $access = 'write', string $group = 'unblock', bool $allowed = true ) {
		$tool = new class( $execute, $allowed ) {
			private $execute;
			private $allowed;
			public function __construct( callable $execute, bool $allowed ) {
				$this->execute = $execute;
				$this->allowed = $allowed;
			}
			public function check_permission( $input ) {
				return $this->allowed;
			}
			public function execute( $input ) {
				return ( $this->execute )( $input );
			}
		};
		$ability = ( 'acf' === $group ? 'acf' : 'unblock' ) . '/' . $action;
		$name = $group . '-' . $action;
		$this->catalog->setValue(
			null,
			array(
				$group => array(
					'server' => null,
					'actions' => array(
						$action => array( 'tool' => $tool, 'access' => $access, 'ability' => $ability, 'name' => $name ),
					),
					'aliases' => array( $action => $action, $name => $action, $ability => $action ),
				),
			)
		);
		return Router::run( $group, $access, array( 'action' => $alias, 'arguments' => $input ) );
	}

	private function update( int $id, string $content ) {
		return wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $content, 'post_title' => 'After' ) ), true );
	}

	private function read( int $id ): string {
		clean_post_cache( $id );
		return get_post( $id )->post_content;
	}

	public function test_fluentcart_nested_catalog_loss_is_refused_before_save(): void {
		$content = self::PARAGRAPH . $this->catalog_content();
		$id = $this->create( $content );
		$lossy = str_replace( 'Before', 'After', serialize_blocks( $this->strip( parse_blocks( $content ) ) ) );
		$this->assertStringNotContainsString( 'per_page', $lossy );
		$this->assertStringNotContainsString( 'inside_product_info', $lossy );
		$modified = get_post( $id )->post_modified;
		$revisions = array_keys( wp_get_post_revisions( $id ) );
		$result = $this->route(
			'insert-blocks',
			'unblock-insert-blocks',
			array( 'post_id' => $id ),
			function () use ( $id, $lossy ) {
				$this->assertWPErrorCode( 'empty_content', $this->update( $id, $lossy ) );
				return array( 'ok' => true ); // Even a partner that ignores the failed write cannot claim success.
			}
		);
		$this->assertWPErrorCode( 'site_agent_unblock_unsafe_content', $result );
		$this->assertSame( $content, $this->read( $id ) );
		$this->assertSame( 'Unblock regression fixture', get_post( $id )->post_title );
		$this->assertSame( $modified, get_post( $id )->post_modified );
		$this->assertSame( $revisions, array_keys( wp_get_post_revisions( $id ) ) );
		// Normal editor/native writes are not hooked after the router returns.
		$this->assertSame( $id, $this->update( $id, $lossy ) );
	}

	public function test_preserved_unknown_attributes_allow_an_unrelated_edit(): void {
		$content = self::PARAGRAPH . $this->catalog_content();
		$id = $this->create( $content );
		$next = str_replace( 'Before', 'After', $content );
		$result = $this->route( 'insert-blocks', 'insert-blocks', array( 'post_id' => $id ), fn() => $this->update( $id, $next ) );
		$this->assertSame( $id, $result );
		$this->assertSame( $next, $this->read( $id ) );
	}

	public function test_duplicate_blocks_and_unregistered_block_attributes_are_protected(): void {
		$block = '<!-- wp:missing/editor-only {"data":{"nested":[false,0,"a\\\\b"]}} /-->';
		$id = $this->create( $block . $block );
		$result = $this->route( 'replace-blocks', 'unblock/replace-blocks', array( 'post_id' => $id ), fn() => $this->update( $id, $block ) );
		$this->assertWPErrorCode( 'site_agent_unblock_unsafe_content', $result );
		$this->assertSame( $block . $block, $this->read( $id ) );
	}

	public function test_gutenberg_and_synced_pattern_reference_remain_editable(): void {
		$pattern_content = $this->catalog_content();
		$pattern = $this->create( $pattern_content, 'wp_block' );
		$content = '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group">'
			. self::PARAGRAPH . '<!-- wp:block {"ref":' . $pattern . '} /--></div><!-- /wp:group -->';
		$id = $this->create( $content );
		$next = str_replace( 'Before', 'After', serialize_blocks( $this->strip( parse_blocks( $content ) ) ) );
		$result = $this->route( 'update-block-content', 'unblock/update-block-content', array( 'post_id' => $id ), fn() => $this->update( $id, $next ) );
		$this->assertSame( $id, $result );
		$this->assertSame( $next, $this->read( $id ) );
		$this->assertStringContainsString( '"ref":' . $pattern, $next );
		$this->assertSame( $pattern_content, $this->read( $pattern ) );

		// Editing the synced pattern itself must still be protected.
		$lossy = serialize_blocks( $this->strip( parse_blocks( $pattern_content ) ) );
		$result = $this->route( 'replace-blocks', 'replace-blocks', array( 'post_id' => $pattern ), fn() => $this->update( $pattern, $lossy ) );
		$this->assertWPErrorCode( 'site_agent_unblock_unsafe_content', $result );
		$this->assertSame( $pattern_content, $this->read( $pattern ) );
	}

	public function test_gutenberg_template_with_an_editor_only_attribute_is_protected(): void {
		$content = '<!-- wp:group {"layout":{"type":"constrained"},"editorOnly":{"keep":false,"count":0}} --><div class="wp-block-group">'
			. self::PARAGRAPH . '</div><!-- /wp:group -->';
		$id = $this->create( $content, 'wp_template' );
		$lossy = serialize_blocks( $this->strip( parse_blocks( $content ) ) );
		$this->assertStringNotContainsString( 'editorOnly', $lossy );
		$result = $this->route(
			'update-block-content',
			'unblock/update-block-content',
			array( 'template_id' => 'theme//index' ),
			function () use ( $id, $lossy ) {
				$this->assertSame( 0, wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $lossy ) ) ) );
				return array( 'ok' => true );
			}
		);
		$this->assertWPErrorCode( 'site_agent_unblock_unsafe_content', $result );
		$this->assertSame( $content, $this->read( $id ) );
	}

	public function test_copy_preflight_refuses_risky_source_but_allows_normal_copy(): void {
		$source = $this->create( $this->catalog_content() );
		$copy = function () {
			$this->fail( 'Unsafe copy must never enter the partner.' );
		};
		$result = $this->route( 'copy-post', 'unblock/copy-post', array( 'post_id' => $source ), $copy );
		$this->assertWPErrorCode( 'site_agent_unblock_unsafe_content', $result );
		$result = $this->route( 'copy-post', 'copy-post', array(), $copy );
		$this->assertWPErrorCode( 'site_agent_unblock_copy_source_unavailable', $result );
		$result = $this->route( 'copy-post', 'copy-post', array( 'post_id' => $source, 'source_post_id' => $source + 1 ), $copy );
		$this->assertWPErrorCode( 'site_agent_unblock_copy_source_unavailable', $result );
		$this->assertSame( $this->catalog_content(), $this->read( $source ) );
		$safe = $this->create( self::PARAGRAPH );
		$result = $this->route( 'copy-post', 'unblock-copy-post', array( 'post_id' => $safe ), fn() => $this->create( $this->read( $safe ) ) );
		$this->assertIsInt( $result );
		$this->assertSame( self::PARAGRAPH, $this->read( $result ) );
	}

	public function test_metadata_only_write_and_permission_denial(): void {
		$id = $this->create( $this->catalog_content() );
		$result = $this->route( 'update-post', 'update-post', array( 'post_id' => $id ), fn() => wp_update_post( array( 'ID' => $id, 'post_title' => 'New title' ), true ) );
		$this->assertSame( $id, $result );
		$this->assertSame( $this->catalog_content(), $this->read( $id ) );
		$result = $this->route( 'insert-blocks', 'insert-blocks', array( 'post_id' => $id ), fn() => $this->fail( 'Permission denied' ), 'write', 'unblock', false );
		$this->assertWPErrorCode( 'site_agent_router_permission_denied', $result );
	}

	public function test_read_and_other_partners_are_not_intercepted(): void {
		$id = $this->create( $this->catalog_content() );
		$this->assertSame( 'ok', $this->route( 'get-context', 'get-context', array( 'post_id' => $id ), fn() => 'ok', 'read' ) );
		$this->assertSame( $id, $this->route( 'register-field-group', 'register-field-group', array(), fn() => $this->update( $id, self::PARAGRAPH ), 'write', 'acf' ) );
		$this->assertSame( self::PARAGRAPH, $this->read( $id ) );
	}

	public function test_guard_is_removed_when_partner_throws(): void {
		$id = $this->create( $this->catalog_content() );
		try {
			$this->route( 'insert-blocks', 'insert-blocks', array( 'post_id' => $id ), static function () {
				throw new RuntimeException( 'Partner failed' );
			} );
			$this->fail( 'Expected exception.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Partner failed', $exception->getMessage() );
		}
		$this->assertSame( $id, $this->update( $id, self::PARAGRAPH ) );
	}

	private function assertWPErrorCode( string $code, $result ): void {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
	}
}
