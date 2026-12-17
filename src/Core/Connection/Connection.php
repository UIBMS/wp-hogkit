<?php
/**
 * Explicit connection operations; local metadata only in read paths.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Core\Connection;

use WPHogKit\Core\Storage\Identifiers;

final class Connection {
	public function __construct( private readonly Transport $transport = new Transport() ) {}

	/** @return array<string,mixed> No key, ciphertext, or remote response in browser data. */
	public function summary( bool $details = false ): array {
		$record = get_option( Identifiers::CONNECTION_OPTION, null );
		$state  = array( 'state' => 'unconfigured' );
		if ( null !== $record ) {
			try {
				$opened = Vault::open( $record );
				$state  = array( 'state' => 'saved' );
				if ( $details ) {
					$state['region']     = $opened['profile']->region;
					$state['projectId']  = $opened['profile']->project_id;
					$state['verifiedAt'] = gmdate( 'Y-m-d H:i:s', $opened['verified_at'] );
					$state['trackingReady'] = TrackingToken::ready( $opened['profile']->region, $opened['profile']->project_id );
				}
			} catch ( \Throwable $error ) {
				$state = array( 'state' => 'locked' );
			}
		}
		if ( $details ) {
			$state['vaultAvailable'] = Vault::available();
			$state['canRemove']      = Vault::understood( $record );
			$state['canReplace']     = null === $record || $state['canRemove'];
		}
		return $state;
	}

	/** Verify the candidate before saving; failed replacement leaves old record intact. */
	public function connect( #[\SensitiveParameter] Profile $profile ): Result {
		$record = get_option( Identifiers::CONNECTION_OPTION, null );
		if ( null !== $record && ! Vault::understood( $record ) ) {
			return Result::Locked;
		}
		if ( ! Vault::available() ) {
			return Result::CryptoUnavailable;
		}
		$result = $this->transport->probe( $profile );
		if ( Result::Verified !== $result ) {
			return $result;
		}
		$token = $this->transport->project_token( $profile );
		try {
			$sealed = Vault::seal( $profile, time() );
			// Single native option replacement. A retest never rewrites credentials.
			update_option( Identifiers::CONNECTION_OPTION, $sealed, false );
			if ( get_option( Identifiers::CONNECTION_OPTION, null ) !== $sealed ) {
				return Result::StorageFailed;
			}
			if ( null !== $token && TrackingToken::save( $profile->region, $profile->project_id, $token ) ) {
				return Result::Saved;
			}
			if ( ! TrackingToken::ready( $profile->region, $profile->project_id ) ) {
				TrackingToken::clear();
				return Result::SavedTrackingUnavailable;
			}
			return Result::Saved;
		} catch ( \Throwable $error ) {
			return Result::StorageFailed;
		}
	}

	/** Manual recheck verifies access and synchronizes the public token without rewriting private credentials. */
	public function test(): Result {
		$record = get_option( Identifiers::CONNECTION_OPTION, null );
		if ( null === $record ) {
			return Result::Missing;
		}
		try {
			$opened = Vault::open( $record );
		} catch ( \Throwable $error ) {
			return Result::Locked;
		}
		$result = $this->transport->probe( $opened['profile'] );
		if ( Result::Verified !== $result ) {
			return $result;
		}
		$profile = $opened['profile'];
		$token   = $this->transport->project_token( $profile );
		if ( null !== $token && TrackingToken::save( $profile->region, $profile->project_id, $token ) ) {
			return Result::Verified;
		}
		return TrackingToken::ready( $profile->region, $profile->project_id ) ? Result::Verified : Result::VerifiedTrackingUnavailable;
	}

	/** @return array{apiHost:string,token:string,region:string,projectId:string,host:?string}|null */
	public function tracking_configuration(): ?array {
		$record = get_option( Identifiers::CONNECTION_OPTION, null );
		try {
			$profile = Vault::open( $record )['profile'];
		} catch ( \Throwable $error ) {
			return null;
		}
		$token = TrackingToken::for_project( $profile->region, $profile->project_id );
		return null === $token ? null : array(
			'apiHost' => $profile->ingestion_host(),
			'token'   => $token,
			'region'  => $profile->region,
			'projectId' => $profile->project_id,
			'host' => LiveEndpoint::host(),
		);
	}

	/** Retrieve aggregate heatmap points without exposing the private credential. */
	public function heatmap( array $filters ): AnalyticsResponse {
		try {
			$profile = Vault::open( get_option( Identifiers::CONNECTION_OPTION, null ) )['profile'];
		} catch ( \Throwable $error ) {
			return AnalyticsResponse::failure( 'not_connected' );
		}
		return $this->transport->heatmap( $profile, $filters );
	}

	/** Read the supported Web Analytics digest without returning credentials to callers. */
	public function web_analytics_digest( int $days ): AnalyticsResponse {
		$record = get_option( Identifiers::CONNECTION_OPTION, null );
		if ( null === $record ) {
			return AnalyticsResponse::failure( 'not_connected' );
		}
		try {
			$opened = Vault::open( $record );
		} catch ( \Throwable $error ) {
			return AnalyticsResponse::failure( 'connection_locked' );
		}
		return $this->transport->web_analytics_digest( $opened['profile'], $days );
	}

	/** Manually verify actual recent pageviews for this site's configured host. */
	public function verify_pageviews(): AnalyticsResponse {
		$record = get_option( Identifiers::CONNECTION_OPTION, null );
		try {
			$profile = Vault::open( $record )['profile'];
		} catch ( \Throwable $error ) {
			return AnalyticsResponse::failure( 'connection_locked' );
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return is_string( $host ) ? $this->transport->verify_pageviews( $profile, strtolower( $host ) ) : AnalyticsResponse::failure( 'invalid_site_host' );
	}

	public function setup_live_report(): AnalyticsResponse {
		return $this->request_live_report( true );
	}

	public function live_report(): AnalyticsResponse {
		return $this->request_live_report( false );
	}

	/** Explicit setup creates one fixed, site-host-scoped aggregate Endpoint. */
	public function setup_advanced_web_analytics(): AnalyticsResponse {
		try {
			$profile = Vault::open( get_option( Identifiers::CONNECTION_OPTION, null ) )['profile'];
		} catch ( \Throwable $error ) {
			return AnalyticsResponse::failure( 'connection_locked' );
		}
		$host = LiveEndpoint::host();
		if ( null === $host ) {
			return AnalyticsResponse::failure( 'invalid_site_host' );
		}
		$digest = $this->transport->web_analytics_digest( $profile, 30 );
		if ( ! $digest->ok ) {
			return $digest;
		}
		$metadata = $digest->data['metadata'] ?? null;
		$timezone = is_array( $metadata ) && is_string( $metadata['timezone'] ?? null ) ? $metadata['timezone'] : 'UTC';
		if ( ! AdvancedWebAnalyticsEndpoint::valid_timezone( $timezone ) ) {
			return AnalyticsResponse::failure( 'invalid_project_timezone' );
		}
		$result = $this->transport->setup_advanced_web_analytics( $profile, $host, $timezone );
		if ( ! $result->ok ) {
			return $result;
		}
		return AnalyticsResponse::success( array_merge( $result->data, array( 'enabled' => true, 'timezone' => $timezone ) ) );
	}

	/** Run an already enabled aggregate Endpoint; never creates or edits it. */
	public function advanced_web_analytics_report( string $timezone ): AnalyticsResponse {
		try {
			$profile = Vault::open( get_option( Identifiers::CONNECTION_OPTION, null ) )['profile'];
		} catch ( \Throwable $error ) {
			return AnalyticsResponse::failure( 'connection_locked' );
		}
		$host = LiveEndpoint::host();
		if ( null === $host ) {
			return AnalyticsResponse::failure( 'invalid_site_host' );
		}
		return $this->transport->advanced_web_analytics_report( $profile, $host, $timezone );
	}

	private function request_live_report( bool $setup ): AnalyticsResponse {
		try {
			$profile = Vault::open( get_option( Identifiers::CONNECTION_OPTION, null ) )['profile'];
		} catch ( \Throwable $error ) {
			return AnalyticsResponse::failure( 'connection_locked' );
		}
		$host = LiveEndpoint::host();
		if ( null === $host ) {
			return AnalyticsResponse::failure( 'invalid_site_host' );
		}
		return $setup ? $this->transport->setup_live_report( $profile, $host ) : $this->transport->live_report( $profile, $host );
	}

	public function disconnect(): Result {
		$record = get_option( Identifiers::CONNECTION_OPTION, null );
		if ( null === $record ) {
			TrackingToken::clear();
			return Result::Removed;
		}
		if ( ! Vault::understood( $record ) ) {
			return Result::Locked;
		}
		delete_option( Identifiers::CONNECTION_OPTION );
		if ( null !== get_option( Identifiers::CONNECTION_OPTION, null ) ) {
			return Result::StorageFailed;
		}
		TrackingToken::clear();
		return Result::Removed;
	}
}
