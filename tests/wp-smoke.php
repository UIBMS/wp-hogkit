<?php
/**
 * Run with wp eval-file tests/wp-smoke.php on an isolated WP installation.
 * No external network or actual PostHog data.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
function hogkit_assert( $condition, $message ) {
	if ( ! $condition ) {
		WP_CLI::error( $message );
	}
}

hogkit_assert( is_plugin_active( 'wp-hogkit/wp-hogkit.php' ), 'Plugin not active.' );
hogkit_assert( '0.0.21' === WPHOGKIT_VERSION && get_plugin_data( WPHOGKIT_FILE )['Version'] === WPHOGKIT_VERSION, 'Wrong version.' );
hogkit_assert( ! wp_script_is( 'wphogkit-posthog-sdk', 'enqueued' ), 'Tracking SDK enqueued before explicit enablement.' );
wphogkit_load_core();
hogkit_assert( \WPHogKit\Core\Storage\Settings::is_ready(), 'Settings missing/malformed.' );
$settings = get_option( 'wphogkit_settings' );
hogkit_assert( 2000000 === $settings['storage']['cache_bytes'], 'Wrong cache default.' );
hogkit_assert( 1000000 === $settings['storage']['diagnostics_bytes'], 'Wrong diagnostic default.' );
hogkit_assert( 50000000 === $settings['storage']['history_bytes'], 'Wrong historical default.' );
hogkit_assert( false === $settings['storage']['history_enabled'] && false === $settings['storage']['scheduled_sync'], 'History/jobs unexpectedly enabled.' );
hogkit_assert( false === $settings['collection_enabled'] && array() === $settings['modules'], 'Collection or module unexpectedly enabled.' );
$manager = new \WPHogKit\Core\Module\ModuleManager( \WPHogKit\Core\Module\Catalog::registry(), \WPHogKit\Core\Storage\Settings::read()->module_intent() );
$manager->boot_admin();
hogkit_assert( 4 === count( $manager->products() ) && 0 === $manager->enabled_count() && array() === $manager->workspaces(), 'Unexpected product catalog/runtime state.' );
foreach ( $manager->products() as $product ) {
	if ( in_array( $product['id'], array( 'web-analytics', 'heatmaps' ), true ) ) {
		hogkit_assert( 'installed' === $product['implementation'] && 'disabled' === $product['intent'] && 'off' === $product['collection'], 'Web Analytics must remain disabled by default.' );
	} else {
		hogkit_assert( 'planned' === $product['implementation'] && 'disabled' === $product['intent'] && 'off' === $product['collection'], 'A planned product is unexpectedly active.' );
	}
}
$admin = get_role( 'administrator' );
$editor = get_role( 'editor' );
foreach ( \WPHogKit\Core\Storage\Identifiers::CAPABILITIES as $cap ) {
	hogkit_assert( $admin->has_cap( $cap ) && ! $editor->has_cap( $cap ), 'Unexpected capability grant.' );
}
$user = get_user_by( 'login', 'hogkit-admin' );
hogkit_assert( $user instanceof WP_User, 'Missing fixture administrator.' );
wp_set_current_user( $user->ID );
hogkit_assert( 'auto' === \WPHogKit\Core\Storage\Preferences::appearance( $user->ID ), 'Theme default incorrect.' );
hogkit_assert( ! \WPHogKit\Core\Storage\Preferences::save_appearance( $user->ID, 'invalid' ), 'Invalid theme saved.' );
hogkit_assert( \WPHogKit\Core\Storage\Preferences::save_appearance( $user->ID, 'dark' ), 'Dark theme not saved.' );
hogkit_assert( 'dark' === \WPHogKit\Core\Storage\Preferences::appearance( $user->ID ), 'Saved theme mismatch.' );
global $wpdb;
$tables = $wpdb->get_col( 'SHOW TABLES' );
foreach ( $tables as $table ) {
	hogkit_assert( ! str_starts_with( $table, $wpdb->prefix . 'hogkit_' ), 'Unexpected custom table.' );
}
foreach ( _get_cron_array() as $hooks ) {
	foreach ( array_keys( $hooks ) as $hook ) {
		hogkit_assert( ! str_starts_with( $hook, 'wphogkit_' ), 'Unexpected scheduled job.' );
	}
}
hogkit_assert( false === get_option( 'wphogkit_secret_envelope', false ), 'Unexpected secret envelope.' );
$viewer = get_user_by( 'login', 'hogkit-viewer' );
hogkit_assert( $viewer instanceof WP_User, 'Missing viewer fixture.' );
$viewer->add_cap( 'manage_options' );
$viewer->add_cap( \WPHogKit\Core\Storage\Identifiers::VIEW_DASHBOARD );
// Simulate the predecessor schema in this isolated installation. Upgrade must
// happen via the authorized HogKit page, not another activation.
$settings['storage']['cache_bytes'] = 3000000;
update_option( 'wphogkit_settings', $settings, false );
update_option( 'wphogkit_schema_version', 1, false );
hogkit_assert( ! \WPHogKit\Core\Storage\Settings::is_ready(), 'Legacy schema unexpectedly treated as current.' );
WP_CLI::success( 'Foundation activation, settings, default-deny policies, role isolation, preference validation, no custom tables/jobs/credentials.' );
