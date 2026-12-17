<?php
/**
 * Authenticated per-user heatmap display preferences.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Admin;

use WPHogKit\Core\Security\PermissionPolicy;
use WPHogKit\Core\Storage\Preferences;
use WPHogKit\Core\Storage\Settings;

final class HeatmapPreferencesController {
	public const ACTION = 'wphogkit_heatmap_preferences';

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'save' ) );
	}

	public function save(): void {
		PostRequest::guard( PermissionPolicy::can_manage_settings(), self::ACTION );
		if ( ! Settings::is_ready() ) {
			wp_die( esc_html__( 'WP HogKit local settings are unavailable.', 'wp-hogkit' ), '', array( 'response' => 503 ) );
		}
		$accuracy = PostRequest::field( 'accuracy' );
		$exclude = PostRequest::field( 'exclude_test' );
		$values = array(
			'aggregation' => PostRequest::field( 'aggregation' ),
			'accuracy' => preg_match( '/\A[0-9]{2,3}\z/D', $accuracy ) ? (int) $accuracy : 0,
			'palette' => PostRequest::field( 'palette' ),
			'fixedMode' => PostRequest::field( 'fixed_mode' ),
			'excludeTest' => '1' === $exclude,
		);
		if ( ! in_array( $exclude, array( '0', '1' ), true ) || ! Preferences::valid_heatmaps( $values ) ) {
			wp_die( esc_html__( 'Invalid heatmap preferences.', 'wp-hogkit' ), '', array( 'response' => 400 ) );
		}
		if ( ! Preferences::save_heatmaps( get_current_user_id(), $values ) ) {
			wp_die( esc_html__( 'WP HogKit could not save heatmap preferences.', 'wp-hogkit' ), '', array( 'response' => 500 ) );
		}
		wp_safe_redirect( Navigation::url( 'settings' ) . '#hk-heatmap-settings' );
		exit;
	}
}
