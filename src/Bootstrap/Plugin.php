<?php
/**
 * Admin-only composition root.
 *
 * @package WPHogKit
 */

namespace WPHogKit\Bootstrap;

use WPHogKit\Admin\AdminPage;
use WPHogKit\Core\Storage\Settings;

defined( 'ABSPATH' ) || exit;

final class Plugin {
	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted || ! is_admin() || is_multisite() ) {
			return;
		}
		self::$booted = true;
		if ( ! Settings::is_ready() ) {
			add_action( 'admin_notices', array( self::class, 'schema_notice' ) );
			return;
		}
		( new AdminPage() )->register();
	}

	public static function schema_notice(): void {
		if ( current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'WP HogKit local foundation is unavailable. Deactivate and reactivate the plugin if this is a fresh installation; otherwise review the stored schema before changing data.', 'wp-hogkit' ) . '</p></div>';
		}
	}
}
