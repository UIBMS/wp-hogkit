<?php
/**
 * Authenticated encryption for one non-autoloaded connection record.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Core\Connection;

final class Vault {
	public const VERSION = 1;
	private const CIPHER = 'aes-256-gcm';

	public static function available(): bool {
		return function_exists( 'openssl_encrypt' ) && function_exists( 'openssl_decrypt' ) && in_array( self::CIPHER, openssl_get_cipher_methods(), true ) && null !== self::derive_key();
	}

	private static function derive_key(): ?string {
		// Prefer a dedicated deployment-managed secret. Never derive from DB-backed
		// wp_salt() fallback, a public value, or a built-in default.
		if ( defined( 'WPHOGKIT_VAULT_KEY' ) ) {
			$material = constant( 'WPHOGKIT_VAULT_KEY' );
			if ( ! self::usable_secret( $material ) ) {
				return null;
			}
		} else {
			$key  = defined( 'AUTH_KEY' ) ? constant( 'AUTH_KEY' ) : null;
			$salt = defined( 'AUTH_SALT' ) ? constant( 'AUTH_SALT' ) : null;
			if ( ! self::usable_secret( $key ) || ! self::usable_secret( $salt ) || $key === $salt ) {
				return null;
			}
			$material = $key . "\0" . $salt;
		}
		return hash_hkdf( 'sha256', $material, 32, 'wphogkit/connection/v1', 'wphogkit-vault' );
	}

	private static function usable_secret( mixed $value ): bool {
		return is_string( $value ) && strlen( $value ) >= 32 && '' !== trim( $value ) && ! str_contains( strtolower( $value ), 'put your unique phrase here' );
	}

	private static function aad( string $region, string $project_id, int $verified_at ): string {
		return implode( '|', array( 'wphogkit-connection', self::VERSION, get_current_network_id(), get_current_blog_id(), $region, $project_id, $verified_at ) );
	}

	/** @return array<string,mixed> */
	public static function seal( #[\SensitiveParameter] Profile $profile, int $verified_at ): array {
		$key = self::derive_key();
		if ( null === $key || ! self::available() || $verified_at <= 0 ) {
			throw new \RuntimeException( 'vault_unavailable' );
		}
		$iv         = random_bytes( 12 );
		$tag        = '';
		$ciphertext = openssl_encrypt( $profile->bearer(), self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, self::aad( $profile->region, $profile->project_id, $verified_at ), 16 );
		if ( false === $ciphertext || 16 !== strlen( $tag ) ) {
			throw new \RuntimeException( 'vault_seal_failed' );
		}
		return array(
			'version'     => self::VERSION,
			'region'      => $profile->region,
			'project_id'  => $profile->project_id,
			'verified_at' => $verified_at,
			'iv'          => base64_encode( $iv ),
			'tag'         => base64_encode( $tag ),
			'ciphertext'  => base64_encode( $ciphertext ),
		);
	}

	public static function understood( mixed $record ): bool {
		return is_array( $record ) && ( $record['version'] ?? null ) === self::VERSION;
	}

	/** @return array{profile:Profile,verified_at:int} */
	public static function open( mixed $record ): array {
		$key = self::derive_key();
		if ( null === $key || ! self::available() || ! is_array( $record ) || ! self::understood( $record ) ) {
			throw new \RuntimeException( 'vault_locked' );
		}
		if ( count( $record ) !== 7 || ! isset( $record['region'], $record['project_id'], $record['verified_at'], $record['iv'], $record['tag'], $record['ciphertext'] ) ||
			! is_string( $record['region'] ) || ! is_string( $record['project_id'] ) || ! Profile::valid_target( $record['region'], $record['project_id'] ) ||
			! is_int( $record['verified_at'] ) || $record['verified_at'] <= 0 || ! is_string( $record['iv'] ) || strlen( $record['iv'] ) !== 16 ||
			! is_string( $record['tag'] ) || strlen( $record['tag'] ) !== 24 || ! is_string( $record['ciphertext'] ) || strlen( $record['ciphertext'] ) > 684 ) {
			throw new \RuntimeException( 'vault_invalid' );
		}
		$iv         = base64_decode( $record['iv'], true );
		$tag        = base64_decode( $record['tag'], true );
		$ciphertext = base64_decode( $record['ciphertext'], true );
		if ( false === $iv || 12 !== strlen( $iv ) || false === $tag || 16 !== strlen( $tag ) || false === $ciphertext || strlen( $ciphertext ) < 16 || strlen( $ciphertext ) > 512 ) {
			throw new \RuntimeException( 'vault_invalid' );
		}
		$plaintext = openssl_decrypt( $ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, self::aad( $record['region'], $record['project_id'], $record['verified_at'] ) );
		if ( false === $plaintext || ! Profile::valid_key( $plaintext ) ) {
			throw new \RuntimeException( 'vault_locked' );
		}
		return array(
			'profile'     => new Profile( $record['region'], $record['project_id'], $plaintext ),
			'verified_at' => $record['verified_at'],
		);
	}
}
