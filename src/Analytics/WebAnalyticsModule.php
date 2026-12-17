<?php
/**
 * Read-only web analytics workspace registration.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Analytics;

use WPHogKit\Core\Module\ModuleAdminRegistry;
use WPHogKit\Core\Module\ModuleInterface;

final class WebAnalyticsModule implements ModuleInterface {
	public function register_admin( ModuleAdminRegistry $registry ): void {
		$registry->add_workspace( 'web-analytics', __( 'Web Analytics', 'wp-hogkit' ) );
		$registry->add_widget( 'traffic', __( 'Web Analytics', 'wp-hogkit' ), 'web-analytics', 'analytics-summary' );
	}
}
