<?php
/**
 * Test-only MU plugin: block network calls and fail if HogKit makes one.
 * Not included in distributable.
 */
defined( 'ABSPATH' ) || exit;
// Explicit fixture-only secret, never present in the install ZIP.
define( 'WPHOGKIT_VAULT_KEY', 'hogkit-isolated-fixture-key-not-for-production-2026' );
add_filter( 'pre_http_request', static function ( $preempt, $args, $url ) {
	if ( defined( 'HOGKIT_CI_MOCK_POSTHOG' ) && HOGKIT_CI_MOCK_POSTHOG &&
		'https://eu.posthog.com/api/projects/12345/events_retention/' === $url &&
		'GET' === $args['method'] && 0 === $args['redirection'] && true === $args['sslverify'] &&
		'Bearer phx_fixture_key_not_real_0123456789' === ( $args['headers']['Authorization'] ?? '' ) ) {
		return array( 'headers' => array( 'content-type' => 'application/json' ), 'body' => '{"retention_months":null,"retained_from":null}', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	}
	foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
		if ( isset( $frame['file'] ) && str_contains( str_replace( '\\', '/', $frame['file'] ), '/plugins/wp-hogkit/' ) ) {
			throw new RuntimeException( 'Unexpected external HTTP request from WP HogKit foundation.' );
		}
	}
	return new WP_Error( 'hogkit_ci_offline', 'External HTTP disabled for the isolated fixture.' );
}, PHP_INT_MAX, 3 );

// Test-only authenticated endpoint so a denied editor can submit its OWN
// valid nonce rather than merely failing a cross-user nonce check.
add_action( 'admin_post_hogkit_ci_appearance_nonce', static function () {
	wp_send_json( array( 'nonce' => wp_create_nonce( 'wphogkit_save_appearance' ) ) );
} );

add_action( 'admin_post_hogkit_ci_connection_nonce', static function () {
	wp_send_json( array( 'nonce' => wp_create_nonce( 'wphogkit_connection' ) ) );
} );
