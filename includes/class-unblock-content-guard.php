<?php
/**
 * Refuse lossy post serialization by Unblock's server-side writes.
 *
 * @package SiteAgent
 */

namespace SiteAgent;

defined( 'ABSPATH' ) || exit;

/** Protect editor-only block attributes without changing the registry or restoring stale content. */
final class Unblock_Content_Guard {
	/**
	 * Run only an authorized Unblock write, with a temporary WordPress save guard.
	 *
	 * @param string   $ability Canonical ability name, independent of the caller's alias.
	 * @param array    $input   Partner input.
	 * @param callable $execute Partner tool execution.
	 * @return mixed
	 */
	public static function run( string $ability, array $input, callable $execute ) {
		// Copying creates a new row, so there is no existing destination to compare.
		// Refuse a risky source before the partner can create a lossy copy.
		if ( 'unblock/copy-post' === $ability ) {
			$source = self::copy_source( $input );
			if ( ! $source ) {
				return new \WP_Error(
					'site_agent_unblock_copy_source_unavailable',
					__( 'Unblock copy refused: the source post could not be identified unambiguously. Supply the source post ID before copying.', 'site-agent' )
				);
			}
			if ( self::protected_attributes( $source->post_content ) ) {
				return self::error();
			}
		}

		$blocked = false;
		$guard   = static function ( $maybe_empty, $postarr ) use ( &$blocked ) {
			if ( $blocked ) {
				return true;
			}
			$id = (int) ( $postarr['ID'] ?? 0 );
			if ( ! $id || ! isset( $postarr['post_content'] ) ) {
				return $maybe_empty;
			}
			$post = get_post( $id );
			// wp_insert_post() has sanitized but not yet unslashed its input.
			$next = wp_unslash( $postarr['post_content'] );
			if ( ! $post || $post->post_content === $next ) {
				return $maybe_empty;
			}
			$before = self::protected_attributes( $post->post_content );
			if ( ! $before ) {
				return $maybe_empty;
			}
			$after = self::protected_attributes( $next );
			foreach ( $before as $signature => $count ) {
				if ( ( $after[ $signature ] ?? 0 ) < $count ) {
					$blocked = true;
					// Core returns 0 or WP_Error before persisting any of this post's data.
					return true;
				}
			}
			return $maybe_empty;
		};

		add_filter( 'wp_insert_post_empty_content', $guard, PHP_INT_MAX, 2 );
		try {
			$result = $execute();
		} finally {
			remove_filter( 'wp_insert_post_empty_content', $guard, PHP_INT_MAX );
		}
		// Report the specific refusal even if the partner ignored core's 0/WP_Error.
		return $blocked ? self::error() : $result;
	}

	/**
	 * Resolve the explicit source of a copy. Ambiguous or missing sources are unsafe.
	 *
	 * @param array $input Partner input.
	 * @return \WP_Post|null
	 */
	private static function copy_source( array $input ): ?\WP_Post {
		$ids = array();
		foreach ( array( 'post_id', 'source_post_id', 'source_id', 'id' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$id = $input[ $key ];
				if ( ! ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) || (int) $id <= 0 ) {
					return null;
				}
				$ids[] = (int) $id;
			}
		}
		if ( 1 !== count( array_unique( $ids ) ) || ! current_user_can( 'read_post', $ids[0] ) ) {
			return null;
		}
		return get_post( $ids[0] );
	}

	/**
	 * Count blocks by name and their complete set of non-server-declared attributes.
	 * Use a multiset to tolerate block moves but not the loss of one of several identical blocks.
	 * Do not expand core/block references: only the post actually being serialized is at risk.
	 *
	 * @param string $content Raw, unslashed post content.
	 * @return array<string, int>
	 */
	private static function protected_attributes( string $content ): array {
		$counts = array();
		self::collect( parse_blocks( $content ), $counts );
		return $counts;
	}

	/**
	 * Walk nested Gutenberg blocks, including blocks missing from the server registry.
	 *
	 * @param array $blocks Parsed Gutenberg blocks.
	 * @param array $counts Protected block signatures and occurrence counts.
	 */
	private static function collect( array $blocks, array &$counts ): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		foreach ( $blocks as $block ) {
			$name = $block['blockName'];
			if ( $name && ! empty( $block['attrs'] ) ) {
				$type    = $registry->get_registered( $name );
				$unknown = array_diff_key( $block['attrs'], $type ? $type->get_attributes() : array() );
				if ( $unknown ) {
					ksort( $unknown );
					$signature            = hash( 'sha256', (string) wp_json_encode( array( $name, $unknown ), JSON_PRESERVE_ZERO_FRACTION ) );
					$counts[ $signature ] = ( $counts[ $signature ] ?? 0 ) + 1;
				}
			}
			self::collect( $block['innerBlocks'], $counts );
		}
	}

	private static function error(): \WP_Error {
		return new \WP_Error(
			'site_agent_unblock_unsafe_content',
			__( 'Unblock cannot safely save or copy this content: block attributes are missing from the server schema and may be lost. Edit the content in the block editor or keep the affected blocks in a synced pattern and edit the containing page instead.', 'site-agent' )
		);
	}
}
