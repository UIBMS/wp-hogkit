<?php
/**
 * Admin-only composition root. No storage reads on unrelated admin/AJAX.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Bootstrap;

use WPHogKit\Admin\AdminPage;
use WPHogKit\Admin\DashboardPreferencesController;
use WPHogKit\Admin\AppearanceController;
use WPHogKit\Admin\HeatmapPreferencesController;
use WPHogKit\Admin\AnalyticsController;
use WPHogKit\Admin\ConnectionController;
use WPHogKit\Admin\ModuleController;
use WPHogKit\Admin\TrackingController;
use WPHogKit\Analytics\FrontendTracking;

final class Plugin {
	private static bool $booted = false;

	public static function boot(): void {
		if ( is_multisite() ) {
			return;
		}
		if ( ! is_admin() ) {
			// A manager-only passive preview must not inject HogKit tracking or the admin bar.
			$preview = isset( $_GET['wphogkit_heatmap_preview'] ) && is_string( $_GET['wphogkit_heatmap_preview'] ) ? sanitize_text_field( wp_unslash( $_GET['wphogkit_heatmap_preview'] ) ) : '';
			if ( '' !== $preview && \WPHogKit\Core\Security\PermissionPolicy::can_manage_settings() && wp_verify_nonce( $preview, 'wphogkit_heatmap_preview' ) ) {
				add_filter( 'show_admin_bar', '__return_false' );
				add_action( 'send_headers', static function (): void { nocache_headers(); } );
				return;
			}
			( new FrontendTracking() )->register();
			return;
		}
		( new \WPHogKit\Heatmaps\HeatmapController() )->register();
		( new AnalyticsController() )->register();
		( new DashboardPreferencesController() )->register();
		if ( wp_doing_ajax() || self::$booted ) {
			return;
		}
		self::$booted = true;
		( new AdminPage() )->register();
		( new AppearanceController() )->register();
		( new HeatmapPreferencesController() )->register();
		( new ConnectionController() )->register();
		( new ModuleController() )->register();
		( new TrackingController() )->register();
	}
}
