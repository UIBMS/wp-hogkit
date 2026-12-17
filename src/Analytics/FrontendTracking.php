<?php
/**
 * Loads PostHog's browser SDK only while Web Analytics is explicitly enabled.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Analytics;

use WPHogKit\Core\Connection\Connection;
use WPHogKit\Core\Storage\ModuleSettings;

final class FrontendTracking {
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
	}

	public function enqueue(): void {
		if ( is_admin() || is_feed() || is_preview() || wp_doing_ajax() ) {
			return;
		}
		try {
			$modules = ModuleSettings::read();
			if ( ! isset( $modules['web-analytics'] ) ) {
				return;
			}
			$preferences = TrackingPreferences::read();
			if ( ! TrackingPreferences::allowed( $preferences ) ) {
				return;
			}
			$tracking = ( new Connection() )->tracking_configuration();
		} catch ( \Throwable $error ) {
			return;
		}
		if ( null === $tracking ) {
			return;
		}
		$token = wp_json_encode( $tracking['token'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		$host  = wp_json_encode( $tracking['apiHost'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( ! is_string( $token ) || ! is_string( $host ) ) {
			return;
		}
		$sdk_options = TrackingPreferences::sdk_options( $preferences );
		// Explicit site-level opt-in; PostHog enforces project capture URL rules.
		$sdk_options['enable_heatmaps'] = isset( $modules['heatmaps'] );
		$sdk_options['ui_host'] = \WPHogKit\Core\Connection\Profile::HOSTS[ $tracking['region'] ];
		if ( is_string( $tracking['host'] ?? null ) && AdvancedAnalyticsReport::enabled_for_project( $tracking['region'], $tracking['projectId'], $tracking['host'] ) ) {
			$sdk_options['capture_performance'] = array( 'web_vitals' => true );
		}
		$options = wp_json_encode( (object) $sdk_options, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( ! is_string( $options ) ) {
			return;
		}
		$script = str_replace( array( '__WPHOGKIT_TOKEN__', '__WPHOGKIT_HOST__', '__WPHOGKIT_OPTIONS__' ), array( $token, $host, $options ), self::bootstrap() );
		// Use the WordPress script registry to emit this handle only once per page.
		if ( ! wp_script_is( 'wphogkit-posthog-sdk', 'enqueued' ) ) {
			wp_register_script( 'wphogkit-posthog-sdk', false, array(), WPHOGKIT_VERSION, false );
			wp_add_inline_script( 'wphogkit-posthog-sdk', $script );
			wp_enqueue_script( 'wphogkit-posthog-sdk' );
		}
	}

	private static function bootstrap(): string {
		return <<<'JS'
(function (window, document) {
	if (window.posthog && (window.posthog.__loaded || window.posthog.__SV)) return;
	!function (t, e) {
		var o, n, p, r;
		e.__SV || (window.posthog && window.posthog.__loaded) || (window.posthog = e, e._i = [], e.init = function (i, s, a) {
			function g(t, e) { var o = e.split('.'); 2 === o.length && (t = t[o[0]], e = o[1]); t[e] = function () { t.push([e].concat(Array.prototype.slice.call(arguments, 0))); }; }
			p || ((p = t.createElement('script')).type = 'text/javascript', p.crossOrigin = 'anonymous', p.async = !0, p.src = s.api_host.replace('.i.posthog.com', '-assets.i.posthog.com') + '/static/array.js', p.onerror = function () { p = null; }, (r = t.getElementsByTagName('script')[0]), r && r.parentNode ? r.parentNode.insertBefore(p, r) : (t.head || t.documentElement).appendChild(p));
			var u = e;
			if (void 0 !== a) u = e[a] = []; else a = 'posthog';
			u.people = u.people || [];
			Object.defineProperty(u, 'toString', { configurable: true, enumerable: true, writable: true, value: function (loaded) { return 'posthog' + (a !== 'posthog' ? '.' + a : '') + (loaded ? '' : ' (stub)'); } });
			Object.defineProperty(u.people, 'toString', { configurable: true, enumerable: true, writable: true, value: function () { return u.toString(1) + '.people (stub)'; } });
			for (o = 'init capture register register_once register_for_session unregister opt_out_capturing has_opted_out_capturing opt_in_capturing reset isFeatureEnabled getFeatureFlag getFeatureFlagPayload reloadFeatureFlags group identify setPersonProperties setPersonPropertiesForFlags resetPersonPropertiesForFlags setGroupPropertiesForFlags resetGroups onFeatureFlags addFeatureFlagsHandler onSessionId getSurveys getActiveMatchingSurveys renderSurvey canRenderSurvey getNextSurveyStep'.split(' '), n = 0; n < o.length; n++) g(u, o[n]);
			e._i.push([i, s, a]);
		}, e.__SV = 1);
	}(document, window.posthog || []);
	window.posthog.init(__WPHOGKIT_TOKEN__, Object.assign({
		api_host: __WPHOGKIT_HOST__,
		defaults: '2026-08-30',
		capture_pageview: true,
		capture_pageleave: 'if_capture_pageview',
		autocapture: true,
		disable_session_recording: true,
		disable_surveys: true
	}, __WPHOGKIT_OPTIONS__));
})(window, document);
JS;
	}
}
