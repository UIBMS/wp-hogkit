<?php
/**
 * Aggregated web analytics report backed by PostHog's read-only HogQL API.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Analytics;

use WPHogKit\Core\Connection\Connection;

final class AnalyticsService {
	public const RANGES = array( 7, 30, 90 );

	public function __construct( private readonly Connection $connection = new Connection() ) {}

	/** @return array{ok:bool,code:string,data:array<string,mixed>} */
	public function report( int $days, int $cache_limit ): array {
		if ( ! in_array( $days, self::RANGES, true ) ) {
			return self::failure( 'invalid_range' );
		}
		$profile = $this->connection->summary( true );
		if ( 'saved' !== ( $profile['state'] ?? '' ) || ! isset( $profile['region'], $profile['projectId'] ) ) {
			return self::failure( 'not_connected' );
		}
		$key    = AnalyticsCache::key( $profile['region'], $profile['projectId'], $days );
		$cached = AnalyticsCache::get( $key, $cache_limit );
		if ( null !== $cached ) {
			$cached['cached'] = true;
			return array( 'ok' => true, 'code' => '', 'data' => $cached );
		}
		$end   = time();
		$start = $end - ( $days * DAY_IN_SECONDS );
		$start_text = gmdate( 'Y-m-d H:i:s', $start );
		$end_text   = gmdate( 'Y-m-d H:i:s', $end );
		$query      = self::query( $start_text, $end_text );
		$response   = $this->connection->query( $query );
		if ( ! $response->ok ) {
			return self::failure( $response->error, $response->http_status );
		}
		$report = self::normalize( $response->rows, $days, $start_text, $end_text );
		if ( null === $report ) {
			return self::failure( 'invalid_response' );
		}
		$report['cached'] = false;
		AnalyticsCache::put( $key, $report, $cache_limit );
		return array( 'ok' => true, 'code' => '', 'data' => $report );
	}

	private static function query( string $start, string $end ): string {
		// Dates are generated in a strict server-side format; no request SQL or values enter HogQL.
		return "WITH filtered AS (\n" .
			" SELECT distinct_id, toDate(\$start_timestamp) AS day, \$pageview_count AS pageviews, \$session_duration AS duration, \$is_bounce AS bounced\n" .
			" FROM sessions\n" .
			" WHERE \$start_timestamp >= toDateTime('" . $start . "') AND \$start_timestamp < toDateTime('" . $end . "')\n" .
			")\n" .
			"SELECT 'total' AS bucket, '' AS day, uniq(distinct_id) AS visitors, ifNull(sum(pageviews), 0) AS pageviews, count() AS sessions, if(count() = 0, 0, ifNull(avg(duration), 0)) AS duration, if(count() = 0, 0, countIf(bounced) / count()) AS bounce_rate FROM filtered\n" .
			"UNION ALL\n" .
			"SELECT 'day' AS bucket, toString(day) AS day, uniq(distinct_id) AS visitors, ifNull(sum(pageviews), 0) AS pageviews, count() AS sessions, if(count() = 0, 0, ifNull(avg(duration), 0)) AS duration, if(count() = 0, 0, countIf(bounced) / count()) AS bounce_rate FROM filtered GROUP BY day ORDER BY bucket, day";
	}

	/** @param list<list<mixed>> $rows @return array<string,mixed>|null */
	private static function normalize( array $rows, int $days, string $start, string $end ): ?array {
		$total  = null;
		$series = array();
		foreach ( $rows as $row ) {
			if ( count( $row ) !== 7 || ! is_string( $row[0] ) ) {
				return null;
			}
			$values = array_slice( $row, 2 );
			$empty_sessions = is_numeric( $row[4] ) && 0.0 === (float) $row[4];
			foreach ( $values as $index => $number ) {
				// PostHog may serialize an empty average as null even when its query
				// contains ifNull(). With no sessions this metric is safely zero.
				if ( 3 === $index && null === $number && $empty_sessions ) {
					continue;
				}
				if ( ! is_int( $number ) && ! is_float( $number ) && ! ( is_string( $number ) && is_numeric( $number ) ) ) {
					return null;
				}
				$value = (float) $number;
				if ( ! is_finite( $value ) || $value < 0 || $value > PHP_INT_MAX || ( $index < 3 && floor( $value ) !== $value ) || ( 4 === $index && $value > 1 ) ) {
					return null;
				}
			}
			$record = array(
				'visitors'              => (int) $row[2],
				'pageviews'             => (int) $row[3],
				'sessions'              => (int) $row[4],
				'averageSessionDuration' => (int) round( (float) $row[5] ),
				'bounceRate'            => (float) $row[6],
			);
			if ( 'total' === $row[0] && '' === $row[1] ) {
				$total = $record;
			} elseif ( 'day' === $row[0] && is_string( $row[1] ) && 1 === preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $row[1] ) ) {
				$series[] = array_merge( array( 'date' => $row[1] ), $record );
			} else {
				return null;
			}
		}
		if ( null === $total || count( $series ) > $days + 1 ) {
			return null;
		}
		$daily = array();
		foreach ( $series as $point ) {
			if ( ! checkdate( (int) substr( $point['date'], 5, 2 ), (int) substr( $point['date'], 8, 2 ), (int) substr( $point['date'], 0, 4 ) ) || isset( $daily[ $point['date'] ] ) ) {
				return null;
			}
			$daily[ $point['date'] ] = $point;
		}
		$utc  = new \DateTimeZone( 'UTC' );
		$day  = new \DateTimeImmutable( substr( $start, 0, 10 ), $utc );
		$last = new \DateTimeImmutable( substr( $end, 0, 10 ), $utc );
		$series = array();
		for ( ; $day <= $last; $day = $day->modify( '+1 day' ) ) {
			$date = $day->format( 'Y-m-d' );
			$series[] = $daily[ $date ] ?? array_merge(
				array( 'date' => $date ),
				array(
					'visitors' => 0,
					'pageviews' => 0,
					'sessions' => 0,
					'averageSessionDuration' => 0,
					'bounceRate' => 0,
				)
			);
		}
		return array(
			'range' => array( 'days' => $days, 'startUtc' => $start, 'endUtc' => $end ),
			'metrics' => $total,
			'series' => $series,
			'generatedAtUtc' => gmdate( 'Y-m-d H:i:s' ),
		);
	}

	/** @return array{ok:false,code:string,data:array{}} */
	private static function failure( string $code, int $http_status = 0 ): array {
		return array( 'ok' => false, 'code' => $code, 'http_status' => $http_status, 'data' => array() );
	}
}
