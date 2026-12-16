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
		PostRequest::guard( PermissionPolicy::can_edit_appearance(), self::ACTION );
		if ( ! Settings::is_ready() ) {
			wp_die( esc_html__( 'WP HogKit local settings are unavailable.', 'wp-hogkit' ), '', array( 'response' => 503 ) );
		}
		$appearance = PostRequest::field( 'appearance' );
		if ( ! in_array( $appearance, Preferences::THEMES, true ) ) {
			wp_die( esc_html__( 'Invalid appearance selection.', 'wp-hogkit' ), '', array( 'response' => 400 ) );
		}
		if ( ! Preferences::save_appearance( get_current_user_id(), $appearance ) ) {
			wp_die( esc_html__( 'WP HogKit could not save the selected appearance.', 'wp-hogkit' ), '', array( 'response' => 500 ) );
		}
		$view = sanitize_key( PostRequest::field( 'return_view' ) );
		wp_safe_redirect( Navigation::url( $view ) );
		exit;
	}
}
