<?php
/**
 * Fixed, host-scoped aggregate Endpoint used for extended Web Analytics.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Core\Connection;

final class AdvancedWebAnalyticsEndpoint {
	public const VERSION = 1;
	public const FRESHNESS = 900;
	public const MAX_ROWS = 700;
	// Endpoint definitions contain the entire HogQL query plus version metadata.
	public const MAX_DEFINITION_RESPONSE = 1048576;
	public const MAX_RESPONSE = 1048576;
	public const RANGES = array( 1, 7, 30, 90 );

	public static function valid_host( string $host ): bool {
		return 1 === preg_match( '/\A[a-z0-9.-]{1,253}\z/D', $host );
	}

	public static function valid_timezone( string $timezone ): bool {
		if ( strlen( $timezone ) > 64 || 1 !== preg_match( '/\A[A-Za-z_+-]+(?:\/[A-Za-z0-9_+-]+)*\z/D', $timezone ) ) {
			return false;
		}
		try {
			new \DateTimeZone( $timezone );
			return true;
		} catch ( \Throwable $error ) {
			return false;
		}
	}

	public static function endpoint_name( string $host, string $timezone ): string {
		return 'wp_hogkit_analytics_' . substr( hash( 'sha256', $host . '|' . $timezone . '|query-v3' ), 0, 24 );
	}

	/** The query uses a fixed whitelist of dimensions and only complete days. */
	public static function query( string $host, string $timezone ): string {
		if ( ! self::valid_host( $host ) || ! self::valid_timezone( $timezone ) ) {
			throw new \InvalidArgumentException( 'invalid_advanced_analytics_target' );
		}

		$parts = array(
			self::trend_query( $host, $timezone ),
			self::active_hours_query( $host, $timezone ),
			self::flow_query( $host, $timezone ),
		);
		$dimensions = array(
			'pages'          => array( 'properties.$pathname', "event = '\$pageview' AND notEmpty(properties.\$pathname)" ),
			'channels'       => array( 'session.$channel_type', "event = '\$pageview' AND notEmpty(toString(session.\$channel_type))" ),
			'referrers'      => array( 'properties.$referring_domain', "event = '\$pageview' AND notEmpty(properties.\$referring_domain)" ),
			'utm_sources'    => array( 'properties.$utm_source', "event = '\$pageview' AND notEmpty(properties.\$utm_source)" ),
			'utm_mediums'    => array( 'properties.$utm_medium', "event = '\$pageview' AND notEmpty(properties.\$utm_medium)" ),
			'utm_campaigns'  => array( 'properties.$utm_campaign', "event = '\$pageview' AND notEmpty(properties.\$utm_campaign)" ),
			'entry_pages'    => array( 'session.$entry_pathname', "event = '\$pageview' AND notEmpty(session.\$entry_pathname)" ),
			'exit_pages'     => array( 'session.$exit_pathname', "event = '\$pageview' AND notEmpty(session.\$exit_pathname)" ),
			'countries'      => array( 'properties.$geoip_country_name', "event = '\$pageview' AND notEmpty(properties.\$geoip_country_name)" ),
			'regions'        => array( 'properties.$geoip_subdivision_1_name', "event = '\$pageview' AND notEmpty(properties.\$geoip_subdivision_1_name)" ),
			'cities'         => array( 'properties.$geoip_city_name', "event = '\$pageview' AND notEmpty(properties.\$geoip_city_name)" ),
			'device_types'   => array( 'properties.$device_type', "event = '\$pageview' AND notEmpty(properties.\$device_type)" ),
			'browsers'       => array( 'properties.$browser', "event = '\$pageview' AND notEmpty(properties.\$browser)" ),
			'operating_systems' => array( 'properties.$os', "event = '\$pageview' AND notEmpty(properties.\$os)" ),
			'outbound_domains' => array( 'domain(elements_chain_href)', "event = '\$autocapture' AND properties.\$event_type = 'click' AND notEmpty(elements_chain_href) AND domain(elements_chain_href) != '{$host}'" ),
		);
		foreach ( $dimensions as $dimension => $definition ) {
			$parts[] = self::breakdown_query( $dimension, $definition[0], $definition[1], $host, $timezone );
		}
		foreach ( array(
			'lcp' => 'properties.$web_vitals_LCP_value',
			'inp' => 'properties.$web_vitals_INP_value',
			'cls' => 'properties.$web_vitals_CLS_value',
			'fcp' => 'properties.$web_vitals_FCP_value',
		) as $metric => $property ) {
			$parts[] = self::vitals_query( $host, $timezone, $metric, $property );
		}

		return "SELECT * FROM (\n" . implode( "\nUNION ALL\n", array_map( static fn ( string $part ): string => 'SELECT * FROM (' . $part . ')', $parts ) )
			. "\n) LIMIT " . self::MAX_ROWS;
	}

	/** Entry-to-exit sessions provide an honest, bounded path-flow view. */
	private static function flow_query( string $host, string $timezone ): string {
		$window = self::site_window( $host, $timezone );
		$source = "if(empty(toString(session.\$entry_pathname)), 'Unknown', toString(session.\$entry_pathname))";
		$target = "if(empty(toString(session.\$exit_pathname)), 'Unknown', toString(session.\$exit_pathname))";
		return "SELECT 'flow' AS section, 'entry_exit' AS dimension, concat({$source}, ' → ', {$target}) AS label, toInt64(0) AS weekday, toInt64(0) AS hour, {$source} AS source, {$target} AS target, "
			. implode( ', ', array_merge( self::zero_totals(), self::metric_columns( $timezone ), self::zero_values() ) )
			. " FROM events WHERE event = '\$pageview' AND {$window} AND notEmpty(toString(session.session_id)) GROUP BY source, target ORDER BY sessions_90d DESC, source ASC, target ASC LIMIT 20";
	}

	private static function window( int $days, string $timezone ): string {
		return "timestamp >= toStartOfDay(toTimeZone(now(), '{$timezone}')) - INTERVAL {$days} DAY AND timestamp < toStartOfDay(toTimeZone(now(), '{$timezone}'))";
	}

	private static function site_window( string $host, string $timezone ): string {
		return self::window( 90, $timezone ) . " AND properties.\$host = '{$host}'";
	}

	/** @return list<string> */
	private static function metric_columns( string $timezone ): array {
		$columns = array();
		foreach ( self::RANGES as $days ) {
			$condition = self::window( $days, $timezone );
			$suffix    = $days . 'd';
			$columns[] = "toInt64(uniqIf(person_id, {$condition})) AS visitors_{$suffix}";
			$columns[] = "toInt64(countIf({$condition})) AS pageviews_{$suffix}";
			$columns[] = "toInt64(uniqIf(session.session_id, {$condition} AND notEmpty(toString(session.session_id)))) AS sessions_{$suffix}";
		}
		return $columns;
	}

	/** @return list<string> */
	private static function trend_query( string $host, string $timezone ): string {
		$window = self::site_window( $host, $timezone );
		return "SELECT 'trend' AS section, 'daily' AS dimension, toString(toDate(toTimeZone(timestamp, '{$timezone}'))) AS label, toInt64(0) AS weekday, toInt64(0) AS hour, '' AS source, '' AS target, toInt64(uniq(person_id)) AS visitors, toInt64(count()) AS pageviews, toInt64(uniqIf(session.session_id, notEmpty(toString(session.session_id)))) AS sessions, "
			. implode( ', ', array_merge( self::zero_range_metrics(), self::zero_values() ) )
			. " FROM events WHERE event = '\$pageview' AND {$window} GROUP BY label ORDER BY label ASC LIMIT 90";
	}

	private static function active_hours_query( string $host, string $timezone ): string {
		$window  = self::site_window( $host, $timezone );
		$metrics = self::metric_columns( $timezone );
		return "SELECT 'active' AS section, 'hours' AS dimension, concat(toString(toDayOfWeek(toTimeZone(timestamp, '{$timezone}'))), ':', toString(toHour(toTimeZone(timestamp, '{$timezone}')))) AS label, toInt64(toDayOfWeek(toTimeZone(timestamp, '{$timezone}'))) AS weekday, toInt64(toHour(toTimeZone(timestamp, '{$timezone}'))) AS hour, '' AS source, '' AS target, "
			. implode( ', ', array_merge( self::zero_totals(), $metrics, self::zero_values() ) )
			. " FROM events WHERE event = '\$pageview' AND {$window} GROUP BY weekday, hour, label ORDER BY weekday ASC, hour ASC LIMIT 168";
	}

	private static function vitals_query( string $host, string $timezone, string $metric, string $property ): string {
		$window = self::site_window( $host, $timezone );
		$value_samples = array();
		foreach ( self::RANGES as $days ) {
			$condition = self::window( $days, $timezone );
			$suffix    = $days . 'd';
			$value_samples[] = "if(countIf({$condition}) = 0, toFloat64(0), toFloat64(quantileIf(0.75)(toFloat({$property}), {$condition}))) AS value_{$suffix}";
			$value_samples[] = "toInt64(countIf({$condition})) AS samples_{$suffix}";
		}
		return "SELECT 'vitals' AS section, '{$metric}' AS dimension, toString(properties.\$pathname) AS label, toInt64(0) AS weekday, toInt64(0) AS hour, '' AS source, '' AS target, "
			. implode( ', ', array_merge( self::zero_totals(), self::zero_range_metrics(), $value_samples ) )
			. " FROM events WHERE event = '\$web_vitals' AND {$window} AND {$property} IS NOT NULL AND notEmpty(properties.\$pathname) GROUP BY label ORDER BY samples_90d DESC LIMIT 20";
	}

	private static function breakdown_query( string $dimension, string $expression, string $event_filter, string $host, string $timezone ): string {
		$window  = self::site_window( $host, $timezone );
		$label   = "if(empty(toString({$expression})), 'Unknown', toString({$expression}))";
		$metrics = self::metric_columns( $timezone );
		$zeros   = array_merge( self::zero_totals(), $metrics, self::zero_values() );
		$rank    = 'greatest(toFloat64(visitors_1d), toFloat64(visitors_7d) / 7, toFloat64(visitors_30d) / 30, toFloat64(visitors_90d) / 90)';
		return "SELECT 'breakdown' AS section, '{$dimension}' AS dimension, {$label} AS label, toInt64(0) AS weekday, toInt64(0) AS hour, '' AS source, '' AS target, "
			. implode( ', ', $zeros )
			. " FROM events WHERE {$event_filter} AND {$window} GROUP BY label ORDER BY {$rank} DESC, label ASC LIMIT 20";
	}

	/** @return list<string> */
	private static function zero_totals(): array {
		return array( 'toInt64(0) AS visitors', 'toInt64(0) AS pageviews', 'toInt64(0) AS sessions' );
	}

	/** @return list<string> */
	private static function zero_range_metrics(): array {
		$columns = array();
		foreach ( self::RANGES as $days ) {
			$suffix    = $days . 'd';
			$columns[] = "toInt64(0) AS visitors_{$suffix}";
			$columns[] = "toInt64(0) AS pageviews_{$suffix}";
			$columns[] = "toInt64(0) AS sessions_{$suffix}";
		}
		return $columns;
	}

	/** @return list<string> */
	private static function zero_values(): array {
		$columns = array();
		foreach ( self::RANGES as $days ) {
			$suffix    = $days . 'd';
			$columns[] = "toFloat64(0) AS value_{$suffix}";
			$columns[] = "toInt64(0) AS samples_{$suffix}";
		}
		return $columns;
	}
}
