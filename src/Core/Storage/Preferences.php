<?php
/**
 * Site-scoped per-user preferences.
 *
 * @package WPHogKit
 */

namespace WPHogKit\Core\Storage;

defined( 'ABSPATH' ) || exit;

final class Preferences {
	public const THEMES = array( 'auto', 'light', 'dark' );

	public static function meta_key(): string {
		return 'wphogkit_preferences_' . (int) get_current_network_id() . '_' . (int) get_current_blog_id();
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
		return false !== update_user_meta( $user_id, self::meta_key(), $prefs );
	}
}
