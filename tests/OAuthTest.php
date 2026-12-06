<?php
use PHPUnit\Framework\TestCase;
use SiteAgent\Config;
use SiteAgent\OAuth;
use SiteAgent\Permissions;
use SiteAgent\Scopes;
use SiteAgent\Url_Auth;

final class OAuthTest extends TestCase {
	private $users = array();

	protected function setUp(): void {
		$this->config( true );
		OAuth::delete_clients();
		$this->clear_grants();
		OAuth::reset();
		wp_set_current_user( 0 );
	}

	protected function tearDown(): void {
		update_option( Config::OPTION, Config::defaults(), false );
		Permissions::reset_markup();
		OAuth::delete_clients();
		$this->clear_grants();
		foreach ( $this->users as $user ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $user );
		}
		OAuth::reset();
		wp_set_current_user( 0 );
	}

	private function clear_grants(): void {
		global $wpdb;
		delete_user_meta( 1, OAuth::GRANTS );
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( OAuth::GRANT_PREFIX ) . '%' ) );
		foreach ( $names as $name ) {
			delete_option( $name );
		}
	}

	private function store_grant( string $id, array $grant ): void {
		update_option( OAuth::GRANT_PREFIX . '1_' . $id, $grant, false );
	}

	private function config( bool $oauth, array $extra = array() ): void {
		update_option(
			Config::OPTION,
			array_merge(
				Config::defaults(),
				array(
					'enabled' => true,
					'oauth'   => $oauth,
				),
				$extra
			),
			false
		);
	}

	private function rest( string $method, string $route, array $params = array(), array $headers = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		foreach ( $headers as $key => $value ) {
			$request->set_header( $key, $value );
		}
		return rest_do_request( $request );
	}

	private function register( array $redirects = array( 'https://client.example/callback' ) ): string {
		$response = $this->rest(
			'POST',
			'/site-agent/v1/oauth/register',
			array(
				'redirect_uris' => $redirects,
				'client_name'   => 'Test client',
			)
		);
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		return $response->get_data()['client_id'];
	}

	private function verifier(): array {
		$verifier  = rtrim( strtr( base64_encode( random_bytes( 48 ) ), '+/', '-_' ), '=' );
		$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
		return array( $verifier, $challenge );
	}

	/** Run the consent step as an administrator and return the code. */
	private function code( string $client_id, string $challenge, array $groups = array(), string $scope = '' ): string {
		wp_set_current_user( 1 );
		$request = OAuth::authorization_request(
			array(
				'client_id'             => $client_id,
				'redirect_uri'          => 'https://client.example/callback',
				'response_type'         => 'code',
				'code_challenge'        => $challenge,
				'code_challenge_method' => 'S256',
				'state'                 => 'xyz',
				'resource'              => OAuth::resource(),
				'scope'                 => $scope,
			)
		);
		$this->assertIsArray( $request, is_wp_error( $request ) ? $request->get_error_message() : '' );
		$code = OAuth::issue_code( $request, $groups );
		wp_set_current_user( 0 );
		return $code;
	}

	private function tokens( string $client_id, string $code, string $verifier ): WP_REST_Response {
		return $this->rest(
			'POST',
			'/site-agent/v1/oauth/token',
			array(
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'client_id'     => $client_id,
				'redirect_uri'  => 'https://client.example/callback',
				'code_verifier' => $verifier,
				'resource'      => OAuth::resource(),
			)
		);
	}

	private function mcp( string $token, string $route = '/site-agent/v1/mcp' ): WP_REST_Request {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_header( 'Authorization', 'Bearer ' . $token );
		return $request;
	}

	public function test_grants_are_bound_to_the_issuing_resource_and_foreign_revocation_is_ignored(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$tokens                       = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$foreign                      = static function ( $url ) {
			return str_replace( '/site-agent/v1/mcp', '/another-site/site-agent/v1/mcp', $url );
		};
		add_filter( 'rest_url', $foreign );
		try {
			$this->assertSame( array(), OAuth::grants( 1 ), 'The admin panel must not list grants from another resource.' );
			$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
			$this->assertSame( 400, $this->rotate( $client, $tokens['refresh_token'] )->get_status() );
			$this->rest( 'POST', '/site-agent/v1/oauth/revoke', array( 'token' => $tokens['refresh_token'] ) );
		} finally {
			remove_filter( 'rest_url', $foreign );
		}
		$this->assertTrue( Permissions::transport( $this->mcp( $tokens['access_token'] ) ), 'A foreign resource cannot revoke the issuing resource grant.' );
	}

	private function rotate( string $client, string $token ): WP_REST_Response {
		return $this->rest(
			'POST',
			'/site-agent/v1/oauth/token',
			array(
				'grant_type'    => 'refresh_token',
				'client_id'     => $client,
				'refresh_token' => $token,
			)
		);
	}

	public function test_replaying_an_older_refresh_ancestor_ends_the_current_family(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$first                        = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$second                       = $this->rotate( $client, $first['refresh_token'] )->get_data();
		$third                        = $this->rotate( $client, $second['refresh_token'] )->get_data();
		$this->assertSame( 400, $this->rotate( $client, $first['refresh_token'] )->get_status() );
		$this->assertSame( array(), OAuth::grants( 1 ) );
		$this->assertFalse( Permissions::transport( $this->mcp( $third['access_token'] ) ) );
	}

	/** Interleave just before the old metadata write or the new grant CAS statement. */
	private function before_grant_write( callable $callback ): callable {
		$done = false;
		$hook = static function ( $value ) use ( &$done, $callback ) {
			$is_metadata = null === $value;
			$is_cas      = is_string( $value ) && preg_match( '/^UPDATE .*site_agent_oauth_grant_/s', $value );
			if ( ! $done && ( $is_metadata || $is_cas ) ) {
				$done = true;
				$callback();
			}
			return $value;
		};
		add_filter( 'update_user_metadata', $hook );
		add_filter( 'query', $hook );
		return $hook;
	}

	public function test_a_stale_last_used_write_cannot_restore_a_revoked_grant(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$tokens                       = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$revoked                      = false;
		$hook                         = $this->before_grant_write(
			function () use ( $tokens, &$revoked ) {
				$this->rest( 'POST', '/site-agent/v1/oauth/revoke', array( 'token' => $tokens['refresh_token'] ) );
				$revoked = array() === OAuth::grants( 1 );
			}
		);
		try {
			Permissions::transport( $this->mcp( $tokens['access_token'] ) );
		} finally {
			remove_filter( 'update_user_metadata', $hook );
			remove_filter( 'query', $hook );
		}
		$this->assertTrue( $revoked, 'The revocation must run between the read and attempted write.' );
		$this->assertSame( array(), OAuth::grants( 1 ) );
		$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
	}

	public function test_a_stale_last_used_write_cannot_restore_tokens_after_a_refresh(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$tokens                       = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$rotated                      = null;
		$hook                         = $this->before_grant_write(
			function () use ( $client, $tokens, &$rotated ) {
				$rotated = $this->rotate( $client, $tokens['refresh_token'] )->get_data();
			}
		);
		try {
			$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
		} finally {
			remove_filter( 'update_user_metadata', $hook );
			remove_filter( 'query', $hook );
		}
		$this->assertIsArray( $rotated );
		$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
		$this->assertTrue( Permissions::transport( $this->mcp( $rotated['access_token'] ) ) );
	}

	public function test_an_inflight_refresh_cannot_restore_a_revoked_grant(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$tokens                       = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$hook                         = $this->before_grant_write(
			function () use ( $tokens ) {
				$this->rest( 'POST', '/site-agent/v1/oauth/revoke', array( 'token' => $tokens['refresh_token'] ) );
			}
		);
		try {
			$this->assertSame( 400, $this->rotate( $client, $tokens['refresh_token'] )->get_status() );
		} finally {
			remove_filter( 'update_user_metadata', $hook );
			remove_filter( 'query', $hook );
		}
		$this->assertSame( array(), OAuth::grants( 1 ) );
		$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
	}

	public function test_concurrent_refresh_replay_ends_the_family_instead_of_losing_an_update(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$tokens                       = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$rotated                      = null;
		$hook                         = $this->before_grant_write(
			function () use ( $client, $tokens, &$rotated ) {
				$rotated = $this->rotate( $client, $tokens['refresh_token'] )->get_data();
			}
		);
		try {
			$this->assertSame( 400, $this->rotate( $client, $tokens['refresh_token'] )->get_status() );
		} finally {
			remove_filter( 'update_user_metadata', $hook );
			remove_filter( 'query', $hook );
		}
		$this->assertIsArray( $rotated );
		$this->assertSame( array(), OAuth::grants( 1 ) );
		$this->assertFalse( Permissions::transport( $this->mcp( $rotated['access_token'] ) ) );
	}

	public function test_legacy_grants_need_local_registration_and_revoked_imports_stay_revoked(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$tokens                       = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$grants                       = OAuth::grants( 1 );
		$id                           = array_key_first( $grants );
		$legacy                       = $grants[ $id ];
		unset( $legacy['resource'], $legacy['blog_id'] );
		delete_option( OAuth::GRANT_PREFIX . '1_' . $id );
		update_user_meta( 1, OAuth::GRANTS, array( $id => $legacy ) );
		$registration = OAuth::client( $client );
		delete_option( OAuth::CLIENTS . $client );
		$this->assertSame( array(), OAuth::grants( 1 ) );
		$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
		$this->assertSame( 400, $this->rotate( $client, $tokens['refresh_token'] )->get_status() );
		$this->rest( 'POST', '/site-agent/v1/oauth/revoke', array( 'token' => $tokens['refresh_token'] ) );
		$this->assertSame( array( $id => $legacy ), get_user_meta( 1, OAuth::GRANTS, true ), 'Another site must not delete the network-global legacy grant.' );
		add_option( OAuth::CLIENTS . $client, $registration, '', false );
		$this->assertTrue( Permissions::transport( $this->mcp( $tokens['access_token'] ) ), 'Existing single-site connections survive with their local registration.' );
		$this->rest( 'POST', '/site-agent/v1/oauth/revoke', array( 'token' => $tokens['refresh_token'] ) );
		$this->assertSame( array(), OAuth::grants( 1 ) );
		$this->assertSame( array( $id => $legacy ), get_user_meta( 1, OAuth::GRANTS, true ) );
		$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ), 'The retained legacy source cannot resurrect a revoked import.' );
	}

	public function test_active_clients_refresh_their_activity_and_are_never_automatically_pruned(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$tokens                       = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$registration                 = OAuth::client( $client );
		$registration['used']         = time() - 100 * DAY_IN_SECONDS;
		update_option( OAuth::CLIENTS . $client, $registration, false );
		$this->assertSame( 200, $this->rotate( $client, $tokens['refresh_token'] )->get_status() );
		$this->assertGreaterThan( time() - 10, OAuth::client( $client )['used'] );
		$tokens               = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$registration['used'] = time() - 100 * DAY_IN_SECONDS;
		update_option( OAuth::CLIENTS . $client, $registration, false );
		$this->assertTrue( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
		$this->assertGreaterThan( time() - 10, OAuth::client( $client )['used'] );
		update_option( OAuth::CLIENTS . $client, $registration, false );
		$prune = new ReflectionMethod( OAuth::class, 'prune_clients' );
		$prune->setAccessible( true );
		$prune->invoke( null, OAuth::clients() );
		$this->assertNotNull( OAuth::client( $client ), 'Previously approved clients need explicit administrator removal, even without a recent timestamp.' );
	}

	/** Run an admin action without exiting the test process after its redirect. */
	private function admin_action( string $method, string $action, array $post ): void {
		$before_post    = $_POST;
		$before_request = $_REQUEST;
		$_POST          = $post;
		$_REQUEST       = array( '_wpnonce' => wp_create_nonce( $action ) );
		$stop           = static function () {
			throw new RuntimeException( 'test admin redirect' );
		};
		add_filter( 'wp_redirect', $stop );
		try {
			OAuth::$method();
		} catch ( RuntimeException $error ) {
			$this->assertSame( 'test admin redirect', $error->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $stop );
			$_POST    = $before_post;
			$_REQUEST = $before_request;
		}
	}

	public function test_registration_exhaustion_has_admin_cleanup_that_keeps_approved_clients(): void {
		$client              = $this->register();
		list( , $challenge ) = $this->verifier();
		$this->code( $client, $challenge );
		for ( $i = 1; $i < OAuth::MAX_CLIENTS; ++$i ) {
			$this->register();
		}
		$this->assertSame( 429, $this->rest( 'POST', '/site-agent/v1/oauth/register', array( 'redirect_uris' => array( 'https://client.example/callback' ) ) )->get_status() );
		wp_set_current_user( 1 );
		$this->admin_action( 'remove_client_action', 'site_agent_oauth_remove_client', array( 'client' => 'unused' ) );
		$this->assertSame( array( $client ), array_keys( OAuth::clients() ), 'A live authorization code protects its approved registration.' );
		$this->assertStringStartsWith( 'sa-', $this->register() );
		$this->admin_action( 'remove_client_action', 'site_agent_oauth_remove_client', array( 'client' => $client ) );
		$this->assertNull( OAuth::client( $client ), 'A specifically selected approved registration can be removed.' );
	}

	public function test_admin_revoke_all_preserves_grants_bound_to_another_resource(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$tokens                       = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$id                           = array_key_first( OAuth::grants( 1 ) );
		$foreign                      = OAuth::grants( 1 )[ $id ];
		$foreign['resource']          = 'https://other.example/wp-json/site-agent/v1/mcp';
		$foreign_id                   = bin2hex( random_bytes( 8 ) );
		$this->store_grant( $foreign_id, $foreign );
		wp_set_current_user( 1 );
		$this->admin_action( 'revoke_action', 'site_agent_oauth_revoke', array( 'grant' => 'all' ) );
		$this->assertSame( array(), OAuth::grants( 1 ) );
		$this->assertSame( $foreign, get_option( OAuth::GRANT_PREFIX . '1_' . $foreign_id ) );
		$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
	}

	public function test_client_cleanup_requires_an_administrator_and_a_valid_nonce(): void {
		$client         = $this->register();
		$before_post    = $_POST;
		$before_request = $_REQUEST;
		$handler        = static function () {
			return static function ( $message, $title, $args ) {
				throw new RuntimeException( 'blocked admin action', (int) ( $args['response'] ?? 500 ) );
			};
		};
		add_filter( 'wp_die_handler', $handler );
		try {
			$_POST    = array(
				'client' => $client,
				'grant'  => 'all',
			);
			$_REQUEST = array( '_wpnonce' => 'invalid-nonce' );
			foreach ( array( 'remove_client_action', 'revoke_action' ) as $method ) {
				foreach ( array( 0, 1 ) as $user ) {
					wp_set_current_user( $user );
					try {
						OAuth::$method();
						$this->fail( 'The action must reject an unauthorized user or invalid nonce.' );
					} catch ( RuntimeException $error ) {
						$this->assertSame( 403, $error->getCode() );
					}
					$this->assertNotNull( OAuth::client( $client ) );
				}
			}
		} finally {
			remove_filter( 'wp_die_handler', $handler );
			$_POST    = $before_post;
			$_REQUEST = $before_request;
		}
	}

	public function test_legacy_refresh_ancestors_remain_detectable_after_migration(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$tokens                       = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$id                           = array_key_first( OAuth::grants( 1 ) );
		$legacy                       = OAuth::grants( 1 )[ $id ];
		unset( $legacy['resource'], $legacy['blog_id'], $legacy['refresh_family'], $legacy['refresh_generation'], $legacy['legacy_refresh_hashes'] );
		delete_option( OAuth::GRANT_PREFIX . '1_' . $id );
		update_user_meta( 1, OAuth::GRANTS, array( $id => $legacy ) );
		$second = $this->rotate( $client, $tokens['refresh_token'] )->get_data();
		$third  = $this->rotate( $client, $second['refresh_token'] )->get_data();
		$this->assertSame( 400, $this->rotate( $client, $tokens['refresh_token'] )->get_status() );
		$this->assertSame( array(), OAuth::grants( 1 ) );
		$this->assertFalse( Permissions::transport( $this->mcp( $third['access_token'] ) ) );
	}

	public function test_refresh_family_storage_is_bounded_and_forged_ancestors_do_not_revoke_it(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$first                        = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$current                      = $first;
		for ( $i = 0; $i < 20; ++$i ) {
			$response = $this->rotate( $client, $current['refresh_token'] );
			$this->assertSame( 200, $response->get_status() );
			$current = $response->get_data();
		}
		$grants = OAuth::grants( 1 );
		$grant  = reset( $grants );
		$this->assertSame( array(), $grant['legacy_refresh_hashes'] );
		$this->assertSame( 20, $grant['refresh_generation'] );
		$forged = substr( $first['refresh_token'], 0, -35 ) . str_repeat( 'x', 35 );
		$this->assertSame( 400, $this->rotate( $client, $forged )->get_status() );
		$this->assertTrue( Permissions::transport( $this->mcp( $current['access_token'] ) ), 'An unauthenticated guessed ancestor cannot revoke a valid family.' );
		$this->assertSame( 400, $this->rotate( $client, $first['refresh_token'] )->get_status() );
		$this->assertSame( array(), OAuth::grants( 1 ) );
	}

	public function test_a_concurrent_legacy_import_cannot_replace_a_revocation_tombstone(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$tokens                       = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$id                           = array_key_first( OAuth::grants( 1 ) );
		$legacy                       = OAuth::grants( 1 )[ $id ];
		unset( $legacy['resource'], $legacy['blog_id'] );
		delete_option( OAuth::GRANT_PREFIX . '1_' . $id );
		update_user_meta( 1, OAuth::GRANTS, array( $id => $legacy ) );
		$interleaved = false;
		$hook        = function ( $query ) use ( $tokens, &$interleaved ) {
			if ( ! $interleaved && 0 === strpos( $query, 'INSERT' ) && false !== strpos( $query, 'site_agent_oauth_grant_' ) ) {
				$interleaved = true;
				$this->rest( 'POST', '/site-agent/v1/oauth/revoke', array( 'token' => $tokens['refresh_token'] ) );
			}
			return $query;
		};
		add_filter( 'query', $hook );
		try {
			$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
		} finally {
			remove_filter( 'query', $hook );
		}
		$this->assertTrue( $interleaved );
		$this->assertSame( array(), OAuth::grants( 1 ) );
		$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
	}

	public function test_client_cleanup_preserves_concurrent_approval_and_retries_explicit_removal(): void {
		$client  = $this->register();
		$changes = 0;
		$hook    = static function ( $query ) use ( $client, &$changes ) {
			if ( $changes < 1 && 0 === strpos( $query, 'DELETE' ) && false !== strpos( $query, 'site_agent_oauth_client_' ) ) {
				++$changes;
				$registration         = OAuth::client( $client );
				$registration['used'] = time() + $changes;
				update_option( OAuth::CLIENTS . $client, $registration, false );
			}
			return $query;
		};
		wp_set_current_user( 1 );
		add_filter( 'query', $hook );
		try {
			$this->admin_action( 'remove_client_action', 'site_agent_oauth_remove_client', array( 'client' => 'unused' ) );
		} finally {
			remove_filter( 'query', $hook );
		}
		$this->assertSame( 1, $changes );
		$this->assertNotNull( OAuth::client( $client ), 'Bulk cleanup must preserve a concurrently approved application.' );
		$registration         = OAuth::client( $client );
		$registration['used'] = time() - DAY_IN_SECONDS;
		update_option( OAuth::CLIENTS . $client, $registration, false );
		$changes = 0;
		add_filter( 'query', $hook );
		try {
			$this->admin_action( 'remove_client_action', 'site_agent_oauth_remove_client', array( 'client' => $client ) );
		} finally {
			remove_filter( 'query', $hook );
		}
		$this->assertSame( 1, $changes );
		$this->assertNull( OAuth::client( $client ), 'Explicit removal must retry when activity changes the original snapshot.' );
	}

	public function test_a_stale_client_cache_cannot_authorize_after_registration_removal(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$tokens                       = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$key                          = OAuth::CLIENTS . $client;
		$registration                 = OAuth::client( $client );
		$remove                       = new ReflectionMethod( OAuth::class, 'compare_swap' );
		$remove->setAccessible( true );
		$this->assertTrue( $remove->invoke( null, $key, $registration, null ) );
		// Model a get_option() call that read before removal and refilled its positive cache afterward.
		wp_cache_set( $key, $registration, 'options' );
		$this->assertSame( $registration, get_option( $key ), 'The stale positive cache must exist for this regression.' );
		$this->assertNull( OAuth::client( $client ) );
		$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
		$this->assertSame( 400, $this->rotate( $client, $tokens['refresh_token'] )->get_status() );
		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	public function test_metadata_is_served_only_when_oauth_is_on(): void {
		$this->config( false );
		$this->assertSame( 404, $this->rest( 'GET', '/site-agent/v1/oauth/protected-resource' )->get_status() );
		$this->assertSame( 404, $this->rest( 'POST', '/site-agent/v1/oauth/register', array( 'redirect_uris' => array( 'https://a.example/cb' ) ) )->get_status() );
		$this->config( true );
		$resource = $this->rest( 'GET', '/site-agent/v1/oauth/protected-resource' )->get_data();
		$this->assertSame( OAuth::resource(), $resource['resource'] );
		$this->assertSame( array( OAuth::issuer() ), $resource['authorization_servers'] );
		$server = $this->rest( 'GET', '/site-agent/v1/oauth/authorization-server' )->get_data();
		$this->assertSame( array( 'S256' ), $server['code_challenge_methods_supported'] );
		$this->assertSame( array( 'none', 'client_secret_post', 'client_secret_basic' ), $server['token_endpoint_auth_methods_supported'] );
		$this->assertSame( $server['token_endpoint_auth_methods_supported'], $server['revocation_endpoint_auth_methods_supported'] );
		$this->assertSame( rest_url( 'site-agent/v1/oauth/register' ), $server['registration_endpoint'] );
		$this->assertSame( OAuth::authorization_endpoint(), $server['authorization_endpoint'] );
		$this->assertContains( 'php_execute', $server['scopes_supported'] );
	}

	public function test_authorization_endpoint_survives_clients_that_append_with_a_question_mark(): void {
		$structure = get_option( 'permalink_structure' );
		update_option( 'permalink_structure', '' );
		$this->assertStringContainsString( 'page=site-agent-authorize', OAuth::authorization_endpoint(), 'Without pretty permalinks the consent screen is advertised directly.' );
		update_option( 'permalink_structure', '/%postname%/' );
		$endpoint = OAuth::authorization_endpoint();
		$expected = rest_url( 'site-agent/v1/oauth/authorize' );
		update_option( 'permalink_structure', $structure );
		$this->assertSame( $expected, $endpoint );
		$this->assertStringNotContainsString( '?', $endpoint );

		$client              = $this->register();
		list( , $challenge ) = $this->verifier();
		$params              = array(
			'response_type'         => 'code',
			'client_id'             => $client,
			'redirect_uri'          => 'https://client.example/callback',
			'state'                 => 'a&b=c',
			'code_challenge'        => $challenge,
			'code_challenge_method' => 'S256',
			'resource'              => OAuth::resource(),
			'scope'                 => 'site-agent content_write',
		);
		$response            = $this->rest( 'GET', '/site-agent/v1/oauth/authorize', $params );
		$this->assertSame( 302, $response->get_status() );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
		$location = $response->get_headers()['Location'];
		$this->assertStringStartsWith( admin_url( 'admin.php?page=site-agent-authorize&' ), $location );
		parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );
		$this->assertSame( array( 'page' => OAuth::PAGE ) + $params, $query );

		// What PHP makes of admin.php?page=site-agent-authorize?response_type=code&client_id=...
		parse_str( 'page=' . OAuth::PAGE . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 ), $malformed );
		$this->assertSame( OAuth::PAGE . '?response_type=code', $malformed['page'] );
		$repaired = OAuth::repaired_params( $malformed );
		$this->assertSame( $params, $repaired );
		wp_set_current_user( 1 );
		$this->assertIsArray( OAuth::authorization_request( $repaired ) );
		parse_str( (string) wp_parse_url( OAuth::consent_url( $repaired ), PHP_URL_QUERY ), $fixed );
		$this->assertSame( array( 'page' => OAuth::PAGE ) + $params, $fixed );
		$this->assertNull( OAuth::repaired_params( array( 'page' => OAuth::PAGE ) + $params ) );
		$this->assertNull( OAuth::repaired_params( array( 'page' => 'site-agent' ) ) );
		$this->assertNull( OAuth::repaired_params( array() ) );
	}

	public function test_well_known_paths_map_to_metadata(): void {
		$resource_path = (string) wp_parse_url( OAuth::resource(), PHP_URL_PATH );
		$issuer_path   = (string) wp_parse_url( OAuth::issuer(), PHP_URL_PATH );
		$this->assertSame( untrailingslashit( home_url( '/' . rest_get_url_prefix() . '/site-agent/v1/oauth' ) ), OAuth::issuer() );
		$this->assertSame( 'resource', OAuth::well_known_document( '/.well-known/oauth-protected-resource' . $resource_path ) );
		$this->assertSame( 'resource', OAuth::well_known_document( '/.well-known/oauth-protected-resource' . $resource_path . '/' ) );
		$this->assertSame( 'server', OAuth::well_known_document( '/.well-known/oauth-authorization-server' . $issuer_path ) );
		$this->assertSame( 'server', OAuth::well_known_document( '/.well-known/openid-configuration' . $issuer_path ) );
		$this->assertSame( 'server', OAuth::well_known_document( $issuer_path . '/.well-known/openid-configuration' ) );
		// The site root's documents may belong to another plugin's OAuth server.
		$this->assertSame( '', OAuth::well_known_document( '/.well-known/oauth-protected-resource' ) );
		$this->assertSame( '', OAuth::well_known_document( '/.well-known/oauth-authorization-server' ) );
		$this->assertSame( '', OAuth::well_known_document( '/.well-known/oauth-authorization-server/' ) );
		$this->assertSame( '', OAuth::well_known_document( '/.well-known/openid-configuration' ) );
		$this->assertSame( '', OAuth::well_known_document( '/.well-known/acme-challenge/x' ) );
	}

	public function test_registration_accepts_only_safe_public_clients(): void {
		foreach ( array( 'https://claude.ai/api/mcp/auth_callback', 'http://127.0.0.1:33418/callback', 'http://localhost/cb', 'cursor://anysphere.cursor-retrieval/oauth/callback' ) as $uri ) {
			$this->assertTrue( OAuth::valid_redirect( $uri ), $uri );
		}
		foreach ( array( 'http://evil.example/cb', 'javascript:alert(1)', 'data:text/html,x', 'https://a.example/cb#frag', 'https://', '' ) as $uri ) {
			$this->assertFalse( OAuth::valid_redirect( $uri ), $uri );
		}
		$this->assertSame( 400, $this->rest( 'POST', '/site-agent/v1/oauth/register', array( 'redirect_uris' => array( 'http://evil.example/cb' ) ) )->get_status() );
		$this->assertSame(
			400,
			$this->rest(
				'POST',
				'/site-agent/v1/oauth/register',
				array(
					'redirect_uris'              => array( 'https://a.example/cb' ),
					'token_endpoint_auth_method' => 'private_key_jwt',
				)
			)->get_status()
		);
		// Optional RFC 7591 metadata is accepted and ignored.
		$public = $this->rest(
			'POST',
			'/site-agent/v1/oauth/register',
			array(
				'redirect_uris'    => array( 'https://a.example/cb' ),
				'client_name'      => 'Cloud client',
				'scope'            => 'site-agent',
				'software_id'      => 'x',
				'software_version' => '1.0',
				'logo_uri'         => 'https://a.example/logo.png',
				'client_uri'       => 'https://a.example',
				'response_types'   => array( 'code' ),
			)
		);
		$this->assertSame( 201, $public->get_status() );
		$this->assertSame( 'none', $public->get_data()['token_endpoint_auth_method'] );
		$this->assertArrayNotHasKey( 'client_secret', $public->get_data() );
		$this->assertStringStartsWith( 'sa-', $this->register() );
	}

	public function test_clients_are_stored_separately_and_stale_ones_are_pruned_at_the_limit(): void {
		$first  = $this->register();
		$second = $this->register();
		$this->assertSame( array( $first, $second ), array_values( array_intersect( array( $first, $second ), array_keys( OAuth::clients() ) ) ) );
		$this->assertIsArray( get_option( OAuth::CLIENTS . $first ) );
		$this->assertNull( OAuth::client( '../' . $first ) );
		$stale            = OAuth::client( $first );
		$stale['created'] = time() - 2 * DAY_IN_SECONDS;
		update_option( OAuth::CLIENTS . $first, $stale, false );
		for ( $i = count( OAuth::clients() ); $i < OAuth::MAX_CLIENTS; $i++ ) {
			add_option(
				OAuth::CLIENTS . 'sa-' . bin2hex( random_bytes( 16 ) ),
				array(
					'client_name'   => 'Filler',
					'redirect_uris' => array( 'https://a.example/cb' ),
					'created'       => time(),
					'used'          => time(),
				),
				'',
				false
			);
		}
		$this->assertStringStartsWith( 'sa-', $this->register(), 'At the limit, a stale unused client is pruned to make room.' );
		$this->assertNull( OAuth::client( $first ) );
		$this->assertNotNull( OAuth::client( $second ) );
		$this->assertSame( 429, $this->rest( 'POST', '/site-agent/v1/oauth/register', array( 'redirect_uris' => array( 'https://client.example/callback' ) ) )->get_status(), 'With no stale clients, registration stops at the limit.' );
	}

	public function test_authorization_requests_need_a_registered_redirect_pkce_and_this_resource(): void {
		$client              = $this->register();
		list( , $challenge ) = $this->verifier();
		$base                = array(
			'client_id'             => $client,
			'redirect_uri'          => 'https://client.example/callback',
			'response_type'         => 'code',
			'code_challenge'        => $challenge,
			'code_challenge_method' => 'S256',
		);
		$this->assertSame( 'invalid_client', OAuth::authorization_request( array( 'client_id' => 'sa-unknown' ) + $base )->get_error_code() );
		$wrong = OAuth::authorization_request( array( 'redirect_uri' => 'https://attacker.example/cb' ) + $base );
		$this->assertSame( 'invalid_redirect_uri', $wrong->get_error_code() );
		$this->assertArrayNotHasKey( 'redirect', (array) $wrong->get_error_data(), 'A mismatched redirect is never used to report errors.' );
		$this->assertSame( 'invalid_request', OAuth::authorization_request( array( 'code_challenge_method' => 'plain' ) + $base )->get_error_code() );
		$this->assertSame( 'invalid_target', OAuth::authorization_request( array( 'resource' => 'https://other.example/mcp' ) + $base )->get_error_code() );
		$this->assertSame( 'invalid_scope', OAuth::authorization_request( array( 'scope' => 'admin' ) + $base )->get_error_code() );
		$this->assertIsArray( OAuth::authorization_request( $base ) );
	}

	public function test_full_flow_scopes_refresh_rotation_and_revocation(): void {
		$this->config(
			true,
			array(
				'php_execute'   => true,
				'content_write' => true,
			)
		);
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$code                         = $this->code( $client, $challenge, array( 'php_execute' ) );

		$this->assertSame( 400, $this->tokens( $client, $code, str_repeat( 'a', 43 ) )->get_status(), 'A wrong verifier is refused.' );
		$code     = $this->code( $client, $challenge, array( 'php_execute' ) );
		$response = $this->tokens( $client, $code, $verifier );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
		$tokens = $response->get_data();
		$this->assertSame( 'Bearer', $tokens['token_type'] );
		$this->assertSame( 'site-agent php_execute', $tokens['scope'] );
		$this->assertSame( 400, $this->tokens( $client, $code, $verifier )->get_status(), 'Codes are single use.' );

		$stored = wp_json_encode( OAuth::grants( 1 ) );
		$this->assertStringNotContainsString( $tokens['access_token'], $stored, 'Only token hashes are stored.' );

		$this->assertTrue( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
		$this->assertSame( 1, get_current_user_id() );
		$this->assertTrue( Permissions::allowed( 'php_execute' ) );
		$this->assertFalse( Permissions::allowed( 'content_write' ), 'Groups the administrator did not approve stay closed.' );
		$this->assertSame( 'OAuth: Test client', Scopes::current_label() );

		$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'], '/wp/v2/users' ) ), 'Tokens only work on the MCP route.' );
		$this->assertSame( 0, get_current_user_id() );

		$refreshed = $this->rest(
			'POST',
			'/site-agent/v1/oauth/token',
			array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => $tokens['refresh_token'],
				'client_id'     => $client,
			)
		)->get_data();
		$this->assertNotSame( $tokens['access_token'], $refreshed['access_token'] );
		$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ), 'The previous access token stops working.' );
		$this->assertTrue( Permissions::transport( $this->mcp( $refreshed['access_token'] ) ) );

		$reuse = $this->rest(
			'POST',
			'/site-agent/v1/oauth/token',
			array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => $tokens['refresh_token'],
				'client_id'     => $client,
			)
		);
		$this->assertSame( 400, $reuse->get_status() );
		$this->assertSame( array(), OAuth::grants( 1 ), 'Reusing a rotated refresh token ends the grant.' );
		$this->assertFalse( Permissions::transport( $this->mcp( $refreshed['access_token'] ) ) );

		$tokens = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$this->assertTrue( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
		$this->assertSame( 200, $this->rest( 'POST', '/site-agent/v1/oauth/revoke', array( 'token' => $tokens['refresh_token'] ) )->get_status() );
		$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ), 'Revocation ends access.' );
	}

	public function test_bearer_tokens_are_refused_when_oauth_is_off_expired_or_mixed_with_url_auth(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$tokens                       = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();

		$this->config( false );
		$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
		$this->assertSame( 'oauth_disabled', Permissions::denial() );
		$this->config( true );

		$mixed = $this->mcp( $tokens['access_token'] );
		$mixed->set_query_params( array( 'auth' => base64_encode( 'admin:x' ) ) );
		$this->assertFalse( Permissions::transport( $mixed ) );

		$grants                          = OAuth::grants( 1 );
		$id                              = array_key_first( $grants );
		$grants[ $id ]['access_expires'] = time() - 1;
		$this->store_grant( $id, $grants[ $id ] );
		$this->assertFalse( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
		$this->assertSame( 'invalid_token', Permissions::denial() );
		$this->assertFalse( Permissions::transport( $this->mcp( 'sa_1_0123456789abcdef_' . str_repeat( 'x', 43 ) ) ) );
	}

	public function test_a_demoted_approver_cannot_use_or_redeem_grants(): void {
		$editor                       = wp_insert_user(
			array(
				'user_login' => 'oauth-editor-' . wp_rand(),
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			)
		);
		$this->users[]                = $editor;
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		wp_set_current_user( $editor );
		$request = OAuth::authorization_request(
			array(
				'client_id'             => $client,
				'redirect_uri'          => 'https://client.example/callback',
				'response_type'         => 'code',
				'code_challenge'        => $challenge,
				'code_challenge_method' => 'S256',
			)
		);
		$code    = OAuth::issue_code( $request, array() );
		wp_set_current_user( 0 );
		( new WP_User( $editor ) )->set_role( 'editor' );
		$this->assertSame( 400, $this->tokens( $client, $code, $verifier )->get_status() );
	}

	public function test_oauth_is_on_by_default_and_connections_report_their_method(): void {
		$this->assertTrue( Config::defaults()['oauth'] );
		update_option( Config::OPTION, array( 'enabled' => true ), false );
		$this->assertTrue( Config::get()['oauth'], 'A site that never chose gets OAuth on.' );
		update_option(
			Config::OPTION,
			array(
				'enabled' => true,
				'oauth'   => false,
			),
			false
		);
		$this->assertFalse( Config::get()['oauth'], 'An explicit choice to turn it off is kept.' );
		$this->config( true );

		wp_set_current_user( 1 );
		$this->assertSame( array( 'method' => 'session' ), Scopes::connection() );
		$GLOBALS['wp_rest_application_password_uuid'] = wp_generate_uuid4();
		$password                                     = Scopes::connection();
		$this->assertSame( 'application_password', $password['method'] );
		$this->assertStringContainsString( 'OAuth', $password['warning'] );
		$GLOBALS['wp_rest_application_password_uuid'] = null;

		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$tokens                       = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();
		$this->assertTrue( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
		$this->assertSame(
			array(
				'method' => 'oauth',
				'client' => 'Test client',
			),
			Scopes::connection()
		);
		$context = SiteAgent\Content::context();
		$this->assertSame( 'oauth', $context['connection']['method'] );
		$this->assertTrue( rest_validate_value_from_schema( $context, SiteAgent\Abilities::definitions()['site-context']['output'], 'output' ) );
	}

	public function test_unauthenticated_mcp_responses_point_to_oauth_discovery(): void {
		Permissions::denied( 'unauthenticated' );
		$response = Url_Auth::response( new WP_REST_Response( array(), 401 ), null, new WP_REST_Request( 'POST', '/site-agent/v1/mcp' ) );
		$this->assertSame( 'Bearer realm="site-agent", resource_metadata="' . OAuth::resource_metadata_url() . '", scope="site-agent"', $response->get_headers()['WWW-Authenticate'] );
		Permissions::denied( 'invalid_token' );
		$response = Url_Auth::response( new WP_REST_Response( array(), 401 ), null, new WP_REST_Request( 'POST', '/site-agent/v1/mcp' ) );
		$this->assertStringEndsWith( ', error="invalid_token"', $response->get_headers()['WWW-Authenticate'] );

		global $wp_rewrite;
		$structure = get_option( 'permalink_structure' );
		$wp_rewrite->set_permalink_structure( '/%postname%/' );
		$pretty = OAuth::resource_metadata_url();
		$path   = (string) wp_parse_url( OAuth::resource(), PHP_URL_PATH );
		$served = OAuth::well_known_document( (string) wp_parse_url( $pretty, PHP_URL_PATH ) );
		$wp_rewrite->set_permalink_structure( '/index.php/%postname%/' );
		$this->assertSame( rest_url( 'site-agent/v1/oauth/protected-resource' ), OAuth::resource_metadata_url(), 'With /index.php/ permalinks the server never routes /.well-known to WordPress.' );
		$wp_rewrite->set_permalink_structure( '' );
		$plain = OAuth::resource_metadata_url();
		$rest  = rest_url( 'site-agent/v1/oauth/protected-resource' );
		$wp_rewrite->set_permalink_structure( $structure );
		$this->assertStringEndsWith( '/.well-known/oauth-protected-resource' . $path, $pretty, 'With pretty permalinks the RFC 9728 well-known URL is advertised.' );
		$this->assertSame( 'resource', $served, 'The advertised URL is one Site Agent serves.' );
		$this->assertSame( $rest, $plain, 'Without them, the REST copy is advertised.' );
		$this->config( false );
		$response = Url_Auth::response( new WP_REST_Response( array(), 401 ), null, new WP_REST_Request( 'POST', '/site-agent/v1/mcp' ) );
		$this->assertArrayNotHasKey( 'WWW-Authenticate', $response->get_headers() );
	}

	/** Register a confidential client and return its ID and secret. */
	private function register_confidential( string $method ): array {
		$response = $this->rest(
			'POST',
			'/site-agent/v1/oauth/register',
			array(
				'redirect_uris'              => array( 'https://client.example/callback' ),
				'client_name'                => 'Cloud client',
				'token_endpoint_auth_method' => $method,
			)
		);
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$data = $response->get_data();
		$this->assertSame( $method, $data['token_endpoint_auth_method'] );
		$this->assertSame( 0, $data['client_secret_expires_at'] );
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]{43}$/', $data['client_secret'] );
		$stored = OAuth::client( $data['client_id'] );
		$this->assertStringNotContainsString( $data['client_secret'], maybe_serialize( $stored ), 'Only a keyed hash of the secret is stored.' );
		return array( $data['client_id'], $data['client_secret'] );
	}

	private function exchange( string $code, string $verifier, array $params = array(), array $headers = array() ): WP_REST_Response {
		return $this->rest(
			'POST',
			'/site-agent/v1/oauth/token',
			$params + array(
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'redirect_uri'  => 'https://client.example/callback',
				'code_verifier' => $verifier,
			),
			$headers
		);
	}

	public function test_confidential_clients_authenticate_with_their_secret_and_still_need_pkce(): void {
		list( $client, $secret )      = $this->register_confidential( 'client_secret_post' );
		list( $verifier, $challenge ) = $this->verifier();

		$missing = $this->exchange( $this->code( $client, $challenge ), $verifier, array( 'client_id' => $client ) );
		$this->assertSame( 401, $missing->get_status() );
		$this->assertSame( 'invalid_client', $missing->get_data()['error'] );
		$wrong = $this->exchange(
			$this->code( $client, $challenge ),
			$verifier,
			array(
				'client_id'     => $client,
				'client_secret' => 'wrong',
			)
		);
		$this->assertSame( 401, $wrong->get_status() );
		$this->assertArrayNotHasKey( 'WWW-Authenticate', $wrong->get_headers(), 'Only Basic failures challenge for Basic.' );
		$this->assertSame(
			400,
			$this->exchange(
				$this->code( $client, $challenge ),
				'x' . $verifier,
				array(
					'client_id'     => $client,
					'client_secret' => $secret,
				)
			)->get_status(),
			'A secret never replaces PKCE.'
		);

		$tokens = $this->exchange(
			$this->code( $client, $challenge ),
			$verifier,
			array(
				'client_id'     => $client,
				'client_secret' => $secret,
			)
		);
		$this->assertSame( 200, $tokens->get_status(), wp_json_encode( $tokens->get_data() ) );
		$tokens = $tokens->get_data();
		$this->assertTrue( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );

		$refresh = array(
			'grant_type'    => 'refresh_token',
			'refresh_token' => $tokens['refresh_token'],
			'client_id'     => $client,
		);
		$this->assertSame( 401, $this->rest( 'POST', '/site-agent/v1/oauth/token', $refresh )->get_status() );
		$rotated = $this->rest( 'POST', '/site-agent/v1/oauth/token', $refresh + array( 'client_secret' => $secret ) );
		$this->assertSame( 200, $rotated->get_status() );

		$revoke = array( 'token' => $rotated->get_data()['refresh_token'] );
		$this->assertSame( 401, $this->rest( 'POST', '/site-agent/v1/oauth/revoke', $revoke + array( 'client_id' => $client ) )->get_status() );
		$this->assertSame(
			200,
			$this->rest(
				'POST',
				'/site-agent/v1/oauth/revoke',
				$revoke + array(
					'client_id'     => $client,
					'client_secret' => $secret,
				)
			)->get_status()
		);
		$this->assertSame( array(), OAuth::grants( 1 ) );
	}

	public function test_client_secret_basic_works_and_bad_basic_credentials_are_challenged(): void {
		list( $client, $secret )      = $this->register_confidential( 'client_secret_basic' );
		list( $verifier, $challenge ) = $this->verifier();
		$basic                        = static function ( string $id, string $password ): array {
			return array( 'Authorization' => 'Basic ' . base64_encode( rawurlencode( $id ) . ':' . rawurlencode( $password ) ) );
		};

		$bad = $this->exchange( $this->code( $client, $challenge ), $verifier, array(), $basic( $client, 'wrong' ) );
		$this->assertSame( 401, $bad->get_status() );
		$this->assertSame( 'Basic realm="site-agent"', $bad->get_headers()['WWW-Authenticate'] );
		$this->assertSame( 401, $this->exchange( $this->code( $client, $challenge ), $verifier, array( 'client_secret' => $secret ), $basic( $client, $secret ) )->get_status(), 'One authentication method per request.' );
		$this->assertSame( 401, $this->exchange( $this->code( $client, $challenge ), $verifier, array( 'client_id' => $this->register() ), $basic( $client, $secret ) )->get_status(), 'Body and header must name the same client.' );

		$tokens = $this->exchange( $this->code( $client, $challenge ), $verifier, array(), $basic( $client, $secret ) );
		$this->assertSame( 200, $tokens->get_status(), wp_json_encode( $tokens->get_data() ) );

		// Server-level Basic authentication in front of WordPress is not a client credential.
		$public                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$this->assertSame( 200, $this->exchange( $this->code( $public, $challenge ), $verifier, array( 'client_id' => $public ), $basic( 'staging', 'password' ) )->get_status() );
	}

	public function test_public_clients_present_no_secret_and_revoke_only_their_own_tokens(): void {
		$client                       = $this->register();
		list( $verifier, $challenge ) = $this->verifier();
		$this->assertSame(
			401,
			$this->exchange(
				$this->code( $client, $challenge ),
				$verifier,
				array(
					'client_id'     => $client,
					'client_secret' => 'invented',
				)
			)->get_status()
		);
		$this->assertSame(
			401,
			$this->exchange(
				$this->code( $client, $challenge ),
				$verifier,
				array(
					'client_id'     => 'sa-' . str_repeat( '0', 32 ),
					'client_secret' => 'x',
				)
			)->get_status(),
			'An unknown client with a secret fails client authentication.'
		);
		$tokens = $this->tokens( $client, $this->code( $client, $challenge ), $verifier )->get_data();

		$this->assertSame(
			200,
			$this->rest(
				'POST',
				'/site-agent/v1/oauth/revoke',
				array(
					'token'     => $tokens['access_token'],
					'client_id' => $this->register(),
				)
			)->get_status()
		);
		$this->assertCount( 1, OAuth::grants( 1 ), 'Another client cannot revoke this grant.' );
		$this->assertSame( 200, $this->rest( 'POST', '/site-agent/v1/oauth/revoke', array( 'token' => $tokens['access_token'] ) )->get_status() );
		$this->assertSame( array(), OAuth::grants( 1 ), 'The token holder can still revoke without naming a client.' );
	}

	public function test_mcp_routes_allow_and_expose_the_transport_headers_to_browsers(): void {
		$own   = new WP_REST_Request( 'OPTIONS', '/site-agent/v1/mcp' );
		$other = new WP_REST_Request( 'OPTIONS', '/wp/v2/posts' );
		$this->assertContains( 'MCP-Protocol-Version', apply_filters( 'rest_allowed_cors_headers', array( 'Authorization' ), $own ) );
		$this->assertContains( 'Mcp-Session-Id', apply_filters( 'rest_allowed_cors_headers', array( 'Authorization' ), $own ) );
		$this->assertContains( 'WWW-Authenticate', apply_filters( 'rest_exposed_cors_headers', array( 'Link' ), $own ) );
		$this->assertContains( 'Mcp-Session-Id', apply_filters( 'rest_exposed_cors_headers', array( 'Link' ), $own ) );
		$this->assertSame( array( 'Authorization' ), apply_filters( 'rest_allowed_cors_headers', array( 'Authorization' ), $other ) );
		$this->assertSame( array( 'Link' ), apply_filters( 'rest_exposed_cors_headers', array( 'Link' ), $other ) );
	}

	public function test_basic_credentials_at_the_token_endpoint_are_never_an_application_password_login(): void {
		global $wp;
		$before                       = $wp->query_vars['rest_route'] ?? null;
		$wp->query_vars['rest_route'] = '/site-agent/v1/oauth/token';
		$token                        = apply_filters( 'application_password_is_api_request', true );
		$wp->query_vars['rest_route'] = '/site-agent/v1/mcp';
		$mcp                          = apply_filters( 'application_password_is_api_request', true );
		$wp->query_vars['rest_route'] = $before;
		$this->assertFalse( $token );
		$this->assertTrue( $mcp );
	}

	public function test_the_root_resource_document_is_answered_only_when_unclaimed(): void {
		$structure = get_option( 'permalink_structure' );
		update_option( 'permalink_structure', '/%postname%/' );
		$empty          = new WP_Query();
		$empty->posts   = array();
		$claimed        = new WP_Query();
		$claimed->posts = array( get_post( 1 ) ?? new WP_Post( (object) array( 'ID' => 1 ) ) );
		$this->assertTrue( OAuth::serves_root( '/.well-known/oauth-protected-resource', $empty ) );
		$this->assertTrue( OAuth::serves_root( '/.well-known/oauth-protected-resource/', $empty ) );
		$this->assertFalse( OAuth::serves_root( '/.well-known/oauth-protected-resource', $claimed ), 'Another plugin\'s route found content: not Site Agent\'s to answer.' );
		$this->assertFalse( OAuth::serves_root( '/.well-known/oauth-authorization-server', $empty ), 'The root issuer is never Site Agent\'s.' );
		$this->assertFalse( OAuth::serves_root( '/.well-known/oauth-protected-resource', null ) );
		$this->config( false );
		$this->assertFalse( OAuth::serves_root( '/.well-known/oauth-protected-resource', $empty ) );
		$this->config( true );
		update_option( 'permalink_structure', '' );
		$this->assertFalse( OAuth::serves_root( '/.well-known/oauth-protected-resource', $empty ) );
		update_option( 'permalink_structure', $structure );
		$this->assertSame( 'preempted', OAuth::root_resource( 'preempted', $empty ) );
	}

	public function test_the_rank_math_mcp_server_switch_turns_off_its_bundled_oauth_server(): void {
		$this->assertFalse( Config::defaults()['rank_math_mcp_off'], 'Other plugins are left alone unless an administrator chooses.' );
		$this->assertTrue( apply_filters( 'wpmedia_mcp_oauth_server_enabled', true ) );
		$this->config( true, array( 'rank_math_mcp_off' => true ) );
		$this->assertFalse( apply_filters( 'wpmedia_mcp_oauth_server_enabled', true ) );
		$this->config(
			false,
			array(
				'enabled'           => false,
				'rank_math_mcp_off' => true,
			)
		);
		$this->assertFalse( apply_filters( 'wpmedia_mcp_oauth_server_enabled', true ), 'The choice holds while Site Agent access is off.' );

		$this->assertTrue( Config::sanitize( array( 'rank_math_mcp_off' => '1' ) )['rank_math_mcp_off'] );
		$this->assertFalse( Config::sanitize( array() )['rank_math_mcp_off'] );
	}

	public function test_changing_the_rank_math_switch_rebuilds_rewrite_rules(): void {
		$deleted = 0;
		$spy     = static function ( $option ) use ( &$deleted ) {
			$deleted += 'rewrite_rules' === $option ? 1 : 0;
		};
		$rules   = get_option( 'rewrite_rules' );
		$present = static function () {
			// delete_option() reports only a row that exists, so write a fresh one past any stale cache.
			wp_cache_delete( 'rewrite_rules', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			update_option( 'rewrite_rules', array( 'site-agent-test-' . wp_generate_password( 8, false ) => 'index.php' ) );
		};
		add_action( 'delete_option', $spy );
		$present();
		OAuth::settings_changed(
			array( 'rank_math_mcp_off' => false ),
			array(
				'rank_math_mcp_off' => false,
				'bricks'            => true,
			)
		);
		$this->assertSame( 0, $deleted, 'Other setting changes keep the rules.' );
		$present();
		OAuth::settings_changed( array( 'rank_math_mcp_off' => false ), array( 'rank_math_mcp_off' => true ) );
		$this->assertSame( 1, $deleted );
		$present();
		$this->config( true, array( 'rank_math_mcp_off' => true ) );
		$present();
		$this->config( true, array( 'rank_math_mcp_off' => false ) );
		remove_action( 'delete_option', $spy );
		update_option( 'rewrite_rules', $rules );
		$this->assertSame( 3, $deleted, 'Saving the settings option triggers the rebuild each time the choice changes.' );
	}

	public function test_connections_that_cannot_run_code_lose_unfiltered_html(): void {
		$this->config(
			true,
			array(
				'content_write' => true,
				'php_execute'   => false,
				'file_write'    => false,
				'cli_execute'   => false,
			)
		);
		wp_set_current_user( 1 );
		$this->assertTrue( current_user_can( 'unfiltered_html' ) );
		$this->assertTrue( Permissions::transport( new WP_REST_Request( 'POST', '/site-agent/v1/mcp' ) ) );
		$this->assertFalse( current_user_can( 'unfiltered_html' ), 'Content tools never save raw scripts when code is off.' );
		$this->assertArrayNotHasKey( 'html', get_allowed_mime_types(), 'Nor upload HTML.' );
		$post = wp_insert_post(
			array(
				'post_title'   => 'Audit',
				'post_content' => '<p>ok</p><script>alert(1)</script>',
				'post_status'  => 'draft',
			)
		);
		$this->assertStringNotContainsString( '<script>', get_post_field( 'post_content', $post ) );
		wp_delete_post( $post, true );

		if ( SiteAgent\Config::group_available( 'php_execute' ) ) {
			// A connection that may run code anyway keeps unfiltered HTML.
			$this->config(
				true,
				array(
					'content_write' => true,
					'php_execute'   => true,
				)
			);
			$this->assertTrue( Permissions::transport( new WP_REST_Request( 'POST', '/site-agent/v1/mcp' ) ) );
			$this->assertTrue( current_user_can( 'unfiltered_html' ) );

			// An OAuth grant without code groups is restricted even when the site allows PHP.
			wp_set_current_user( 0 );
			$client                       = $this->register();
			list( $verifier, $challenge ) = $this->verifier();
			$tokens                       = $this->tokens( $client, $this->code( $client, $challenge, array( 'content_write' ) ), $verifier )->get_data();
			$this->assertTrue( Permissions::transport( $this->mcp( $tokens['access_token'] ) ) );
			$this->assertFalse( current_user_can( 'unfiltered_html' ) );
		}
		Permissions::reset_markup();
		wp_set_current_user( 0 );
	}

	public function test_a_client_secret_in_the_url_is_never_accepted(): void {
		list( $client, $secret )      = $this->register_confidential( 'client_secret_post' );
		list( $verifier, $challenge ) = $this->verifier();
		$request                      = new WP_REST_Request( 'POST', '/site-agent/v1/oauth/token' );
		$request->set_body_params(
			array(
				'grant_type'    => 'authorization_code',
				'code'          => $this->code( $client, $challenge ),
				'client_id'     => $client,
				'redirect_uri'  => 'https://client.example/callback',
				'code_verifier' => $verifier,
			)
		);
		$request->set_query_params( array( 'client_secret' => $secret ) );
		$this->assertSame( 401, rest_do_request( $request )->get_status() );
	}
}
