<?php
/** Own-user dashboard configuration and workspace memory. @package WPHogKit */
declare(strict_types=1);

namespace WPHogKit\Admin;

use WPHogKit\Core\Security\PermissionPolicy;
use WPHogKit\Core\Storage\Preferences;
use WPHogKit\Core\Storage\Settings;

final class DashboardPreferencesController {
	public const ACTION = 'wphogkit_dashboard_preferences';
	public const REMEMBER = 'wphogkit_remember_workspace';

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'save' ) );
		add_action( 'wp_ajax_' . self::REMEMBER, array( $this, 'remember' ) );
	}

	public function save(): void {
		PostRequest::guard( PermissionPolicy::can_manage_settings(), self::ACTION );
		if ( ! Settings::is_ready() ) {
			wp_die( esc_html__( 'Settings unavailable.', 'wp-hogkit' ), '', array( 'response' => 503 ) );
		}
		$manager = DashboardState::manager();
		$landing = PostRequest::field( 'landing' );
		if ( ! in_array( $landing, array_merge( array( 'auto', 'overview' ), array_keys( DashboardState::workspaces( $manager ) ) ), true ) ) {
			wp_die( esc_html__( 'Invalid landing page.', 'wp-hogkit' ), '', array( 'response' => 400 ) );
		}
		$hidden = Preferences::dashboard( get_current_user_id() )['hidden'];
		foreach ( DashboardState::widgets( $manager ) as $widget ) {
			$id = $widget['id'];
			$hidden = array_values( array_diff( $hidden, array( $id ) ) );
			if ( '1' !== PostRequest::field( 'widget_' . hash( 'sha256', $id ) ) ) {
				$hidden[] = $id;
			}
		}
		if ( ! Preferences::save_dashboard( get_current_user_id(), $landing, $hidden ) ) {
			wp_die( esc_html__( 'Dashboard preferences could not be saved.', 'wp-hogkit' ), '', array( 'response' => 500 ) );
		}
		wp_safe_redirect( Navigation::url( 'settings' ), 303 );
		exit;
	}

	public function remember(): void {
		if ( ! PermissionPolicy::can_manage_settings() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! check_ajax_referer( self::REMEMBER, '_ajax_nonce', false ) || ! Settings::is_ready() ) {
			wp_send_json_error( array(), 403 );
		}
		$view = PostRequest::field( 'view' );
		if ( ! isset( DashboardState::workspaces( DashboardState::manager() )[ $view ] ) ) {
			wp_send_json_error( array(), 400 );
		}
		if ( ! Preferences::remember( get_current_user_id(), $view ) ) {
			wp_send_json_error( array(), 500 );
		}
		wp_send_json_success();
	}
}
