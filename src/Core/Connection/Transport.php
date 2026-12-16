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

	/** Run a single bounded, read-only HogQL query supplied by bundled code. */
	public function query( #[\SensitiveParameter] Profile $profile, string $hogql ): QueryResponse {
		$url = Profile::HOSTS[ $profile->region ] . '/api/projects/' . $profile->project_id . '/query/';
		$body = wp_json_encode(
			array(
				'query' => array(
					'kind'  => 'HogQLQuery',
					'query' => $hogql,
				),
				'name'  => 'WP HogKit web analytics',
			)
		);
		if ( ! is_string( $body ) ) {
			return QueryResponse::failure( 'invalid_request' );
		}
		try {
			$response = wp_safe_remote_post(
				$url,
				array(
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
						'Content-Type'  => 'application/json',
					),
					'body'                => $body,
				)
			);
		} catch ( \Throwable $error ) {
			return QueryResponse::failure( 'network' );
		}
		if ( is_wp_error( $response ) ) {
			return QueryResponse::failure( 'network' );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			return QueryResponse::failure(
				match ( true ) {
					401 === $status => 'unauthorized',
					403 === $status => 'forbidden',
					404 === $status => 'not_found',
					429 === $status => 'throttled',
					$status >= 300 && $status < 400 => 'redirect',
					$status >= 500 && $status < 600 => 'remote_error',
					default => 'query_failed',
				},
				$status
			);
		}
		$type = wp_remote_retrieve_header( $response, 'content-type' );
		$json = wp_remote_retrieve_body( $response );
		if ( ! is_string( $type ) || 'application/json' !== strtolower( trim( explode( ';', $type, 2 )[0] ) ) || strlen( $json ) >= self::MAX_RESPONSE ) {
			return QueryResponse::failure( 'invalid_response' );
		}
		$data = json_decode( $json, true, 32 );
		if ( ! is_array( $data ) || ! isset( $data['results'] ) || ! is_array( $data['results'] ) || ! array_is_list( $data['results'] ) || count( $data['results'] ) > 92 ) {
			return QueryResponse::failure( 'invalid_response' );
		}
		foreach ( $data['results'] as $row ) {
			if ( ! is_array( $row ) || ! array_is_list( $row ) || count( $row ) !== 7 ) {
				return QueryResponse::failure( 'invalid_response' );
			}
		}
		return QueryResponse::success( $data['results'] );
	}
}
