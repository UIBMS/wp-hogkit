<?php
/**
 * Test-only MU plugin: block network calls and fail if HogKit makes one.
 * Not included in distributable.
 */
defined( 'ABSPATH' ) || exit;
add_filter( 'pre_http_request', static function ( $preempt ) {
	foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
		if ( isset( $frame['file'] ) && str_contains( str_replace( '\\', '/', $frame['file'] ), '/plugins/wp-hogkit/' ) ) {
			throw new RuntimeException( 'Unexpected external HTTP request from WP HogKit foundation.' );
		}
	}
	return new WP_Error( 'hogkit_ci_offline', 'External HTTP disabled for the isolated fixture.' );
}, PHP_INT_MAX );

// Test-only authenticated endpoint so a denied editor can submit its OWN
// valid nonce rather than merely failing a cross-user nonce check.
add_action( 'admin_post_hogkit_ci_appearance_nonce', static function () {
	wp_send_json( array( 'nonce' => wp_create_nonce( 'wphogkit_save_appearance' ) ) );
} );
