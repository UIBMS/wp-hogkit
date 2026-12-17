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
	/** @return array{manager:ModuleManager,intent:array<string,bool>,available:bool} */
	public static function build( string $connection_state ): array {
		try {
			$intent = ModuleSettings::read();
			$available = true;
		} catch ( \Throwable $error ) {
			$intent = array();
			$available = false;
		}
		$manager = new ModuleManager( Catalog::registry(), $intent, 'saved' === $connection_state ? array( 'web-analytics', 'heatmaps' ) : array() );
		$manager->boot_admin();
		return array( 'manager' => $manager, 'intent' => $intent, 'available' => $available );
	}

	public static function manager(): ModuleManager {
		return self::build( ( new Connection() )->summary()['state'] )['manager'];
	}

	private static function route( string $workspace ): string {
		return 'web-analytics' === $workspace ? 'analytics' : $workspace;
	}

	/** @return array<string,string> Registered, accessible product workspaces keyed by route. */
	public static function workspaces( ModuleManager $manager ): array {
		$active = array();
		foreach ( $manager->workspaces() as $workspace ) {
			$view = self::route( $workspace['id'] );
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
			$view = self::route( $widget['workspace'] );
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
