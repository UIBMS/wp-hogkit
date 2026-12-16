<?php
/**
 * Admin-only composition root. No storage reads on unrelated admin/AJAX.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Bootstrap;

use WPHogKit\Admin\AdminPage;
use WPHogKit\Admin\AppearanceController;
use WPHogKit\Admin\ConnectionController;

final class Plugin {
	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted || ! is_admin() || is_multisite() || wp_doing_ajax() ) {
			return;
		}
		self::$booted = true;
		( new AdminPage() )->register();
		( new AppearanceController() )->register();
		( new ConnectionController() )->register();
	}
}
