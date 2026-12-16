<?php
/**
 * Remove only the known foundation records on a supported single-site install.
 * No historical archive or custom tables exist in this version.
 *
 * @package WPHogKit
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Network cleanup is deliberately not implemented. Fail conservatively.
if ( is_multisite() ) {
	return;
}

$wphogkit_schema = get_option( 'wphogkit_schema_version', false );
if ( 1 !== $wphogkit_schema && '1' !== $wphogkit_schema ) {
	return; // Unknown schema: never delete newer/foreign records.
}

delete_option( 'wphogkit_settings' );
delete_option( 'wphogkit_schema_version' );
delete_metadata( 'user', 0, 'wphogkit_preferences_' . (int) get_current_network_id() . '_' . (int) get_current_blog_id(), '', true );

$wphogkit_admin = get_role( 'administrator' );
if ( $wphogkit_admin instanceof WP_Role ) {
	foreach ( array( 'wphogkit_view_dashboard', 'wphogkit_manage_settings', 'wphogkit_view_diagnostics' ) as $wphogkit_cap ) {
		$wphogkit_admin->remove_cap( $wphogkit_cap );
	}
}
