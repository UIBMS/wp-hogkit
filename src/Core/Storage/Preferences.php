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
		return self::save_values( $user_id, array( 'appearance' => $appearance ) );
	}

	/** Personal report defaults, independent of collection settings. */
	public const HEATMAP_DEFAULTS = array(
		'aggregation' => 'total_count',
		'accuracy' => 90,
		'palette' => 'default',
		'fixedMode' => 'fixed',
		'excludeTest' => false,
	);

	/** @param array<string,mixed> $values */
	public static function valid_heatmaps( array $values ): bool {
		return in_array( $values['aggregation'] ?? null, array( 'total_count', 'unique_visitors' ), true )
			&& is_int( $values['accuracy'] ?? null ) && $values['accuracy'] >= 10 && $values['accuracy'] <= 100 && 0 === $values['accuracy'] % 5
			&& in_array( $values['palette'] ?? null, array( 'default', 'red', 'green', 'blue' ), true )
			&& in_array( $values['fixedMode'] ?? null, array( 'fixed', 'relative', 'hidden' ), true )
			&& is_bool( $values['excludeTest'] ?? null );
	}

	/** @return array<string,mixed> */
	public static function heatmaps( int $user_id ): array {
		$prefs = get_user_meta( $user_id, self::meta_key(), true );
		$values = is_array( $prefs ) ? ( $prefs['heatmaps'] ?? null ) : null;
		return is_array( $values ) && self::valid_heatmaps( $values ) ? array_intersect_key( $values, self::HEATMAP_DEFAULTS ) : self::HEATMAP_DEFAULTS;
	}

	/** @param array<string,mixed> $values */
	public static function save_heatmaps( int $user_id, array $values ): bool {
		return self::valid_heatmaps( $values ) && self::save_values( $user_id, array( 'heatmaps' => array_intersect_key( $values, self::HEATMAP_DEFAULTS ) ) );
	}

	/** @return array{landing:string,last:string,hidden:list<string>} */
	public static function dashboard( int $user_id ): array {
		$prefs = get_user_meta( $user_id, self::meta_key(), true );
		$prefs = is_array( $prefs ) ? $prefs : array();
		$landing = $prefs['landing'] ?? 'auto';
		$last = $prefs['last_workspace'] ?? '';
		$hidden = $prefs['hidden_widgets'] ?? array();
		return array(
			'landing' => is_string( $landing ) && self::valid_view( $landing ) ? $landing : 'auto',
			'last' => is_string( $last ) && self::valid_view( $last ) ? $last : '',
			'hidden' => is_array( $hidden ) && array_is_list( $hidden ) && count( $hidden ) <= 128 ? array_values( array_filter( $hidden, self::valid_widget( ... ) ) ) : array(),
		);
	}

	private static function valid_widget( mixed $id ): bool {
		return is_string( $id ) && 1 === preg_match( '/\A[a-z0-9-]{1,80}:[a-z0-9-]{1,80}\z/D', $id );
	}

	private static function valid_view( string $view ): bool {
		return 1 === preg_match( '/\A[a-z][a-z0-9-]{0,79}\z/D', $view );
	}

	/** @param array<string,mixed> $values */
	private static function save_values( int $user_id, array $values ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}
		// If another admin request updated this user's preferences, merge once more
		// against the new value rather than overwriting its unrelated fields.
		for ( $attempt = 0; $attempt < 2; ++$attempt ) {
			$previous = get_user_meta( $user_id, self::meta_key(), true );
			$prefs = is_array( $previous ) ? $previous : array();
			$next = array_replace( $prefs, $values );
			if ( $next === $prefs ) {
				return true;
			}
			update_user_meta( $user_id, self::meta_key(), $next, $previous );
			$saved = get_user_meta( $user_id, self::meta_key(), true );
			if ( is_array( $saved ) && array_replace( $saved, $values ) === $saved ) {
				return true;
			}
			if ( $saved === $previous ) {
				return false;
			}
		}
		return false;
	}

	public static function remember( int $user_id, string $view ): bool {
		return self::valid_view( $view ) && self::save_values( $user_id, array( 'last_workspace' => $view ) );
	}

	/** @param list<string> $hidden */
	public static function save_dashboard( int $user_id, string $landing, array $hidden ): bool {
		return self::valid_view( $landing ) && array_is_list( $hidden ) && count( $hidden ) <= 128 && count( array_filter( $hidden, self::valid_widget( ... ) ) ) === count( $hidden ) && self::save_values( $user_id, array( 'landing' => $landing, 'hidden_widgets' => array_values( array_unique( $hidden ) ) ) );
	}
}
