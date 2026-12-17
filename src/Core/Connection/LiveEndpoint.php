<?php
/**
 * Fixed saved-endpoint target and version for the site traffic contract.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Core\Connection;

final class LiveEndpoint {
	public const ENDPOINT_VERSION = 1;
	public const FRESHNESS = 900;

	public static function host(): ?string {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return is_string( $host ) && self::valid_host( strtolower( $host ) ) ? strtolower( $host ) : null;
	}

	public static function valid_host( string $host ): bool {
		return 1 === preg_match( '/\A[a-z0-9.-]{1,253}\z/D', $host );
	}

	public static function endpoint_name( string $host ): string {
		return 'wp_hogkit_today_' . substr( hash( 'sha256', $host ), 0, 24 );
	}
}
