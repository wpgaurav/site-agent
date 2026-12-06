<?php
/**
 * Authorization independent of tool arguments.
 *
 * @package SiteAgent
 */

namespace SiteAgent;

defined( 'ABSPATH' ) || exit;

/** Authorization independent of tool arguments. */
final class Permissions {
	/**
	 * Why the current request was refused at the transport, sent as a diagnostic header.
	 *
	 * @var string
	 */
	private static $denial = '';

	public static function administrator(): bool {
		return is_user_logged_in() && current_user_can( 'manage_options' )
			&& ( ! is_multisite() || is_super_admin() );
	}

	public static function transport( $request = null ): bool {
		self::$denial = '';
		if ( Config::locked() || ! Config::get()['enabled'] ) {
			return self::denied( 'disabled' );
		}
		if ( ! is_ssl() && 'local' !== wp_get_environment_type() ) {
			return self::denied( 'https_required' );
		}
		if ( $request instanceof \WP_REST_Request && OAuth::supplied( $request ) ) {
			// A bearer token decides the identity on its own; it never combines with a session or password.
			return OAuth::authenticate( $request ) && self::authorized();
		}
		OAuth::reset();
		if ( $request instanceof \WP_REST_Request && Url_Auth::supplied( $request ) && ! Url_Auth::authenticate( $request ) ) {
			return false;
		}
		if ( ! is_user_logged_in() ) {
			return self::denied( 'unauthenticated' );
		}
		return self::administrator() ? self::authorized() : self::denied( 'not_administrator' );
	}

	/**
	 * The user whose unfiltered HTML and uploads this request withholds, or 0.
	 *
	 * @var int
	 */
	private static $restricted = 0;

	/** An accepted MCP request: its writes stay within what the connection may do. */
	private static function authorized(): bool {
		self::restrict_markup();
		return true;
	}

	/**
	 * Whether this connection may run code: a code-changing group that is on, available and
	 * within its OAuth grant or Application Password limits.
	 */
	public static function can_run_code(): bool {
		foreach ( Config::EXECUTION_GROUPS as $group ) {
			if ( self::allowed( $group ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Administrators may save raw scripts and upload HTML or JavaScript, which then run as whoever
	 * views them. A connection that may not run code keeps WordPress's content filter and file type
	 * list, so content tools never become a way around the code switches.
	 */
	public static function restrict_markup(): void {
		self::$restricted = self::can_run_code() ? 0 : get_current_user_id();
		if ( self::$restricted && ! has_filter( 'user_has_cap', array( self::class, 'withhold_markup' ) ) ) {
			add_filter( 'user_has_cap', array( self::class, 'withhold_markup' ), PHP_INT_MAX, 4 );
		}
		// Content filters are chosen when the user is set; choose again for this connection.
		kses_init();
	}

	/**
	 * Withhold unfiltered_html and unfiltered_upload from the restricted user.
	 *
	 * @param mixed $allcaps Capabilities.
	 * @param mixed $caps    Required primitive capabilities.
	 * @param mixed $args    Requested capability and arguments.
	 * @param mixed $user    User.
	 * @return mixed
	 */
	public static function withhold_markup( $allcaps, $caps = array(), $args = array(), $user = null ) {
		unset( $caps, $args );
		if ( self::$restricted && is_array( $allcaps ) && $user instanceof \WP_User && self::$restricted === (int) $user->ID ) {
			$allcaps['unfiltered_html']   = false;
			$allcaps['unfiltered_upload'] = false;
		}
		return $allcaps;
	}

	/** Test helper: give the user back unfiltered HTML. */
	public static function reset_markup(): void {
		self::$restricted = 0;
		kses_init();
	}

	/** Record a transport refusal reason. Reasons never include credentials or identities. */
	public static function denied( string $reason ): bool {
		self::$denial = $reason;
		return false;
	}

	public static function denial(): string {
		return self::$denial;
	}

	public static function allowed( string $group = '' ): bool {
		$config = Config::get();
		if ( Config::locked() || empty( $config['enabled'] ) || ! self::administrator() ) {
			return false;
		}
		if ( '' !== $group && ( empty( $config[ $group ] ) || ! Config::group_available( $group ) ) ) {
			return false;
		}
		if ( in_array( $group, Config::CODE_GROUPS, true ) && ! current_user_can( 'edit_plugins' ) ) {
			return false;
		}
		return Scopes::permits( $group );
	}
}
