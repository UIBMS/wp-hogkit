<?php
/**
 * Foundation lifecycle. Native settings only; no custom tables or jobs.
 *
 * @package WPHogKit
 */

namespace WPHogKit\Core\Storage;

defined( 'ABSPATH' ) || exit;

final class Lifecycle {
	public const CAPS = array(
		'wphogkit_view_dashboard',
		'wphogkit_manage_settings',
		'wphogkit_view_diagnostics',
	);

	public static function activate(): void {
		$schema = get_option( Settings::SCHEMA_OPTION, false );
		$data   = get_option( Settings::OPTION, false );
		// Never overwrite an unknown existing schema or settings record.
		if ( false !== $schema && Settings::SCHEMA_VERSION !== $schema && (string) Settings::SCHEMA_VERSION !== $schema ) {
			wp_die( esc_html__( 'WP HogKit cannot activate with an unknown local schema version.', 'wp-hogkit' ) );
		}
		if ( false !== $data && Settings::defaults() !== $data ) {
			wp_die( esc_html__( 'WP HogKit cannot activate over unrecognized foundation settings.', 'wp-hogkit' ) );
		}
		$role = get_role( 'administrator' );
		if ( ! $role instanceof \WP_Role ) {
			wp_die( esc_html__( 'WP HogKit could not find the administrator role.', 'wp-hogkit' ) );
		}
		if ( false === $data ) {
			add_option( Settings::OPTION, Settings::defaults(), '', false );
		}
		if ( false === $schema ) {
			add_option( Settings::SCHEMA_OPTION, Settings::SCHEMA_VERSION, '', false );
		}
		if ( ! Settings::is_ready() ) {
			wp_die( esc_html__( 'WP HogKit could not initialize its local settings.', 'wp-hogkit' ) );
		}
		foreach ( self::CAPS as $cap ) {
			$role->add_cap( $cap );
		}
	}
}
