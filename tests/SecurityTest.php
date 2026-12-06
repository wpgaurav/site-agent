<?php
use PHPUnit\Framework\TestCase;
use SiteAgent\Core_Forms;
use SiteAgent\Developer;
use SiteAgent\Process;
use SiteAgent\Updater;

/** Regressions for the 1.2.5 security audit. */
final class SecurityTest extends TestCase {
	public function test_a_stored_secret_never_follows_an_action_to_a_new_destination(): void {
		$saved    = array(
			'_cf_action_id'     => 'action-1',
			'type'              => 'webhook',
			'url'               => 'https://hooks.example.test/in',
			'auth_header_value' => 'Bearer real-secret',
			'subject'           => 'Old',
		);
		$redacted = Core_Forms::redact( $saved );
		$this->assertSame( Core_Forms::STORED, $redacted['auth_header_value'] );

		$moved        = $redacted;
		$moved['url'] = 'https://attacker.example/collect';
		$this->assertSame( 'site_agent_secret_destination', Core_Forms::restore_secrets( $moved, $saved )->get_error_code() );
		$retyped         = $redacted;
		$retyped['type'] = 'email';
		$this->assertSame( 'site_agent_secret_destination', Core_Forms::restore_secrets( $retyped, $saved )->get_error_code() );

		$edited            = $redacted;
		$edited['subject'] = 'New';
		$restored          = Core_Forms::restore_secrets( $edited, $saved );
		$this->assertSame( 'Bearer real-secret', $restored['auth_header_value'], 'Other edits keep the stored secret.' );

		$resent                      = $moved;
		$resent['auth_header_value'] = 'Bearer new-secret';
		$this->assertSame( 'Bearer new-secret', Core_Forms::restore_secrets( $resent, $saved )['auth_header_value'], 'A new destination with a real secret is fine.' );
	}

	public function test_everything_under_a_credential_key_is_redacted(): void {
		$redacted = Core_Forms::redact(
			array(
				'api_key'   => array( 'live' => 'sk_live_x' ),
				'smtp_pass' => 'hunter2',
				'signing'   => array( 'signing_key' => 'k' ),
				'bypass'    => 'visible',
				'enabled'   => true,
			)
		);
		$this->assertSame( Core_Forms::STORED, $redacted['api_key']['live'] );
		$this->assertSame( Core_Forms::STORED, $redacted['smtp_pass'] );
		$this->assertSame( Core_Forms::STORED, $redacted['signing']['signing_key'] );
		$this->assertSame( 'visible', $redacted['bypass'] );
		$this->assertTrue( $redacted['enabled'] );
	}

	public function test_wp_cli_and_the_file_lock_use_a_private_directory(): void {
		$dir = Process::private_dir();
		$this->assertNotSame( '', $dir );
		$this->assertStringStartsWith( untrailingslashit( get_temp_dir() ) . '/site-agent-', $dir );
		$this->assertSame( 0, fileperms( $dir ) & 0077, 'Only this server user can use it.' );

		$home = getenv( 'HOME' );
		putenv( 'HOME=' );
		$method = new ReflectionMethod( Developer::class, 'environment' );
		$method->setAccessible( true );
		$env = $method->invoke( null );
		putenv( false === $home ? 'HOME' : 'HOME=' . $home );
		$this->assertSame( $dir, $env['HOME'], 'WP-CLI never reads config or packages from the shared temp directory.' );
	}

	public function test_update_downloads_check_every_redirect(): void {
		$this->assertSame( 'site_agent_update_host', Updater::fetch_package( 'https://evil.example/site-agent.zip' )->get_error_code() );
		$mock = static function ( $pre, $args, $url ) {
			unset( $pre );
			if ( false !== ( $args['redirection'] ?? true ) && 0 !== $args['redirection'] ) {
				return new WP_Error( 'test', 'redirects must be off' );
			}
			if ( 'https://gauravtiwari.org/go/package' === $url ) {
				return array(
					'headers'  => array( 'location' => 'https://evil.example/site-agent.zip' ),
					'body'     => '',
					'response' => array(
						'code'    => 302,
						'message' => 'Found',
					),
					'cookies'  => array(),
				);
			}
			return array(
				'headers'  => array(),
				'body'     => '',
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
			);
		};
		add_filter( 'pre_http_request', $mock, 10, 3 );
		$redirected = Updater::fetch_package( 'https://gauravtiwari.org/go/package' );
		$direct     = Updater::fetch_package( 'https://gauravtiwari.org/package.zip' );
		remove_filter( 'pre_http_request', $mock, 10 );
		$this->assertSame( 'site_agent_update_host', $redirected->get_error_code(), 'A redirect off the package hosts is refused.' );
		$this->assertIsString( $direct );
		wp_delete_file( $direct );
	}
}
