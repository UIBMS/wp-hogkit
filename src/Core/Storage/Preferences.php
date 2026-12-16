<?php
/**
 * Site-scoped per-user preferences.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Storage;

final class Preferences {
	public const THEMES = array( 'auto', 'light', 'dark' );

	public static function meta_key(): string {
		return Identifiers::preference_key();
	}

	public static function appearance( int $user_id ): string {
		$prefs = get_user_meta( $user_id, self::meta_key(), true );
		$value = is_array( $prefs ) ? ( $prefs['appearance'] ?? null ) : null;
		return in_array( $value, self::THEMES, true ) ? $value : 'auto';
	}

	public static function save_appearance( int $user_id, string $appearance ): bool {
		if ( $user_id <= 0 || ! in_array( $appearance, self::THEMES, true ) ) {
			return false;
		}
		$prefs = get_user_meta( $user_id, self::meta_key(), true );
		$prefs = is_array( $prefs ) ? $prefs : array();
		if ( isset( $prefs['appearance'] ) && $appearance === $prefs['appearance'] ) {
			return true;
		}
		$prefs['appearance'] = $appearance;
		$result              = update_user_meta( $user_id, self::meta_key(), $prefs );
		$saved               = get_user_meta( $user_id, self::meta_key(), true );
		return false !== $result || ( is_array( $saved ) && ( $saved['appearance'] ?? null ) === $appearance );
	}
}
