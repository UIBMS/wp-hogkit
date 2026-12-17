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
			( new FrontendTracking() )->register();
			return;
		}
		( new AnalyticsController() )->register();
		( new DashboardPreferencesController() )->register();
		if ( wp_doing_ajax() || self::$booted ) {
			return;
		}
		self::$booted = true;
		( new AdminPage() )->register();
		( new AppearanceController() )->register();
		( new ConnectionController() )->register();
		( new ModuleController() )->register();
		( new TrackingController() )->register();
	}
}
