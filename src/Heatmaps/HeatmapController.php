<?php
/** Authenticated, bounded, site-scoped PostHog heatmap requests. @package WPHogKit */
declare(strict_types=1);

namespace WPHogKit\Heatmaps;

use WPHogKit\Admin\PostRequest;
use WPHogKit\Core\Connection\Connection;
use WPHogKit\Core\Security\PermissionPolicy;
use WPHogKit\Core\Storage\Settings;

final class HeatmapController {
	public const ACTION = 'wphogkit_heatmap';

	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle' ) );
	}

	public static function valid_url( string $url ): bool {
		$target = wp_parse_url( $url );
		$home = wp_parse_url( home_url( '/' ) );
		if ( strlen( $url ) > 2048 || ! is_array( $target ) || ! is_array( $home ) || isset( $target['user'] ) || isset( $target['pass'] ) || isset( $target['fragment'] ) ) {
			return false;
		}
		if ( ! in_array( $target['scheme'] ?? '', array( 'http', 'https' ), true ) || ( $target['scheme'] ?? '' ) !== ( $home['scheme'] ?? '' ) || strtolower( $target['host'] ?? '' ) !== strtolower( $home['host'] ?? '' ) || ( $target['port'] ?? null ) !== ( $home['port'] ?? null ) ) {
			return false;
		}
		$path = rawurldecode( $target['path'] ?? '/' );
		if ( preg_match( '~(?:^|/)(?:wp-admin|wp-login\.php|wp-json|xmlrpc\.php)(?:/|$)~i', $path ) || strpos( $path, '..' ) !== false || preg_match( '/[\x00-\x1f\x7f]/', $path ) ) {
			return false;
		}
		if ( isset( $target['query'] ) && ! preg_match( '/\A(?:p|page_id)=[1-9][0-9]*\z/D', $target['query'] ) ) {
			return false;
		}
		return true;
	}

	public function handle(): void {
		if ( ! PermissionPolicy::can_manage_settings() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! check_ajax_referer( self::ACTION, '_ajax_nonce', false ) ) {
			wp_send_json_error( array( 'code' => 'forbidden' ), 403 );
		}
		if ( ! Settings::is_ready() ) {
			wp_send_json_error( array( 'code' => 'settings_unavailable' ), 503 );
		}
		$url = PostRequest::field( 'url' );
		$type = PostRequest::field( 'type' );
		$days = PostRequest::field( 'days' );
		$width = PostRequest::field( 'width' );
		$accuracy = PostRequest::field( 'accuracy' );
		$aggregation = PostRequest::field( 'aggregation' );
		if ( ! self::valid_url( $url ) || ! in_array( $type, array( 'click', 'rageclick', 'deadclick', 'mousemove', 'scrolldepth' ), true ) || ! in_array( $days, array( '1', '7', '14', '30', '90' ), true ) || ! in_array( $width, array( '390', '768', '1024', '1440' ), true ) || ! preg_match( '/\A(?:[1-9][0-9]|100)\z/D', $accuracy ) || ! in_array( $aggregation, array( 'total_count', 'unique_visitors' ), true ) ) {
			wp_send_json_error( array( 'code' => 'invalid_request' ), 400 );
		}
		// Native calculateViewportRange from IframedToolbarBrowser/utils.ts (MIT).
		$width = (int) $width;
		$extra = $width - $width * ( (int) $accuracy / 100 );
		$filters = array(
			'url_exact' => $url,
			'type' => $type,
			'date_from' => '-' . $days . 'd',
			'viewport_width_min' => (int) round( max( 0, $width - $extra ) ),
			'viewport_width_max' => (int) round( $width + $extra ),
			'aggregation' => $aggregation,
			'filter_test_accounts' => '1' === PostRequest::field( 'exclude_test' ) ? 'true' : 'false',
			'limit' => 10000,
		);
		$result = ( new Connection() )->heatmap( $filters );
		if ( ! $result->ok ) {
			wp_send_json_error( array( 'code' => $result->error, 'http_status' => $result->http_status ), 502 );
		}
		wp_send_json_success( $result->data );
	}
}
