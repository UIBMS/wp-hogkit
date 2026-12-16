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
		$intent     = ModuleSettings::read();
		$connected  = 'saved' === ( $connection->summary()['state'] ?? '' );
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
		);
		if ( PermissionPolicy::can_edit_appearance() ) {
			$config['appearanceAction'] = array(
				'url'   => admin_url( 'admin-post.php' ),
				'nonce' => wp_create_nonce( AppearanceController::ACTION ),
			);
		}
		if ( 'products' === $view && PermissionPolicy::can_manage_settings() ) {
			$config['moduleAction'] = array(
				'url'   => admin_url( 'admin-post.php' ),
				'nonce' => wp_create_nonce( ModuleController::ACTION ),
			);
		}
		if ( 'analytics' === $view && PermissionPolicy::can_manage_settings() ) {
			$config['analytics'] = array(
				'enabled'         => isset( $intent['web-analytics'] ),
				'connectionState' => $connected ? 'saved' : 'unconfigured',
				'action'          => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( AnalyticsController::ACTION ),
			);
		}
		if ( 'settings' === $view && PermissionPolicy::can_manage_settings() ) {
			$config['storage']          = $settings->storage();
			$config['connection']       = $connection->summary( true );
			$config['connectionAction'] = array(
				'url'    => admin_url( 'admin-post.php' ),
				'nonce'  => wp_create_nonce( ConnectionController::ACTION ),
				'secure' => is_ssl(),
			);
			$config['connectionNotice'] = ConnectionController::notice();
		} elseif ( ( 'overview' === $view && PermissionPolicy::can_manage_settings() ) || ( 'diagnostics' === $view && PermissionPolicy::can_view_diagnostics() ) ) {
			$config['connection'] = $connection->summary();
		}
		return $config;
	}
}
