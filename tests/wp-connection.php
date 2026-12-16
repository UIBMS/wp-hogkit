<?php
/** Actual WordPress storage/HTTP boundary test with an intercepted PostHog response. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}
define( 'HOGKIT_CI_MOCK_POSTHOG', true );
wphogkit_load_core();

function hogkit_connection_assert( $condition, $message ) {
	if ( ! $condition ) {
		WP_CLI::error( $message );
	}
}

$admin = get_user_by( 'login', 'hogkit-admin' );
wp_set_current_user( $admin->ID );
$service = new \WPHogKit\Core\Connection\Connection();
$profile = new \WPHogKit\Core\Connection\Profile( 'eu', '12345', 'phx_fixture_key_not_real_0123456789' );
$key     = \WPHogKit\Core\Storage\Identifiers::CONNECTION_OPTION;
hogkit_connection_assert( 'unconfigured' === $service->summary()['state'], 'Unexpected credential record.' );
hogkit_connection_assert( \WPHogKit\Core\Connection\Result::Saved === $service->connect( $profile ), 'Verified save failed.' );
$record = get_option( $key );
hogkit_connection_assert( is_array( $record ) && ! str_contains( serialize( $record ), $profile->bearer() ), 'Secret was not encrypted.' );
global $wpdb;
$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $key ) );
hogkit_connection_assert( in_array( $autoload, array( 'no', 'off', 'auto-off' ), true ), 'Credential option is autoloaded.' );
$config = \WPHogKit\Admin\DashboardConfig::build( \WPHogKit\Core\Storage\Settings::read(), 'settings' );
hogkit_connection_assert( 'saved' === $config['connection']['state'] && '12345' === $config['connection']['projectId'] && ! str_contains( wp_json_encode( $config ), $profile->bearer() ) && ! isset( $config['connection']['ciphertext'] ), 'Unsafe dashboard payload.' );
hogkit_connection_assert( \WPHogKit\Core\Connection\Result::Verified === $service->test() && $record === get_option( $key ), 'Retest changed credentials or failed.' );
hogkit_connection_assert( \WPHogKit\Core\Connection\Result::Removed === $service->disconnect() && false === get_option( $key, false ), 'Disconnect failed.' );
hogkit_connection_assert( \WPHogKit\Core\Connection\Result::Saved === $service->connect( $profile ), 'Could not restore isolated fixture for uninstall verification.' );
WP_CLI::success( 'Actual WordPress encrypted non-autoloaded option, intercepted read-only transport, safe configuration, immutable retest, disconnect and fixture for uninstall.' );
