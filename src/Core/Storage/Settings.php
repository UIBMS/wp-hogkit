<?php
/**
 * Minimal versioned site settings, no secrets or initialized product modules.
 *
 * @package WPHogKit
 */

namespace WPHogKit\Core\Storage;

defined( 'ABSPATH' ) || exit;

final class Settings {
	public const SCHEMA_VERSION = 1;
	public const SCHEMA_OPTION  = 'wphogkit_schema_version';
	public const OPTION         = 'wphogkit_settings';

	public static function defaults(): array {
		return array(
			'storage' => array(
				'cache_bytes'       => 2000000,
				'diagnostics_bytes' => 1000000,
				'history_bytes'     => 50000000,
				'history_enabled'   => false,
				'history_retention' => 'forever',
				'history_on_full'   => 'stop',
				'history_sync'      => 'manual-and-scheduled',
				'scheduled_sync'    => false,
			),
			'collection_enabled' => false,
			'modules'            => array(),
		);
	}

	/**
	 * Schema 1 supports only empty module intent. Do not accept modified flags
	 * until the first product introduces a validated atomic state writer.
	 */
	public static function module_intent(): array {
		$data = get_option( self::OPTION, false );
		if ( ! self::is_ready() || self::defaults() !== $data ) {
			throw new \RuntimeException( 'invalid_module_settings' );
		}
		return $data['modules'];
	}

	public static function is_ready(): bool {
		$schema = get_option( self::SCHEMA_OPTION, false );
		return ( (string) self::SCHEMA_VERSION === $schema || self::SCHEMA_VERSION === $schema )
			&& self::defaults() === get_option( self::OPTION, false );
	}
}
