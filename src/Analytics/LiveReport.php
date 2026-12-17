<?php
/**
 * Optional saved Endpoint for today's site-specific traffic; no recurring Query API calls.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Analytics;

use WPHogKit\Core\Connection\AnalyticsResponse;
use WPHogKit\Core\Connection\Connection;
use WPHogKit\Core\Connection\LiveEndpoint;
use WPHogKit\Core\Storage\Identifiers;

final class LiveReport {
	public function __construct( private readonly Connection $connection = new Connection() ) {}

	/** @param array<string,mixed> $details @return array<string,int|string>|null */
	private static function binding( array $details ): ?array {
		$host = LiveEndpoint::host();
		if ( 'saved' !== ( $details['state'] ?? null ) || null === $host || ! isset( $details['region'], $details['projectId'] ) ) {
			return null;
		}
		return array( 'version' => 1, 'region' => $details['region'], 'project_id' => $details['projectId'], 'host' => $host );
	}

	/** @param array<string,mixed> $details */
	public static function enabled( array $details ): bool {
		$binding = self::binding( $details );
		return null !== $binding && $binding === get_option( Identifiers::LIVE_REPORT_OPTION, null );
	}

	public static function recognized( mixed $value ): bool {
		return is_array( $value ) && 4 === count( $value ) && 1 === ( $value['version'] ?? null )
			&& is_string( $value['region'] ?? null ) && in_array( $value['region'], array( 'eu', 'us' ), true )
			&& is_string( $value['project_id'] ?? null ) && 1 === preg_match( '/\A[1-9][0-9]{0,15}\z/D', $value['project_id'] )
			&& is_string( $value['host'] ?? null ) && LiveEndpoint::valid_host( $value['host'] );
	}

	/** Only explicit admin setup creates an endpoint. Existing endpoints are never edited. */
	public function enable( int $limit ): AnalyticsResponse {
		$binding = self::binding( $this->connection->summary( true ) );
		if ( null === $binding ) {
			return AnalyticsResponse::failure( 'not_connected' );
		}
		$existing = get_option( Identifiers::LIVE_REPORT_OPTION, null );
		if ( null !== $existing && ! self::recognized( $existing ) ) {
			return AnalyticsResponse::failure( 'settings_unavailable' );
		}
		$result = $this->connection->setup_live_report();
		if ( ! $result->ok ) {
			return $result;
		}
		update_option( Identifiers::LIVE_REPORT_OPTION, $binding, false );
		if ( $binding !== get_option( Identifiers::LIVE_REPORT_OPTION, null ) ) {
			return AnalyticsResponse::failure( 'settings_unavailable' );
		}
		$data = $result->data;
		$data['cached'] = false;
		AnalyticsCache::put( self::cache_key( $binding ), $data, $limit );
		return AnalyticsResponse::success( array( 'enabled' => true ) );
	}

	/** Disable locally; no remote deletion, including on uninstall. */
	public function disable(): AnalyticsResponse {
		$existing = get_option( Identifiers::LIVE_REPORT_OPTION, null );
		if ( null !== $existing && ! self::recognized( $existing ) ) {
			return AnalyticsResponse::failure( 'settings_unavailable' );
		}
		delete_option( Identifiers::LIVE_REPORT_OPTION );
		return null === get_option( Identifiers::LIVE_REPORT_OPTION, null ) ? AnalyticsResponse::success( array( 'enabled' => false ) ) : AnalyticsResponse::failure( 'settings_unavailable' );
	}

	/** @param array<string,int|string> $binding */
	private static function cache_key( array $binding ): string {
		return hash( 'sha256', implode( '|', array( 'live-report-v1', $binding['region'], $binding['project_id'], $binding['host'], gmdate( 'Y-m-d' ) ) ) );
	}

	public function report( int $limit ): AnalyticsResponse {
		$details = $this->connection->summary( true );
		$binding = self::binding( $details );
		if ( null === $binding || $binding !== get_option( Identifiers::LIVE_REPORT_OPTION, null ) ) {
			return AnalyticsResponse::failure( 'live_disabled' );
		}
		$key = self::cache_key( $binding );
		$cached = AnalyticsCache::get( $key, $limit );
		if ( null !== $cached ) {
			$cached['cached'] = true;
			return AnalyticsResponse::success( $cached );
		}
		$result = $this->connection->live_report();
		if ( ! $result->ok ) {
			return $result;
		}
		$data = $result->data;
		$data['cached'] = false;
		AnalyticsCache::put( $key, $data, $limit );
		return AnalyticsResponse::success( $data );
	}
}
