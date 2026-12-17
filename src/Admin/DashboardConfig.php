<?php
/**
 * Explicit allowlisted browser configuration; no storage or private data
 * outside a permitted settings workspace.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Admin;

use WPHogKit\Core\Connection\Connection;
use WPHogKit\Analytics\TrackingPreferences;
use WPHogKit\Analytics\LiveReport;
use WPHogKit\Core\Storage\ModuleSettings;
use WPHogKit\Core\Module\Catalog;
use WPHogKit\Core\Module\ModuleManager;
use WPHogKit\Core\Security\PermissionPolicy;
use WPHogKit\Core\Storage\Preferences;
use WPHogKit\Core\Storage\SettingsSnapshot;

final class DashboardConfig {
	/** @return array<string,mixed> */
	public static function build( SettingsSnapshot $settings, string $requested_view ): array {
		if ( ! PermissionPolicy::can_view_dashboard() ) {
			throw new \RuntimeException( 'dashboard_not_authorized' );
		}
		$view       = Navigation::resolve( $requested_view );
		$connection = new Connection();
		try {
			$intent                  = ModuleSettings::read();
			$module_settings_available = true;
		} catch ( \Throwable $error ) {
			$intent                    = array();
			$module_settings_available = false;
		}
		$connection_state = $connection->summary()['state'] ?? 'unconfigured';
		$connected        = 'saved' === $connection_state;
		$manager    = new ModuleManager( Catalog::registry(), $intent, $connected ? array( 'web-analytics' ) : array() );
		$manager->boot_admin();
		$config = array(
			'contract'      => 1,
			'version'       => WPHOGKIT_VERSION,
			'view'          => $view,
			'appearance'    => Preferences::appearance( get_current_user_id() ),
			'links'         => Navigation::links(),
			'productGroups' => Catalog::groups(),
			'products'      => $manager->products(),
			'enabledCount'  => $manager->enabled_count(),
			'moduleSettingsAvailable' => $module_settings_available,
		);
		if ( PermissionPolicy::can_edit_appearance() ) {
			$config['appearanceAction'] = array(
				'url'   => admin_url( 'admin-post.php' ),
				'nonce' => wp_create_nonce( AppearanceController::ACTION ),
			);
		}
		if ( 'products' === $view && PermissionPolicy::can_manage_settings() && $module_settings_available ) {
			$config['moduleAction'] = array(
				'url'   => admin_url( 'admin-post.php' ),
				'nonce' => wp_create_nonce( ModuleController::ACTION ),
			);
		}
		if ( 'analytics' === $view && PermissionPolicy::can_manage_settings() ) {
			$details = $connection->summary( true );
			$config['analytics'] = array(
				'trackingReady' => $details['trackingReady'] ?? false,
				'liveEnabled' => LiveReport::enabled( $details ),
				'region' => $details['region'] ?? null,
				'projectId' => $details['projectId'] ?? null,
				'enabled'                => isset( $intent['web-analytics'] ),
				'moduleSettingsAvailable' => $module_settings_available,
				'connectionState'        => $connection_state,
				'action'                 => admin_url( 'admin-ajax.php' ),
				'nonce'                  => wp_create_nonce( AnalyticsController::ACTION ),
			);
		}
		if ( 'settings' === $view && PermissionPolicy::can_manage_settings() ) {
			$config['storage']          = $settings->storage();
			$config['connection']       = $connection->summary( true );
			$config['tracking']         = array(
				'enabled' => isset( $intent['web-analytics'] ),
				'ready'   => ( $config['connection']['trackingReady'] ?? false ),
			);
			$config['connectionAction'] = array(
				'url'    => admin_url( 'admin-post.php' ),
				'nonce'  => wp_create_nonce( ConnectionController::ACTION ),
				'secure' => is_ssl(),
			);
			$config['connectionNotice'] = ConnectionController::notice();
			try {
				$config['trackingPreferences'] = TrackingPreferences::read();
				$config['trackingAction'] = array(
					'url' => admin_url( 'admin-post.php' ),
					'nonce' => wp_create_nonce( TrackingController::ACTION ),
				);
			} catch ( \Throwable $error ) {
				// Unknown option format: don't offer a destructive replacement.
			}
		} elseif ( ( 'overview' === $view && PermissionPolicy::can_manage_settings() ) || ( 'diagnostics' === $view && PermissionPolicy::can_view_diagnostics() ) ) {
			$config['connection'] = $connection->summary();
			if ( 'overview' === $view && PermissionPolicy::can_manage_settings() ) {
				$config['tracking'] = array(
					'enabled' => isset( $intent['web-analytics'] ),
					'ready'   => ( $connection->summary( true )['trackingReady'] ?? false ),
				);
			}
		}
		return $config;
	}
}
