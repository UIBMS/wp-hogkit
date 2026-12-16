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
		try {
			$sealed = Vault::seal( $profile, time() );
			// Single native option replacement. A retest never rewrites credentials.
			update_option( Identifiers::CONNECTION_OPTION, $sealed, false );
			return get_option( Identifiers::CONNECTION_OPTION, null ) === $sealed ? Result::Saved : Result::StorageFailed;
		} catch ( \Throwable $error ) {
			return Result::StorageFailed;
		}
	}

	/** Manual recheck is read-only, including locally. */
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
		return $this->transport->probe( $opened['profile'] );
	}

	/** Execute bundled analytics queries without returning credentials to callers. */
	public function query( string $hogql ): QueryResponse {
		$record = get_option( Identifiers::CONNECTION_OPTION, null );
		if ( null === $record ) {
			return QueryResponse::failure( 'not_connected' );
		}
		try {
			$opened = Vault::open( $record );
		} catch ( \Throwable $error ) {
			return QueryResponse::failure( 'connection_locked' );
		}
		return $this->transport->query( $opened['profile'], $hogql );
	}

	public function disconnect(): Result {
		$record = get_option( Identifiers::CONNECTION_OPTION, null );
		if ( null === $record ) {
			return Result::Removed;
		}
		if ( ! Vault::understood( $record ) ) {
			return Result::Locked;
		}
		delete_option( Identifiers::CONNECTION_OPTION );
		return null === get_option( Identifiers::CONNECTION_OPTION, null ) ? Result::Removed : Result::StorageFailed;
	}
}
