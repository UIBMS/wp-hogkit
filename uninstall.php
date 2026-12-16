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
delete_option( Identifiers::SETTINGS_OPTION );
delete_option( Identifiers::SCHEMA_OPTION );
delete_metadata( 'user', 0, Identifiers::preference_key(), '', true );

$wphogkit_admin = get_role( 'administrator' );
if ( $wphogkit_admin instanceof WP_Role ) {
	foreach ( Identifiers::CAPABILITIES as $wphogkit_cap ) {
		$wphogkit_admin->remove_cap( $wphogkit_cap );
	}
}
