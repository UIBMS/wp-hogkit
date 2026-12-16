<?php
/**
 * Authenticated own-user preference action. No settings privileges required.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Admin;

use WPHogKit\Core\Security\PermissionPolicy;
use WPHogKit\Core\Storage\Preferences;
use WPHogKit\Core\Storage\Settings;

final class AppearanceController {
	public const ACTION = 'wphogkit_save_appearance';

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'save' ) );
	}

	public function save(): void {
		if ( ! PermissionPolicy::can_edit_appearance() ) {
			wp_die( esc_html__( 'You do not have permission to change this preference.', 'wp-hogkit' ), '', array( 'response' => 403 ) );
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'This action requires a POST request.', 'wp-hogkit' ), '', array( 'response' => 405 ) );
		}
		// Read and verify the nonce from the POST body, never from a query string.
		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			wp_die( esc_html__( 'The security token is invalid or expired.', 'wp-hogkit' ), '', array( 'response' => 403 ) );
		}
		if ( ! Settings::is_ready() ) {
			wp_die( esc_html__( 'WP HogKit local settings are unavailable.', 'wp-hogkit' ), '', array( 'response' => 503 ) );
		}
		// Exact allowlist below; normalizing a malformed enum into an allowed one is not desired.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$appearance = isset( $_POST['appearance'] ) && is_string( $_POST['appearance'] ) ? wp_unslash( $_POST['appearance'] ) : '';
		if ( ! in_array( $appearance, Preferences::THEMES, true ) ) {
			wp_die( esc_html__( 'Invalid appearance selection.', 'wp-hogkit' ), '', array( 'response' => 400 ) );
		}
		if ( ! Preferences::save_appearance( get_current_user_id(), $appearance ) ) {
			wp_die( esc_html__( 'WP HogKit could not save the selected appearance.', 'wp-hogkit' ), '', array( 'response' => 500 ) );
		}
		$view = isset( $_POST['return_view'] ) && is_string( $_POST['return_view'] ) ? sanitize_key( wp_unslash( $_POST['return_view'] ) ) : '';
		wp_safe_redirect( Navigation::url( $view ) );
		exit;
	}
}
