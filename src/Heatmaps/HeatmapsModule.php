<?php
/**
 * Native PostHog Heatmaps integration and admin workspace.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Heatmaps;

use WPHogKit\Core\Connection\Profile;
use WPHogKit\Core\Module\ModuleAdminRegistry;
use WPHogKit\Core\Module\ModuleInterface;

final class HeatmapsModule implements ModuleInterface {
	public function register_admin( ModuleAdminRegistry $registry ): void {
		$registry->add_workspace( 'heatmaps', __( 'Heatmaps', 'wp-hogkit' ) );
	}

	/** Only public permalink metadata and local connection status; no remote requests. */
	public static function configuration( array $connection, array $intent, bool $available ): array {
		$region = $connection['region'] ?? '';
		$project = $connection['projectId'] ?? '';
		$base = 'saved' === ( $connection['state'] ?? '' ) && Profile::valid_target( $region, $project ) ? Profile::HOSTS[ $region ] . '/project/' . $project : null;
		$enabled = isset( $intent['heatmaps'] );
		$pages = array();
		$home = home_url( '/' );
		if ( $available && null !== $base ) {
			$pages[] = array( 'label' => __( 'Homepage', 'wp-hogkit' ), 'url' => $home );
			$posts = get_posts( array( 'post_type' => array( 'page', 'post' ), 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC' ) );
			foreach ( $posts as $post ) {
				$url = get_permalink( $post );
				if ( is_string( $url ) && $url !== $home ) {
					$pages[] = array( 'label' => wp_strip_all_tags( get_the_title( $post ) ), 'url' => $url );
				}
			}
		}
		return array(
			'enabled' => $enabled,
			'available' => $available,
			'analyticsEnabled' => isset( $intent['web-analytics'] ),
			'trackingReady' => true === ( $connection['trackingReady'] ?? false ),
			'base' => $base,
			'home' => $home,
			 'pages' => $pages,
			'action' => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( HeatmapController::ACTION ),
			'previewNonce' => wp_create_nonce( 'wphogkit_heatmap_preview' ),
		);
	}
}
