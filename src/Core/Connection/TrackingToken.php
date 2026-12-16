<?php
/**
 * Validated public PostHog capture token, matched to the saved connection.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Core\Connection;

use WPHogKit\Core\Storage\Identifiers;

final class TrackingToken {
	public const VERSION = 1;

	/** Store only the public ingestion token; it cannot read PostHog data. */
	public static function save( string $region, string $project_id, string $token ): bool {
		if ( ! Profile::valid_target( $region, $project_id ) || ! self::valid( $token ) ) {
			return false;
		}
		$record = array(
			'version'    => self::VERSION,
			'region'     => $region,
			'project_id' => $project_id,
			'token'      => $token,
		);
		update_option( Identifiers::TRACKING_OPTION, $record, false );
		return self::for_project( $region, $project_id ) === $token;
	}

	public static function for_project( string $region, string $project_id ): ?string {
		$record = get_option( Identifiers::TRACKING_OPTION, null );
		if ( ! is_array( $record ) || count( $record ) !== 4 || self::VERSION !== ( $record['version'] ?? null ) ||
			! is_string( $record['region'] ?? null ) || ! is_string( $record['project_id'] ?? null ) || ! is_string( $record['token'] ?? null ) ||
			$record['region'] !== $region || $record['project_id'] !== $project_id || ! Profile::valid_target( $region, $project_id ) || ! self::valid( $record['token'] ) ) {
			return null;
		}
		return $record['token'];
	}

	public static function ready( string $region, string $project_id ): bool {
		return null !== self::for_project( $region, $project_id );
	}

	public static function clear(): void {
		delete_option( Identifiers::TRACKING_OPTION );
	}

	public static function valid( string $token ): bool {
		return 1 === preg_match( '/\Aphc_[A-Za-z0-9._~-]{16,512}\z/D', $token );
	}
}
