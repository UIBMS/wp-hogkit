<?php
/**
 * Bounded, expiring cache for aggregate analytics only.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Analytics;

use WPHogKit\Core\Storage\Identifiers;

final class AnalyticsCache {
	public const TTL = 300;
	private const VERSION = 1;

	public static function key( string $region, string $project_id, int $days ): string {
		return hash( 'sha256', implode( '|', array( 'web-analytics-digest-v2', $region, $project_id, $days ) ) );
	}

	/** @return array<string,mixed>|null */
	public static function get( string $key, int $limit ): ?array {
		if ( $limit < 1 ) {
			return null;
		}
		$cache = get_option( Identifiers::CACHE_OPTION, null );
		if ( ! self::valid( $cache ) ) {
			return null;
		}
		if ( strlen( serialize( $cache ) ) > $limit ) {
			// A reduced live setting takes effect immediately, even for an older cache.
			delete_option( Identifiers::CACHE_OPTION );
			return null;
		}
		$entry = $cache['entries'][ $key ] ?? null;
		return is_array( $entry ) && isset( $entry['expires'], $entry['data'] ) && is_int( $entry['expires'] ) && $entry['expires'] > time() && is_array( $entry['data'] ) ? $entry['data'] : null;
	}

	/** Full cache never exceeds the approved storage limit; overflow skips caching. */
	public static function put( string $key, array $data, int $limit ): bool {
		if ( $limit < 1 ) {
			return false;
		}
		$cache = get_option( Identifiers::CACHE_OPTION, null );
		if ( null === $cache ) {
			add_option( Identifiers::CACHE_OPTION, array( 'version' => self::VERSION, 'entries' => array() ), '', false );
			$cache = get_option( Identifiers::CACHE_OPTION, null );
		}
		if ( ! self::valid( $cache ) ) {
			return false;
		}
		$now = time();
		foreach ( $cache['entries'] as $entry_key => $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['expires'] ) || ! is_int( $entry['expires'] ) || $entry['expires'] <= $now ) {
				unset( $cache['entries'][ $entry_key ] );
			}
		}
		$cache['entries'][ $key ] = array( 'expires' => $now + self::TTL, 'data' => $data );
		if ( strlen( serialize( $cache ) ) > $limit ) {
			return false;
		}
		update_option( Identifiers::CACHE_OPTION, $cache, false );
		$stored = get_option( Identifiers::CACHE_OPTION, null );
		return self::valid( $stored ) && strlen( serialize( $stored ) ) <= $limit && isset( $stored['entries'][ $key ] );
	}

	public static function recognized( mixed $cache ): bool {
		return self::valid( $cache );
	}

	private static function valid( mixed $cache ): bool {
		return is_array( $cache ) && count( $cache ) === 2 && ( $cache['version'] ?? null ) === self::VERSION && isset( $cache['entries'] ) && is_array( $cache['entries'] );
	}
}
