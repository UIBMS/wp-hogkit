<?php
/**
 * Shared Product Center catalog; unimplemented products remain planned.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Module;

use WPHogKit\Analytics\WebAnalyticsModule;

final class Catalog {
	/** @return array<string,string> */
	public static function groups(): array {
		return array(
			'analytics'           => __( 'Analytics', 'wp-hogkit' ),
			'behavior'            => __( 'Behavior', 'wp-hogkit' ),
			'experience'          => __( 'Experience', 'wp-hogkit' ),
			'observability'       => __( 'Observability', 'wp-hogkit' ),
			'data-and-automation' => __( 'Data and automation', 'wp-hogkit' ),
			'ai-and-intelligence' => __( 'AI and intelligence', 'wp-hogkit' ),
		);
	}

	public static function registry(): ModuleRegistry {
		return new ModuleRegistry(
			array(
				new ModuleDescriptor( 'web-analytics', __( 'Web Analytics', 'wp-hogkit' ), __( 'Website traffic reports and automatic tracking', 'wp-hogkit' ), 'analytics', WPHOGKIT_VERSION, ModuleDescriptor::CONTRACT, array(), array( 'web-analytics-report' ), array(), array( 'web-analytics' ) ),
				new ModuleDescriptor( 'product-analytics', __( 'Product Analytics', 'wp-hogkit' ), __( 'Events, funnels and retention', 'wp-hogkit' ), 'analytics' ),
				new ModuleDescriptor( 'marketing-analytics', __( 'Marketing Analytics', 'wp-hogkit' ), __( 'Campaign attribution and performance', 'wp-hogkit' ), 'analytics' ),
				new ModuleDescriptor( 'session-replay', __( 'Session Replay', 'wp-hogkit' ), __( 'Session recordings', 'wp-hogkit' ), 'behavior' ),
				new ModuleDescriptor( 'heatmaps', __( 'Heatmaps', 'wp-hogkit' ), __( 'Page interactions and scroll depth', 'wp-hogkit' ), 'behavior' ),
				new ModuleDescriptor( 'feature-flags', __( 'Feature Flags', 'wp-hogkit' ), __( 'Conditional functionality', 'wp-hogkit' ), 'experience' ),
				new ModuleDescriptor( 'experiments', __( 'Experiments', 'wp-hogkit' ), __( 'A/B testing', 'wp-hogkit' ), 'experience' ),
				new ModuleDescriptor( 'surveys', __( 'Surveys', 'wp-hogkit' ), __( 'Visitor feedback', 'wp-hogkit' ), 'experience' ),
				new ModuleDescriptor( 'support', __( 'Support', 'wp-hogkit' ), __( 'Customer conversations', 'wp-hogkit' ), 'experience' ),
				new ModuleDescriptor( 'error-tracking', __( 'Error Tracking', 'wp-hogkit' ), __( 'Browser and server errors', 'wp-hogkit' ), 'observability' ),
				new ModuleDescriptor( 'logs', __( 'Logs', 'wp-hogkit' ), __( 'Application logs', 'wp-hogkit' ), 'observability' ),
				new ModuleDescriptor( 'tracing', __( 'Tracing', 'wp-hogkit' ), __( 'Request performance', 'wp-hogkit' ), 'observability' ),
				new ModuleDescriptor( 'application-metrics', __( 'Application Metrics', 'wp-hogkit' ), __( 'Performance measurements', 'wp-hogkit' ), 'observability' ),
				new ModuleDescriptor( 'workflows', __( 'Workflows', 'wp-hogkit' ), __( 'Communication and automation', 'wp-hogkit' ), 'data-and-automation' ),
				new ModuleDescriptor( 'data-warehouse', __( 'Data Warehouse', 'wp-hogkit' ), __( 'Data integrations', 'wp-hogkit' ), 'data-and-automation' ),
				new ModuleDescriptor( 'data-pipelines', __( 'Data Pipelines', 'wp-hogkit' ), __( 'Destinations and transformations', 'wp-hogkit' ), 'data-and-automation' ),
				new ModuleDescriptor( 'endpoints', __( 'Endpoints', 'wp-hogkit' ), __( 'Versioned reporting APIs', 'wp-hogkit' ), 'data-and-automation' ),
				new ModuleDescriptor( 'replay-vision', __( 'Replay Vision', 'wp-hogkit' ), __( 'Session intelligence', 'wp-hogkit' ), 'ai-and-intelligence' ),
				new ModuleDescriptor( 'ai-observability', __( 'AI Observability', 'wp-hogkit' ), __( 'AI usage and performance', 'wp-hogkit' ), 'ai-and-intelligence' ),
				new ModuleDescriptor( 'ai-evaluations', __( 'AI Evaluations', 'wp-hogkit' ), __( 'AI quality measurement', 'wp-hogkit' ), 'ai-and-intelligence' ),
				new ModuleDescriptor( 'inbox', __( 'Inbox', 'wp-hogkit' ), __( 'Recommendations', 'wp-hogkit' ), 'ai-and-intelligence' ),
			),
			array(
				'web-analytics' => static fn(): ModuleInterface => new WebAnalyticsModule(),
			)
		);
	}
}
