/*
 * Adapted from PostHog HeatmapCanvas.tsx, ScrollDepthCanvas.tsx,
 * heatmapDataLogic.ts and IframedToolbarBrowser/utils.ts.
 * Copyright (c) 2020-2026 PostHog Inc. MIT Expat.
 * Original authors and full license: posthog-heatmap-license.json.
 * Uses the original heatmap.js v2.0.5 renderer (MIT).
 * WordPress adapter: replaces Kea state and Lemon UI; keeps the native
 * coordinate conversion, gradient, opacity, scroll-depthing and hit radius.
 */
(function () {
	'use strict';
	const { createElement: h, useEffect, useMemo, useRef, useState } = window.wp.element;
	const __ = window.wp.i18n.__;
	const CLICK_RADIUS_PX = 15;
	const HEATMAP_CONFIG = { minOpacity: 0, maxOpacity: 0.8 };
	const MAX_HEATMAP_HEIGHT = 8000;
	const palettes = {
		blue: { '.0': 'rgba(0, 0, 255, 0)', '.100': 'rgba(0, 0, 255, 1)' },
		green: { '.0': 'rgba(0, 255, 0, 0)', '.100': 'rgba(0, 255, 0, 1)' },
		red: { '.0': 'rgba(255, 0, 0, 0)', '.100': 'rgba(255, 0, 0, 1)' },
		default: { '.25': 'rgb(0,0,255)', '0.55': 'rgb(0,255,0)', '0.85': 'yellow', '1.0': 'rgb(255,0,0)' }
	};
	// PostHog heatmapDataLogic heatmapJsData selector.
	function heatmapJsData(elements, analysisWidth, fixedMode) {
		const data = elements.reduce((acc, element) => {
			if (fixedMode === 'hidden' && element.targetFixed) return acc;
			const y = Math.round(element.y);
			const x = Math.round(element.xPercentage * analysisWidth);
			acc.push({ x, y, value: element.count });
			return acc;
		}, []);
		return { min: 0, max: data.reduce((max, { value }) => Math.max(max, value), 0), data };
	}
	// PostHog ScrollDepthCanvas.scrollDepthColor, with zero-count guard.
	function scrollDepthColor(count, maxCount, heatmapColorPalette) {
		if (maxCount <= 0) return 'transparent';
		const value = 1 - count / maxCount;
		if (heatmapColorPalette === 'default') {
			const safeValue = Math.max(0, Math.min(1, value));
			const hue = Math.round(260 * safeValue);
			return 'hsl(' + hue + ', 100%, 50%)';
		}
		const rgba = [0, 0, 0, count / maxCount];
		switch (heatmapColorPalette) {
			case 'red': rgba[0] = 255; break;
			case 'green': rgba[1] = 255; break;
			case 'blue': rgba[2] = 255; break;
		}
		return 'rgba(' + rgba.join(', ') + ')';
	}
	function HeatmapCanvas({ points, width, height, palette, maximum }) {
		const ref = useRef(null);
		useEffect(() => {
			const container = ref.current;
			if (!container || !window.h337 || !points.length) return;
			// Native PostHog HeatmapCanvas uses heatmapsJs.create and setData.
			const renderer = window.h337.create({ ...HEATMAP_CONFIG, container, gradient: palettes[palette] || palettes.default });
			const data = heatmapJsData(points, width, 'relative');
			renderer.setData({ ...data, max: maximum || data.max || 1 });
			return () => { container.replaceChildren(); };
		}, [points, width, height, palette, maximum]);
		return h('div', { ref, className: 'hk-ph-canvas', style: { width, height } });
	}
	function ScrollDepthCanvas({ points, palette }) {
		const sorted = points.slice().sort((a, b) => a.y - b.y);
		const maxCount = sorted[0]?.count || 0;
		return h('div', { className: 'hk-ph-depth' }, sorted.map(({ y, count }, i) => {
			const top = sorted[i - 1]?.y || 0;
			return h('div', { key: i, className: 'hk-ph-depth-band', title: maxCount ? (count / maxCount * 100).toPrecision(4) + '% ' + __('scrolled this far', 'wp-hogkit') : '', style: { top, height: Math.max(0, Math.min(y, MAX_HEATMAP_HEIGHT) - top), backgroundColor: scrollDepthColor(count, maxCount, palette) } });
		}));
	}
	function HeatmapPreview({ url, points, width, palette, type, fixedMode, loaded, truncated }) {
		const frame = useRef(null);
		const [pageHeight, setPageHeight] = useState(800);
		const [scroll, setScroll] = useState(0);
		const [hover, setHover] = useState(null);
		const [previewError, setPreviewError] = useState(false);
		useEffect(() => { setHover(null); }, [points, type]);
		const height = width < 500 ? 780 : 800;
		const canvasHeight = Math.min(MAX_HEATMAP_HEIGHT, Math.max(height, pageHeight, Math.ceil((points.reduce((max, point) => Math.max(max, point.y), 0) + 100) / 100) * 100));
		const fixed = useMemo(() => fixedMode === 'fixed' ? points.filter(p => p.targetFixed && p.y < height) : [], [points, fixedMode, height]);
		const relative = useMemo(() => points.filter(p => (!p.targetFixed || fixedMode === 'relative') && p.y < MAX_HEATMAP_HEIGHT), [points, fixedMode]);
		const max = points.reduce((m, p) => Math.max(m, p.count), 0);
		const maxScroll = Math.max(0, Math.min(pageHeight, MAX_HEATMAP_HEIGHT) - height);
		function onLoad() {
			try {
				const doc = frame.current.contentDocument;
				if (!doc?.documentElement || !doc.body || doc.location.origin !== new URL(url).origin) throw new Error('preview');
				// Full page height, measured at the selected CSS-pixel viewport.
				setPageHeight(Math.max(doc.documentElement.scrollHeight, doc.body.scrollHeight, height));
				frame.current.contentWindow.scrollTo(0, 0);
				setPreviewError(false);
			} catch { setPreviewError(true); }
			setScroll(0);
		}
		function seek(value) {
			const next = Math.max(0, Math.min(maxScroll, value));
			try { frame.current.contentWindow.scrollTo(0, next); } catch { setPreviewError(true); }
			setScroll(next);
			setHover(null);
		}
		function hit(e) {
			if (!loaded || previewError) return;
			const rect = e.currentTarget.getBoundingClientRect();
			const x = e.clientX - rect.left;
			const y = e.clientY - rect.top;
			if (type === 'scrolldepth') {
				const sorted = points.slice().sort((a, b) => a.y - b.y);
				const element = sorted.find((p, i) => y + scroll >= (sorted[i - 1]?.y || 0) && y + scroll < p.y);
				const first = sorted[0]?.count || 0;
				setHover(first ? ((element?.count || 0) / first * 100).toPrecision(4) + '% ' + __('scrolled this far', 'wp-hogkit') : null);
				return;
			}
			let total = 0;
			// PostHog HeatmapCanvas.handleCanvasClick nearby point distance.
			for (const point of points) {
				if (point.targetFixed && fixedMode === 'hidden') continue;
				const visualX = point.xPercentage * width;
				const visualY = point.y - (point.targetFixed && fixedMode === 'fixed' ? 0 : scroll);
				if (Math.sqrt(Math.pow(x - visualX, 2) + Math.pow(y - visualY, 2)) <= CLICK_RADIUS_PX) total += point.count;
			}
			setHover(total ? total.toLocaleString() + ' · ' + __('nearby interactions', 'wp-hogkit') : null);
		}
		return h('div', { className: 'hk-ph-preview-wrap' },
			h('div', { className: 'hk-ph-scrollbar' }, h('label', null, __('Page scroll', 'wp-hogkit') + ' · ' + Math.round(scroll) + ' px'), h('input', { type: 'range', min: 0, max: maxScroll, value: Math.min(scroll, maxScroll), onChange: e => seek(Number(e.target.value)), disabled: maxScroll <= 0 })),
			previewError ? h('p', { role: 'alert' }, __('The page preview is unavailable or redirected outside the site. Open it in PostHog instead.', 'wp-hogkit')) : null,
			h('div', { className: 'hk-ph-scroll-x' }, h('div', { className: 'hk-ph-viewport', style: { width, height }, onMouseMove: hit, onMouseLeave: () => setHover(null), onWheel: e => seek(scroll + e.deltaY) },
				h('iframe', { ref: frame, src: url, title: __('Public page preview', 'wp-hogkit'), sandbox: 'allow-same-origin', referrerPolicy: 'no-referrer', onLoad, style: { width, height }, tabIndex: -1 }),
				loaded && !previewError && points.length ? h('div', { className: 'hk-ph-overlay', style: { width, height } },
					h('div', { className: 'hk-ph-document', style: { width, height: canvasHeight, top: -scroll } },
						type === 'scrolldepth' ? h(ScrollDepthCanvas, { points, palette }) : h(HeatmapCanvas, { points: relative, width, height: canvasHeight, palette, maximum: max })),
					type !== 'scrolldepth' && fixed.length ? h(HeatmapCanvas, { points: fixed, width, height, palette, maximum: max }) : null) : null,
				hover ? h('div', { className: 'hk-ph-hover', role: 'status' }, hover) : null)),
			truncated ? h('p', { role: 'status' }, __('Coordinate limit reached; only the hottest 10,000 points are displayed.', 'wp-hogkit')) : null,
			pageHeight > MAX_HEATMAP_HEIGHT || points.some(p => p.y > MAX_HEATMAP_HEIGHT) ? h('p', null, __('The native renderer limits the overlay to 8,000 CSS pixels.', 'wp-hogkit')) : null);
	}
	window.WPHogKitHeatmap = { HeatmapPreview, heatmapJsData, scrollDepthColor };
})();
