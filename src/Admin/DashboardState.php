<?php
/** Local module state shared by menu resolution and dashboard preferences. @package WPHogKit */
declare(strict_types=1);

namespace WPHogKit\Admin;

use WPHogKit\Core\Connection\Connection;
use WPHogKit\Core\Module\Catalog;
use WPHogKit\Core\Module\ModuleManager;
use WPHogKit\Core\Security\PermissionPolicy;
use WPHogKit\Core\Storage\ModuleSettings;

final class DashboardState {
	public static function manager(): ModuleManager {
		try {
			$intent = ModuleSettings::read();
		} catch ( \Throwable $error ) {
			$intent = array();
		}
		$connected = 'saved' === ( ( new Connection() )->summary()['state'] ?? '' );
		$manager = new ModuleManager( Catalog::registry(), $intent, $connected ? array( 'web-analytics' ) : array() );
		$manager->boot_admin();
		return $manager;
	}

	/** @return array<string,string> Registered, accessible product workspaces keyed by route. */
	public static function workspaces( ModuleManager $manager ): array {
		$routes = array( 'web-analytics' => 'analytics' );
		$active = array();
		foreach ( $manager->workspaces() as $workspace ) {
			$view = $routes[ $workspace['id'] ] ?? $workspace['id'];
			if ( in_array( $view, Navigation::views(), true ) && ! in_array( $view, array( 'overview', 'products', 'settings', 'diagnostics' ), true ) ) {
				$active[ $view ] = $workspace['label'];
			}
		}
		return $active;
	}

	/** @return list<array<string,string>> */
	public static function widgets( ModuleManager $manager ): array {
		if ( ! PermissionPolicy::can_manage_settings() ) {
			return array();
		}
		$active = self::workspaces( $manager );
		$widgets = array();
		foreach ( $manager->widgets() as $widget ) {
			$view = 'web-analytics' === $widget['workspace'] ? 'analytics' : $widget['workspace'];
			if ( isset( $active[ $view ] ) ) {
				$widget['view'] = $view;
				$widgets[] = $widget;
			}
		}
		return $widgets;
	}

	/** @param array{landing:string,last:string,hidden:list<string>} $preferences */
	public static function landing( ModuleManager $manager, string $connection_state, array $preferences ): string {
		if ( ! PermissionPolicy::can_manage_settings() ) {
			return 'overview';
		}
		if ( 'saved' !== $connection_state ) {
			return 'settings';
		}
		$active = self::workspaces( $manager );
		if ( ! $active ) {
			return 'settings';
		}
		if ( 'overview' === $preferences['landing'] || isset( $active[ $preferences['landing'] ] ) ) {
			return $preferences['landing'];
		}
		if ( isset( $active[ $preferences['last'] ] ) ) {
			return $preferences['last'];
		}
		return 1 === count( $active ) ? (string) array_key_first( $active ) : 'overview';
	}
}
