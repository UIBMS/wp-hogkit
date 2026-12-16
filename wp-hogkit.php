<?php
/**
 * Plugin Name: WP HogKit - Toolkit for PostHog
 * Description: Modular WordPress integration for PostHog. Read-only analytics; collection inactive.
 * Version: 0.0.5
 * Requires at least: 6.9
 * Requires PHP: 8.3
 * Author: UIBMS
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wp-hogkit
 * Domain Path: /languages
 *
 * @package WPHogKit
 */

defined( 'ABSPATH' ) || exit;

define( 'WPHOGKIT_VERSION', '0.0.5' );
define( 'WPHOGKIT_FILE', __FILE__ );

/**
 * The bootstrap deliberately uses syntax older hosts can parse.
 *
 * @return string Empty when the environment is eligible.
 */
function wphogkit_environment_issue() {
	global $wp_version;
	if ( version_compare( PHP_VERSION, '8.3', '<' ) ) {
		return 'php';
	}
	if ( ! isset( $wp_version ) || version_compare( $wp_version, '6.9', '<' ) ) {
		return 'WordPress';
	}
	if ( is_multisite() ) {
		return 'multisite';
	}
	if ( ! is_readable( __DIR__ . '/src/Bootstrap/Autoloader.php' ) ) {
		return 'files';
	}
	return '';
}

/**
 * Translate only during activation or rendering the admin notice, not when
 * plugins are first included.
 */
function wphogkit_environment_message( $issue ) {
	switch ( $issue ) {
		case 'php':
			return __( 'WP HogKit requires PHP 8.3 or later.', 'wp-hogkit' );
		case 'WordPress':
			return __( 'WP HogKit requires WordPress 6.9 or later.', 'wp-hogkit' );
		case 'multisite':
			return __( 'WP HogKit multisite support is not available in this foundation version.', 'wp-hogkit' );
		case 'files':
			return __( 'WP HogKit files are incomplete. Reinstall the plugin package.', 'wp-hogkit' );
		default:
			return '';
	}
}

/** Load namespaced implementation only on an eligible host. */
function wphogkit_load_core() {
	require_once __DIR__ . '/src/Bootstrap/Autoloader.php';
	\WPHogKit\Bootstrap\Autoloader::register();
}

/** Initialize only the minimal local foundation. No remote requests or jobs. */
function wphogkit_activate( $network_wide = false ) {
	$error = wphogkit_environment_issue();
	if ( $network_wide || '' !== $error ) {
		wp_die( esc_html( $error ? wphogkit_environment_message( $error ) : __( 'Network activation is not supported.', 'wp-hogkit' ) ) );
	}
	wphogkit_load_core();
	try {
		\WPHogKit\Core\Storage\Lifecycle::activate();
	} catch ( Throwable $error ) {
		wp_die( esc_html__( 'WP HogKit could not initialize its local settings. Existing records were not overwritten.', 'wp-hogkit' ) );
	}
}

/** Foundation owns no schedules or capture; leave settings intact. */
function wphogkit_deactivate() {
	// Intentionally empty: future services must explicitly cancel their own work.
}

/** Display a local administrative notice without attempting repair or network calls. */
function wphogkit_environment_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$error = wphogkit_environment_issue();
	if ( '' !== $error ) {
		echo '<div class="notice notice-error"><p>' . esc_html( wphogkit_environment_message( $error ) ) . '</p></div>';
	}
}

register_activation_hook( __FILE__, 'wphogkit_activate' );
register_deactivation_hook( __FILE__, 'wphogkit_deactivate' );

// No operational hooks, SDK, database reads/writes or assets in ordinary frontend requests.
// Admin AJAX is loaded to register the explicit, authenticated analytics action.
if ( is_admin() ) {
	if ( '' !== wphogkit_environment_issue() ) {
		add_action( 'admin_notices', 'wphogkit_environment_notice' );
		add_action( 'network_admin_notices', 'wphogkit_environment_notice' );
	} else {
		wphogkit_load_core();
		add_action( 'plugins_loaded', array( \WPHogKit\Bootstrap\Plugin::class, 'boot' ) );
	}
}
