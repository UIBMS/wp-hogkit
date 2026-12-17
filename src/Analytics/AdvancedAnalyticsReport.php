<?php
/**
 * Optional, bounded Web Analytics breakdowns served by a saved PostHog Endpoint.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Analytics;

use WPHogKit\Core\Connection\AdvancedWebAnalyticsEndpoint;
use WPHogKit\Core\Connection\AnalyticsResponse;
use WPHogKit\Core\Connection\Connection;
use WPHogKit\Core\Connection\LiveEndpoint;
use WPHogKit\Core\Storage\Identifiers;

final class AdvancedAnalyticsReport {
	private const VERSION = 3;
	private const DIMENSIONS = array(
		'pages', 'channels', 'referrers', 'utm_sources', 'utm_mediums', 'utm_campaigns',
		'entry_pages', 'exit_pages', 'countries', 'regions', 'cities', 'device_types',
		'browsers', 'operating_systems', 'outbound_domains',
	);
	private const COLUMNS = array(
		'section', 'dimension', 'label', 'weekday', 'hour', 'source', 'target', 'visitors', 'pageviews', 'sessions',
		'visitors_1d', 'pageviews_1d', 'sessions_1d', 'visitors_7d', 'pageviews_7d', 'sessions_7d',
		'visitors_30d', 'pageviews_30d', 'sessions_30d', 'visitors_90d', 'pageviews_90d', 'sessions_90d',
		'value_1d', 'samples_1d', 'value_7d', 'samples_7d', 'value_30d', 'samples_30d', 'value_90d', 'samples_90d',
	);

	public function __construct( private readonly Connection $connection = new Connection() ) {}

	/** @param array<string,mixed> $details */
	private static function current_binding( array $details ): ?array {
		$host = LiveEndpoint::host();
		if ( 'saved' !== ( $details['state'] ?? null ) || null === $host || ! isset( $details['region'], $details['projectId'] ) ) {
			return null;
		}
		if ( ! is_string( $details['projectId'] ) || ! is_string( $details['region'] ) ) {
			return null;
		}
		return array( 'version' => self::VERSION, 'region' => $details['region'], 'project_id' => $details['projectId'], 'host' => $host );
	}

	public static function recognized( mixed $value ): bool {
		return is_array( $value ) && 5 === count( $value ) && in_array( $value['version'] ?? null, array( 1, 2, self::VERSION ), true )
			&& is_string( $value['region'] ?? null ) && in_array( $value['region'], array( 'eu', 'us' ), true )
			&& is_string( $value['project_id'] ?? null ) && 1 === preg_match( '/\A[1-9][0-9]{0,15}\z/D', $value['project_id'] )
			&& is_string( $value['host'] ?? null ) && AdvancedWebAnalyticsEndpoint::valid_host( $value['host'] )
			&& is_string( $value['timezone'] ?? null ) && AdvancedWebAnalyticsEndpoint::valid_timezone( $value['timezone'] );
	}

	/** @param array<string,mixed> $details */
	public static function enabled( array $details ): bool {
		$current = self::current_binding( $details );
		return null !== $current && self::enabled_for_project( $current['region'], $current['project_id'], $current['host'] );
	}

	/** Avoid opening the encrypted connection again on public page requests. */
	public static function enabled_for_project( string $region, string $project_id, string $host ): bool {
		$stored = get_option( Identifiers::ADVANCED_ANALYTICS_OPTION, null );
		return self::recognized( $stored ) && self::VERSION === $stored['version']
			&& $stored['region'] === $region
			&& $stored['project_id'] === $project_id
			&& $stored['host'] === $host;
	}

	/** Explicit setup creates or reuses the fixed read-only aggregate Endpoint. */
	public function enable( int $cache_limit ): AnalyticsResponse {
		$base = self::current_binding( $this->connection->summary( true ) );
		if ( null === $base ) {
			return AnalyticsResponse::failure( 'not_connected' );
		}
		$existing = get_option( Identifiers::ADVANCED_ANALYTICS_OPTION, null );
		if ( null !== $existing && ! self::recognized( $existing ) ) {
			return AnalyticsResponse::failure( 'settings_unavailable' );
		}
		$result = $this->connection->setup_advanced_web_analytics();
		if ( ! $result->ok ) {
			return $result;
		}
		$timezone = $result->data['timezone'] ?? null;
		if ( ! is_string( $timezone ) || ! AdvancedWebAnalyticsEndpoint::valid_timezone( $timezone ) ) {
			return AnalyticsResponse::failure( 'invalid_project_timezone' );
		}
		$report = self::normalize( $result->data, $timezone );
		if ( null === $report ) {
			return AnalyticsResponse::failure( 'advanced_report_invalid_data' );
		}
		$binding = $base + array( 'timezone' => $timezone );
		update_option( Identifiers::ADVANCED_ANALYTICS_OPTION, $binding, false );
		if ( $binding !== get_option( Identifiers::ADVANCED_ANALYTICS_OPTION, null ) ) {
			return AnalyticsResponse::failure( 'settings_unavailable' );
		}
		$report['cached'] = false;
		AnalyticsCache::put( self::cache_key( $binding ), $report, $cache_limit );
		return AnalyticsResponse::success( array( 'enabled' => true, 'timezone' => $timezone ) );
	}

	/** Disable locally; the administrator retains control of the remote Endpoint. */
	public function disable(): AnalyticsResponse {
		$existing = get_option( Identifiers::ADVANCED_ANALYTICS_OPTION, null );
		if ( null !== $existing && ! self::recognized( $existing ) ) {
			return AnalyticsResponse::failure( 'settings_unavailable' );
		}
		delete_option( Identifiers::ADVANCED_ANALYTICS_OPTION );
		return null === get_option( Identifiers::ADVANCED_ANALYTICS_OPTION, null )
			? AnalyticsResponse::success( array( 'enabled' => false ) )
			: AnalyticsResponse::failure( 'settings_unavailable' );
	}

	public function report( int $cache_limit ): AnalyticsResponse {
		$details  = $this->connection->summary( true );
		$base     = self::current_binding( $details );
		$binding  = get_option( Identifiers::ADVANCED_ANALYTICS_OPTION, null );
		if ( null === $base || ! self::recognized( $binding ) ) {
			return self::failure( 'advanced_disabled' );
		}
		foreach ( $base as $key => $value ) {
			if ( ( $binding[ $key ] ?? null ) !== $value ) {
				return self::failure( 'advanced_disabled' );
			}
		}
		$key    = self::cache_key( $binding );
		$cached = AnalyticsCache::get( $key, $cache_limit );
		if ( null !== $cached ) {
			$cached['cached'] = true;
			return AnalyticsResponse::success( $cached );
		}
		$response = $this->connection->advanced_web_analytics_report( $binding['timezone'] );
		if ( ! $response->ok ) {
			return self::failure( $response->error, $response->http_status );
		}
		$report = self::normalize( $response->data, $binding['timezone'] );
		if ( null === $report ) {
			return self::failure( 'advanced_report_invalid_data' );
		}
		$report['cached'] = false;
		AnalyticsCache::put( $key, $report, $cache_limit );
		return AnalyticsResponse::success( $report );
	}

	/** @param array<string,mixed> $response @return array<string,mixed>|null */
	private static function normalize( array $response, string $timezone ): ?array {
		$rows    = $response['results'] ?? null;
		$columns = $response['columns'] ?? null;
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > AdvancedWebAnalyticsEndpoint::MAX_ROWS ) {
			return null;
		}
		$report = array(
			'timezone'     => $timezone,
			'generatedAtUtc' => gmdate( 'Y-m-d H:i:s' ),
			'dailyTrend'   => array(),
			'activeHours'  => array(),
			'flows'        => array(),
			'breakdowns'   => array_fill_keys( self::DIMENSIONS, array() ),
			'webVitals'    => array_fill_keys( array( 'lcp', 'inp', 'cls', 'fcp' ), array() ),
		);
		if ( null !== $columns && self::COLUMNS !== $columns ) {
			return null;
		}
		foreach ( $rows as $raw_row ) {
			if ( ! is_array( $raw_row ) ) {
				return null;
			}
			if ( array_is_list( $raw_row ) ) {
				if ( self::COLUMNS !== $columns || count( self::COLUMNS ) !== count( $raw_row ) ) {
					return null;
				}
				$row = array_combine( self::COLUMNS, $raw_row );
				if ( ! is_array( $row ) ) {
					return null;
				}
			} else {
				if ( count( self::COLUMNS ) !== count( $raw_row ) || array_diff( self::COLUMNS, array_keys( $raw_row ) ) ) {
					return null;
				}
				$row = $raw_row;
			}
			$section   = $row['section'] ?? null;
			$dimension = $row['dimension'] ?? null;
			$label     = self::text( $row['label'] ?? null, 640 );
			if ( ! is_string( $section ) || ! is_string( $dimension ) || null === $label ) {
				return null;
			}
			if ( 'trend' === $section && 'daily' === $dimension ) {
				$date = self::date( $label );
				$visitors = self::integer( $row['visitors'] ?? null );
				$pageviews = self::integer( $row['pageviews'] ?? null );
				$sessions = self::integer( $row['sessions'] ?? null );
				if ( null === $date || null === $visitors || null === $pageviews || null === $sessions ) {
					return null;
				}
				$report['dailyTrend'][] = array( 'date' => $date, 'visitors' => $visitors, 'pageviews' => $pageviews, 'sessions' => $sessions );
				continue;
			}
			if ( 'active' === $section && 'hours' === $dimension ) {
				$weekday = self::integer( $row['weekday'] ?? null );
				$hour    = self::integer( $row['hour'] ?? null );
				$ranges  = self::range_metrics( $row );
				if ( null === $weekday || $weekday < 1 || $weekday > 7 || null === $hour || $hour < 0 || $hour > 23 || null === $ranges ) {
					return null;
				}
				$report['activeHours'][] = array( 'weekday' => $weekday, 'hour' => $hour, 'ranges' => $ranges );
				continue;
			}
			if ( 'flow' === $section && 'entry_exit' === $dimension ) {
				$source = self::text( $row['source'] ?? null, 640 );
				$target = self::text( $row['target'] ?? null, 640 );
				$ranges = self::range_metrics( $row );
				if ( null === $source || null === $target || null === $ranges ) {
					return null;
				}
				$report['flows'][] = array( 'source' => $source, 'target' => $target, 'ranges' => $ranges );
				continue;
			}
			if ( 'breakdown' === $section && in_array( $dimension, self::DIMENSIONS, true ) ) {
				$ranges = self::range_metrics( $row );
				if ( null === $ranges ) {
					return null;
				}
				$report['breakdowns'][ $dimension ][] = array( 'name' => $label, 'ranges' => $ranges );
				continue;
			}
			if ( 'vitals' === $section && in_array( $dimension, array( 'lcp', 'inp', 'cls', 'fcp' ), true ) ) {
				$ranges = self::range_vitals( $row );
				if ( null === $ranges ) {
					return null;
				}
				$report['webVitals'][ $dimension ][] = array( 'path' => $label, 'ranges' => $ranges );
				continue;
			}
			return null;
		}
		usort( $report['dailyTrend'], static fn ( array $left, array $right ): int => strcmp( $left['date'], $right['date'] ) );
		if ( count( $report['flows'] ) > 20 ) {
			return null;
		}
		foreach ( $report['dailyTrend'] as $index => $item ) {
			if ( isset( $report['dailyTrend'][ $index + 1 ] ) && $item['date'] >= $report['dailyTrend'][ $index + 1 ]['date'] ) {
				return null;
			}
		}
		return $report;
	}

	/** @param array<string,mixed> $row @return array<string,array{visitors:int,pageviews:int,sessions:int}>|null */
	private static function range_metrics( array $row ): ?array {
		$ranges = array();
		foreach ( AdvancedWebAnalyticsEndpoint::RANGES as $days ) {
			$suffix = $days . 'd';
			$visitors = self::integer( $row[ 'visitors_' . $suffix ] ?? null );
			$pageviews = self::integer( $row[ 'pageviews_' . $suffix ] ?? null );
			$sessions = self::integer( $row[ 'sessions_' . $suffix ] ?? null );
			if ( null === $visitors || null === $pageviews || null === $sessions ) {
				return null;
			}
			$ranges[ (string) $days ] = array( 'visitors' => $visitors, 'pageviews' => $pageviews, 'sessions' => $sessions );
		}
		return $ranges;
	}

	/** @param array<string,mixed> $row @return array<string,array{p75:float|null,samples:int}>|null */
	private static function range_vitals( array $row ): ?array {
		$ranges = array();
		foreach ( AdvancedWebAnalyticsEndpoint::RANGES as $days ) {
			$suffix  = $days . 'd';
			$samples = self::integer( $row[ 'samples_' . $suffix ] ?? null );
			$value   = self::number( $row[ 'value_' . $suffix ] ?? null );
			if ( null === $samples || ( $samples > 0 && ( null === $value || $value > 100000000 ) ) ) {
				return null;
			}
			$ranges[ (string) $days ] = array( 'p75' => $samples > 0 ? $value : null, 'samples' => $samples );
		}
		return $ranges;
	}

	private static function cache_key( array $binding ): string {
		return hash( 'sha256', implode( '|', array( 'web-analytics-advanced-v3', $binding['region'], $binding['project_id'], $binding['host'], $binding['timezone'] ) ) );
	}

	private static function integer( mixed $value ): ?int {
		if ( ! is_int( $value ) && ! is_float( $value ) && ! ( is_string( $value ) && is_numeric( $value ) ) ) {
			return null;
		}
		$number = (float) $value;
		return is_finite( $number ) && $number >= 0 && floor( $number ) === $number && $number <= 9007199254740991 ? (int) $number : null;
	}

	private static function number( mixed $value ): ?float {
		if ( ! is_int( $value ) && ! is_float( $value ) && ! ( is_string( $value ) && is_numeric( $value ) ) ) {
			return null;
		}
		$number = (float) $value;
		return is_finite( $number ) && $number >= 0 ? $number : null;
	}

	private static function date( string $value ): ?string {
		if ( 1 !== preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $value ) || ! checkdate( (int) substr( $value, 5, 2 ), (int) substr( $value, 8, 2 ), (int) substr( $value, 0, 4 ) ) ) {
			return null;
		}
		return $value;
	}

	private static function text( mixed $value, int $max_length ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$text = trim( sanitize_text_field( $value ) );
		if ( strlen( $text ) > $max_length ) {
			$text = wp_check_invalid_utf8( substr( $text, 0, $max_length ), true );
			$text = is_string( $text ) ? trim( $text ) : '';
		}
		return '' !== $text ? $text : null;
	}

	private static function failure( string $code, int $http_status = 0 ): AnalyticsResponse {
		return AnalyticsResponse::failure( $code, $http_status );
	}
}
