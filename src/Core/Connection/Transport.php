<?php
/**
 * Narrow PostHog transport. Fixed reads and explicitly requested endpoint creation.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Core\Connection;


final class Transport {
	public const MAX_RESPONSE = 65536;

	public function probe( #[\SensitiveParameter] Profile $profile ): Result {
		// The official project-scoped retention read needs project:read. It avoids
		// retrieving full project settings, which may contain additional secrets.
		$url = Profile::HOSTS[ $profile->region ] . '/api/projects/' . $profile->project_id . '/events_retention/';
		$response = $this->analytics_request( $profile, $url, null, 200, 10 );
		if ( ! $response->ok ) {
			return match ( $response->error ) {
				'network' => Result::Network,
				'unauthorized' => Result::Unauthorized,
				'forbidden' => Result::Forbidden,
				'not_found' => Result::NotFound,
				'throttled' => Result::Throttled,
				'redirect' => Result::Redirect,
				'remote_error' => Result::RemoteError,
				default => Result::Unexpected,
			};
		}
		// Only check the documented shape. Never expose or retain response data.
		$data = $response->data;
		if ( ! is_array( $data ) || ! array_key_exists( 'retention_months', $data ) || ! array_key_exists( 'retained_from', $data ) ) {
			return Result::Unexpected;
		}
		$months = $data['retention_months'];
		$from   = $data['retained_from'];
		if ( ( null !== $months && ( ! is_int( $months ) || $months < 0 ) ) || ( null !== $from && ( ! is_string( $from ) || 1 !== preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $from ) ) ) ) {
			return Result::Unexpected;
		}
		return Result::Verified;
	}

	/** Fetch only the public browser token from the authenticated project record. */
	public function project_token( #[\SensitiveParameter] Profile $profile ): ?string {
		$url = Profile::HOSTS[ $profile->region ] . '/api/projects/' . $profile->project_id . '/';
		$response = $this->analytics_request( $profile, $url, null, 200, 10 );
		$token = $response->ok ? ( $response->data['api_token'] ?? null ) : null;
		return is_string( $token ) && TrackingToken::valid( $token ) ? $token : null;
	}

	/** Read one bounded, read-only report from PostHog's supported Web Analytics API. */
	public function web_analytics_digest( #[\SensitiveParameter] Profile $profile, int $days ): AnalyticsResponse {
		if ( ! in_array( $days, array( 1, 7, 30, 90 ), true ) ) {
			return AnalyticsResponse::failure( 'invalid_range' );
		}
		$query = http_build_query( array( 'days' => $days, 'compare' => 'true' ), '', '&', PHP_QUERY_RFC3986 );
		$url   = Profile::HOSTS[ $profile->region ] . '/api/projects/' . $profile->project_id . '/web_analytics/weekly_digest/?' . $query;
		return $this->analytics_request( $profile, $url );
	}

	/** Explicit, one-off diagnostic; never used by automatic reports or background jobs. */
	public function verify_pageviews( #[\SensitiveParameter] Profile $profile, string $host ): AnalyticsResponse {
		// Only DNS names and IPv4 hosts can enter this fixed query. No arbitrary SQL input.
		if ( 1 !== preg_match( '/\A[a-z0-9.-]{1,253}\z/D', $host ) ) {
			return AnalyticsResponse::failure( 'invalid_site_host' );
		}
		$query = "SELECT countIf(event = '\$pageview') AS pageviews, countIf(event = '\$pageleave') AS pageleaves, uniqIf(properties.\$pathname, event = '\$pageview' AND notEmpty(coalesce(properties.\$pathname, ''))) AS pages, uniqIf(\$session_id, event = '\$pageview' AND notEmpty(coalesce(\$session_id, ''))) AS sessions FROM events WHERE event IN ('\$pageview', '\$pageleave') AND timestamp >= now() - INTERVAL 24 HOUR AND timestamp <= now() AND properties.\$host = '" . $host . "'";
		$body  = wp_json_encode( array( 'query' => array( 'kind' => 'HogQLQuery', 'query' => $query ), 'name' => 'WP HogKit tracking verification' ) );
		if ( ! is_string( $body ) ) {
			return AnalyticsResponse::failure( 'invalid_request' );
		}
		$url = Profile::HOSTS[ $profile->region ] . '/api/projects/' . $profile->project_id . '/query/';
		$result = $this->analytics_request( $profile, $url, $body );
		if ( ! $result->ok ) {
			return $result;
		}
		$rows = $result->data['results'] ?? null;
		$row = is_array( $rows ) && 1 === count( $rows ) ? ( $rows[0] ?? null ) : null;
		if ( ! is_array( $row ) || ! array_is_list( $row ) || 4 !== count( $row ) ) {
			return AnalyticsResponse::failure( 'invalid_response' );
		}
		foreach ( $row as $count ) {
			if ( ! is_int( $count ) || $count < 0 ) {
				return AnalyticsResponse::failure( 'invalid_response' );
			}
		}
		return AnalyticsResponse::success( array( 'pageviews' => $row[0], 'pageleaves' => $row[1], 'pages' => $row[2], 'sessions' => $row[3], 'host' => $host, 'checkedAtUtc' => gmdate( 'Y-m-d H:i:s' ) ) );
	}

	/** Stable pinned version; today is explicitly UTC and host-specific. */
	private static function live_query( string $host ): string {
		return "SELECT toString(toDate(toTimeZone(now(), 'UTC'))) AS report_date, countIf(event = '\$pageview') AS pageviews, uniqIf(person_id, event = '\$pageview') AS visitors, uniqIf(\$session_id, event = '\$pageview' AND notEmpty(coalesce(\$session_id, ''))) AS sessions, countIf(event = '\$pageleave') AS pageleaves FROM events WHERE event IN ('\$pageview', '\$pageleave') AND timestamp >= toStartOfDay(toTimeZone(now(), 'UTC')) AND timestamp <= now() AND properties.\$host = '" . $host . "'";
	}

	public function setup_live_report( #[\SensitiveParameter] Profile $profile, string $host ): AnalyticsResponse {
		if ( ! LiveEndpoint::valid_host( $host ) ) {
			return AnalyticsResponse::failure( 'invalid_site_host' );
		}
		$name = LiveEndpoint::endpoint_name( $host );
		$url = Profile::HOSTS[ $profile->region ] . '/api/projects/' . $profile->project_id . '/endpoints/';
		$query = self::live_query( $host );
		$existing = $this->analytics_request( $profile, $url . $name . '/?version=' . LiveEndpoint::ENDPOINT_VERSION );
		if ( ! $existing->ok ) {
			if ( 'not_found' !== $existing->error ) {
				return $existing;
			}
			$body = wp_json_encode( array(
				'name' => $name,
				'description' => 'WP HogKit: aggregate traffic since midnight UTC for ' . $host . '. Site-specific, includes test accounts.',
				'query' => array( 'kind' => 'HogQLQuery', 'query' => $query ),
				'data_freshness_seconds' => LiveEndpoint::FRESHNESS,
				'is_materialized' => false,
				'is_active' => true,
			) );
			if ( ! is_string( $body ) ) {
				return AnalyticsResponse::failure( 'invalid_request' );
			}
			$created = $this->analytics_request( $profile, $url, $body, 201 );
			if ( ! $created->ok ) {
				return $created;
			}
			$existing = $this->analytics_request( $profile, $url . $name . '/?version=' . LiveEndpoint::ENDPOINT_VERSION );
		}
		if ( ! $existing->ok ) {
			return $existing;
		}
		// Never attach to a conflicting or edited query.
		$definition = $existing->data['query'] ?? null;
		if ( ! is_array( $definition ) || 'HogQLQuery' !== ( $definition['kind'] ?? null ) || $query !== ( $definition['query'] ?? null ) ) {
			return AnalyticsResponse::failure( 'endpoint_conflict' );
		}
		return $this->live_report( $profile, $host );
	}

	public function live_report( #[\SensitiveParameter] Profile $profile, string $host ): AnalyticsResponse {
		if ( ! LiveEndpoint::valid_host( $host ) ) {
			return AnalyticsResponse::failure( 'invalid_site_host' );
		}
		$url = Profile::HOSTS[ $profile->region ] . '/api/environments/' . $profile->project_id . '/endpoints/' . LiveEndpoint::endpoint_name( $host ) . '/run?version=' . LiveEndpoint::ENDPOINT_VERSION;
		$result = $this->analytics_request( $profile, $url );
		if ( ! $result->ok ) {
			return $result;
		}
		$columns = array( 'report_date', 'pageviews', 'visitors', 'sessions', 'pageleaves' );
		$rows = $result->data['results'] ?? null;
		if ( ! is_array( $rows ) || 1 !== count( $rows ) || ! isset( $rows[0] ) || ! is_array( $rows[0] ) ) {
			return AnalyticsResponse::failure( 'invalid_response' );
		}
		$row = $rows[0];
		if ( array_is_list( $row ) ) {
			if ( $columns !== ( $result->data['columns'] ?? null ) || count( $columns ) !== count( $row ) ) {
				return AnalyticsResponse::failure( 'invalid_response' );
			}
			$row = array_combine( $columns, $row );
		}
		if ( ! isset( $row['report_date'] ) || ! is_string( $row['report_date'] ) || gmdate( 'Y-m-d' ) !== $row['report_date'] ) {
			return AnalyticsResponse::failure( 'live_date_stale' );
		}
		$data = array( 'date' => $row['report_date'], 'host' => $host, 'fetchedAtUtc' => gmdate( 'Y-m-d H:i:s' ) );
		foreach ( array_slice( $columns, 1 ) as $field ) {
			$count = $row[ $field ] ?? null;
			if ( ! is_int( $count ) || $count < 0 ) {
				return AnalyticsResponse::failure( 'invalid_response' );
			}
			$data[ $field ] = $count;
		}
		return AnalyticsResponse::success( $data );
	}

	public function setup_advanced_web_analytics( #[\SensitiveParameter] Profile $profile, string $host, string $timezone ): AnalyticsResponse {
		if ( ! AdvancedWebAnalyticsEndpoint::valid_host( $host ) || ! AdvancedWebAnalyticsEndpoint::valid_timezone( $timezone ) ) {
			return AnalyticsResponse::failure( 'invalid_advanced_analytics_target' );
		}
		$query = AdvancedWebAnalyticsEndpoint::query( $host, $timezone );
		$name  = AdvancedWebAnalyticsEndpoint::endpoint_name( $host, $timezone );
		$url   = Profile::HOSTS[ $profile->region ] . '/api/projects/' . $profile->project_id . '/endpoints/';
		$existing = $this->analytics_request( $profile, $url . $name . '/?version=' . AdvancedWebAnalyticsEndpoint::VERSION, null, 200, 20, AdvancedWebAnalyticsEndpoint::MAX_DEFINITION_RESPONSE );
		if ( ! $existing->ok ) {
			if ( 'not_found' !== $existing->error ) {
				return self::advanced_stage( $existing, 'advanced_endpoint_lookup' );
			}
			$body = wp_json_encode( array(
				'name'                    => $name,
				'description'             => 'WP HogKit: bounded, site-host-scoped aggregate Web Analytics for 1, 7, 30 and 90 complete days. No raw event export.',
				'query'                   => array( 'kind' => 'HogQLQuery', 'query' => $query ),
				'data_freshness_seconds'  => AdvancedWebAnalyticsEndpoint::FRESHNESS,
				'is_materialized'         => false,
				'is_active'               => true,
			) );
			if ( ! is_string( $body ) ) {
				return AnalyticsResponse::failure( 'invalid_request' );
			}
			$created = $this->analytics_request( $profile, $url, $body, 201, 20, AdvancedWebAnalyticsEndpoint::MAX_DEFINITION_RESPONSE );
			if ( ! $created->ok ) {
				return self::advanced_stage( $created, 'advanced_endpoint_create' );
			}
			$existing = $this->analytics_request( $profile, $url . $name . '/?version=' . AdvancedWebAnalyticsEndpoint::VERSION, null, 200, 20, AdvancedWebAnalyticsEndpoint::MAX_DEFINITION_RESPONSE );
		}
		if ( ! $existing->ok ) {
			return self::advanced_stage( $existing, 'advanced_endpoint_lookup' );
		}
		$definition = $existing->data['query'] ?? null;
		if ( ! is_array( $definition ) || 'HogQLQuery' !== ( $definition['kind'] ?? null ) || $query !== ( $definition['query'] ?? null ) ) {
			return AnalyticsResponse::failure( 'endpoint_conflict' );
		}
		return $this->advanced_web_analytics_report( $profile, $host, $timezone );
	}

	public function advanced_web_analytics_report( #[\SensitiveParameter] Profile $profile, string $host, string $timezone ): AnalyticsResponse {
		if ( ! AdvancedWebAnalyticsEndpoint::valid_host( $host ) || ! AdvancedWebAnalyticsEndpoint::valid_timezone( $timezone ) ) {
			return AnalyticsResponse::failure( 'invalid_advanced_analytics_target' );
		}
		$body = wp_json_encode( array( 'limit' => AdvancedWebAnalyticsEndpoint::MAX_ROWS ) );
		if ( ! is_string( $body ) ) {
			return AnalyticsResponse::failure( 'invalid_request' );
		}
		$name = AdvancedWebAnalyticsEndpoint::endpoint_name( $host, $timezone );
		$url  = Profile::HOSTS[ $profile->region ] . '/api/environments/' . $profile->project_id . '/endpoints/' . $name . '/run?version=' . AdvancedWebAnalyticsEndpoint::VERSION;
		return self::advanced_stage( $this->analytics_request( $profile, $url, $body, 200, 30, AdvancedWebAnalyticsEndpoint::MAX_RESPONSE ), 'advanced_endpoint_run' );
	}

	/** Distinguish invalid requests without disclosing remote response bodies. */
	private static function advanced_stage( AnalyticsResponse $result, string $stage ): AnalyticsResponse {
		if ( $result->ok ) {
			return $result;
		}
		if ( 400 === $result->http_status ) {
			return AnalyticsResponse::failure( $stage . '_rejected', 400 );
		}
		if ( 'invalid_response' === $result->error ) {
			return AnalyticsResponse::failure( $stage . '_invalid_response' );
		}
		return $result;
	}

	/** Read official aggregate heatmap coordinates; never return session/person records. */
	public function heatmap( #[\SensitiveParameter] Profile $profile, array $filters ): AnalyticsResponse {
		$url = Profile::HOSTS[ $profile->region ] . '/api/projects/' . $profile->project_id . '/heatmaps/?' . http_build_query( $filters, '', '&', PHP_QUERY_RFC3986 );
		$response = $this->analytics_request( $profile, $url, null, 200, 30, 4000000 );
		if ( ! $response->ok ) {
			return $response;
		}
		$rows = $response->data['results'] ?? null;
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 10000 ) {
			return AnalyticsResponse::failure( 'invalid_response' );
		}
		$points = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				return AnalyticsResponse::failure( 'invalid_response' );
			}
			$scroll = 'scrolldepth' === $filters['type'];
			$x = $scroll ? 0 : ( $row['pointer_relative_x'] ?? null );
			$y = $scroll ? ( $row['scroll_depth_bucket'] ?? null ) : ( $row['pointer_y'] ?? null );
			$count = $scroll ? ( $row['cumulative_count'] ?? null ) : ( $row['count'] ?? null );
			$fixed = $scroll ? false : ( $row['pointer_target_fixed'] ?? false );
			if ( ! is_numeric( $x ) || ! is_numeric( $y ) || ! is_numeric( $count ) || ! is_finite( (float) $x ) || ! is_finite( (float) $y ) || ! is_finite( (float) $count ) || $x < 0 || $x > 1 || $y < 0 || $y > 1000000 || $count < 0 || $count > 9007199254740991 || ! in_array( $fixed, array( true, false, 0, 1 ), true ) ) {
				return AnalyticsResponse::failure( 'invalid_response' );
			}
			$points[] = array( 'xPercentage' => (float) $x, 'y' => (float) $y, 'count' => (float) $count, 'targetFixed' => (bool) $fixed );
		}
		return AnalyticsResponse::success( array( 'points' => $points, 'truncated' => true === ( $response->data['has_more'] ?? false ) || count( $points ) === 10000 ) );
	}

	private function analytics_request( #[\SensitiveParameter] Profile $profile, string $url, ?string $body = null, int $expected_status = 200, int $timeout = 20, int $response_limit = self::MAX_RESPONSE ): AnalyticsResponse {
		try {
			$args = array(
					'timeout'             => $timeout,
					'redirection'         => 0,
					'sslverify'           => true,
					'reject_unsafe_urls'  => true,
					'limit_response_size' => $response_limit,
					'cookies'             => array(),
					'user-agent'          => 'WP HogKit/' . WPHOGKIT_VERSION,
					'headers'             => array(
						'Authorization' => 'Bearer ' . $profile->bearer(),
						'Accept'        => 'application/json',
					),
			);
			if ( null !== $body ) {
				$args['headers']['Content-Type'] = 'application/json';
				$args['body'] = $body;
				$response = wp_safe_remote_post( $url, $args );
			} else {
				$response = wp_safe_remote_get( $url, $args );
			}
		} catch ( \Throwable $error ) {
			return AnalyticsResponse::failure( 'network' );
		}
		if ( is_wp_error( $response ) ) {
			return AnalyticsResponse::failure( 'network' );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $expected_status !== $status ) {
			return AnalyticsResponse::failure(
				match ( true ) {
					401 === $status => 'unauthorized',
					403 === $status => 'forbidden',
					404 === $status => 'not_found',
					429 === $status => 'throttled',
					$status >= 300 && $status < 400 => 'redirect',
					$status >= 500 && $status < 600 => 'remote_error',
					default => 'request_failed',
				},
				$status
			);
		}
		$type = wp_remote_retrieve_header( $response, 'content-type' );
		$json = wp_remote_retrieve_body( $response );
		if ( strlen( $json ) >= $response_limit ) {
			return AnalyticsResponse::failure( 'response_too_large' );
		}
		if ( ! is_string( $type ) || 'application/json' !== strtolower( trim( explode( ';', $type, 2 )[0] ) ) ) {
			return AnalyticsResponse::failure( 'invalid_response' );
		}
		$data = json_decode( $json, true, 32 );
		if ( ! is_array( $data ) || array_is_list( $data ) ) {
			return AnalyticsResponse::failure( 'invalid_response' );
		}
		return AnalyticsResponse::success( $data );
	}
}
