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
