<?php
/**
 * Markup helpers for Site Agent's admin screens.
 *
 * @package SiteAgent
 */

namespace SiteAgent;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Every helper escapes the values it receives; parameters named $html are markup built from these helpers.

/**
 * Markup for the admin screens styled by assets/admin.css: a page header, section navigation,
 * cards, a data grid, badges, alerts, switches, check tiles, copy fields and lists. Helpers that
 * return strings escape every value they receive; parameters named $html are trusted markup.
 */
final class Ui {
	/** Icons shipped in assets/icons (Tabler Icons, MIT). */
	const ICONS = array( 'layout-dashboard', 'adjustments', 'plug-connected', 'package', 'activity', 'license', 'copy', 'download', 'external-link', 'circle-check', 'alert-triangle', 'alert-circle', 'info-circle', 'x', 'refresh', 'key', 'shield-lock', 'code', 'history', 'file-text', 'lifebuoy', 'brand-github', 'robot', 'world', 'lock', 'trash', 'eye', 'test-pipe', 'stethoscope', 'map', 'check', 'circle-x', 'settings', 'server', 'database', 'users', 'forms', 'building-store', 'shopping-cart', 'tag', 'photo', 'bolt' );

	public static function icon( string $name ): string {
		return in_array( $name, self::ICONS, true ) ? '<span class="sa-icon sa-icon-' . esc_attr( $name ) . '" aria-hidden="true"></span>' : '';
	}

	/** Open the page with its header. $actions is trusted markup. */
	public static function open( string $title, string $lede, string $icon, string $actions = '' ): void {
		echo '<div class="sa-admin"><div class="sa-admin-inner"><header class="sa-page-header"><div>';
		echo '<p class="sa-pretitle">' . esc_html__( 'Site Agent', 'site-agent' ) . '</p>';
		echo '<h1 class="sa-page-title">' . self::icon( $icon ) . esc_html( $title ) . '</h1>';
		echo '<p class="sa-page-lede">' . esc_html( $lede ) . '</p>';
		echo '</div><div class="sa-page-actions">' . $actions . '</div></header><hr class="wp-header-end">';
	}

	public static function close(): void {
		echo '</div></div>';
	}

	/**
	 * Section navigation.
	 *
	 * @param array<string, array{0: string, 1: string, 2: string}> $items Key => label, icon, URL.
	 */
	public static function nav( array $items, string $current ): string {
		$html = '<nav class="sa-nav" aria-label="' . esc_attr__( 'Site Agent sections', 'site-agent' ) . '">';
		foreach ( $items as $key => $item ) {
			$html .= '<a href="' . esc_url( $item[2] ) . '"' . ( $key === $current ? ' aria-current="page"' : '' ) . '>' . self::icon( $item[1] ) . esc_html( $item[0] ) . '</a>';
		}
		return $html . '</nav>';
	}

	/**
	 * A card. $body, $actions and $footer are trusted markup.
	 */
	public static function card( string $title, string $body, string $icon = '', string $subtitle = '', string $actions = '', string $footer = '', string $id = '', string $subtitle_html = '' ): string {
		$subtitle = '' !== $subtitle_html ? $subtitle_html : esc_html( $subtitle );
		$head     = '<div class="sa-card-header"><div><h2 class="sa-card-title">' . self::icon( $icon ) . esc_html( $title ) . '</h2>'
			. ( '' !== $subtitle ? '<p class="sa-card-subtitle">' . $subtitle . '</p>' : '' ) . '</div>' . $actions . '</div>';
		return '<section class="sa-card"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . $head . $body
			. ( '' !== $footer ? '<div class="sa-card-footer">' . $footer . '</div>' : '' ) . '</section>';
	}

	public static function body( string $html ): string {
		return '<div class="sa-card-body">' . $html . '</div>';
	}

	/**
	 * An alert.
	 *
	 * @param string $message Message.
	 * @param string $tone    success, danger, warning or info.
	 * @param string $title   Optional title.
	 */
	public static function alert( string $message, string $tone = 'info', string $title = '' ): string {
		$icons = array(
			'success' => 'circle-check',
			'danger'  => 'alert-circle',
			'warning' => 'alert-triangle',
			'info'    => 'info-circle',
		);
		$tone  = isset( $icons[ $tone ] ) ? $tone : 'info';
		return '<div class="sa-alert is-' . esc_attr( $tone ) . '" role="' . ( 'danger' === $tone ? 'alert' : 'status' ) . '">' . self::icon( $icons[ $tone ] )
			. '<div class="sa-alert-body">' . ( '' !== $title ? '<p class="sa-alert-title">' . esc_html( $title ) . '</p>' : '' ) . '<p>' . esc_html( $message ) . '</p></div></div>';
	}

	/**
	 * A badge.
	 *
	 * @param string $label Label.
	 * @param string $tone  green, yellow, red, blue or muted.
	 * @param string $icon  Optional icon.
	 */
	public static function badge( string $label, string $tone = 'muted', string $icon = '' ): string {
		return '<span class="sa-badge is-' . esc_attr( $tone ) . '">' . self::icon( $icon ) . esc_html( $label ) . '</span>';
	}

	/**
	 * Labelled values in a responsive grid. Values are trusted markup.
	 *
	 * @param array<string, string> $items Label => markup.
	 */
	public static function datagrid( array $items ): string {
		$html = '<div class="sa-datagrid">';
		foreach ( $items as $label => $value ) {
			$html .= '<div><p class="sa-datagrid-title">' . esc_html( $label ) . '</p><p class="sa-datagrid-content">' . $value . '</p></div>';
		}
		return $html . '</div>';
	}

	/** "Not recommended." in the red accent, before the text that explains it. */
	public static function not_recommended( string $text = '' ): string {
		return '<strong class="sa-not-recommended">' . esc_html__( 'Not recommended.', 'site-agent' ) . '</strong>' . ( '' !== $text ? ' ' . esc_html( $text ) : '' );
	}

	/** A checkbox drawn as a switch. $note is trusted markup shown under the description. */
	public static function toggle( string $id, string $name, bool $checked, string $label, string $hint = '', string $note = '', bool $disabled = false ): string {
		return '<label class="sa-switch" for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"'
			. checked( $checked, true, false ) . disabled( $disabled, true, false ) . '><span class="sa-switch-text"><strong>' . esc_html( $label ) . '</strong>'
			. ( '' !== $hint ? '<span class="sa-hint">' . esc_html( $hint ) . '</span>' : '' ) . $note . '</span></label>';
	}

	/** One checkbox in a tile. */
	public static function check( string $name, string $value, bool $checked, string $label, bool $disabled = false ): string {
		return '<label class="sa-check"><input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $checked, true, false )
			. disabled( $disabled, true, false ) . '><span>' . esc_html( $label ) . '</span></label>';
	}

	/** A read-only value with a Copy button. */
	public static function copy( string $id, string $value, string $label ): string {
		return '<div class="sa-copy"><input class="sa-control" type="text" readonly id="' . esc_attr( $id ) . '" value="' . esc_attr( $value ) . '" aria-label="' . esc_attr( $label ) . '">'
			. '<button type="button" class="sa-button" data-sa-copy="' . esc_attr( $id ) . '">' . self::icon( 'copy' ) . '<span>' . esc_html__( 'Copy', 'site-agent' ) . '</span></button></div>';
	}

	public static function button( string $label, string $icon = '', string $classes = '', string $type = 'submit', string $extra = '' ): string {
		return '<button type="' . esc_attr( $type ) . '" class="sa-button' . ( '' !== $classes ? ' ' . esc_attr( $classes ) : '' ) . '"' . $extra . '>' . self::icon( $icon ) . esc_html( $label ) . '</button>';
	}

	public static function link( string $label, string $url, string $icon = '', string $classes = '', bool $external = false ): string {
		return '<a class="sa-button' . ( '' !== $classes ? ' ' . esc_attr( $classes ) : '' ) . '" href="' . esc_url( $url ) . '"' . ( $external ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>'
			. self::icon( $icon ) . esc_html( $label ) . ( $external ? '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'site-agent' ) . '</span>' : '' ) . '</a>';
	}

	/**
	 * A list of rows: icon, title (linked or not), hint and trusted end markup.
	 *
	 * @param array<int, array{icon: string, title: string, hint?: string, url?: string, end?: string}> $rows Rows.
	 */
	public static function rows( array $rows ): string {
		$html = '<ul class="sa-list">';
		foreach ( $rows as $row ) {
			$external = ! empty( $row['url'] ) && 0 !== strpos( (string) $row['url'], admin_url() );
			$title    = ! empty( $row['url'] )
				? '<a href="' . esc_url( $row['url'] ) . '"' . ( $external ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . esc_html( $row['title'] ) . ( $external ? '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'site-agent' ) . '</span>' : '' ) . '</a>'
				: '<strong>' . esc_html( $row['title'] ) . '</strong>';
			$html    .= '<li>' . self::icon( $row['icon'] ) . '<span class="sa-list-main">' . $title
				. ( ! empty( $row['hint'] ) ? '<span class="sa-small sa-muted">' . esc_html( $row['hint'] ) . '</span>' : '' ) . '</span>'
				. '<span class="sa-list-end">' . ( $row['end'] ?? ( $external ? '<span class="sa-muted">' . self::icon( 'external-link' ) . '</span>' : '' ) ) . '</span></li>';
		}
		return $html . '</ul>';
	}

	public static function empty_state( string $icon, string $title, string $text ): string {
		return '<div class="sa-empty"><span class="sa-empty-icon">' . self::icon( $icon ) . '</span><p class="sa-empty-title">' . esc_html( $title ) . '</p><p class="sa-empty-subtitle">' . esc_html( $text ) . '</p></div>';
	}

	/** Hidden fields and nonce for an admin-post form. */
	public static function post_form( string $action, string $nonce, array $hidden = array(), string $attributes = '' ): string {
		$html = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . $attributes . '><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		foreach ( $hidden as $name => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		return $html . wp_nonce_field( $nonce, '_wpnonce', true, false );
	}
}
