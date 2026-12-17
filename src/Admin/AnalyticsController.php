<?php
/**
 * Authenticated on-demand analytics query endpoint.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Admin;

use WPHogKit\Analytics\AnalyticsService;
use WPHogKit\Analytics\AdvancedAnalyticsReport;
use WPHogKit\Analytics\LiveReport;
use WPHogKit\Core\Connection\Connection;
use WPHogKit\Core\Security\PermissionPolicy;
use WPHogKit\Core\Storage\ModuleSettings;
use WPHogKit\Core\Storage\Settings;

final class AnalyticsController {
	public const ACTION = 'wphogkit_analytics';

	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle' ) );
	}

	public function handle(): void {
		if ( ! PermissionPolicy::can_manage_settings() ) {
			wp_send_json_error( array( 'code' => 'forbidden' ), 403 );
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method || ! check_ajax_referer( self::ACTION, '_ajax_nonce', false ) ) {
			wp_send_json_error( array( 'code' => 'invalid_request' ), 403 );
		}
		if ( ! Settings::is_ready() ) {
			wp_send_json_error( array( 'code' => 'settings_unavailable' ), 503 );
		}
		try {
			if ( ! isset( ModuleSettings::read()['web-analytics'] ) ) {
				wp_send_json_error( array( 'code' => 'module_disabled' ), 409 );
			}
		} catch ( \Throwable $error ) {
			wp_send_json_error( array( 'code' => 'settings_unavailable' ), 503 );
		}
		$operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_text_field( wp_unslash( $_POST['operation'] ) ) : 'report';
		if ( in_array( $operation, array( 'advanced_enable', 'advanced_disable', 'advanced_report' ), true ) ) {
			$advanced = new AdvancedAnalyticsReport( new Connection() );
			$result = match ( $operation ) {
				'advanced_enable' => $advanced->enable( Settings::read()->cache_bytes ),
				'advanced_disable' => $advanced->disable(),
				default => $advanced->report( Settings::read()->cache_bytes ),
			};
			if ( ! $result->ok ) {
				$status = match ( $result->error ) {
					'forbidden' => 403,
					'unauthorized' => 401,
					'throttled' => 429,
					'endpoint_conflict', 'advanced_disabled', 'not_connected' => 409,
					'invalid_site_host', 'invalid_advanced_analytics_target', 'invalid_project_timezone' => 400,
					'settings_unavailable' => 503,
					default => 502,
				};
				$error = array( 'code' => $result->error );
				if ( isset( $result->http_status ) && $result->http_status > 0 ) {
					$error['http_status'] = $result->http_status;
				}
				wp_send_json_error( $error, $status );
			}
			wp_send_json_success( $result->data );
		}
		if ( 'verify' === $operation ) {
			$result = ( new Connection() )->verify_pageviews();
			if ( ! $result->ok ) {
				wp_send_json_error( array( 'code' => $result->error, 'http_status' => $result->http_status ), 502 );
			}
			wp_send_json_success( $result->data );
		}
		if ( in_array( $operation, array( 'live', 'live_enable', 'live_disable' ), true ) ) {
			$live = new LiveReport();
			$result = match ( $operation ) {
				'live_enable' => $live->enable( Settings::read()->cache_bytes ),
				'live_disable' => $live->disable(),
				default => $live->report( Settings::read()->cache_bytes ),
			};
			if ( ! $result->ok ) {
				wp_send_json_error( array( 'code' => $result->error, 'http_status' => $result->http_status ), 502 );
			}
			wp_send_json_success( $result->data );
		}
		if ( 'report' !== $operation ) {
			wp_send_json_error( array( 'code' => 'invalid_request' ), 400 );
		}
		$days = isset( $_POST['days'] ) && is_string( $_POST['days'] ) ? sanitize_text_field( wp_unslash( $_POST['days'] ) ) : '';
		if ( ! in_array( $days, array( '1', '7', '30', '90' ), true ) ) {
			wp_send_json_error( array( 'code' => 'invalid_range' ), 400 );
		}
		$result = ( new AnalyticsService( new Connection() ) )->report( (int) $days, Settings::read()->cache_bytes );
		if ( ! $result['ok'] ) {
			$status = match ( $result['code'] ) {
				'forbidden' => 403,
				'unauthorized' => 401,
				'throttled' => 429,
				'not_connected' => 409,
				default => 502,
			};
			$error = array( 'code' => $result['code'] );
			if ( isset( $result['http_status'] ) && $result['http_status'] > 0 ) {
				$error['http_status'] = $result['http_status'];
			}
			wp_send_json_error( $error, $status );
		}
		wp_send_json_success( $result['data'] );
	}
}
