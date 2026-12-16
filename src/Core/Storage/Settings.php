<?php
/**
 * Versioned validation and read-only normalized settings.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Storage;

final class Settings {
	/** @return array{storage:array<string,mixed>,collection_enabled:false,modules:array<string,true>} */
	public static function defaults(): array {
		return ( new SettingsSnapshot( 2000000, 1000000, 50000000 ) )->to_array();
	}

	/**
	 * Normalize known fields without writing. Missing known fields use safe
	 * defaults, but malformed values and unknown fields are never overwritten.
	 * Collection, history, schedules and modules must remain inactive until
	 * their own reviewed lifecycle and authorization controllers exist.
	 */
	public static function validate( mixed $data ): SettingsSnapshot {
		if ( ! is_array( $data ) || ! isset( $data['storage'] ) || ! is_array( $data['storage'] ) ) {
			throw new \InvalidArgumentException( 'invalid_settings_record' );
		}
		$defaults = self::defaults();
		if ( array_diff_key( $data, $defaults ) || array_diff_key( $data['storage'], $defaults['storage'] ) ) {
			throw new \InvalidArgumentException( 'unknown_settings_field' );
		}
		$record  = array_replace( $defaults, $data );
		$storage = array_replace( $defaults['storage'], $data['storage'] );
		if ( false !== $record['collection_enabled'] || array() !== $record['modules'] ) {
			throw new \InvalidArgumentException( 'inactive_foundation_required' );
		}
		foreach ( array( 'history_enabled', 'history_retention', 'history_on_full', 'history_sync', 'scheduled_sync' ) as $key ) {
			if ( $storage[ $key ] !== $defaults['storage'][ $key ] ) {
				throw new \InvalidArgumentException( 'unsupported_storage_policy' );
			}
		}
		foreach ( array( 'cache_bytes', 'diagnostics_bytes', 'history_bytes' ) as $key ) {
			if ( ! is_int( $storage[ $key ] ) ) {
				throw new \InvalidArgumentException( 'invalid_storage_limit' );
			}
		}
		return new SettingsSnapshot( $storage['cache_bytes'], $storage['diagnostics_bytes'], $storage['history_bytes'] );
	}

	/** Read once; never repair or migrate during a read. */
	public static function read(): SettingsSnapshot {
		if ( ! Identifiers::current_schema( get_option( Identifiers::SCHEMA_OPTION, null ) ) ) {
			throw new \RuntimeException( 'unsupported_local_schema' );
		}
		return self::validate( get_option( Identifiers::SETTINGS_OPTION, null ) );
	}

	public static function is_ready(): bool {
		try {
			self::read();
			return true;
		} catch ( \InvalidArgumentException | \RuntimeException $error ) {
			return false;
		}
	}
}
