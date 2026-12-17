<?php
/**
 * WordPress-focused product catalog; only agreed integrations are listed.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Module;

use WPHogKit\Analytics\WebAnalyticsModule;
use WPHogKit\Heatmaps\HeatmapsModule;

final class Catalog {
	/** @return array<string,string> */
	public static function groups(): array {
		return array(
			'analytics'           => __( 'Analytics', 'wp-hogkit' ),
			'behavior'            => __( 'Behavior', 'wp-hogkit' ),
			'experience'          => __( 'Experience', 'wp-hogkit' ),
		);
	}

	public static function registry(): ModuleRegistry {
		return new ModuleRegistry(
			array(
				new ModuleDescriptor( 'web-analytics', __( 'Web Analytics', 'wp-hogkit' ), __( 'Website traffic reports and automatic tracking', 'wp-hogkit' ), 'analytics', WPHOGKIT_VERSION, ModuleDescriptor::CONTRACT, array(), array( 'web-analytics-report' ), array(), array( 'web-analytics' ) ),
				new ModuleDescriptor( 'heatmaps', __( 'Heatmaps', 'wp-hogkit' ), __( 'Official PostHog heatmaps, clickmaps and scrollmaps', 'wp-hogkit' ), 'behavior', WPHOGKIT_VERSION, ModuleDescriptor::CONTRACT, array(), array(), array( 'heatmaps' ), array( 'heatmaps' ) ),
				new ModuleDescriptor( 'session-replay', __( 'Session Replay', 'wp-hogkit' ), __( 'Session recordings', 'wp-hogkit' ), 'behavior' ),
				new ModuleDescriptor( 'surveys', __( 'Surveys', 'wp-hogkit' ), __( 'Visitor feedback', 'wp-hogkit' ), 'experience' ),
			),
			array(
				'web-analytics' => static fn(): ModuleInterface => new WebAnalyticsModule(),
				'heatmaps' => static fn(): ModuleInterface => new HeatmapsModule(),
			)
		);
	}
}
