<?php
/**
 * Explicit installation and idempotent, non-destructive schema upgrade.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Storage;

use WPHogKit\Core\Security\PermissionPolicy;

final class Lifecycle {
	/** Explicit activation is the only path that creates missing settings. */
	public static function activate(): void {
		$role = get_role( 'administrator' );
		if ( ! $role instanceof \WP_Role ) {
			throw new \RuntimeException( 'administrator_role_missing' );
		}
		self::initialize( true );
		foreach ( Identifiers::CAPABILITIES as $cap ) {
			if ( ! $role->has_cap( $cap ) ) {
				$role->add_cap( $cap );
			}
		}
	}

	/** Only called by the authorized HogKit administration screen. */
	public static function upgrade(): void {
		if ( ! PermissionPolicy::can_manage_settings() ) {
			throw new \RuntimeException( 'upgrade_not_authorized' );
		}
		self::initialize( false );
	}

	private static function initialize( bool $allow_install ): void {
		$schema = get_option( Identifiers::SCHEMA_OPTION, null );
		$data   = get_option( Identifiers::SETTINGS_OPTION, null );
		if ( null !== $schema && ! Identifiers::known_schema( $schema ) ) {
			throw new \RuntimeException( 'unsupported_local_schema' );
		}
		// A missing schema marker is only repaired on explicit activation.
		if ( null === $schema && ! $allow_install ) {
			throw new \RuntimeException( 'missing_local_schema' );
		}
		if ( null === $data ) {
			if ( null !== $schema || ! $allow_install ) {
				throw new \RuntimeException( 'missing_local_settings' );
			}
			add_option( Identifiers::SETTINGS_OPTION, Settings::defaults(), '', false );
			$data = get_option( Identifiers::SETTINGS_OPTION, null );
		}
		// v1 and v2 have the same record shape. Validation is widened in v2:
		// do not rewrite existing settings, user preferences or unknown data.
		Settings::validate( $data );
		if ( null === $schema ) {
			add_option( Identifiers::SCHEMA_OPTION, Identifiers::CURRENT_SCHEMA, '', false );
		} elseif ( ! Identifiers::current_schema( $schema ) ) {
			// This is an idempotent marker-only migration, not a general
			// read/modify/write settings transaction. Mixed-version workers
			// must be quiesced on deployment; no runtime settings writer here.
			$latest = get_option( Identifiers::SCHEMA_OPTION, null );
			if ( ! Identifiers::known_schema( $latest ) ) {
				throw new \RuntimeException( 'unsupported_local_schema' );
			}
			if ( ! Identifiers::current_schema( $latest ) ) {
				update_option( Identifiers::SCHEMA_OPTION, Identifiers::CURRENT_SCHEMA, false );
			}
		}
		// Verify persistence and validity, including failed writes.
		Settings::read();
	}
}
