/* global wp */
/* WP HogKit foundation; uses the WordPress-provided Element and i18n runtimes. */
(function () {
	'use strict';
	const mount = document.getElementById('wphogkit-root');
	if (!mount || !window.wp || !wp.element || !wp.i18n) return;
	const __ = wp.i18n.__;
	const h = wp.element.createElement;
	const { useEffect, useState } = wp.element;
	const views = {
		overview: __('Dashboard', 'wp-hogkit'),
		analytics: __('Analytics', 'wp-hogkit'),
		heatmaps: __('Heatmaps', 'wp-hogkit'),
		products: __('Product Center', 'wp-hogkit'),
		settings: __('Settings', 'wp-hogkit'),
		diagnostics: __('Diagnostics', 'wp-hogkit')
	};
	const themeValues = ['auto', 'light', 'dark'];
	const isRecord = value => value !== null && typeof value === 'object' && !Array.isArray(value);
	const isText = value => typeof value === 'string' && value.trim().length > 0;
	const isId = value => typeof value === 'string' && /^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/.test(value) && value.length <= 80;
	const safeInteger = value => Number.isSafeInteger(value) && value >= 0;
	function localUrl(value) {
		if (!isText(value)) return null;
		try {
			const url = new URL(value, window.location.href);
			return ['http:', 'https:'].includes(url.protocol) && url.origin === window.location.origin && !url.username && !url.password ? url.href : null;
		} catch {
			return null;
		}
	}
	function normalizeCatalog(raw) {
		if (!isRecord(raw.productGroups) || !Array.isArray(raw.products)) return null;
		const entries = Object.entries(raw.productGroups);
		if (entries.length === 0 || !entries.every(([id, label]) => isId(id) && isText(label))) return null;
		const ids = new Set();
		const groups = new Map(entries.map(([id, label]) => [id, { id, label, products: [] }]));
		const products = raw.products;
		for (const product of products) {
			if (!isRecord(product) || !isId(product.id) || ids.has(product.id) || !groups.has(product.group) || !isText(product.name) || !isText(product.description)) return null;
			if (!['planned', 'installed'].includes(product.implementation) ||
				!['disabled', 'enabled'].includes(product.intent) ||
				!['incomplete', 'configured'].includes(product.configuration) ||
				!['inactive', 'active', 'blocked', 'faulted'].includes(product.adminRuntime) ||
				!isText(product.reason) || product.remote !== 'unknown' || product.collection !== 'off' || product.reporting !== 'unconfigured') return null;
			if (product.implementation === 'planned' && (product.intent !== 'disabled' || product.adminRuntime !== 'inactive')) return null;
			if (product.intent === 'disabled' && product.adminRuntime !== 'inactive') return null;
			ids.add(product.id);
			groups.get(product.group).products.push(product);
		}
		const count = products.filter(product => product.intent === 'enabled').length;
		if (!safeInteger(raw.enabledCount) || raw.enabledCount !== count) return null;
		return { groups: Array.from(groups.values()).filter(group => group.products.length > 0), count };
	}
	const connectionStates = ['unconfigured', 'saved', 'locked'];
	const noticeLabels = {
		saved: __('Project access verified. The server key is saved and the public tracking token is synchronized. Enable Web Analytics in Products to start tracking.', 'wp-hogkit'),
		'saved-tracking-unavailable': __('Connection saved, but HogKit could not retrieve the public tracking token. Use Test & sync tracking to retry.', 'wp-hogkit'),
		verified: __('Connection verified and the public tracking token synchronized.', 'wp-hogkit'),
		'verified-tracking-unavailable': __('Connection verified, but HogKit could not retrieve the public tracking token. Check project:read access and retry.', 'wp-hogkit'),
		removed: __('Local connection removed. Revoke the API key in PostHog if it is no longer needed.', 'wp-hogkit'),
		missing: __('No saved connection to test.', 'wp-hogkit'),
		invalid: __('Enter a valid region, numeric project ID and scoped server API key.', 'wp-hogkit'),
		locked: __('The stored connection cannot be read or uses an unsupported format. Review the vault configuration.', 'wp-hogkit'),
		'crypto-unavailable': __('Secure credential storage is unavailable. Configure a vault key and OpenSSL.', 'wp-hogkit'),
		'storage-failed': __('Connection storage could not be updated. Check the current saved status before retrying.', 'wp-hogkit'),
		unauthorized: __('PostHog refused authentication. Check the API key.', 'wp-hogkit'),
		forbidden: __('PostHog denied project access. Check project authorization and the project:read scope.', 'wp-hogkit'),
		'not-found': __('PostHog could not find this project or endpoint. Check the region and project ID.', 'wp-hogkit'),
		throttled: __('PostHog rate limited the request. Try again later.', 'wp-hogkit'),
		redirect: __('PostHog returned a redirect. The request was stopped.', 'wp-hogkit'),
		network: __('The request failed. Check outbound HTTPS, DNS and TLS on the server.', 'wp-hogkit'),
		'remote-error': __('PostHog returned a server error. Try again later.', 'wp-hogkit'),
		unexpected: __('PostHog returned an unexpected response. No connection was verified.', 'wp-hogkit')
	};
	function normalizeConnection(raw, current) {
		const value = raw.connection;
		if (!['overview', 'settings', 'diagnostics'].includes(current) || !isRecord(value) || !connectionStates.includes(value.state)) return null;
		const state = { state: value.state };
		if (current !== 'settings') return state;
		if (![value.vaultAvailable, value.canRemove, value.canReplace].every(v => typeof v === 'boolean')) return null;
		if (value.state === 'saved') {
			if (!['eu','us'].includes(value.region) || typeof value.projectId !== 'string' || !/^[1-9][0-9]{0,15}$/.test(value.projectId) ||
				typeof value.verifiedAt !== 'string' || !/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(value.verifiedAt) || typeof value.trackingReady !== 'boolean') return null;
			Object.assign(state, { region: value.region, projectId: value.projectId, verifiedAt: value.verifiedAt, trackingReady: value.trackingReady });
		}
		return { ...state, vaultAvailable: value.vaultAvailable, canRemove: value.canRemove, canReplace: value.canReplace };
	}
	// Only public same-site URLs are eligible for the heatmap viewer.
	function heatmapPageUrl(value, home) {
		if (!isText(value) || !isText(home) || value.length > 2048) return null;
		try {
			const root = new URL(home);
			const url = new URL(value, root);
			if (!['http:', 'https:'].includes(url.protocol) || url.origin !== root.origin || url.username || url.password || url.hash || /(?:^|\/)(?:wp-admin|wp-login\.php|wp-json|xmlrpc\.php)(?:\/|$)/i.test(decodeURIComponent(url.pathname))) return null;
			// Plain WordPress permalinks are safe; arbitrary query parameters may contain secrets.
			for (const [key, val] of url.searchParams) if (!['p', 'page_id'].includes(key) || !/^[1-9][0-9]*$/.test(val)) return null;
			return url.href;
		} catch { return null; }
	}
	function normalizeHeatmaps(value) {
		if (!isRecord(value) || !['enabled', 'available', 'analyticsEnabled', 'trackingReady'].every(key => typeof value[key] === 'boolean')) return null;
		const base = typeof value.base === 'string' && /^https:\/\/(eu|us)\.posthog\.com\/project\/[1-9][0-9]{0,15}$/.test(value.base) ? value.base : null;
		const home = heatmapPageUrl(value.home, value.home);
		const pages = home && Array.isArray(value.pages) ? value.pages.slice(0, 101).filter(page => isRecord(page) && isText(page.label) && heatmapPageUrl(page.url, home)).map(page => ({ label: page.label, url: heatmapPageUrl(page.url, home) })) : [];
		return { enabled: value.enabled, available: value.available, analyticsEnabled: value.analyticsEnabled, trackingReady: value.trackingReady, base, home, pages, action: localUrl(value.action), nonce: isText(value.nonce) ? value.nonce : null, previewNonce: isText(value.previewNonce) ? value.previewNonce : null };
	}
	function normalizeHeatmapPreferences(value) {
		const defaults = { aggregation: 'total_count', accuracy: 90, palette: 'default', fixedMode: 'fixed', excludeTest: false };
		if (!isRecord(value) || !['total_count', 'unique_visitors'].includes(value.aggregation) ||
			!Number.isInteger(value.accuracy) || value.accuracy < 10 || value.accuracy > 100 || value.accuracy % 5 !== 0 ||
			!['default', 'red', 'green', 'blue'].includes(value.palette) || !['fixed', 'relative', 'hidden'].includes(value.fixedMode) ||
			typeof value.excludeTest !== 'boolean') return defaults;
		return { aggregation: value.aggregation, accuracy: value.accuracy, palette: value.palette, fixedMode: value.fixedMode, excludeTest: value.excludeTest };
	}
	function normalizeConfig(raw) {
		if (!isRecord(raw) || raw.contract !== 1 || !isText(raw.version) || !isRecord(raw.links) || typeof raw.moduleSettingsAvailable !== 'boolean') return null;
		const links = Object.create(null);
		for (const key of Object.keys(views)) {
			if (Object.hasOwn(raw.links, key)) {
				const url = localUrl(raw.links[key]);
				if (!url) return null;
				links[key] = url;
			}
		}
		if (!links.overview || !links.products) return null;
		const current = typeof raw.view === 'string' && Object.hasOwn(links, raw.view) ? raw.view : 'overview';
		let appearanceAction = null;
		if (isRecord(raw.appearanceAction) && isText(raw.appearanceAction.nonce)) {
			const url = localUrl(raw.appearanceAction.url);
			if (url) appearanceAction = { url, nonce: raw.appearanceAction.nonce };
		}
		const catalog = normalizeCatalog(raw);
		let storage = null;
		if (current === 'settings' && isRecord(raw.storage) && ['cache_bytes', 'diagnostics_bytes', 'history_bytes'].every(key => safeInteger(raw.storage[key]))) {
			storage = { cache_bytes: raw.storage.cache_bytes, diagnostics_bytes: raw.storage.diagnostics_bytes, history_bytes: raw.storage.history_bytes };
		}
		let connectionAction = null;
		if (current === 'settings' && isRecord(raw.connectionAction) && isText(raw.connectionAction.nonce) && typeof raw.connectionAction.secure === 'boolean') {
			const url = localUrl(raw.connectionAction.url);
			if (url) connectionAction = { url, nonce: raw.connectionAction.nonce, secure: raw.connectionAction.secure && new URL(url).protocol === 'https:' };
		}
		const connectionNotice = current === 'settings' && typeof raw.connectionNotice === 'string' && Object.hasOwn(noticeLabels, raw.connectionNotice) ? raw.connectionNotice : null;
		let tracking = { enabled: false, ready: false };
		let trackingPreferences = null;
		let trackingAction = null;
		if (current === 'settings' && isRecord(raw.trackingPreferences) && raw.trackingPreferences.version === 1 &&
			['all', 'exclude_admins', 'exclude_logged_in'].includes(raw.trackingPreferences.audience) &&
			['default', 'localStorage', 'memory', 'cookieless'].includes(raw.trackingPreferences.storage) &&
			['default', 'never'].includes(raw.trackingPreferences.profiles) && isRecord(raw.trackingAction) && isText(raw.trackingAction.nonce)) {
			const url = localUrl(raw.trackingAction.url);
			if (url) {
				trackingPreferences = { audience: raw.trackingPreferences.audience, storage: raw.trackingPreferences.storage, profiles: raw.trackingPreferences.profiles };
				trackingAction = { url, nonce: raw.trackingAction.nonce };
			}
		}
		if (['settings', 'overview'].includes(current) && isRecord(raw.tracking) && typeof raw.tracking.enabled === 'boolean' && typeof raw.tracking.ready === 'boolean') {
			tracking = { enabled: raw.tracking.enabled, ready: raw.tracking.ready };
		}
		let moduleAction = null;
		if (current === 'products' && isRecord(raw.moduleAction) && isText(raw.moduleAction.nonce)) {
			const url = localUrl(raw.moduleAction.url);
			if (url) moduleAction = { url, nonce: raw.moduleAction.nonce };
		}
		let analytics = null;
		if (['analytics', 'overview'].includes(current) && isRecord(raw.analytics) && typeof raw.analytics.enabled === 'boolean' &&
			typeof raw.analytics.moduleSettingsAvailable === 'boolean' && typeof raw.analytics.advancedEnabled === 'boolean' && ['saved', 'unconfigured', 'locked'].includes(raw.analytics.connectionState) && isText(raw.analytics.nonce)) {
			const url = localUrl(raw.analytics.action);
			if (url) analytics = { enabled: raw.analytics.enabled, moduleSettingsAvailable: raw.analytics.moduleSettingsAvailable, connectionState: raw.analytics.connectionState, action: url, nonce: raw.analytics.nonce, trackingReady: raw.analytics.trackingReady === true, liveEnabled: raw.analytics.liveEnabled === true, advancedEnabled: raw.analytics.advancedEnabled, worldMapUrl: localUrl(raw.analytics.worldMapUrl), posthogUrl: ['eu', 'us'].includes(raw.analytics.region) && typeof raw.analytics.projectId === 'string' && /^[1-9][0-9]{0,15}$/.test(raw.analytics.projectId) ? 'https://' + raw.analytics.region + '.posthog.com/project/' + raw.analytics.projectId + '/web' : null };
		}
		const heatmaps = current === 'heatmaps' ? normalizeHeatmaps(raw.heatmaps) : null;
		const activeWorkspaces = {};
		if (isRecord(raw.activeWorkspaces)) {
			for (const [view, label] of Object.entries(raw.activeWorkspaces)) {
				if (Object.hasOwn(links, view) && isText(label) && !['overview', 'products', 'settings', 'diagnostics'].includes(view)) activeWorkspaces[view] = label;
			}
		}
		const widgets = Array.isArray(raw.widgets) ? raw.widgets.filter(widget => isRecord(widget) &&
			typeof widget.id === 'string' && /^[a-z0-9-]{1,80}:[a-z0-9-]{1,80}$/.test(widget.id) &&
			isText(widget.label) && isId(widget.module) && isId(widget.kind) &&
			Object.hasOwn(activeWorkspaces, widget.view) && typeof widget.visible === 'boolean' &&
			typeof widget.field === 'string' && /^widget_[a-f0-9]{64}$/.test(widget.field)) : [];
		const normalizeAction = value => isRecord(value) && isText(value.nonce) && localUrl(value.url) ? { url: localUrl(value.url), nonce: value.nonce } : null;
		const heatmapPreferences = normalizeHeatmapPreferences(raw.heatmapPreferences);
		const heatmapPreferenceAction = current === 'settings' ? normalizeAction(raw.heatmapPreferenceAction) : null;
		const dashboardAction = current === 'settings' ? normalizeAction(raw.dashboardPreferences) : null;
		const landing = raw.dashboardPreferences?.landing;
		const dashboardLanding = ['auto', 'overview', ...Object.keys(activeWorkspaces)].includes(landing) ? landing : 'auto';
		const rememberAction = Object.hasOwn(activeWorkspaces, current) ? normalizeAction(raw.rememberAction) : null;
		return { version: raw.version, current, links, appearance: themeValues.includes(raw.appearance) ? raw.appearance : 'auto', appearanceAction, catalog, storage, connection: normalizeConnection(raw, current), connectionAction, connectionNotice, tracking, trackingPreferences, trackingAction, moduleAction, analytics, heatmaps, heatmapPreferences, heatmapPreferenceAction, activeWorkspaces, widgets, dashboardAction, dashboardLanding, rememberAction, moduleSettingsAvailable: raw.moduleSettingsAvailable };
	}
	let config;
	try {
		config = normalizeConfig(JSON.parse(mount.dataset.config));
	} catch {
		config = null;
	}
	if (!config) {
		mount.textContent = __('WP HogKit configuration could not be loaded. Refresh the page or reinstall matching plugin files.', 'wp-hogkit');
		return;
	}
	const groups = config.catalog?.groups || [];
	const enabledCount = config.catalog?.count ?? null;
	const current = config.current;
	const productLabel = (product) => {
		if (product.implementation === 'installed' && !config.moduleSettingsAvailable) return __('Unavailable', 'wp-hogkit');
		if (product.implementation === 'planned') return __('Planned', 'wp-hogkit');
		if (product.implementation !== 'installed') return __('Unavailable', 'wp-hogkit');
		if (product.intent !== 'enabled') return __('Disabled', 'wp-hogkit');
		switch (product.adminRuntime) {
			case 'active': return __('Admin ready', 'wp-hogkit');
			case 'faulted': return __('Startup failed', 'wp-hogkit');
			case 'blocked': return product.reason === 'configuration_incomplete'
				? __('Setup required', 'wp-hogkit') : __('Dependency unavailable', 'wp-hogkit');
			default: return __('Enabled · inactive', 'wp-hogkit');
		}
	};

	function status(label, value) {
		return h('div', { className: 'hk-row', key: label }, h('span', null, label), h('span', { className: 'hk-status' }, value));
	}
	function section(title, children) {
		return h('section', { className: 'hk-panel' }, h('h2', null, title), children);
	}
	function pageTitle(title, detail) {
		return h('div', { className: 'hk-page-title' }, h('h1', null, title), h('p', null, detail));
	}
	function catalog() {
		return h('div', null,
			pageTitle(views.products, __('Browse PostHog integrations and their local availability.', 'wp-hogkit')),
			enabledCount !== null ? h('p', { className: 'hk-muted' }, __('Products enabled', 'wp-hogkit') + ': ' + enabledCount) : null,
			!config.moduleSettingsAvailable ? h('p', { className: 'hk-feedback', role: 'alert' }, __('Product settings could not be read. No activation controls are available.', 'wp-hogkit')) : null,
			groups.length === 0 ? h('p', null, __('Product catalog unavailable.', 'wp-hogkit')) : h('div', { className: 'hk-catalog' }, groups.map(group => h('section', { className: 'hk-product-group', key: group.id },
				h('h2', null, group.label),
				group.products.map(product => h('div', { className: 'hk-product-row', key: product.id },
					h('div', null, h('h3', null, product.name), h('p', null, product.description)),
					h('div', { className: 'hk-product-actions' },
						h('span', { className: 'hk-status' }, productLabel(product)),
						config.moduleAction && ['web-analytics', 'heatmaps'].includes(product.id) && product.implementation === 'installed' ? h('form', { method: 'post', action: config.moduleAction.url },
							h('input', { type: 'hidden', name: 'action', value: 'wphogkit_module' }),
							h('input', { type: 'hidden', name: '_wpnonce', value: config.moduleAction.nonce }),
							h('input', { type: 'hidden', name: 'module_id', value: product.id }),
							h('input', { type: 'hidden', name: 'operation', value: product.intent === 'enabled' ? 'disable' : 'enable' }),
							h('button', { type: 'submit', className: 'hk-button' }, product.intent === 'enabled' ? __('Disable', 'wp-hogkit') : __('Enable', 'wp-hogkit'))
						) : null
					)
				))
			)))
		);
	}
	function AnalyticsSummary({ widget }) {
		const [report, setReport] = useState(null);
		const [error, setError] = useState('');
		const [loading, setLoading] = useState(true);
		const analytics = config.analytics;
		useEffect(() => {
			if (!analytics || !analytics.enabled || analytics.connectionState !== 'saved') {
				setLoading(false);
				return;
			}
			const controller = new window.AbortController();
			requestAnalytics(analytics, { days: '7' }, controller.signal).then(result => {
				if (!validDigest(result)) throw new Error(analyticsErrors.invalid_response);
				if (!controller.signal.aborted) setReport(result);
			}).catch(reason => {
				if (!controller.signal.aborted) setError(reason instanceof Error ? reason.message : analyticsErrors.default);
			}).finally(() => { if (!controller.signal.aborted) setLoading(false); });
			return () => controller.abort();
		}, [analytics]);
		return section(widget.label, h('div', { className: 'hk-stack' },
			h('p', { className: 'hk-muted' }, __('Last 7 complete days · PostHog project time zone', 'wp-hogkit')),
			loading ? h('p', { role: 'status' }, __('Loading analytics…', 'wp-hogkit')) : null,
			error ? h('p', { className: 'hk-feedback', role: 'alert' }, error) : null,
			report ? h('div', { className: 'hk-metric-grid' }, [
				['visitors', __('Visitors', 'wp-hogkit')], ['pageviews', __('Pageviews', 'wp-hogkit')], ['sessions', __('Sessions', 'wp-hogkit')], ['bounceRate', __('Bounce rate', 'wp-hogkit')]
			].map(([key, label]) => h('div', { className: 'hk-metric-card', key }, h('span', { className: 'hk-muted' }, label), h('strong', null, formatMetricValue(key, report.metrics[key]))))) : null,
			report && report.dataStatus === 'no_sessions' ? h('p', { className: 'hk-muted' }, __('No sessions started in this period.', 'wp-hogkit')) : null,
			h('a', { className: 'hk-button', href: config.links[widget.view] }, __('Open Analytics', 'wp-hogkit'))
		));
	}
	function overview() {
		const enabledProducts = groups.flatMap(group => group.products).filter(product => product.intent === 'enabled');
		const visible = config.widgets.filter(widget => widget.visible);
		const blocked = enabledProducts.filter(product => product.adminRuntime !== 'active');
		const renderers = { 'analytics-summary': AnalyticsSummary };
		return h('div', null,
			pageTitle(views.overview, __('Your active PostHog products', 'wp-hogkit')),
			h('div', { className: 'hk-stack' },
				config.links.settings ? h('div', { className: 'hk-analytics-toolbar' }, h('a', { className: 'hk-button', href: config.links.settings }, __('Customize dashboard', 'wp-hogkit'))) : null,
				visible.length ? h('div', { className: 'hk-overview-grid' }, visible.map(widget => {
					const Renderer = Object.hasOwn(renderers, widget.kind) ? renderers[widget.kind] : null;
					return Renderer ? h(Renderer, { key: widget.id, widget }) : h('section', { className: 'hk-panel', key: widget.id }, h('h2', null, widget.label), h('a', { href: config.links[widget.view] }, __('Open workspace', 'wp-hogkit')));
				})) : h('p', { className: 'hk-muted' }, config.widgets.length ? __('All dashboard widgets are hidden. Customize the dashboard in Settings.', 'wp-hogkit') : __('No active product widgets. Visit Product Center to enable an integration.', 'wp-hogkit')),
				blocked.length ? section(__('Products requiring attention', 'wp-hogkit'), h('div', null, blocked.map(product => status(product.name, productLabel(product))))) : null,
				!enabledProducts.length ? h('a', { className: 'hk-button hk-primary', href: config.links.products }, __('Open Product Center', 'wp-hogkit')) : null
			)
		);
	}
	function connectionLabel() {
		switch (config.connection?.state) {
			case 'saved': return __('Saved · verified at setup', 'wp-hogkit');
			case 'locked': return __('Stored connection unavailable', 'wp-hogkit');
			case 'unconfigured': return __('Not configured', 'wp-hogkit');
			default: return __('Unavailable', 'wp-hogkit');
		}
	}
	function connectionFields(operation) {
		return [
			h('input', { key: 'action', type: 'hidden', name: 'action', value: 'wphogkit_connection' }),
			h('input', { key: 'nonce', type: 'hidden', name: '_wpnonce', value: config.connectionAction.nonce }),
			h('input', { key: 'operation', type: 'hidden', name: 'operation', value: operation })
		];
	}
	function connectionPanel() {
		const c = config.connection;
		const action = config.connectionAction;
		if (!c || !action) return h('p', { role: 'status' }, __('Connection configuration unavailable.', 'wp-hogkit'));
		const enabled = action.secure && c.vaultAvailable && c.canReplace;
		return h('div', { className: 'hk-stack' },
			status(__('Connection status', 'wp-hogkit'), connectionLabel()),
			c.state === 'saved' ? h('div', null,
				status(__('Region', 'wp-hogkit'), c.region === 'eu' ? __('EU Cloud', 'wp-hogkit') : __('US Cloud', 'wp-hogkit')),
				status(__('Project ID', 'wp-hogkit'), c.projectId),
				status(__('Verified at setup (UTC)', 'wp-hogkit'), c.verifiedAt),
				status(__('Server API key', 'wp-hogkit'), __('Stored encrypted', 'wp-hogkit')),
				status(__('Public tracking token', 'wp-hogkit'), c.trackingReady ? __('Synchronized', 'wp-hogkit') : __('Not synchronized', 'wp-hogkit'))
			) : null,
			config.connectionNotice ? h('p', { className: 'hk-feedback', role: 'status' }, noticeLabels[config.connectionNotice]) : null,
			!action.secure ? h('p', { className: 'hk-feedback' }, __('HTTPS is required to enter a server API key.', 'wp-hogkit')) : null,
			!c.vaultAvailable ? h('p', { className: 'hk-feedback' }, __('Secure storage is unavailable. Configure OpenSSL and a unique vault key or WordPress AUTH_KEY and AUTH_SALT.', 'wp-hogkit')) : null,
			!c.canReplace ? h('p', { className: 'hk-feedback' }, __('The stored format is not recognized. Do not overwrite it.', 'wp-hogkit')) : null,
			h('form', { className: 'hk-connection-form', method: 'post', action: action.url },
				connectionFields('connect'),
				h('fieldset', { disabled: !enabled, className: 'hk-fieldset' },
					h('label', { htmlFor: 'hk-region' }, __('PostHog region', 'wp-hogkit')),
					h('select', { id: 'hk-region', name: 'region', defaultValue: c.region || 'eu' },
						h('option', { value: 'eu' }, __('EU Cloud', 'wp-hogkit')),
						h('option', { value: 'us' }, __('US Cloud', 'wp-hogkit'))),
					h('label', { htmlFor: 'hk-project-id' }, __('Project ID', 'wp-hogkit')),
					h('input', { id: 'hk-project-id', name: 'project_id', type: 'text', defaultValue: c.projectId || '', inputMode: 'numeric', pattern: '[1-9][0-9]{0,15}', maxLength: 16, required: true }),
					h('label', { htmlFor: 'hk-api-key' }, c.state === 'saved' ? __('New server API key', 'wp-hogkit') : __('Server API key', 'wp-hogkit')),
					h('input', { id: 'hk-api-key', name: 'api_key', type: 'password', autoComplete: 'new-password', minLength: 16, maxLength: 512, required: true, 'aria-describedby': 'hk-api-key-help' }),
					h('p', { id: 'hk-api-key-help' }, __('Use a personal or service-account API key limited to this project with project:read. Standard Analytics reports also require web_analytics:read. Optional detailed reports require endpoint:read and endpoint:write for initial setup; endpoint:read is enough afterward. HogKit uses this private server key for reports and to retrieve your public tracking token automatically. Do not enter the public phc_ token here. The server key is stored encrypted and never sent to visitors.', 'wp-hogkit')),
					h('button', { type: 'submit', className: 'hk-button hk-primary', disabled: !enabled }, c.state === 'saved' ? __('Verify & replace connection', 'wp-hogkit') : __('Verify & save connection', 'wp-hogkit'))
				)
			),
			c.canRemove || c.state === 'saved' ? h('div', { className: 'hk-connection-actions' },
				c.state === 'saved' ? h('form', { method: 'post', action: action.url }, connectionFields('test'),
					h('button', { type: 'submit', className: 'hk-button' }, __('Test & sync tracking', 'wp-hogkit'))) : null,
				c.canRemove ? h('form', { method: 'post', action: action.url }, connectionFields('disconnect'),
					h('button', { type: 'submit', className: 'hk-button' }, __('Remove local connection', 'wp-hogkit'))) : null
			) : null
		);
	}
	function trackingPreferencesForm() {
		const settings = config.trackingPreferences;
		const action = config.trackingAction;
		if (!settings || !action) return null;
		const select = (name, label, options) => h('div', { className: 'hk-stack' },
			h('label', { htmlFor: 'hk-tracking-' + name }, label),
			h('select', { id: 'hk-tracking-' + name, name, defaultValue: settings[name] },
				options.map(([value, text]) => h('option', { key: value, value }, text)))
		);
		return h('form', { method: 'post', action: action.url, className: 'hk-stack' },
			h('input', { type: 'hidden', name: 'action', value: 'wphogkit_tracking_preferences' }),
			h('input', { type: 'hidden', name: '_wpnonce', value: action.nonce }),
			h('fieldset', { className: 'hk-fieldset' },
				select('audience', __('Track visitors', 'wp-hogkit'), [
					['all', __('All eligible visitors', 'wp-hogkit')],
					['exclude_admins', __('Exclude WordPress administrators', 'wp-hogkit')],
					['exclude_logged_in', __('Exclude all logged-in WordPress users', 'wp-hogkit')]
				]),
				select('storage', __('Browser storage', 'wp-hogkit'), [
					['default', __('PostHog default (cookies and local storage)', 'wp-hogkit')],
					['localStorage', __('Local storage only', 'wp-hogkit')],
					['memory', __('Page memory only', 'wp-hogkit')],
					['cookieless', __('PostHog cookieless mode', 'wp-hogkit')]
				]),
				select('profiles', __('Person profiles', 'wp-hogkit'), [
					['default', __('SDK default', 'wp-hogkit')],
					['never', __('Do not create person profiles', 'wp-hogkit')]
				]),
				h('p', { className: 'hk-muted' }, __('Memory-only storage can split visitors and sessions across page loads. Cookieless mode requires Enable cookieless tracking in PostHog and disables person profiles; otherwise those events may be discarded. These controls are not a consent banner. Respect your existing consent setup and clear public page caches after changes.', 'wp-hogkit')),
				h('button', { type: 'submit', className: 'hk-button' }, __('Save tracking preferences', 'wp-hogkit'))
			)
		);
	}

	function dashboardPreferencesForm() {
		const action = config.dashboardAction;
		if (!action) return null;
		return h('form', { method: 'post', action: action.url, className: 'hk-stack' },
			h('input', { type: 'hidden', name: 'action', value: 'wphogkit_dashboard_preferences' }),
			h('input', { type: 'hidden', name: '_wpnonce', value: action.nonce }),
			h('fieldset', { className: 'hk-fieldset' },
				h('label', { htmlFor: 'hk-landing' }, __('Landing page', 'wp-hogkit')),
				h('select', { id: 'hk-landing', name: 'landing', defaultValue: config.dashboardLanding },
					h('option', { value: 'auto' }, __('Automatic · last visited product', 'wp-hogkit')),
					h('option', { value: 'overview' }, __('Dashboard', 'wp-hogkit')),
					Object.entries(config.activeWorkspaces).map(([view, label]) => h('option', { key: view, value: view }, label))),
				config.widgets.length ? h('p', null, __('Dashboard widgets', 'wp-hogkit')) : null,
				config.widgets.map(widget => h('label', { key: widget.id, className: 'hk-widget-choice' }, h('input', { type: 'checkbox', name: widget.field, value: '1', defaultChecked: widget.visible }), ' ', widget.label)),
				h('button', { type: 'submit', className: 'hk-button' }, __('Save dashboard preferences', 'wp-hogkit'))
			)
		);
	}
	function setupPanel() {
		const connected = config.connection?.state === 'saved';
		const active = Object.keys(config.activeWorkspaces).length > 0;
		const tracking = config.tracking;
		if (connected && active && (!tracking.enabled || tracking.ready)) return null;
		return section(__('Getting started', 'wp-hogkit'), h('div', { className: 'hk-stack' },
			status(__('Connect a PostHog project', 'wp-hogkit'), connected ? __('Complete', 'wp-hogkit') : __('Required', 'wp-hogkit')),
			status(__('Enable a product', 'wp-hogkit'), active ? __('Complete', 'wp-hogkit') : __('Required', 'wp-hogkit')),
			tracking.enabled ? status(__('Synchronize tracking token', 'wp-hogkit'), tracking.ready ? __('Complete', 'wp-hogkit') : __('Required', 'wp-hogkit')) : null,
			h('a', { className: 'hk-button', href: config.links.products }, __('Open Product Center', 'wp-hogkit'))
		));
	}
	function AppearanceForm({ appearance, setAppearance, saved }) {
		if (!config.appearanceAction) return null;
		return h('form', { className: 'hk-appearance', method: 'post', action: config.appearanceAction.url },
			h('input', { type: 'hidden', name: 'action', value: 'wphogkit_save_appearance' }),
			h('input', { type: 'hidden', name: '_wpnonce', value: config.appearanceAction.nonce }),
			h('input', { type: 'hidden', name: 'return_view', value: current }),
			h('label', { htmlFor: 'hk-appearance' }, __('Appearance', 'wp-hogkit')),
			h('select', { id: 'hk-appearance', name: 'appearance', value: appearance, onChange: event => setAppearance(event.target.value) },
				h('option', { value: 'auto' }, __('Automatic', 'wp-hogkit')),
				h('option', { value: 'light' }, __('Light', 'wp-hogkit')),
				h('option', { value: 'dark' }, __('Dark', 'wp-hogkit'))),
			h('button', { type: 'submit', className: 'hk-button', disabled: appearance === saved }, __('Save', 'wp-hogkit')));
	}
	function HeatmapSettings() {
		const prefs = config.heatmapPreferences;
		const action = config.heatmapPreferenceAction;
		const connection = config.connection;
		const collect = config.moduleSettingsAvailable && groups.some(group => group.products.some(product => product.id === 'heatmaps' && product.intent === 'enabled')) && config.tracking.enabled && config.tracking.ready;
		const base = connection?.state === 'saved' ? 'https://' + connection.region + '.posthog.com/project/' + connection.projectId : null;
		const select = (name, label, value, options) => h('label', { className: 'hk-heatmap-filter' }, h('span', null, label), h('select', { name, defaultValue: value }, options.map(([key, text]) => h('option', { key, value: key }, text))));
		const external = (label, path) => h('a', { href: base + path, target: '_blank', rel: 'noopener noreferrer' }, label);
		return h('section', { className: 'hk-panel hk-stack', id: 'hk-heatmap-settings' },
			h('h2', null, __('Heatmaps', 'wp-hogkit')),
			status(__('Local collection', 'wp-hogkit'), collect ? __('Enabled', 'wp-hogkit') : __('Not enabled locally', 'wp-hogkit')),
			h('p', { className: 'hk-muted' }, __('Viewing existing data does not enable tracking. Capture requires eligible visits, project capture URLs and the PostHog plan.', 'wp-hogkit'), ' ', h('a', { href: config.links.products }, __('Manage collection in Product Center', 'wp-hogkit'))),
			action ? h('form', { method: 'post', action: action.url, className: 'hk-stack' },
				h('input', { type: 'hidden', name: 'action', value: 'wphogkit_heatmap_preferences' }),
				h('input', { type: 'hidden', name: '_wpnonce', value: action.nonce }),
				h('h3', null, __('My heatmap defaults', 'wp-hogkit')),
				h('div', { className: 'hk-heatmap-filters' },
					select('aggregation', __('Aggregation', 'wp-hogkit'), prefs.aggregation, [['total_count', __('Total events', 'wp-hogkit')], ['unique_visitors', __('Unique visitors', 'wp-hogkit')]]),
					select('accuracy', __('Viewport accuracy', 'wp-hogkit'), String(prefs.accuracy), Array.from({ length: 19 }, (_, i) => [String(10 + i * 5), (10 + i * 5) + '%'])),
					select('palette', __('Palette', 'wp-hogkit'), prefs.palette, [['default', __('Multicolor', 'wp-hogkit')], ['red', __('Red', 'wp-hogkit')], ['green', __('Green', 'wp-hogkit')], ['blue', __('Blue', 'wp-hogkit')]]),
					select('fixed_mode', __('Fixed elements', 'wp-hogkit'), prefs.fixedMode, [['fixed', __('Fixed', 'wp-hogkit')], ['relative', __('Relative', 'wp-hogkit')], ['hidden', __('Hidden', 'wp-hogkit')]]),
					select('exclude_test', __('Exclude test accounts', 'wp-hogkit'), prefs.excludeTest ? '1' : '0', [['0', __('No', 'wp-hogkit')], ['1', __('Yes', 'wp-hogkit')]])),
				h('button', { type: 'submit', className: 'hk-button hk-primary' }, __('Save heatmap preferences', 'wp-hogkit'))) : null,
			base ? h('details', { className: 'hk-heatmap-tools' },
				h('summary', null, __('PostHog tools (opens external site)', 'wp-hogkit')),
				h('ul', null, h('li', null, external(__('Capture URLs', 'wp-hogkit'), '/settings/environment-heatmaps')), h('li', null, external(__('Saved heatmaps', 'wp-hogkit'), '/heatmaps')), h('li', null, external(__('Native heatmap editor', 'wp-hogkit'), '/heatmaps/new')), h('li', null, external(__('Toolbar', 'wp-hogkit'), '/toolbar'))),
				h('p', { className: 'hk-muted' }, __('Historical screenshots, element-anchored clickmaps and replay backgrounds require PostHog.', 'wp-hogkit'))) : null);
	}
	function settings(appearanceProps) {
		const storage = config.storage;
		if (!storage) {
			return h('div', null, pageTitle(views.settings, __('Foundation configuration', 'wp-hogkit')), h('p', { role: 'status' }, __('Storage configuration unavailable. No settings have been changed.', 'wp-hogkit')), config.appearanceAction ? section(__('Appearance', 'wp-hogkit'), h(AppearanceForm, appearanceProps)) : null);
		}
		const mb = (value) => (Number(value) / 1000000).toLocaleString();
		return h('div', null,
			pageTitle(views.settings, __('Configuration and preferences', 'wp-hogkit')),
			h('div', { className: 'hk-overview-grid' },
				setupPanel(),
				config.appearanceAction ? section(__('Appearance', 'wp-hogkit'), h(AppearanceForm, appearanceProps)) : null,
				h(HeatmapSettings),
				config.dashboardAction ? section(__('Dashboard preferences', 'wp-hogkit'), dashboardPreferencesForm()) : null,
				section(__('Connection', 'wp-hogkit'), connectionPanel()),
				section(__('Privacy and collection', 'wp-hogkit'), h('div', null,
					status(__('Website tracking', 'wp-hogkit'), !config.tracking.enabled ? __('Disabled in Products', 'wp-hogkit') : config.tracking.ready ? __('Configured for public pages', 'wp-hogkit') : __('Waiting for tracking setup', 'wp-hogkit')),
					h('p', null, !config.tracking.enabled ? __('Enable Web Analytics in Products to add PostHog tracking to public pages.', 'wp-hogkit') : config.tracking.ready ? __('PostHog captures pageviews and autocapture events on eligible public pages, subject to your collection settings. Heatmaps require their own explicit product activation. Session recording and surveys are disabled. Disable Web Analytics in Products to stop HogKit collection.', 'wp-hogkit') : __('Use Test & sync tracking in Connection settings to retrieve the public project token.', 'wp-hogkit')),
					trackingPreferencesForm()
				)),
				section(__('Data & Storage', 'wp-hogkit'), h('div', null,
					h('p', { className: 'hk-muted' }, __('Report caching is active. Editable quotas, diagnostics storage and historical storage are not implemented yet.', 'wp-hogkit')),
					status(__('Report cache', 'wp-hogkit'), mb(storage.cache_bytes) + ' MB'),
					status(__('Diagnostics', 'wp-hogkit'), mb(storage.diagnostics_bytes) + ' MB'),
					status(__('Historical analytics', 'wp-hogkit'), mb(storage.history_bytes) + ' MB'),
					status(__('Historical storage', 'wp-hogkit'), __('Disabled', 'wp-hogkit')),
					status(__('Retention when enabled', 'wp-hogkit'), __('Indefinite', 'wp-hogkit')),
					status(__('History quota reached', 'wp-hogkit'), __('Stop saving', 'wp-hogkit')),
					status(__('Scheduled synchronization', 'wp-hogkit'), __('Disabled', 'wp-hogkit'))
				))
			)
		);
	}
	function diagnostics() {
		return h('div', null,
			pageTitle(views.diagnostics, __('Local status. Manually verify the connection in Settings.', 'wp-hogkit')),
			section(__('Integration status', 'wp-hogkit'), h('div', null,
				status(__('Plugin version', 'wp-hogkit'), config.version),
				status(__('Module engine', 'wp-hogkit'), __('Available', 'wp-hogkit')),
				status(__('Database schema', 'wp-hogkit'), __('Foundation and connection', 'wp-hogkit')),
				status(__('PostHog SDK', 'wp-hogkit'), __('Excluded from admin pages', 'wp-hogkit')),
				status(__('PostHog connection', 'wp-hogkit'), connectionLabel()),
				status(__('Remote requests', 'wp-hogkit'), __('Connection verification and Analytics reports', 'wp-hogkit')),
				status(__('Background jobs', 'wp-hogkit'), __('None', 'wp-hogkit')),
				status(__('Diagnostic records', 'wp-hogkit'), __('Not implemented', 'wp-hogkit'))
			))
		);
	}
	const analyticsErrors = {
		forbidden: __('PostHog denied Web Analytics access. Add the web_analytics:read scope to this project API key.', 'wp-hogkit'),
		unauthorized: __('PostHog rejected the saved API key. Replace it in Settings.', 'wp-hogkit'),
		not_found: __('PostHog could not find this project or its Web Analytics report endpoint. Check the region and project ID.', 'wp-hogkit'),
		throttled: __('PostHog rate limited this report. Wait briefly, then try again.', 'wp-hogkit'),
		redirect: __('PostHog redirected the report request. Check the selected region and API endpoint.', 'wp-hogkit'),
		request_failed: __('PostHog rejected the Web Analytics report request. Check the API key scope and project access.', 'wp-hogkit'),
		remote_error: __('PostHog returned a server error while preparing the report.', 'wp-hogkit'),
		invalid_response: __('PostHog returned an unreadable or unsupported response. Try again or review Diagnostics.', 'wp-hogkit'),
		response_too_large: __('PostHog returned more data than HogKit allows for this request. The response was rejected to protect server resources.', 'wp-hogkit'),
		wp_response: __('WordPress returned an unreadable report response. Check the site’s PHP or security logs.', 'wp-hogkit'),
		not_connected: __('Connect a PostHog project in Settings before loading analytics.', 'wp-hogkit'),
		connection_locked: __('The encrypted connection is unavailable. Review the vault key and reconnect.', 'wp-hogkit'),
		module_disabled: __('Enable Web Analytics from Products to load reports.', 'wp-hogkit'),
		settings_unavailable: __('WP HogKit settings are unavailable. Reload the page or review Diagnostics.', 'wp-hogkit'),
		invalid_range: __('Choose one of the available reporting periods.', 'wp-hogkit'),
		advanced_disabled: __('Enable detailed reports before requesting these breakdowns.', 'wp-hogkit'),
		invalid_project_timezone: __('HogKit could not read a supported time zone from the PostHog project.', 'wp-hogkit'),
		network: __('The request could not reach PostHog. Check server HTTPS access and try again.', 'wp-hogkit'),
		default: __('The analytics report could not be loaded. Check the connection and try again.', 'wp-hogkit')
	};
	// Shared AJAX boundary: never display raw transport exceptions or remote response bodies.
	async function requestAnalytics(analytics, fields, signal, errors = {}) {
		const body = new window.URLSearchParams({ action: 'wphogkit_analytics', _ajax_nonce: analytics.nonce, ...fields });
		let response;
		try {
			response = await window.fetch(analytics.action, { method: 'POST', credentials: 'same-origin', signal, headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString() });
		} catch {
			throw new Error(analyticsErrors.network);
		}
		const payload = await response.json().catch(() => { throw new Error(analyticsErrors.wp_response); });
		if (!response.ok || payload?.success !== true || !isRecord(payload.data)) {
			const code = payload?.data?.code;
			let message = Object.hasOwn(errors, code) ? errors[code] : Object.hasOwn(analyticsErrors, code) ? analyticsErrors[code] : analyticsErrors.default;
			const status = payload?.data?.http_status;
			if (Number.isInteger(status) && status >= 400 && status <= 599) message += ' ' + __('PostHog HTTP status:', 'wp-hogkit') + ' ' + status + '.';
			throw new Error(message);
		}
		return payload.data;
	}
	function validMetric(key, value) {
		if (key === 'averageSessionDuration') return isText(value);
		if (key === 'bounceRate') return value === '—' || (typeof value === 'number' && Number.isFinite(value) && value >= 0 && value <= 1);
		return safeInteger(value);
	}
	function validDigest(report) {
		const keys = ['visitors', 'pageviews', 'sessions', 'averageSessionDuration', 'bounceRate'];
		return isRecord(report.metrics) && isRecord(report.comparison) && keys.every(key => validMetric(key, report.metrics[key])) &&
			isRecord(report.range) && isText(report.generatedAtUtc) && Array.isArray(report.notes) && report.notes.every(isText) &&
			Array.isArray(report.topPages) && report.topPages.every(item => isRecord(item) && typeof item.host === 'string' && isText(item.path) && safeInteger(item.visitors)) &&
			Array.isArray(report.topSources) && report.topSources.every(item => isRecord(item) && isText(item.name) && safeInteger(item.visitors)) &&
			Array.isArray(report.goals) && report.goals.every(item => isRecord(item) && isText(item.name) && safeInteger(item.conversions));
	}
	const reportRanges = ['1', '7', '30', '90'];
	const reportDimensions = ['pages', 'channels', 'referrers', 'utm_sources', 'utm_mediums', 'utm_campaigns', 'entry_pages', 'exit_pages', 'countries', 'regions', 'cities', 'device_types', 'browsers', 'operating_systems', 'outbound_domains'];
	function validRangeMetrics(value) {
		return isRecord(value) && reportRanges.every(key => isRecord(value[key]) && ['visitors', 'pageviews', 'sessions'].every(metric => safeInteger(value[key][metric])));
	}
	function validRangeVitals(value) {
		return isRecord(value) && reportRanges.every(key => isRecord(value[key]) &&
			(value[key].p75 === null || (typeof value[key].p75 === 'number' && Number.isFinite(value[key].p75) && value[key].p75 >= 0)) && safeInteger(value[key].samples));
	}
	function validAdvanced(report) {
		return isRecord(report) && isText(report.timezone) && isText(report.generatedAtUtc) && typeof report.cached === 'boolean' &&
			Array.isArray(report.dailyTrend) && report.dailyTrend.length <= 90 && report.dailyTrend.every(item => isRecord(item) && /^\d{4}-\d{2}-\d{2}$/.test(item.date) && ['visitors', 'pageviews', 'sessions'].every(key => safeInteger(item[key]))) &&
			Array.isArray(report.activeHours) && report.activeHours.length <= 168 && report.activeHours.every(item => isRecord(item) && safeInteger(item.weekday) && item.weekday >= 1 && item.weekday <= 7 && safeInteger(item.hour) && item.hour < 24 && validRangeMetrics(item.ranges)) &&
			Array.isArray(report.flows) && report.flows.length <= 20 && report.flows.every(item => isRecord(item) && isText(item.source) && isText(item.target) && validRangeMetrics(item.ranges)) &&
			isRecord(report.breakdowns) && reportDimensions.every(key => Array.isArray(report.breakdowns[key]) && report.breakdowns[key].length <= 20 && report.breakdowns[key].every(item => isRecord(item) && isText(item.name) && validRangeMetrics(item.ranges))) &&
			isRecord(report.webVitals) && ['lcp', 'inp', 'cls', 'fcp'].every(key => Array.isArray(report.webVitals[key]) && report.webVitals[key].length <= 20 && report.webVitals[key].every(item => isRecord(item) && isText(item.path) && validRangeVitals(item.ranges)));
	}
	const chartPalette = ['var(--hk-accent)', 'var(--hk-chart-2)', 'var(--hk-chart-3)', 'var(--hk-chart-4)', 'var(--hk-chart-5)', 'var(--hk-chart-6)'];
	function countryKey(value) {
		return value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/&/g, ' and ').replace(/[^a-z0-9]+/g, ' ').trim();
	}
	const countryAliases = {
		'united states of america': 'united states', 'russian federation': 'russia', 'korea republic of': 'south korea', 'republic of korea': 'south korea',
		'korea democratic peoples republic of': 'north korea', 'viet nam': 'vietnam', 'iran islamic republic of': 'iran', 'syrian arab republic': 'syria',
		'united republic of tanzania': 'tanzania', 'venezuela bolivarian republic of': 'venezuela', 'bolivia plurinational state of': 'bolivia',
		'lao peoples democratic republic': 'laos', 'republic of moldova': 'moldova', 'brunei darussalam': 'brunei', 'czech republic': 'czechia',
		'cote divoire': 'ivory coast', 'cote d ivoire': 'ivory coast', 'burma': 'myanmar', 'turkiye': 'turkey', 'cabo verde': 'cape verde', 'swaziland': 'eswatini',
		'macedonia': 'north macedonia', 'state of palestine': 'palestine', 'congo': 'republic of the congo', 'congo brazzaville': 'republic of the congo', 'congo kinshasa': 'democratic republic of the congo', 'democratic republic of the congo': 'democratic republic of the congo'
	};
	// Adapted from PostHog WorldMapSVG and gradateColor (MIT); see posthog-map-license.json.
	const SATURATION_FLOOR = 0.2;
	function validWorldMap(value) {
		return Array.isArray(value) && value.length === 240 && new Set(value.map(country => country?.id)).size === value.length &&
			value.every(country => isRecord(country) && /^[A-Z]{2}$/.test(country.id) && isText(country.name) &&
				Array.isArray(country.paths) && country.paths.length > 0 && country.paths.length <= 1000 &&
				country.paths.every(path => isRecord(path) && isText(path.d) && path.d.length <= 100000 && /^[Mm][MmLlHhVvCcSsQqTtAaZz0-9eE+.,\s-]+$/.test(path.d)));
	}
	function mapSaturation(value, maximum) {
		return SATURATION_FLOOR + (1 - SATURATION_FLOOR) * Math.min(1, value / Math.max(1, maximum));
	}
	function countrySeries(countries, breakdown, range, metric) {
		const canonical = name => { const key = countryKey(name); return countryAliases[key] || key; };
		const lookup = new Map(breakdown.map(row => [canonical(row.name), row]));
		return countries.map(country => {
			const row = lookup.get(country.id.toLowerCase()) || lookup.get(canonical(country.name));
			return { ...country, row, value: row?.ranges?.[range]?.[metric] || 0 };
		});
	}
	// The original SVG rendering loop maps the ISO vectors into an SVG with the
	// same Robinson viewBox and proportional color. WP replaces Kea and actor
	// drilldowns with aggregate-only selection; no second map engine is used.
	function WorldMapSVG({ countries, maximum, selected, onSelect, metricLabel }) {
		return h('svg', { className: 'hk-world-map', xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 2754 1200', role: 'group', 'aria-label': __('Interactive world map. Select a country to inspect its analytics.', 'wp-hogkit') },
			countries.map(country => {
				const isSelected = selected === country.name;
				const valueText = country.row ? country.value.toLocaleString() + ' ' + metricLabel : __('Not in the reported breakdown', 'wp-hogkit');
				const fill = country.value ? `color-mix(in srgb, var(--hk-accent) ${(mapSaturation(country.value, maximum) * 100).toFixed(2)}%, transparent)` : undefined;
				return h('g', { key: country.id, className: 'hk-map-country' + (isSelected ? ' is-selected' : ''), style: { color: fill }, tabIndex: 0, role: 'button', 'aria-pressed': isSelected, 'aria-label': country.name + ': ' + valueText,
					onClick: () => onSelect(country.name), onKeyDown: event => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); onSelect(country.name); } } },
					h('title', null, country.name + ': ' + valueText),
					country.paths.map((path, index) => h('path', { key: index, d: path.d, className: 'landxx', 'aria-hidden': 'true' }))
				);
			})
		);
	}
	function lineGeometry(items, key) {
		const width = 760, height = 250, left = 48, right = 18, top = 18, bottom = 34;
		const values = items.map(item => item[key]);
		const maximum = Math.max(1, ...values);
		const points = items.map((item, index) => ({
			item,
			x: items.length < 2 ? width / 2 : left + index * (width - left - right) / (items.length - 1),
			y: top + (height - top - bottom) * (1 - item[key] / maximum),
		}));
		return { width, height, left, right, top, bottom, maximum, points, path: points.map((point, index) => `${index ? 'L' : 'M'}${point.x.toFixed(1)},${point.y.toFixed(1)}`).join(' ') };
	}
	function formatMetricValue(key, value) {
		if (!validMetric(key, value)) return '—';
		if (key === 'averageSessionDuration' || value === '—') return value;
		if (key === 'bounceRate') return (value * 100).toFixed(1) + '%';
		return value.toLocaleString();
	}
	function TodayReport({ analytics }) {
		const [enabled, setEnabled] = useState(analytics.liveEnabled);
		const [data, setData] = useState(null);
		const [error, setError] = useState('');
		const [busy, setBusy] = useState(analytics.liveEnabled);
		const [revision, setRevision] = useState(0);
		const errors = {
			forbidden: __('Today’s report requires endpoint:read. Creating it for the first time also requires endpoint:write. Your completed-day reports are unaffected.', 'wp-hogkit'),
			endpoint_conflict: __('An existing endpoint has a different query. HogKit will not overwrite it. Review Endpoints in PostHog.', 'wp-hogkit'),
			live_date_stale: __('PostHog is still serving a previous-day result. Try again after its cache refreshes.', 'wp-hogkit'),
			not_found: __('The saved endpoint could not be found in this project. Disable and enable today’s report to reconnect it.', 'wp-hogkit')
		};
		function request(operation, signal) {
			return requestAnalytics(analytics, { operation }, signal, errors);
		}
		useEffect(() => {
			if (!enabled) return;
			const controller = new window.AbortController();
			setBusy(true); setError(''); setData(null);
			request('live', controller.signal).then(result => {
				if (!['pageviews', 'visitors', 'sessions', 'pageleaves'].every(key => safeInteger(result[key])) || !isText(result.date) || !isText(result.host) || !isText(result.fetchedAtUtc)) throw new Error(analyticsErrors.invalid_response);
				if (!controller.signal.aborted) setData(result);
			}).catch(reason => {
				if (!controller.signal.aborted) setError(reason.message || analyticsErrors.default);
			}).finally(() => { if (!controller.signal.aborted) setBusy(false); });
			return () => controller.abort();
		}, [enabled, revision]);
		async function changeEnabled() {
			if (busy) return;
			setBusy(true); setError('');
			try {
				const result = await request(enabled ? 'live_disable' : 'live_enable');
				if (typeof result.enabled !== 'boolean') throw new Error(analyticsErrors.invalid_response);
				setData(null);
				setEnabled(result.enabled);
			} catch (reason) { setError(reason.message || analyticsErrors.default); }
			finally { setBusy(false); }
		}
		return section(__('Today’s traffic (UTC)', 'wp-hogkit'), h('div', { className: 'hk-stack' },
			h('p', { className: 'hk-muted' }, enabled ? __('Site-specific events since midnight UTC, including test accounts. PostHog may cache results for 15 minutes. Sessions count those with a pageview today, even if they started earlier.', 'wp-hogkit') : __('Enable this optional report to create or reuse a saved PostHog Endpoint for this site. It runs only when Analytics is open; no scheduled queries. It requires endpoint access.', 'wp-hogkit')),
			h('div', { className: 'hk-analytics-toolbar' },
				h('button', { type: 'button', className: 'hk-button', disabled: busy, onClick: changeEnabled }, enabled ? __('Disable today’s report', 'wp-hogkit') : __('Enable today’s report', 'wp-hogkit')),
				enabled ? h('button', { type: 'button', className: 'hk-button', disabled: busy, onClick: () => setRevision(value => value + 1) }, __('Refresh', 'wp-hogkit')) : null
			),
			busy ? h('p', { role: 'status', className: 'hk-muted' }, __('Checking today’s traffic…', 'wp-hogkit')) : null,
			error ? h('p', { role: 'alert', className: 'hk-feedback' }, error) : null,
			data ? h('div', { className: 'hk-stack' },
				h('p', { className: 'hk-muted' }, data.host + ' · ' + data.date + ' · ' + __('Fetched', 'wp-hogkit') + ' ' + data.fetchedAtUtc + ' UTC'),
				h('div', { className: 'hk-metric-grid' }, [
					['pageviews', __('Pageviews', 'wp-hogkit')], ['visitors', __('Visitors with pageviews', 'wp-hogkit')], ['sessions', __('Sessions with pageviews', 'wp-hogkit')], ['pageleaves', __('Page leaves', 'wp-hogkit')]
				].map(([key, label]) => h('div', { key, className: 'hk-metric-card' }, h('span', { className: 'hk-muted' }, label), h('strong', null, data[key].toLocaleString()))))
			) : null
		));
	}

	function AnalyticsPage() {
		const analytics = config.analytics;
		const [days, setDays] = useState('30');
		const [tab, setTab] = useState('overview');
		const [report, setReport] = useState(null);
		const [error, setError] = useState('');
		const [loading, setLoading] = useState(true);
		const [advancedEnabled, setAdvancedEnabled] = useState(analytics?.advancedEnabled === true);
		const [advancedReport, setAdvancedReport] = useState(null);
		const [advancedError, setAdvancedError] = useState('');
		const [advancedLoading, setAdvancedLoading] = useState(false);
		const [advancedBusy, setAdvancedBusy] = useState(false);
		const [trendMetric, setTrendMetric] = useState('pageviews');
		const [trendFocusDate, setTrendFocusDate] = useState('');
		const [channelFocus, setChannelFocus] = useState('');
		const [vitalsMetric, setVitalsMetric] = useState('lcp');
		const [worldMap, setWorldMap] = useState(null);
		const [worldMapError, setWorldMapError] = useState('');
		const [mapMetric, setMapMetric] = useState('visitors');
		const [selectedMapCountry, setSelectedMapCountry] = useState('');
		const [verification, setVerification] = useState(null);
		const [verifying, setVerifying] = useState(false);
		const [verifyError, setVerifyError] = useState('');
		const advancedErrors = {
			advanced_endpoint_lookup_invalid_response: __('HogKit could not read the saved PostHog Endpoint definition.', 'wp-hogkit'),
			advanced_endpoint_create_invalid_response: __('HogKit could not read PostHog’s Endpoint creation response. Retry to look up the saved Endpoint.', 'wp-hogkit'),
			advanced_endpoint_run_invalid_response: __('HogKit received an unreadable detailed report response from PostHog.', 'wp-hogkit'),
			advanced_report_invalid_data: __('PostHog returned detailed analytics in an unsupported data format. Standard analytics is unaffected.', 'wp-hogkit'),
			advanced_endpoint_lookup_rejected: __('PostHog rejected the detailed report Endpoint lookup. Check the project and Endpoint API access.', 'wp-hogkit'),
			advanced_endpoint_create_rejected: __('PostHog rejected the detailed report Endpoint definition. Standard analytics is unaffected. Review the Endpoint setup.', 'wp-hogkit'),
			advanced_endpoint_run_rejected: __('PostHog rejected the detailed report query execution. Standard analytics is unaffected.', 'wp-hogkit'),
			forbidden: __('Detailed reports require endpoint:read and endpoint:write the first time HogKit sets them up. Add both scopes to the saved PostHog API key, then replace it in Settings. Standard reports still work without these scopes.', 'wp-hogkit'),
			endpoint_conflict: __('A HogKit-named PostHog Endpoint already exists with a different query. HogKit will not overwrite it. Review or remove that Endpoint in PostHog, then enable detailed reports again.', 'wp-hogkit'),
			not_found: __('The saved HogKit Endpoint is missing. Disable and enable detailed reports to recreate it.', 'wp-hogkit'),
			invalid_project_timezone: __('HogKit could not read a supported time zone from the PostHog project.', 'wp-hogkit')
		};
		const advancedRequest = (operation, signal) => requestAnalytics(analytics, { operation }, signal, advancedErrors);
		useEffect(() => {
			if (tab !== 'audience' || !advancedEnabled || worldMap || !isText(analytics?.worldMapUrl)) return;
			const controller = new window.AbortController();
			setWorldMapError('');
			window.fetch(analytics.worldMapUrl, { credentials: 'same-origin', signal: controller.signal, headers: { Accept: 'application/json' } })
				.then(response => { if (!response.ok) throw new Error('map_http'); return response.json(); })
				.then(result => { if (!validWorldMap(result)) throw new Error('map_shape'); if (!controller.signal.aborted) setWorldMap(result); })
				.catch(() => { if (!controller.signal.aborted) setWorldMapError(__('The local country map could not be loaded. Reload Analytics and try again.', 'wp-hogkit')); });
			return () => controller.abort();
		}, [tab, advancedEnabled, worldMap, analytics?.worldMapUrl]);
		async function verifyTracking() {
			if (verifying || !analytics?.trackingReady) return;
			setVerifying(true); setVerifyError(''); setVerification(null);
			try {
				const result = await requestAnalytics(analytics, { operation: 'verify' }, undefined, {
					forbidden: __('Tracking verification needs the optional query:read permission on your PostHog server key. Your normal reports still work without it.', 'wp-hogkit'),
					invalid_site_host: __('This site hostname cannot be checked automatically.', 'wp-hogkit')
				});
				if (!['pageviews', 'pageleaves', 'pages', 'sessions'].every(key => safeInteger(result[key])) || !isText(result.host) || !isText(result.checkedAtUtc)) throw new Error(analyticsErrors.invalid_response);
				setVerification(result);
			} catch (reason) { setVerifyError(reason instanceof Error && isText(reason.message) ? reason.message : analyticsErrors.default); }
			finally { setVerifying(false); }
		}
		useEffect(() => {
			if (!analytics || !analytics.moduleSettingsAvailable || !analytics.enabled || analytics.connectionState !== 'saved') return;
			const controller = new window.AbortController();
			setLoading(true);
			setReport(null);
			setError('');
			requestAnalytics(analytics, { days }, controller.signal).then(result => {
				if (controller.signal.aborted) return;
				if (!validDigest(result)) throw new Error(analyticsErrors.invalid_response);
				setReport(result);
			}).catch(reason => {
				if (!controller.signal.aborted) setError(reason instanceof Error && isText(reason.message) ? reason.message : analyticsErrors.default);
			}).finally(() => {
				if (!controller.signal.aborted) setLoading(false);
			});
			return () => controller.abort();
		}, [analytics, days]);
		useEffect(() => {
			if (!analytics || !analytics.moduleSettingsAvailable || !analytics.enabled || analytics.connectionState !== 'saved' || !advancedEnabled) {
				setAdvancedReport(null);
				setAdvancedError('');
				return;
			}
			const controller = new window.AbortController();
			setAdvancedLoading(true);
			setAdvancedReport(null);
			setAdvancedError('');
			advancedRequest('advanced_report', controller.signal).then(result => {
				if (!validAdvanced(result)) throw new Error(analyticsErrors.invalid_response);
				if (!controller.signal.aborted) setAdvancedReport(result);
			}).catch(reason => {
				if (!controller.signal.aborted) setAdvancedError(reason instanceof Error && isText(reason.message) ? reason.message : analyticsErrors.default);
			}).finally(() => {
				if (!controller.signal.aborted) setAdvancedLoading(false);
			});
			return () => controller.abort();
		}, [analytics, advancedEnabled]);
		async function changeAdvancedEnabled() {
			if (advancedBusy) return;
			setAdvancedBusy(true);
			setAdvancedError('');
			try {
				const result = await advancedRequest(advancedEnabled ? 'advanced_disable' : 'advanced_enable');
				if (typeof result.enabled !== 'boolean') throw new Error(analyticsErrors.invalid_response);
				setAdvancedEnabled(result.enabled);
				setAdvancedReport(null);
			} catch (reason) {
				setAdvancedError(reason instanceof Error && isText(reason.message) ? reason.message : analyticsErrors.default);
			} finally {
				setAdvancedBusy(false);
			}
		}
		if (!analytics) return h('div', null, pageTitle(views.analytics, __('Website traffic reports from your PostHog project.', 'wp-hogkit')), h('p', { role: 'status' }, __('Analytics configuration unavailable.', 'wp-hogkit')));
		if (!analytics.moduleSettingsAvailable) return h('div', null, pageTitle(views.analytics, __('Website traffic reports from your PostHog project.', 'wp-hogkit')), h('p', { className: 'hk-feedback', role: 'alert' }, __('Product settings could not be read. No report was requested.', 'wp-hogkit')));
		if (!analytics.enabled) return h('div', null,
			pageTitle(views.analytics, __('Website traffic reports from your PostHog project.', 'wp-hogkit')),
			section(__('Web Analytics is disabled', 'wp-hogkit'), h('div', { className: 'hk-stack' },
				h('p', null, __('Enable the Web Analytics product in Products to load reports.', 'wp-hogkit')),
				h('a', { className: 'hk-button hk-primary', href: config.links.products }, __('Open Products', 'wp-hogkit'))
			))
		);
		if (analytics.connectionState !== 'saved') return h('div', null,
			pageTitle(views.analytics, __('Website traffic reports from your PostHog project.', 'wp-hogkit')),
			section(__('PostHog connection required', 'wp-hogkit'), h('div', { className: 'hk-stack' },
				h('p', null, analytics.connectionState === 'locked' ? __('The saved connection is unavailable. Review the vault configuration, then reconnect.', 'wp-hogkit') : __('Connect and verify a PostHog project in Settings before loading reports.', 'wp-hogkit')),
				h('a', { className: 'hk-button hk-primary', href: config.links.settings || config.links.products }, config.links.settings ? __('Open Settings', 'wp-hogkit') : __('Open Products', 'wp-hogkit'))
			))
		);
		const metrics = report?.metrics;
		const metricDefinitions = [
			['visitors', __('Visitors', 'wp-hogkit')],
			['pageviews', __('Pageviews', 'wp-hogkit')],
			['sessions', __('Sessions', 'wp-hogkit')],
			['averageSessionDuration', __('Average session duration', 'wp-hogkit')],
			['bounceRate', __('Bounce rate', 'wp-hogkit')]
		];
		const metricCards = metrics ? metricDefinitions.map(([key, label]) => {
			const comparison = isRecord(report.comparison[key]) ? report.comparison[key] : null;
			const previous = comparison ? comparison.previous : null;
			const percent = comparison && comparison.percent !== null && comparison.percent !== undefined && typeof comparison.percent === 'number' && Number.isFinite(comparison.percent) ? comparison.percent : null;
			const previousLabel = previous === null || previous === undefined
				? __('Previous-period comparison unavailable', 'wp-hogkit')
				: __('Previous period', 'wp-hogkit') + ': ' + formatMetricValue(key, previous) + (percent === null ? '' : ' (' + (percent > 0 ? '+' : '') + percent.toFixed(1) + '%)');
			return h('div', { className: 'hk-metric-card', key },
				h('span', { className: 'hk-muted' }, label),
				h('strong', null, formatMetricValue(key, metrics[key])),
				h('span', { className: 'hk-muted hk-metric-compare' }, previousLabel)
			);
		}) : [];
		const range = report?.range;
		const period = range && isText(range.startDate) && isText(range.endDate)
			? range.startDate + ' – ' + range.endDate + (isText(range.timezone) ? ' (' + range.timezone + ')' : '')
			: days + ' ' + __('complete days ending yesterday in the PostHog project time zone', 'wp-hogkit');
		const listSection = (title, items, name, countKey, countLabel) => section(title, items.length
			? horizontalBars(items.map(item => ({ name: name === 'page' ? [item.host, item.path].filter(isText).join('') : item[name], value: Number(item[countKey]) })), countLabel)
			: h('p', { className: 'hk-muted' }, __('No data is available for this section in the selected period.', 'wp-hogkit')));
		const horizontalBars = (items, suffix, onSelect = null, selected = '') => {
			const maximum = Math.max(1, ...items.map(item => item.value));
			if (!items.length) return h('p', { className: 'hk-muted' }, __('No data is available for this section in the selected period.', 'wp-hogkit'));
			return h('div', { className: 'hk-horizontal-chart' }, items.map((item, index) => {
				const contents = h('span', { className: 'hk-bar-row-content' },
					h('span', { className: 'hk-bar-label', title: item.name }, item.name),
					h('span', { className: 'hk-bar-value' }, item.value.toLocaleString() + (suffix ? ' ' + suffix : '')),
					h('span', { className: 'hk-bar-track', 'aria-hidden': 'true' }, h('span', { className: 'hk-bar-fill', style: { width: Math.max(item.value > 0 ? 1 : 0, (item.value / maximum) * 100) + '%' } }))
				);
				return onSelect
					? h('button', { type: 'button', key: item.key || item.name + '-' + index, className: 'hk-bar-item hk-bar-item-button', 'aria-pressed': selected === item.key, onClick: () => onSelect(item) }, contents)
					: h('div', { key: item.key || item.name + '-' + index, className: 'hk-bar-item' }, contents);
			}));
		};
		const detailedSection = (title, dimension, metric = 'visitors', countLabel = __('visitors', 'wp-hogkit')) => {
			const rows = (advancedReport?.breakdowns?.[dimension] || [])
				.map(item => ({ name: item.name, metrics: item.ranges?.[days] }))
				.filter(item => item.metrics && item.metrics[metric] > 0)
				.sort((a, b) => b.metrics[metric] - a.metrics[metric] || b.metrics.pageviews - a.metrics.pageviews)
				.slice(0, 10);
			return section(title, advancedLoading
				? h('p', { className: 'hk-muted', role: 'status' }, __('Loading detailed analytics…', 'wp-hogkit'))
				: horizontalBars(rows.map(item => ({ name: item.name, value: item.metrics[metric] })), countLabel));
		};
		const dayNames = [__('Monday', 'wp-hogkit'), __('Tuesday', 'wp-hogkit'), __('Wednesday', 'wp-hogkit'), __('Thursday', 'wp-hogkit'), __('Friday', 'wp-hogkit'), __('Saturday', 'wp-hogkit'), __('Sunday', 'wp-hogkit')];
		const selectedTrend = (advancedReport?.dailyTrend || [])
			.filter(item => (!isText(report?.range?.startDate) || item.date >= report.range.startDate) && (!isText(report?.range?.endDate) || item.date <= report.range.endDate))
			.slice(-Number(days));
		const trendName = ({ pageviews: __('Pageviews', 'wp-hogkit'), visitors: __('Unique visitors', 'wp-hogkit'), sessions: __('Sessions', 'wp-hogkit') })[trendMetric];
		const trendGeometry = lineGeometry(selectedTrend, trendMetric);
		const focusedTrend = selectedTrend.find(item => item.date === trendFocusDate) || selectedTrend[selectedTrend.length - 1];
		const trendSection = section(__('Daily traffic trend', 'wp-hogkit'), advancedReport && selectedTrend.length
			? h('div', { className: 'hk-stack' },
				h('div', { className: 'hk-analytics-toolbar' },
					h('label', { htmlFor: 'hk-trend-metric' }, __('Measure', 'wp-hogkit')),
					h('select', { id: 'hk-trend-metric', value: trendMetric, onChange: event => setTrendMetric(event.target.value) },
						h('option', { value: 'pageviews' }, __('Pageviews', 'wp-hogkit')),
						h('option', { value: 'visitors' }, __('Unique visitors', 'wp-hogkit')),
						h('option', { value: 'sessions' }, __('Sessions', 'wp-hogkit'))
					),
					focusedTrend ? h('span', { className: 'hk-chart-focus', role: 'status' }, focusedTrend.date + ' · ' + trendName + ': ' + focusedTrend[trendMetric].toLocaleString()) : null
				),
				h('svg', { className: 'hk-line-chart', viewBox: `0 0 ${trendGeometry.width} ${trendGeometry.height}`, role: 'group', 'aria-label': trendName + ' by day. Select a point to inspect its value.' },
					[0, 0.25, 0.5, 0.75, 1].map((fraction, index) => {
						const y = trendGeometry.top + (trendGeometry.height - trendGeometry.top - trendGeometry.bottom) * fraction;
						const label = Math.round(trendGeometry.maximum * (1 - fraction)).toLocaleString();
						return h('g', { key: 'grid-' + index }, h('line', { x1: trendGeometry.left, x2: trendGeometry.width - trendGeometry.right, y1: y, y2: y, className: 'hk-chart-gridline' }), h('text', { x: trendGeometry.left - 8, y: y + 4, textAnchor: 'end', className: 'hk-chart-axis-label' }, label));
					}),
					selectedTrend.length > 1 ? h('path', { d: trendGeometry.path + ` L${trendGeometry.points[trendGeometry.points.length - 1].x},${trendGeometry.height - trendGeometry.bottom} L${trendGeometry.points[0].x},${trendGeometry.height - trendGeometry.bottom} Z`, className: 'hk-line-area' }) : null,
					h('path', { d: trendGeometry.path, className: 'hk-line-path' }),
					trendGeometry.points.map(point => h('circle', {
						key: point.item.date, cx: point.x, cy: point.y, r: focusedTrend?.date === point.item.date ? 5 : 3.5,
						className: 'hk-line-point', tabIndex: 0, role: 'button',
						'aria-label': point.item.date + ': ' + point.item[trendMetric].toLocaleString() + ' ' + trendName.toLowerCase(),
						'aria-pressed': focusedTrend?.date === point.item.date,
						onClick: () => setTrendFocusDate(point.item.date),
						onKeyDown: event => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); setTrendFocusDate(point.item.date); } }
					}))
				),
				h('div', { className: 'hk-chart-caption' }, h('span', null, selectedTrend[0].date), h('span', null, selectedTrend[selectedTrend.length - 1].date))
			)
			: advancedLoading ? h('p', { className: 'hk-muted', role: 'status' }, __('Loading detailed traffic…', 'wp-hogkit'))
				: h('p', { className: 'hk-muted' }, advancedReport ? __('No daily traffic data is available in the selected period.', 'wp-hogkit') : advancedEnabled ? __('Detailed traffic is unavailable.', 'wp-hogkit') : __('Enable detailed reports to load daily trends and breakdowns.', 'wp-hogkit')));
		const activeHourData = new Map((advancedReport?.activeHours || []).map(item => [item.weekday + ':' + item.hour, item.ranges?.[days]?.pageviews || 0]));
		const activeHourMaximum = Math.max(1, ...activeHourData.values());
		const heatmap = h('div', { className: 'hk-heatmap-scroll' }, h('div', { className: 'hk-heatmap' }, dayNames.map((day, dayIndex) => h('div', { className: 'hk-heatmap-row', key: day },
			h('span', { className: 'hk-heatmap-day' }, day),
			Array.from({ length: 24 }, (_, hour) => {
				const count = activeHourData.get((dayIndex + 1) + ':' + hour) || 0;
				const level = count === 0 ? 0 : Math.min(4, Math.ceil((count / activeHourMaximum) * 4));
				return h('span', { key: hour, className: 'hk-heat-cell level-' + level, title: day + ' ' + String(hour).padStart(2, '0') + ':00 · ' + count.toLocaleString() + ' pageviews', 'aria-label': day + ' ' + String(hour).padStart(2, '0') + ':00: ' + count.toLocaleString() + ' pageviews' });
			})
		))));
		const activeSection = section(__('Active hours', 'wp-hogkit'), advancedReport
			? h('div', { className: 'hk-stack' },
				h('p', { className: 'hk-muted' }, __('Pageviews by weekday and hour in the PostHog project time zone.', 'wp-hogkit')),
				heatmap,
				h('div', { className: 'hk-heatmap-hours', 'aria-hidden': 'true' }, h('span', null, '00'), h('span', null, '06'), h('span', null, '12'), h('span', null, '18'), h('span', null, '23'))
			)
			: advancedLoading ? h('p', { className: 'hk-muted', role: 'status' }, __('Loading detailed analytics…', 'wp-hogkit'))
				: h('p', { className: 'hk-muted' }, __('Enable detailed reports to see activity by weekday and hour.', 'wp-hogkit')));
		const channelItems = (advancedReport?.breakdowns?.channels || [])
			.map(item => ({ name: item.name, value: item.ranges?.[days]?.sessions || 0 }))
			.filter(item => item.value > 0)
			.sort((a, b) => b.value - a.value)
			.slice(0, 6);
		const channelTotal = channelItems.reduce((sum, item) => sum + item.value, 0);
		const channelCircumference = 2 * Math.PI * 58;
		let channelOffset = 0;
		const channelDonut = section(__('Sessions by channel', 'wp-hogkit'), advancedLoading
			? h('p', { className: 'hk-muted', role: 'status' }, __('Loading detailed analytics…', 'wp-hogkit'))
			: channelItems.length ? h('div', { className: 'hk-donut-layout' },
				h('svg', { className: 'hk-donut-chart', viewBox: '0 0 160 160', role: 'img', 'aria-label': __('Share of sessions by traffic channel', 'wp-hogkit') },
					h('circle', { cx: 80, cy: 80, r: 58, className: 'hk-donut-track' }),
					channelItems.map((item, index) => {
						const length = channelTotal ? channelCircumference * item.value / channelTotal : 0;
						const circle = h('circle', {
							key: item.name, cx: 80, cy: 80, r: 58, fill: 'none',
							className: 'hk-donut-segment' + (channelFocus && channelFocus !== item.name ? ' is-muted' : ''),
							style: { stroke: chartPalette[index % chartPalette.length], strokeDasharray: `${length} ${channelCircumference - length}`, strokeDashoffset: -channelOffset },
							transform: 'rotate(-90 80 80)', tabIndex: 0, role: 'img',
							'aria-label': item.name + ': ' + item.value.toLocaleString() + ' sessions',
							title: item.name + ': ' + item.value.toLocaleString() + ' sessions'
						});
						channelOffset += length;
						return circle;
					}),
					h('text', { x: 80, y: 76, className: 'hk-donut-total' }, channelFocus ? channelFocus : channelTotal.toLocaleString()),
					h('text', { x: 80, y: 94, className: 'hk-donut-caption' }, channelFocus ? __('selected channel', 'wp-hogkit') : __('sessions', 'wp-hogkit'))
				),
				h('div', { className: 'hk-donut-legend' }, channelItems.map((item, index) => h('button', {
					key: item.name, type: 'button', className: 'hk-donut-legend-row', 'aria-pressed': channelFocus === item.name,
					onClick: () => setChannelFocus(channelFocus === item.name ? '' : item.name)
				}, h('span', { className: 'hk-donut-swatch', style: { background: chartPalette[index % chartPalette.length] } }), h('span', { className: 'hk-donut-name', title: item.name }, item.name), h('strong', null, item.value.toLocaleString()))))
			) : h('p', { className: 'hk-muted' }, __('No traffic channel data is available in this period.', 'wp-hogkit')));
		const flowRows = (advancedReport?.flows || []).map(item => ({ source: item.source, target: item.target, value: item.ranges?.[days]?.sessions || 0 })).filter(item => item.value > 0).sort((a, b) => b.value - a.value).slice(0, 10);
		const flowSources = [...new Set(flowRows.map(item => item.source))];
		const flowTargets = [...new Set(flowRows.map(item => item.target))];
		const flowMax = Math.max(1, ...flowRows.map(item => item.value));
		const flowSection = section(__('Entry to exit journeys', 'wp-hogkit'), h('div', { className: 'hk-stack' },
			h('p', { className: 'hk-muted' }, __('Session flows from entry page to exit page for the selected period. Intermediate page steps are not included.', 'wp-hogkit')),
			flowRows.length ? h('svg', { className: 'hk-flow-chart', viewBox: '0 0 800 340', role: 'img', 'aria-label': __('Entry to exit session flows', 'wp-hogkit') },
				flowRows.map((flow, index) => {
					const sourceIndex = flowSources.indexOf(flow.source), targetIndex = flowTargets.indexOf(flow.target);
					const sourceY = 34 + (sourceIndex + 0.5) * 272 / flowSources.length;
					const targetY = 34 + (targetIndex + 0.5) * 272 / flowTargets.length;
					return h('path', { key: 'flow-' + index, d: `M190 ${sourceY} C350 ${sourceY}, 450 ${targetY}, 610 ${targetY}`, className: 'hk-flow-link', style: { strokeWidth: Math.max(2, 22 * flow.value / flowMax) }, title: `${flow.source} → ${flow.target}: ${flow.value.toLocaleString()} sessions` });
				}),
				flowSources.map((name, index) => h('g', { key: 'source-' + index }, h('rect', { x: 176, y: 34 + index * 272 / flowSources.length, width: 14, height: Math.max(12, 272 / flowSources.length - 4), rx: 3, className: 'hk-flow-node' }), h('text', { x: 164, y: 38 + (index + 0.5) * 272 / flowSources.length, textAnchor: 'end', className: 'hk-flow-label' }, name.length > 26 ? name.slice(0, 24) + '…' : name))),
				flowTargets.map((name, index) => h('g', { key: 'target-' + index }, h('rect', { x: 610, y: 34 + index * 272 / flowTargets.length, width: 14, height: Math.max(12, 272 / flowTargets.length - 4), rx: 3, className: 'hk-flow-node' }), h('text', { x: 636, y: 38 + (index + 0.5) * 272 / flowTargets.length, className: 'hk-flow-label' }, name.length > 26 ? name.slice(0, 24) + '…' : name)))
			) : h('p', { className: 'hk-muted' }, __('No session entry and exit paths are available in this period.', 'wp-hogkit'))
		));
		const countryBreakdown = advancedReport?.breakdowns?.countries || [];
		const mappedCountries = countrySeries(worldMap || [], countryBreakdown, days, mapMetric);
		const mapMaximum = Math.max(1, ...mappedCountries.map(country => country.value));
		const selectedCountry = mappedCountries.find(country => country.name === selectedMapCountry) || null;
		const countryRows = mappedCountries.filter(country => country.value > 0).sort((a, b) => b.value - a.value).slice(0, 10).map(country => ({ key: country.name, name: country.name, value: country.value }));
		const mapMetricLabel = ({ visitors: __('visitors', 'wp-hogkit'), pageviews: __('pageviews', 'wp-hogkit'), sessions: __('sessions', 'wp-hogkit') })[mapMetric];
		const countryMap = section(__('Country activity', 'wp-hogkit'), h('div', { className: 'hk-stack' },
			h('div', { className: 'hk-analytics-toolbar' }, h('label', { htmlFor: 'hk-map-metric' }, __('Measure', 'wp-hogkit')),
				h('select', { id: 'hk-map-metric', value: mapMetric, onChange: event => { setMapMetric(event.target.value); setSelectedMapCountry(''); } },
					h('option', { value: 'visitors' }, __('Visitors', 'wp-hogkit')), h('option', { value: 'pageviews' }, __('Pageviews', 'wp-hogkit')), h('option', { value: 'sessions' }, __('Sessions', 'wp-hogkit')))),
			worldMapError ? h('p', { className: 'hk-feedback', role: 'alert' }, worldMapError) : null,
			!worldMap && !worldMapError ? h('p', { className: 'hk-muted', role: 'status' }, __('Loading the local world map…', 'wp-hogkit')) : null,
			worldMap ? h('div', { className: 'hk-map-layout' },
				h('div', { className: 'hk-map-canvas' },
					h(WorldMapSVG, { countries: mappedCountries, maximum: mapMaximum, selected: selectedMapCountry, onSelect: setSelectedMapCountry, metricLabel: mapMetricLabel }),
					h('div', { className: 'hk-map-legend', 'aria-label': __('Less to more', 'wp-hogkit') },
						h('span', null, __('Low', 'wp-hogkit')),
						[1, 2, 3, 4].map(level => h('span', { key: level, className: `hk-map-legend-swatch level-${level}`, 'aria-hidden': 'true' })),
						h('span', null, (mappedCountries.some(country => country.value > 0) ? mapMaximum : 0).toLocaleString())
					),
					h('p', { className: 'hk-muted' }, __('Map: PostHog · Country totals are limited to the reported breakdown.', 'wp-hogkit'))
				),
				h('div', { className: 'hk-map-details' },
					selectedCountry ? h('div', { className: 'hk-map-selection', role: 'status' }, h('strong', null, selectedCountry.name), h('span', null, selectedCountry.row ? selectedCountry.value.toLocaleString() + ' ' + mapMetricLabel : __('Not in the reported breakdown', 'wp-hogkit'))) : h('p', { className: 'hk-muted' }, __('Select a country on the map or in the ranking.', 'wp-hogkit')),
					h('h3', null, __('Top countries', 'wp-hogkit')),
				horizontalBars(countryRows, mapMetricLabel, item => setSelectedMapCountry(item.key), selectedMapCountry)
				)
			) : null
		));
		const vitalLimits = { lcp: [2500, 4000], inp: [200, 500], cls: [0.1, 0.25], fcp: [1800, 3000] };
		const vitalRows = advancedReport?.webVitals?.[vitalsMetric] || [];
		const vitalStatus = value => {
			if (value === null) return __('No samples', 'wp-hogkit');
			const [good, poor] = vitalLimits[vitalsMetric];
			return value <= good ? __('Good', 'wp-hogkit') : value <= poor ? __('Needs improvement', 'wp-hogkit') : __('Poor', 'wp-hogkit');
		};
		const vitalValue = value => value === null ? '—' : vitalsMetric === 'cls' ? value.toFixed(3) : Math.round(value).toLocaleString() + ' ms';
		const performanceSection = section(__('Core Web Vitals', 'wp-hogkit'), advancedReport
			? h('div', { className: 'hk-stack' },
				h('p', { className: 'hk-muted' }, __('PostHog p75 by page. LCP, INP and FCP use milliseconds; CLS is a score. Percentiles with low sample counts are preliminary.', 'wp-hogkit')),
				h('div', { className: 'hk-analytics-toolbar' }, h('label', { htmlFor: 'hk-vitals-metric' }, __('Metric', 'wp-hogkit')),
					h('select', { id: 'hk-vitals-metric', value: vitalsMetric, onChange: event => setVitalsMetric(event.target.value) },
						h('option', { value: 'lcp' }, 'LCP'), h('option', { value: 'inp' }, 'INP'), h('option', { value: 'cls' }, 'CLS'), h('option', { value: 'fcp' }, 'FCP'))),
				vitalRows.length ? h('div', { className: 'hk-vitals-list' }, vitalRows.map((item, index) => {
					const value = item.ranges?.[days];
					const p75 = value?.p75;
					const state = p75 === null || p75 === undefined ? 'no-sample' : vitalStatus(p75).toLowerCase().replace(/\s+/g, '-');
					const limit = vitalLimits[vitalsMetric][1];
					return h('div', { className: 'hk-vitals-row', key: vitalsMetric + '-' + index },
						h('span', { className: 'hk-analytics-name' }, item.path),
						h('span', { className: 'hk-vitals-value' }, vitalValue(p75)),
						h('span', { className: 'hk-vitals-status ' + state }, vitalStatus(p75)),
						h('span', { className: 'hk-muted' }, (value?.samples ?? 0).toLocaleString() + ' ' + __('samples', 'wp-hogkit')),
						h('span', { className: 'hk-vitals-track', 'aria-hidden': 'true' }, h('span', { className: 'hk-vitals-fill ' + state, style: { width: p75 === null || p75 === undefined ? '0%' : Math.min(100, p75 / (limit * 1.5) * 100) + '%' } }))
					);
				})) : h('p', { className: 'hk-muted' }, __('No Web Vitals samples are available for this metric and period yet.', 'wp-hogkit')),
				h('p', { className: 'hk-muted' }, __('HogKit configures web-vitals capture for eligible public visits. Also enable Web Vitals autocapture in your PostHog project settings. Data begins after both settings are active; it is not backfilled.', 'wp-hogkit'))
			)
			: advancedLoading ? h('p', { className: 'hk-muted', role: 'status' }, __('Loading detailed analytics…', 'wp-hogkit'))
				: h('p', { className: 'hk-muted' }, __('Enable detailed reports to see Core Web Vitals by page.', 'wp-hogkit')));
		const timezoneMismatch = advancedReport && isText(report?.range?.timezone) && advancedReport.timezone !== report.range.timezone;
		const detailError = advancedError ? h('p', { className: 'hk-feedback', role: 'alert' }, advancedError) : null;
		const enablePanel = section(advancedEnabled ? __('Detailed reports are enabled', 'wp-hogkit') : __('Unlock detailed Web Analytics', 'wp-hogkit'), h('div', { className: 'hk-stack' },
			h('p', { className: 'hk-muted' }, advancedEnabled
				? __('HogKit reads one site-specific aggregate Endpoint and caches the result locally for five minutes. Disable to stop reads; the saved Endpoint remains in PostHog.', 'wp-hogkit')
				: __('Enable daily trends, acquisition channels and campaigns, page paths, geography, devices, active hours and Core Web Vitals. Setup creates or reuses one site-specific aggregate Endpoint in PostHog. It needs endpoint:read and endpoint:write for initial setup; HogKit does not overwrite or delete an existing Endpoint. Enable Web Vitals autocapture in PostHog project settings to receive vitals. Detailed aggregates may include internal and test visits recorded for this hostname.', 'wp-hogkit')),
			detailError,
			h('div', { className: 'hk-analytics-toolbar' },
				h('button', { type: 'button', className: advancedEnabled ? 'hk-button' : 'hk-button hk-primary', disabled: advancedBusy, onClick: changeAdvancedEnabled }, advancedBusy ? __('Working…', 'wp-hogkit') : advancedEnabled ? __('Disable detailed reports', 'wp-hogkit') : __('Enable detailed reports', 'wp-hogkit')),
				advancedEnabled ? h('span', { className: 'hk-muted' }, __('PostHog time zone', 'wp-hogkit') + ': ' + (advancedReport?.timezone || report?.range?.timezone || '—')) : null
			),
			timezoneMismatch ? h('p', { className: 'hk-feedback', role: 'status' }, __('The PostHog project time zone changed after setup. Disable and enable detailed reports to rebuild the Endpoint for the new time zone.', 'wp-hogkit')) : null,
			advancedLoading ? h('p', { className: 'hk-muted', role: 'status' }, __('Loading detailed analytics…', 'wp-hogkit')) : null
		));
		const tabs = [
			['overview', __('Overview', 'wp-hogkit')], ['content', __('Content', 'wp-hogkit')], ['acquisition', __('Acquisition', 'wp-hogkit')], ['audience', __('Audience', 'wp-hogkit')], ['performance', __('Performance', 'wp-hogkit')]
		];
		return h('div', null,
			pageTitle(views.analytics, __('Website traffic reports from your PostHog project.', 'wp-hogkit')),
			section(__('Traffic overview', 'wp-hogkit'), h('div', { className: 'hk-stack' },
				h('div', { className: 'hk-analytics-toolbar' },
					h('label', { htmlFor: 'hk-analytics-range' }, __('Reporting period', 'wp-hogkit')),
					h('select', { id: 'hk-analytics-range', value: days, disabled: loading, onChange: event => { setLoading(true); setDays(event.target.value); setReport(null); setError(''); } },
					h('option', { value: '1' }, __('Yesterday', 'wp-hogkit')),
					h('option', { value: '7' }, __('Last 7 complete days', 'wp-hogkit')),
					h('option', { value: '30' }, __('Last 30 complete days', 'wp-hogkit')),
					h('option', { value: '90' }, __('Last 90 complete days', 'wp-hogkit'))
					)
				),
				error ? h('p', { className: 'hk-feedback', role: 'alert' }, error) : null,
				loading ? h('p', { className: 'hk-muted', role: 'status' }, __('Loading analytics…', 'wp-hogkit')) : report ? h('p', { className: 'hk-muted', role: 'status' }, (report.cached ? __('Cached report', 'wp-hogkit') : __('Updated', 'wp-hogkit')) + ': ' + report.generatedAtUtc + ' UTC · ' + period) : null,
				report && report.dataStatus !== 'ok' ? h('p', { className: 'hk-feedback', role: 'status' }, report.dataStatus === 'no_sessions' ? __('No web sessions started in this period. Today’s traffic is not included in completed-day reports.', 'wp-hogkit') : __('PostHog returned a report with limited data. See report information below.', 'wp-hogkit')) : null,
				report && report.range?.filterTestAccounts === true ? h('p', { className: 'hk-muted' }, __('PostHog is excluding test accounts from this report.', 'wp-hogkit')) : null,
				report?.notes?.length ? h('details', { className: 'hk-muted' }, h('summary', null, __('Report information', 'wp-hogkit')), h('ul', { className: 'hk-analytics-notes' }, report.notes.map((note, index) => h('li', { key: 'note-' + index }, note)))) : null,
				metrics ? h('div', { className: 'hk-metric-grid' }, metricCards) : null
			)),
			h('nav', { className: 'hk-analytics-tabs', 'aria-label': __('Analytics sections', 'wp-hogkit') }, tabs.map(([key, label]) => h('button', { key, type: 'button', className: tab === key ? 'is-active' : '', 'aria-current': tab === key ? 'page' : undefined, onClick: () => setTab(key) }, label))),
			tab === 'overview' ? h('div', { className: 'hk-stack' },
				trendSection,
				enablePanel,
				h(TodayReport, { analytics }),
				section(__('Tracking verification', 'wp-hogkit'), h('div', { className: 'hk-stack' },
				status(__('Tracker configuration', 'wp-hogkit'), analytics.trackingReady ? __('Ready', 'wp-hogkit') : __('Missing public tracking token', 'wp-hogkit')),
				h('p', { className: 'hk-muted' }, __('Visit several public pages and navigate away, then verify recorded events for this hostname over the past 24 hours. A configured tracker alone does not confirm ingestion.', 'wp-hogkit')),
				h('div', { className: 'hk-analytics-toolbar' }, h('button', { type: 'button', className: 'hk-button', disabled: verifying || !analytics.trackingReady, onClick: verifyTracking }, verifying ? __('Checking…', 'wp-hogkit') : __('Verify tracking', 'wp-hogkit')), analytics.posthogUrl ? h('a', { href: analytics.posthogUrl, target: '_blank', rel: 'noopener noreferrer' }, __('View today in PostHog', 'wp-hogkit')) : null),
				verifyError ? h('p', { className: 'hk-feedback', role: 'alert' }, verifyError) : null,
				verification ? h('div', { className: 'hk-stack', role: 'status' }, h('p', { className: 'hk-feedback' }, verification.pageviews > 0 ? __('Pageviews received in the past 24 hours:', 'wp-hogkit') + ' ' + verification.pageviews.toLocaleString() + ' · ' + verification.host : __('No pageviews found for this hostname in the past 24 hours. Check browser blockers, cached pages, consent and the project token.', 'wp-hogkit'), h('span', { className: 'hk-muted' }, ' · ' + verification.checkedAtUtc + ' UTC')),
					status(__('Page leaves received', 'wp-hogkit'), verification.pageleaves.toLocaleString()),
					status(__('Distinct page paths', 'wp-hogkit'), verification.pages.toLocaleString()),
					status(__('Sessions with pageviews', 'wp-hogkit'), verification.sessions.toLocaleString()),
					verification.pageviews > 0 && verification.pageleaves === 0 ? h('p', { className: 'hk-muted' }, __('Pageviews are arriving, but no page leaves have been recorded yet. Navigate to another page and check again after ingestion.', 'wp-hogkit')) : null
				) : null
				)),
				report ? h('div', { className: 'hk-analytics-detail-grid' },
					listSection(__('Top pages', 'wp-hogkit'), report.topPages, 'page', 'visitors', __('visitors', 'wp-hogkit')),
					listSection(__('Top traffic sources', 'wp-hogkit'), report.topSources, 'name', 'visitors', __('visitors', 'wp-hogkit')),
					listSection(__('Conversion goals', 'wp-hogkit'), report.goals, 'name', 'conversions', __('conversions', 'wp-hogkit'))
				) : null
			) : tab === 'content' ? advancedEnabled ? h('div', { className: 'hk-stack' }, detailError, h('div', { className: 'hk-analytics-detail-grid' }, detailedSection(__('Top pages', 'wp-hogkit'), 'pages', 'pageviews', __('pageviews', 'wp-hogkit')), detailedSection(__('Entry pages', 'wp-hogkit'), 'entry_pages', 'sessions', __('sessions', 'wp-hogkit')), detailedSection(__('Exit pages', 'wp-hogkit'), 'exit_pages', 'sessions', __('sessions', 'wp-hogkit')), detailedSection(__('Outbound destinations', 'wp-hogkit'), 'outbound_domains', 'visitors', __('visitors', 'wp-hogkit'))), flowSection) : enablePanel
			: tab === 'acquisition' ? advancedEnabled ? h('div', { className: 'hk-stack' }, detailError, h('div', { className: 'hk-analytics-detail-grid' }, channelDonut, detailedSection(__('Referring domains', 'wp-hogkit'), 'referrers'), detailedSection(__('UTM sources', 'wp-hogkit'), 'utm_sources'), detailedSection(__('UTM mediums', 'wp-hogkit'), 'utm_mediums'), detailedSection(__('UTM campaigns', 'wp-hogkit'), 'utm_campaigns'))) : enablePanel
			: tab === 'audience' ? advancedEnabled ? h('div', { className: 'hk-stack' }, detailError, countryMap, h('div', { className: 'hk-analytics-detail-grid' }, detailedSection(__('Regions', 'wp-hogkit'), 'regions'), detailedSection(__('Cities', 'wp-hogkit'), 'cities'), detailedSection(__('Device types', 'wp-hogkit'), 'device_types'), detailedSection(__('Browsers', 'wp-hogkit'), 'browsers'), detailedSection(__('Operating systems', 'wp-hogkit'), 'operating_systems')), activeSection, h('p', { className: 'hk-muted' }, __('If geography is empty, check that PostHog GeoIP processing is enabled for this project.', 'wp-hogkit'))) : enablePanel
			: advancedEnabled ? h('div', { className: 'hk-stack' }, detailError, performanceSection) : enablePanel
		);
	}
	function HeatmapsPage() {
		const heatmaps = config.heatmaps;
		const [page, setPage] = useState(heatmaps?.home || '');
		const [custom, setCustom] = useState(!heatmaps?.pages.some(item => item.url === heatmaps?.home));
		const [type, setType] = useState('click');
		const [width, setWidth] = useState('1024');
		const [days, setDays] = useState('7');
		const { accuracy, aggregation, palette, fixedMode, excludeTest } = config.heatmapPreferences;
		const [responseState, setResponseState] = useState(null);
		const [previewState, setPreviewState] = useState(null);
		// Avoid treating incomplete custom input as a relative public permalink.
		const url = !custom || /^(?:https?:\/\/|\/)/i.test(page.trim()) ? heatmapPageUrl(page, heatmaps?.home) : null;
		const ready = Boolean(url && heatmaps?.available && heatmaps.base && heatmaps.action && heatmaps.nonce);
		const requestKey = ready ? JSON.stringify([url, type, width, days, accuracy, aggregation, excludeTest]) : null;
		const activeResponse = requestKey && responseState?.key === requestKey ? responseState : null;
		const result = activeResponse?.data || null;
		const error = activeResponse?.error || '';
		const busy = Boolean(ready && !activeResponse);
		const preview = ready && previewState?.page === url && previewState?.width === Number(width) ? previewState : null;
		const title = pageTitle(views.heatmaps, __('See how visitors interact with your website.', 'wp-hogkit'));

		// One read after opening the report or settling a filter change. No polling.
		// Abort superseded requests and never attach their results to a newer preview.
		useEffect(() => {
			setResponseState(null);
			if (!ready) {
				setPreviewState(null);
				return;
			}
			const controller = new window.AbortController();
			const timer = window.setTimeout(async () => {
				if (controller.signal.aborted) return;
				if (heatmaps.previewNonce) {
					const frameUrl = new URL(url);
					frameUrl.searchParams.set('wphogkit_heatmap_preview', heatmaps.previewNonce);
					setPreviewState({ page: url, url: frameUrl.href, width: Number(width) });
				}
				try {
					const body = new window.URLSearchParams({ action: 'wphogkit_heatmap', _ajax_nonce: heatmaps.nonce, url, type, width, days, accuracy: String(accuracy), aggregation, exclude_test: excludeTest ? '1' : '0' });
					const response = await window.fetch(heatmaps.action, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString(), signal: controller.signal });
					const json = await response.json();
					if (!response.ok || json.success !== true) {
						const code = json?.data?.code;
						if (code === 'forbidden' || code === 'unauthorized') throw new Error(__('PostHog denied access. Give the connected personal API key the heatmap:read scope and try again.', 'wp-hogkit'));
						throw new Error(__('PostHog heatmap data is unavailable. Check your project connection and capture settings.', 'wp-hogkit'));
					}
					const data = json.data;
					if (!Array.isArray(data?.points) || data.points.length > 10000 || !data.points.every(p => isRecord(p) && Number.isFinite(p.xPercentage) && p.xPercentage >= 0 && p.xPercentage <= 1 && Number.isFinite(p.y) && p.y >= 0 && Number.isFinite(p.count) && p.count >= 0 && typeof p.targetFixed === 'boolean')) throw new Error(__('Unexpected heatmap response.', 'wp-hogkit'));
					if (!controller.signal.aborted) setResponseState({ key: requestKey, data });
				} catch (e) {
					if (!controller.signal.aborted) setResponseState({ key: requestKey, error: e instanceof Error ? e.message : __('Unable to load heatmap.', 'wp-hogkit') });
				}
			}, custom ? 600 : 150);
			return () => { window.clearTimeout(timer); controller.abort(); };
		}, [requestKey, custom]);

		if (!heatmaps?.available) return h('div', null, title, h('p', { role: 'status' }, __('Product settings unavailable.', 'wp-hogkit')));
		if (!heatmaps.base) return h('div', null, title, section(__('Connection required', 'wp-hogkit'), h('a', { className: 'hk-button', href: config.links.settings }, __('Connect PostHog', 'wp-hogkit'))));
		const select = (label, value, setter, options) => h('label', { className: 'hk-heatmap-filter' }, h('span', null, label), h('select', { value, onChange: ev => setter(ev.target.value) }, options.map(([key, name]) => h('option', { key, value: key }, name))));
		const collect = heatmaps.enabled && heatmaps.analyticsEnabled && heatmaps.trackingReady;
		const renderer = window.WPHogKitHeatmap;
		return h('div', { className: 'hk-stack' }, title,
			section(__('Page heatmap', 'wp-hogkit'), h('div', { className: 'hk-stack' },
				h('label', { htmlFor: 'hk-heatmap-page', className: 'hk-heatmap-filter' }, __('Published page or post', 'wp-hogkit'),
					h('select', { id: 'hk-heatmap-page', value: custom ? '' : page, onChange: event => { setCustom(event.target.value === ''); setPage(event.target.value); } }, heatmaps.pages.map((item, index) => h('option', { key: index, value: item.url }, item.label)), h('option', { value: '' }, __('Custom URL', 'wp-hogkit')))),
				custom ? h('input', { 'aria-label': __('Page URL', 'wp-hogkit'), className: 'hk-heatmap-url', type: 'url', value: page, placeholder: heatmaps.home, onChange: event => setPage(event.target.value) }) : null,
				h('div', { className: 'hk-heatmap-filters' },
					select(__('Map type', 'wp-hogkit'), type, setType, [['click', __('Clicks','wp-hogkit')], ['rageclick', __('Rage clicks','wp-hogkit')], ['deadclick', __('Dead clicks','wp-hogkit')], ['mousemove', __('Mouse movement','wp-hogkit')], ['scrolldepth', __('Scroll depth','wp-hogkit')]]),
					select(__('Viewport', 'wp-hogkit'), width, setWidth, [['390','Mobile · 390px'], ['768','Tablet · 768px'], ['1024','Desktop · 1024px'], ['1440','Desktop · 1440px']]),
					select(__('Date range', 'wp-hogkit'), days, setDays, ['1','7','14','30','90'].map(v => [v, v + ' ' + __('days','wp-hogkit')]))),
				h('div', { className: 'hk-heatmap-actions' },
					h('a', { href: config.links.settings + '#hk-heatmap-settings' }, __('Heatmap settings', 'wp-hogkit')),
					busy ? h('span', { className: 'hk-muted', role: 'status' }, __('Loading heatmap…', 'wp-hogkit')) : null),
				!collect ? h('p', { role: 'status', className: 'hk-muted' }, __('Collection is not enabled locally. You can still view existing data.', 'wp-hogkit')) : null,
				!url ? h('p', { role:'status' }, __('Enter a public URL on this site without private query parameters or fragments.','wp-hogkit')) : null,
				url && !ready ? h('p', { role: 'alert' }, __('Heatmap configuration is unavailable. Reload the page.', 'wp-hogkit')) : null,
				ready && !heatmaps.previewNonce ? h('p', { role: 'alert' }, __('The secure page preview is unavailable. Reload the page.', 'wp-hogkit')) : null,
				error ? h('p',{role:'alert',className:'hk-feedback'},error) : null,
				result && !result.points.length ? h('p',{role:'status'},__('No heatmap points for these filters. Verify capture URLs and allow time for data collection.','wp-hogkit')) : null,
				preview && renderer ? h(renderer.HeatmapPreview, { key:preview.url + preview.width, url:preview.url, width:preview.width, palette,type,fixedMode, points:result?.points || [], loaded:!!result,truncated:!!result?.truncated }) : null,
				preview && !renderer ? h('p',{role:'alert'},__('Official renderer assets unavailable. Reload the page.','wp-hogkit')) : null,
				preview ? h('p',{className:'hk-muted'},__('The official PostHog overlay uses a passive current-page preview. Historical views and replay tools are available from Heatmap settings.','wp-hogkit')) : null)));
	}
	function App() {
		const saved = themeValues.includes(config.appearance) ? config.appearance : 'auto';
		const [appearance, setAppearance] = useState(saved);
		const [menuOpen, setMenuOpen] = useState(false);
		const appearanceProps = { appearance, setAppearance, saved };
		const render = { overview, analytics: AnalyticsPage, heatmaps: HeatmapsPage, products: catalog, settings, diagnostics };
		useEffect(() => {
			if (!config.rememberAction) return;
			const body = new window.URLSearchParams({ action: 'wphogkit_remember_workspace', _ajax_nonce: config.rememberAction.nonce, view: current });
			window.fetch(config.rememberAction.url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString(), keepalive: true }).catch(() => {});
		}, []);
		return h('div', { className: 'hk-app', 'data-theme': appearance },
			h('header', { className: 'hk-header' },
				h('div', { className: 'hk-header-main' },
					h('div', { className: 'hk-brand' }, h('span', { className: 'hk-mark', 'aria-hidden': true }, 'HK'), h('strong', null, 'WP HogKit'), h('span', { className: 'hk-version' }, config.version)),
					!config.links.settings && config.appearanceAction ? h(AppearanceForm, appearanceProps) : null
				),
				h('button', { id: 'hk-nav-toggle', type: 'button', className: 'hk-nav-toggle', 'aria-expanded': menuOpen, 'aria-controls': 'hk-primary-nav', 'aria-label': __('HogKit navigation', 'wp-hogkit') + ': ' + views[current], onClick: () => setMenuOpen(!menuOpen) },
					h('span', { 'aria-hidden': true, className: 'hk-nav-icon' }, '☰'), h('span', null, views[current]), h('span', { 'aria-hidden': true, className: 'hk-nav-chevron' }, menuOpen ? '▴' : '▾')),
				h('nav', { id: 'hk-primary-nav', className: 'hk-nav' + (menuOpen ? ' is-open' : ''), 'aria-label': __('HogKit navigation', 'wp-hogkit'), onKeyDown: event => { if (event.key === 'Escape' && menuOpen) { setMenuOpen(false); document.getElementById('hk-nav-toggle')?.focus(); } } },
					Object.keys(views).filter(key => Object.hasOwn(config.links, key) && (key !== 'analytics' || Object.hasOwn(config.activeWorkspaces, key) || current === key)).map(key => h('a', { key, href: config.links[key], 'aria-current': current === key ? 'page' : undefined }, views[key]))
				)
			),
			h('main', { className: 'hk-content' }, h(render[current], current === 'settings' ? appearanceProps : undefined))
		);
	}
	wp.element.createRoot(mount).render(h(App));
}());
