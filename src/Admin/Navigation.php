<?php
/**
 * Allowed dashboard destinations, shared by rendering and form redirects.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Admin;

use WPHogKit\Core\Security\PermissionPolicy;

final class Navigation {
	/** @return list<string> */
	public static function views(): array {
		if ( ! PermissionPolicy::can_view_dashboard() ) {
			return array();
		}
		$views = array( 'overview', 'products' );
		if ( PermissionPolicy::can_manage_settings() ) {
			$views[] = 'analytics';
			$views[] = 'heatmaps';
			$views[] = 'settings';
		}
		if ( PermissionPolicy::can_view_diagnostics() ) {
			$views[] = 'diagnostics';
		}
		return $views;
	}

	public static function resolve( string $view ): string {
		return in_array( $view, self::views(), true ) ? $view : 'overview';
	}

	public static function url( string $view ): string {
		return add_query_arg(
			array(
				'page' => 'wp-hogkit',
				'view' => self::resolve( $view ),
			),
			admin_url( 'admin.php' )
		);
	}

	/** @return array<string,string> */
	public static function links(): array {
		$links = array();
		foreach ( self::views() as $view ) {
			$links[ $view ] = esc_url_raw( self::url( $view ) );
		}
		return $links;
	}
}
