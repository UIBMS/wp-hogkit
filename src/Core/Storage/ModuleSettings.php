<?php
/**
 * Small, allowlisted product intent record kept separate from foundation settings.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Core\Storage;

final class ModuleSettings {
	/** @return array<string,true> */
	public static function read(): array {
		$value = get_option( Identifiers::MODULES_OPTION, array() );
		if ( ! is_array( $value ) || array_diff_key( $value, array( 'web-analytics' => true ) ) || ( array_key_exists( 'web-analytics', $value ) && true !== $value['web-analytics'] ) ) {
			throw new \RuntimeException( 'invalid_module_settings' );
		}
		return $value;
	}

	public static function set_web_analytics( bool $enabled ): bool {
		$current = self::read();
		$next    = $enabled ? array( 'web-analytics' => true ) : array();
		if ( $current === $next ) {
			return true;
		}
		// update_option() inserts when the option is absent and keeps it non-autoloaded.
		update_option( Identifiers::MODULES_OPTION, $next, false );
		return self::read() === $next;
	}
}
