<?php
/**
 * Remove only recognized local foundation records on a supported single site.
 *
 * @package WPHogKit
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( is_multisite() ) {
	return;
}

// Definition-only, legacy-compatible identifiers; independent of active bootstrap.
require_once __DIR__ . '/src/Core/Storage/Identifiers.php';

use WPHogKit\Core\Storage\Identifiers;

if ( ! Identifiers::known_schema( get_option( Identifiers::SCHEMA_OPTION, null ) ) ) {
	return; // Unknown/missing schema: never remove newer or unrecognized data.
}

// Only the known v1 envelope is owned by this version.
$wphogkit_connection = get_option( Identifiers::CONNECTION_OPTION, null );
if ( is_array( $wphogkit_connection ) && isset( $wphogkit_connection['version'] ) && 1 === $wphogkit_connection['version'] ) {
	delete_option( Identifiers::CONNECTION_OPTION );
}
$wphogkit_tracking = get_option( Identifiers::TRACKING_OPTION, null );
if ( is_array( $wphogkit_tracking ) && 4 === count( $wphogkit_tracking ) &&
	1 === ( $wphogkit_tracking['version'] ?? null ) &&
	is_string( $wphogkit_tracking['region'] ?? null ) && in_array( $wphogkit_tracking['region'], array( 'eu', 'us' ), true ) &&
	is_string( $wphogkit_tracking['project_id'] ?? null ) && 1 === preg_match( '/\A[1-9][0-9]{0,15}\z/D', $wphogkit_tracking['project_id'] ) &&
	is_string( $wphogkit_tracking['token'] ?? null ) && 1 === preg_match( '/\Aphc_[A-Za-z0-9._~-]{16,512}\z/D', $wphogkit_tracking['token'] ) ) {
	delete_option( Identifiers::TRACKING_OPTION );
}
$wphogkit_preferences = get_option( Identifiers::TRACKING_PREFERENCES_OPTION, null );
if ( is_array( $wphogkit_preferences ) && 4 === count( $wphogkit_preferences ) && 1 === ( $wphogkit_preferences['version'] ?? null ) &&
	in_array( $wphogkit_preferences['audience'] ?? null, array( 'all', 'exclude_admins', 'exclude_logged_in' ), true ) &&
	in_array( $wphogkit_preferences['storage'] ?? null, array( 'default', 'localStorage', 'memory', 'cookieless' ), true ) &&
	in_array( $wphogkit_preferences['profiles'] ?? null, array( 'default', 'never' ), true ) ) {
	delete_option( Identifiers::TRACKING_PREFERENCES_OPTION );
}
$wphogkit_live = get_option( Identifiers::LIVE_REPORT_OPTION, null );
if ( is_array( $wphogkit_live ) && 4 === count( $wphogkit_live ) && 1 === ( $wphogkit_live['version'] ?? null ) &&
	in_array( $wphogkit_live['region'] ?? null, array( 'eu', 'us' ), true ) &&
	is_string( $wphogkit_live['project_id'] ?? null ) && 1 === preg_match( '/\A[1-9][0-9]{0,15}\z/D', $wphogkit_live['project_id'] ) &&
	is_string( $wphogkit_live['host'] ?? null ) && 1 === preg_match( '/\A[a-z0-9.-]{1,253}\z/D', $wphogkit_live['host'] ) ) {
	delete_option( Identifiers::LIVE_REPORT_OPTION );
}
$wphogkit_advanced = get_option( Identifiers::ADVANCED_ANALYTICS_OPTION, null );
if ( is_array( $wphogkit_advanced ) && 5 === count( $wphogkit_advanced ) && in_array( $wphogkit_advanced['version'] ?? null, array( 1, 2, 3 ), true ) &&
	in_array( $wphogkit_advanced['region'] ?? null, array( 'eu', 'us' ), true ) &&
	is_string( $wphogkit_advanced['project_id'] ?? null ) && 1 === preg_match( '/\A[1-9][0-9]{0,15}\z/D', $wphogkit_advanced['project_id'] ) &&
	is_string( $wphogkit_advanced['host'] ?? null ) && 1 === preg_match( '/\A[a-z0-9.-]{1,253}\z/D', $wphogkit_advanced['host'] ) &&
	is_string( $wphogkit_advanced['timezone'] ?? null ) && 1 === preg_match( '/\A[A-Za-z_+-]+(?:\/[A-Za-z0-9_+-]+)*\z/D', $wphogkit_advanced['timezone'] ) ) {
	delete_option( Identifiers::ADVANCED_ANALYTICS_OPTION );
}
delete_option( Identifiers::SETTINGS_OPTION );
delete_option( Identifiers::SCHEMA_OPTION );
$wphogkit_modules = get_option( Identifiers::MODULES_OPTION, null );
if ( null === $wphogkit_modules || ( is_array( $wphogkit_modules ) && ! array_diff_key( $wphogkit_modules, array( 'web-analytics' => true, 'heatmaps' => true ) ) && count( array_filter( $wphogkit_modules, static fn( $flag ): bool => true === $flag ) ) === count( $wphogkit_modules ) ) ) {
	delete_option( Identifiers::MODULES_OPTION );
}
$wphogkit_cache = get_option( Identifiers::CACHE_OPTION, null );
if ( is_array( $wphogkit_cache ) && 2 === count( $wphogkit_cache ) && 1 === ( $wphogkit_cache['version'] ?? null ) && isset( $wphogkit_cache['entries'] ) && is_array( $wphogkit_cache['entries'] ) ) {
	delete_option( Identifiers::CACHE_OPTION );
}
delete_metadata( 'user', 0, Identifiers::preference_key(), '', true );

$wphogkit_admin = get_role( 'administrator' );
if ( $wphogkit_admin instanceof WP_Role ) {
	foreach ( Identifiers::CAPABILITIES as $wphogkit_cap ) {
		$wphogkit_admin->remove_cap( $wphogkit_cap );
	}
}
