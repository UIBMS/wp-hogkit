<?php
/**
 * Dedicated manager-only connection form and allowlisted feedback.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Admin;

use WPHogKit\Core\Connection\Connection;
use WPHogKit\Core\Connection\Profile;
use WPHogKit\Core\Connection\Result;
use WPHogKit\Core\Security\PermissionPolicy;
use WPHogKit\Core\Storage\Settings;

final class ConnectionController {
	public const ACTION = 'wphogkit_connection';

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	public function handle(): void {
		PostRequest::guard( PermissionPolicy::can_manage_settings(), self::ACTION );
		if ( ! Settings::is_ready() ) {
			wp_die( esc_html__( 'WP HogKit local settings are unavailable.', 'wp-hogkit' ), '', array( 'response' => 503 ) );
		}
		$operation = PostRequest::field( 'operation' );
		$service   = new Connection();
		switch ( $operation ) {
			case 'connect':
				if ( ! is_ssl() ) {
					wp_die( esc_html__( 'HTTPS is required to submit a PostHog API key.', 'wp-hogkit' ), '', array( 'response' => 400 ) );
				}
				try {
					$profile = new Profile( PostRequest::field( 'region' ), PostRequest::field( 'project_id' ), PostRequest::field( 'api_key' ) );
					$result  = $service->connect( $profile );
				} catch ( \InvalidArgumentException $error ) {
					$result = Result::Invalid;
				}
				break;
			case 'test':
				$result = $service->test();
				break;
			case 'disconnect':
				$result = $service->disconnect();
				break;
			default:
				wp_die( esc_html__( 'Invalid connection operation.', 'wp-hogkit' ), '', array( 'response' => 400 ) );
				return;
		}
		// Redirect only fixed codes and a user/session-bound nonce, never credential
		// material or remote output. Retest feedback is not a permanent status.
		wp_safe_redirect(
			add_query_arg(
				array(
					'connection_result' => $result->value,
					'connection_notice' => wp_create_nonce( self::ACTION . '_' . $result->value ),
				),
				Navigation::url( 'settings' )
			),
			303
		);
		exit;
	}

	public static function notice(): ?string {
		// Read-only, authenticated feedback. Verify the signed code before use.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verification follows.
		$code = isset( $_GET['connection_result'] ) && is_string( $_GET['connection_result'] ) ? sanitize_text_field( wp_unslash( $_GET['connection_result'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verification follows.
		$nonce  = isset( $_GET['connection_notice'] ) && is_string( $_GET['connection_notice'] ) ? sanitize_text_field( wp_unslash( $_GET['connection_notice'] ) ) : '';
		$result = Result::tryFrom( $code );
		return null !== $result && wp_verify_nonce( $nonce, self::ACTION . '_' . $result->value ) ? $result->value : null;
	}
}
