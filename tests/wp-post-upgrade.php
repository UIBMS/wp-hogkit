<?php
/** Real WordPress fixture: confirm marker-only migration and preference isolation. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}
wphogkit_load_core();
if ( ! \WPHogKit\Core\Storage\Settings::is_ready() || 3000000 !== \WPHogKit\Core\Storage\Settings::read()->cache_bytes ) {
	WP_CLI::error( 'Migration not completed or existing quota reset.' );
}
$admin = get_user_by( 'login', 'hogkit-admin' );
$viewer = get_user_by( 'login', 'hogkit-viewer' );
$editor = get_user_by( 'login', 'hogkit-editor' );
if ( 'light' !== \WPHogKit\Core\Storage\Preferences::appearance( $admin->ID ) || 'dark' !== \WPHogKit\Core\Storage\Preferences::appearance( $viewer->ID ) || 'auto' !== \WPHogKit\Core\Storage\Preferences::appearance( $editor->ID ) ) {
	WP_CLI::error( 'Preference isolation failed.' );
}
WP_CLI::success( 'Schema migration and own-user preference isolation verified.' );
