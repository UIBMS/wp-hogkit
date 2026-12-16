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
delete_option( Identifiers::SETTINGS_OPTION );
delete_option( Identifiers::SCHEMA_OPTION );
$wphogkit_modules = get_option( Identifiers::MODULES_OPTION, null );
if ( null === $wphogkit_modules || array() === $wphogkit_modules || array( 'web-analytics' => true ) === $wphogkit_modules ) {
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
