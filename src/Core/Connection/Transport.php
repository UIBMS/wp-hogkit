<?php
/**
 * Narrow, read-only PostHog transport. No arbitrary URLs, requests or redirects.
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
		try {
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 10,
					'redirection'         => 0,
					'sslverify'           => true,
					'reject_unsafe_urls'  => true,
					'limit_response_size' => self::MAX_RESPONSE,
					'cookies'             => array(),
					'user-agent'          => 'WP HogKit/' . WPHOGKIT_VERSION,
					'headers'             => array(
						'Authorization' => 'Bearer ' . $profile->bearer(),
						'Accept'        => 'application/json',
					),
				)
			);
		} catch ( \Throwable $error ) {
			return Result::Network;
		}
		if ( is_wp_error( $response ) ) {
			return Result::Network;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			return match ( true ) {
				401 === $status => Result::Unauthorized,
				403 === $status => Result::Forbidden,
				404 === $status => Result::NotFound,
				429 === $status => Result::Throttled,
				$status >= 300 && $status < 400 => Result::Redirect,
				$status >= 500 && $status < 600 => Result::RemoteError,
				default => Result::Unexpected,
			};
		}
		$type = wp_remote_retrieve_header( $response, 'content-type' );
		$body = wp_remote_retrieve_body( $response );
		if ( ! is_string( $type ) || 'application/json' !== strtolower( trim( explode( ';', $type, 2 )[0] ) ) || strlen( $body ) >= self::MAX_RESPONSE ) {
			return Result::Unexpected;
		}
		// Only check the documented shape. Never expose or retain response data.
		$data = json_decode( $body, true, 16 );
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
		try {
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 10,
					'redirection'         => 0,
					'sslverify'           => true,
					'reject_unsafe_urls'  => true,
					'limit_response_size' => self::MAX_RESPONSE,
					'cookies'             => array(),
					'user-agent'          => 'WP HogKit/' . WPHOGKIT_VERSION,
					'headers'             => array(
						'Authorization' => 'Bearer ' . $profile->bearer(),
						'Accept'        => 'application/json',
					),
				)
			);
		} catch ( \Throwable $error ) {
			return null;
		}
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$type = wp_remote_retrieve_header( $response, 'content-type' );
		$body = wp_remote_retrieve_body( $response );
		if ( ! is_string( $type ) || 'application/json' !== strtolower( trim( explode( ';', $type, 2 )[0] ) ) || strlen( $body ) >= self::MAX_RESPONSE ) {
			return null;
		}
		$data  = json_decode( $body, true, 16 );
		$token = is_array( $data ) ? ( $data['api_token'] ?? null ) : null;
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
		$query = "SELECT count() FROM events WHERE event = '\$pageview' AND timestamp >= now() - INTERVAL 24 HOUR AND timestamp <= now() AND properties.\$host = '" . $host . "'";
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
		$count = is_array( $rows ) && isset( $rows[0] ) && is_array( $rows[0] ) ? ( $rows[0][0] ?? null ) : null;
		if ( ! is_int( $count ) || $count < 0 ) {
			return AnalyticsResponse::failure( 'invalid_response' );
		}
		return AnalyticsResponse::success( array( 'pageviews' => $count, 'host' => $host, 'checkedAtUtc' => gmdate( 'Y-m-d H:i:s' ) ) );
	}

	private function analytics_request( #[\SensitiveParameter] Profile $profile, string $url, ?string $body = null ): AnalyticsResponse {
		try {
			$args = array(
					'timeout'             => 20,
					'redirection'         => 0,
					'sslverify'           => true,
					'reject_unsafe_urls'  => true,
					'limit_response_size' => self::MAX_RESPONSE,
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
		if ( 200 !== $status ) {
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
		if ( ! is_string( $type ) || 'application/json' !== strtolower( trim( explode( ';', $type, 2 )[0] ) ) || strlen( $json ) >= self::MAX_RESPONSE ) {
			return AnalyticsResponse::failure( 'invalid_response' );
		}
		$data = json_decode( $json, true, 32 );
		if ( ! is_array( $data ) || array_is_list( $data ) ) {
			return AnalyticsResponse::failure( 'invalid_response' );
		}
		return AnalyticsResponse::success( $data );
	}
}
