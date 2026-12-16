<?php
/**
 * Validated PostHog connection profile. Never serialize or expose the bearer key.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Core\Connection;

final readonly class Profile {
	public const HOSTS = array(
		'eu' => 'https://eu.posthog.com',
		'us' => 'https://us.posthog.com',
	);
	public const INGESTION_HOSTS = array(
		'eu' => 'https://eu.i.posthog.com',
		'us' => 'https://us.i.posthog.com',
	);

	public function __construct(
		public string $region,
		public string $project_id,
		#[\SensitiveParameter] private string $key,
	) {
		if ( ! self::valid_target( $region, $project_id ) || ! self::valid_key( $key ) ) {
			throw new \InvalidArgumentException( 'invalid_connection_input' );
		}
	}

	public static function valid_target( string $region, string $project_id ): bool {
		return isset( self::HOSTS[ $region ] ) && 1 === preg_match( '/\A[1-9][0-9]{0,15}\z/D', $project_id );
	}

	public static function valid_key( #[\SensitiveParameter] string $key ): bool {
		// Header-safe scoped bearer key; public capture tokens are not read credentials.
		return ! str_starts_with( $key, 'phc_' ) && 1 === preg_match( '/\A[A-Za-z0-9._~-]{16,512}\z/D', $key );
	}

	public function bearer(): string {
		return $this->key;
	}

	public function ingestion_host(): string {
		return self::INGESTION_HOSTS[ $this->region ];
	}

	/** Prevent accidentally persisting objects that contain plaintext keys. */
	public function __serialize(): array {
		throw new \LogicException( 'connection_profile_not_serializable' );
	}

	/** @param array<mixed> $data Serialized data is never accepted. */
	public function __unserialize( array $data ): void {
		throw new \LogicException( 'connection_profile_not_serializable' );
	}

	/** @return array<string,string> */
	public function __debugInfo(): array {
		return array(
			'region'     => $this->region,
			'project_id' => $this->project_id,
			'key'        => '[redacted]',
		);
	}
}
