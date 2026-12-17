<?php
/**
 * Canonical persistent identifiers. Definition-only; safe for uninstall on
 * older PHP hosts supported by WordPress.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Storage;

final class Identifiers {
	public const SCHEMA_OPTION     = 'wphogkit_schema_version';
	public const SETTINGS_OPTION   = 'wphogkit_settings';
	public const CONNECTION_OPTION = 'wphogkit_secret_envelope';
	public const TRACKING_OPTION   = 'wphogkit_public_project';
	public const MODULES_OPTION    = 'wphogkit_module_intent';
	public const TRACKING_PREFERENCES_OPTION = 'wphogkit_tracking_preferences';
	public const LIVE_REPORT_OPTION = 'wphogkit_live_report';
	public const ADVANCED_ANALYTICS_OPTION = 'wphogkit_advanced_analytics';
	public const CACHE_OPTION      = 'wphogkit_analytics_cache';
	public const LEGACY_SCHEMA     = 1;
	public const PREVIOUS_SCHEMA   = 2;
	public const CURRENT_SCHEMA    = 3;

	public const VIEW_DASHBOARD   = 'wphogkit_view_dashboard';
	public const MANAGE_SETTINGS  = 'wphogkit_manage_settings';
	public const VIEW_DIAGNOSTICS = 'wphogkit_view_diagnostics';
	public const CAPABILITIES     = array( self::VIEW_DASHBOARD, self::MANAGE_SETTINGS, self::VIEW_DIAGNOSTICS );

	public static function preference_key(): string {
		return 'wphogkit_preferences_' . (int) get_current_network_id() . '_' . (int) get_current_blog_id();
	}

	/** @param mixed $value Stored option (WordPress may return numeric strings). */
	public static function known_schema( $value ): bool {
		return in_array( $value, array( self::LEGACY_SCHEMA, (string) self::LEGACY_SCHEMA, self::PREVIOUS_SCHEMA, (string) self::PREVIOUS_SCHEMA, self::CURRENT_SCHEMA, (string) self::CURRENT_SCHEMA ), true );
	}

	/** @param mixed $value Stored option. */
	public static function current_schema( $value ): bool {
		return self::CURRENT_SCHEMA === $value || (string) self::CURRENT_SCHEMA === $value;
	}
}
