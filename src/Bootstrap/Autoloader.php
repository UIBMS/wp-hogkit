<?php
/**
 * Dependency-free PSR-4-compatible loader.
 *
 * No vendor dependencies in the foundation. The same declare(strict_types=1);

namespace mapping is
 * declared in composer.json for tools and later dependency management.
 *
 * @package WPHogKit
 */

namespace WPHogKit\Bootstrap;

final class Autoloader {
	private static bool $registered = false;

	public static function register(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;
		spl_autoload_register( array( self::class, 'load' ) );
	}

	public static function load( string $class_name ): void {
		$prefix = 'WPHogKit\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D', $relative ) ) {
			return;
		}
		$file = dirname( __DIR__ ) . '/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
