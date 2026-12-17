<?php
/**
 * Optional site-level collection controls; existing installations retain SDK defaults.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Analytics;

use WPHogKit\Core\Storage\Identifiers;

final class TrackingPreferences {
	public const AUDIENCES = array( 'all', 'exclude_admins', 'exclude_logged_in' );
	public const STORAGE = array( 'default', 'localStorage', 'memory', 'cookieless' );
	public const PROFILES = array( 'default', 'never' );

	/** @return array{version:int,audience:string,storage:string,profiles:string} */
	public static function read(): array {
		$value = get_option( Identifiers::TRACKING_PREFERENCES_OPTION, null );
		if ( null === $value ) {
			return array( 'version' => 1, 'audience' => 'all', 'storage' => 'default', 'profiles' => 'default' );
		}
		if ( ! self::valid( $value ) ) {
			throw new \RuntimeException( 'invalid_tracking_preferences' );
		}
		return $value;
	}

	public static function save( string $audience, string $storage, string $profiles ): bool {
		self::read(); // Preserve unknown versions.
		$value = array( 'version' => 1, 'audience' => $audience, 'storage' => $storage, 'profiles' => $profiles );
		if ( ! self::valid( $value ) ) {
			return false;
		}
		update_option( Identifiers::TRACKING_PREFERENCES_OPTION, $value, false );
		return self::read() === $value;
	}

	public static function valid( mixed $value ): bool {
		return is_array( $value ) && 4 === count( $value ) && 1 === ( $value['version'] ?? null )
			&& in_array( $value['audience'] ?? null, self::AUDIENCES, true )
			&& in_array( $value['storage'] ?? null, self::STORAGE, true )
			&& in_array( $value['profiles'] ?? null, self::PROFILES, true );
	}

	/** @param array{version:int,audience:string,storage:string,profiles:string} $preferences */
	public static function allowed( array $preferences ): bool {
		if ( 'exclude_logged_in' === $preferences['audience'] && is_user_logged_in() ) {
			return false;
		}
		if ( 'exclude_admins' === $preferences['audience'] && current_user_can( 'manage_options' ) ) {
			return false;
		}
		// Consent integrations can suppress the SDK entirely. Never force opt-in.
		return true === apply_filters( 'wphogkit_allow_tracking', true );
	}

	/** @param array{version:int,audience:string,storage:string,profiles:string} $preferences @return array<string,string> */
	public static function sdk_options( array $preferences ): array {
		$options = array();
		if ( 'cookieless' === $preferences['storage'] ) {
			$options['cookieless_mode'] = 'always';
			$options['person_profiles'] = 'never';
		} elseif ( 'default' !== $preferences['storage'] ) {
			$options['persistence'] = $preferences['storage'];
		}
		if ( 'never' === $preferences['profiles'] ) {
			$options['person_profiles'] = 'never';
		}
		return $options;
	}
}
