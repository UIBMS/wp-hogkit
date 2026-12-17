<?php
/**
 * Explicit manager-only product activation.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Admin;

use WPHogKit\Core\Security\PermissionPolicy;
use WPHogKit\Core\Storage\ModuleSettings;

final class ModuleController {
	public const ACTION = 'wphogkit_module';

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	public function handle(): void {
		PostRequest::guard( PermissionPolicy::can_manage_settings(), self::ACTION );
		$id = PostRequest::field( 'module_id' );
		if ( ! in_array( $id, array( 'web-analytics', 'heatmaps' ), true ) ) {
			wp_die( esc_html__( 'Unknown WP HogKit product.', 'wp-hogkit' ), '', array( 'response' => 400 ) );
		}
		$operation = PostRequest::field( 'operation' );
		if ( ! in_array( $operation, array( 'enable', 'disable' ), true ) ) {
			wp_die( esc_html__( 'Invalid product action.', 'wp-hogkit' ), '', array( 'response' => 400 ) );
		}
		try {
			$saved = ModuleSettings::set( $id, 'enable' === $operation );
		} catch ( \Throwable $error ) {
			$saved = false;
		}
		if ( ! $saved ) {
			wp_die( esc_html__( 'WP HogKit could not save the product setting.', 'wp-hogkit' ), '', array( 'response' => 503 ) );
		}
		wp_safe_redirect( Navigation::url( 'products' ), 303 );
		exit;
	}
}
