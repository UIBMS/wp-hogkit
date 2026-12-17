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
use WPHogKit\Heatmaps\HeatmapsModule;
use WPHogKit\Analytics\AdvancedAnalyticsReport;
use WPHogKit\Analytics\LiveReport;
use WPHogKit\Core\Module\Catalog;
use WPHogKit\Core\Security\PermissionPolicy;
use WPHogKit\Core\Storage\Preferences;
use WPHogKit\Core\Storage\SettingsSnapshot;

final class DashboardConfig {
	/** @return array<string,mixed> */
	public static function build( SettingsSnapshot $settings, string $requested_view ): array {
		if ( ! PermissionPolicy::can_view_dashboard() ) {
			throw new \RuntimeException( 'dashboard_not_authorized' );
		}
		
		// Read the vault once. Detailed metadata is used only in authorized views.
		$details = ( new Connection() )->summary( PermissionPolicy::can_manage_settings() );
		$connection_state = $details['state'];
		$state = DashboardState::build( $connection_state );
		$manager = $state['manager'];
		$intent = $state['intent'];
		$module_settings_available = $state['available'];
		$prefs = Preferences::dashboard( get_current_user_id() );
		$view = '' === $requested_view ? DashboardState::landing( $manager, $connection_state, $prefs ) : Navigation::resolve( $requested_view );
		$active = DashboardState::workspaces( $manager );
		$widgets = DashboardState::widgets( $manager );
		$config = array(
			'contract'      => 1,
			'version'       => WPHOGKIT_VERSION,
			'view'          => $view,
			'appearance'    => Preferences::appearance( get_current_user_id() ),
			'links'         => Navigation::links(),
			'activeWorkspaces' => $active,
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
		if ( in_array( $view, array( 'analytics', 'overview' ), true ) && PermissionPolicy::can_manage_settings() ) {
			$config['analytics'] = array(
				'trackingReady' => $details['trackingReady'] ?? false,
				'liveEnabled' => LiveReport::enabled( $details ),
				'advancedEnabled' => AdvancedAnalyticsReport::enabled( $details ),
				'region' => $details['region'] ?? null,
				'projectId' => $details['projectId'] ?? null,
				'worldMapUrl' => add_query_arg( 'ver', WPHOGKIT_VERSION, plugins_url( 'assets/admin/world-countries.json', WPHOGKIT_FILE ) ),
				'enabled'                => isset( $intent['web-analytics'] ),
				'moduleSettingsAvailable' => $module_settings_available,
				'connectionState'        => $connection_state,
				'action'                 => admin_url( 'admin-ajax.php' ),
				'nonce'                  => wp_create_nonce( AnalyticsController::ACTION ),
			);
		}
		if ( in_array( $view, array( 'heatmaps', 'settings' ), true ) && PermissionPolicy::can_manage_settings() ) {
			$config['heatmapPreferences'] = Preferences::heatmaps( get_current_user_id() );
		}
		if ( 'heatmaps' === $view && PermissionPolicy::can_manage_settings() ) {
			$config['heatmaps'] = HeatmapsModule::configuration( $details, $intent, $module_settings_available );
		}
		if ( 'overview' === $view || 'settings' === $view ) {
			$config['widgets'] = array_map( static function ( array $widget ) use ( $prefs ): array {
				$widget['visible'] = ! in_array( $widget['id'], $prefs['hidden'], true );
				$widget['field'] = 'widget_' . hash( 'sha256', $widget['id'] );
				return $widget;
			}, $widgets );
		}
		if ( isset( $active[ $view ] ) && $prefs['last'] !== $view ) {
			$config['rememberAction'] = array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( DashboardPreferencesController::REMEMBER ) );
		}
		if ( 'settings' === $view && PermissionPolicy::can_manage_settings() ) {
			$config['heatmapPreferenceAction'] = array( 'url' => admin_url( 'admin-post.php' ), 'nonce' => wp_create_nonce( HeatmapPreferencesController::ACTION ) );
			$config['dashboardPreferences'] = array( 'landing' => $prefs['landing'], 'url' => admin_url( 'admin-post.php' ), 'nonce' => wp_create_nonce( DashboardPreferencesController::ACTION ) );
			$config['storage']          = $settings->storage();
			$config['connection']       = $details;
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
			$config['connection'] = array( 'state' => $connection_state );
			if ( 'overview' === $view && PermissionPolicy::can_manage_settings() ) {
				$config['tracking'] = array(
					'enabled' => isset( $intent['web-analytics'] ),
					'ready'   => $details['trackingReady'] ?? false,
				);
			}
		}
		return $config;
	}
}
