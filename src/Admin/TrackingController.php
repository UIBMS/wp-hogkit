<?php
/**
 * Explicit administrator-only tracking preference updates.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Admin;

use WPHogKit\Analytics\TrackingPreferences;
use WPHogKit\Core\Security\PermissionPolicy;
use WPHogKit\Core\Storage\Settings;

final class TrackingController {
	public const ACTION = 'wphogkit_tracking_preferences';

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	public function handle(): void {
		PostRequest::guard( PermissionPolicy::can_manage_settings(), self::ACTION );
		try {
			$saved = Settings::is_ready() && TrackingPreferences::save( PostRequest::field( 'audience' ), PostRequest::field( 'storage' ), PostRequest::field( 'profiles' ) );
		} catch ( \Throwable $error ) {
			$saved = false;
		}
		if ( ! $saved ) {
			wp_die( esc_html__( 'Tracking preferences could not be saved.', 'wp-hogkit' ), '', array( 'response' => 400 ) );
		}
		wp_safe_redirect( Navigation::url( 'settings' ), 303 );
		exit;
	}
}
