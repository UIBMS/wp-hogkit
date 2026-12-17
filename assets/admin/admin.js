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
			typeof raw.analytics.moduleSettingsAvailable === 'boolean' && ['saved', 'unconfigured', 'locked'].includes(raw.analytics.connectionState) && isText(raw.analytics.nonce)) {
			const url = localUrl(raw.analytics.action);
			if (url) analytics = { enabled: raw.analytics.enabled, moduleSettingsAvailable: raw.analytics.moduleSettingsAvailable, connectionState: raw.analytics.connectionState, action: url, nonce: raw.analytics.nonce, trackingReady: raw.analytics.trackingReady === true, liveEnabled: raw.analytics.liveEnabled === true, posthogUrl: ['eu', 'us'].includes(raw.analytics.region) && typeof raw.analytics.projectId === 'string' && /^[1-9][0-9]{0,15}$/.test(raw.analytics.projectId) ? 'https://' + raw.analytics.region + '.posthog.com/project/' + raw.analytics.projectId + '/web' : null };
		}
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
		const dashboardAction = current === 'settings' ? normalizeAction(raw.dashboardPreferences) : null;
		const landing = raw.dashboardPreferences?.landing;
		const dashboardLanding = ['auto', 'overview', ...Object.keys(activeWorkspaces)].includes(landing) ? landing : 'auto';
		const rememberAction = Object.hasOwn(activeWorkspaces, current) ? normalizeAction(raw.rememberAction) : null;
		return { version: raw.version, current, links, appearance: themeValues.includes(raw.appearance) ? raw.appearance : 'auto', appearanceAction, catalog, storage, connection: normalizeConnection(raw, current), connectionAction, connectionNotice, tracking, trackingPreferences, trackingAction, moduleAction, analytics, activeWorkspaces, widgets, dashboardAction, dashboardLanding, rememberAction, moduleSettingsAvailable: raw.moduleSettingsAvailable };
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
		if (product.id === 'web-analytics' && !config.moduleSettingsAvailable) return __('Unavailable', 'wp-hogkit');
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
			!config.moduleSettingsAvailable ? h('p', { className: 'hk-feedback', role: 'alert' }, __('Product settings could not be read. No activation controls are available.', 'wp-hogkit')) : null,
			groups.length === 0 ? h('p', null, __('Product catalog unavailable.', 'wp-hogkit')) : h('div', { className: 'hk-catalog' }, groups.map(group => h('section', { className: 'hk-product-group', key: group.id },
				h('h2', null, group.label),
				group.products.map(product => h('div', { className: 'hk-product-row', key: product.id },
					h('div', null, h('h3', null, product.name), h('p', null, product.description)),
					h('div', { className: 'hk-product-actions' },
						h('span', { className: 'hk-status' }, productLabel(product)),
						config.moduleAction && product.id === 'web-analytics' && product.implementation === 'installed' ? h('form', { method: 'post', action: config.moduleAction.url },
							h('input', { type: 'hidden', name: 'action', value: 'wphogkit_module' }),
							h('input', { type: 'hidden', name: '_wpnonce', value: config.moduleAction.nonce }),
							h('input', { type: 'hidden', name: 'module_id', value: 'web-analytics' }),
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
			const body = new window.URLSearchParams({ action: 'wphogkit_analytics', _ajax_nonce: analytics.nonce, days: '7' });
			window.fetch(analytics.action, { method: 'POST', credentials: 'same-origin', signal: controller.signal, headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString() })
				.then(response => response.json().then(payload => ({ response, payload })))
				.then(({ response, payload }) => {
					if (!response.ok || payload?.success !== true || !isRecord(payload.data?.metrics)) throw new Error(Object.hasOwn(analyticsErrors, payload?.data?.code) ? analyticsErrors[payload.data.code] : analyticsErrors.default);
					if (!controller.signal.aborted) setReport(payload.data);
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
					h('p', { id: 'hk-api-key-help' }, __('Use a personal or service-account API key limited to this project with project:read. Analytics reports also require web_analytics:read. HogKit uses this private server key for reports and to retrieve your public tracking token automatically. Do not enter the public phc_ token here. The server key is stored encrypted and never sent to visitors.', 'wp-hogkit')),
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
	function settings() {
		const storage = config.storage;
		if (!storage) {
			return h('div', null, pageTitle(views.settings, __('Foundation configuration', 'wp-hogkit')), h('p', { role: 'status' }, __('Storage configuration unavailable. No settings have been changed.', 'wp-hogkit')));
		}
		const mb = (value) => (Number(value) / 1000000).toLocaleString();
		return h('div', null,
			pageTitle(views.settings, __('Configuration and preferences', 'wp-hogkit')),
			h('div', { className: 'hk-overview-grid' },
				setupPanel(),
				config.dashboardAction ? section(__('Dashboard preferences', 'wp-hogkit'), dashboardPreferencesForm()) : null,
				section(__('Connection', 'wp-hogkit'), connectionPanel()),
				section(__('Privacy and collection', 'wp-hogkit'), h('div', null,
					status(__('Website tracking', 'wp-hogkit'), !config.tracking.enabled ? __('Disabled in Products', 'wp-hogkit') : config.tracking.ready ? __('Configured for public pages', 'wp-hogkit') : __('Waiting for tracking setup', 'wp-hogkit')),
					h('p', null, !config.tracking.enabled ? __('Enable Web Analytics in Products to add PostHog tracking to public pages.', 'wp-hogkit') : config.tracking.ready ? __('PostHog loads on public pages and captures pageviews and autocapture events while Web Analytics is enabled. Disable Web Analytics in Products to stop new collection.', 'wp-hogkit') : __('Use Test & sync tracking in Connection settings to retrieve the public project token.', 'wp-hogkit')),
					trackingPreferencesForm()
				)),
				section(__('Data & Storage', 'wp-hogkit'), h('div', null,
					h('p', { className: 'hk-muted' }, __('Configured limits. Storage controls and tables are not implemented yet.', 'wp-hogkit')),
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
				status(__('PostHog SDK', 'wp-hogkit'), __('Not loaded', 'wp-hogkit')),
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
		invalid_response: __('PostHog or an intermediary returned an unexpected response. Check whether a server or security plugin is changing API responses, then try again.', 'wp-hogkit'),
		wp_response: __('WordPress returned an unreadable report response. Check the site’s PHP or security logs.', 'wp-hogkit'),
		not_connected: __('Connect a PostHog project in Settings before loading analytics.', 'wp-hogkit'),
		connection_locked: __('The encrypted connection is unavailable. Review the vault key and reconnect.', 'wp-hogkit'),
		module_disabled: __('Enable Web Analytics from Products to load reports.', 'wp-hogkit'),
		settings_unavailable: __('WP HogKit settings are unavailable. Reload the page or review Diagnostics.', 'wp-hogkit'),
		invalid_range: __('Choose one of the available reporting periods.', 'wp-hogkit'),
		network: __('The request could not reach PostHog. Check server HTTPS access and try again.', 'wp-hogkit'),
		default: __('The analytics report could not be loaded. Check the connection and try again.', 'wp-hogkit')
	};
	function formatMetricValue(key, value) {
		if (value === null || value === undefined) return '—';
		if (key === 'averageSessionDuration') return isText(value) ? value : '—';
		if (key === 'bounceRate' && value === '—') return '—';
		if (key === 'bounceRate') return (Math.max(0, Number(value) || 0) * 100).toFixed(1) + '%';
		return Number(value).toLocaleString();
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
		async function request(operation, signal) {
			const body = new window.URLSearchParams({ action: 'wphogkit_analytics', _ajax_nonce: analytics.nonce, operation });
			const response = await window.fetch(analytics.action, { method: 'POST', credentials: 'same-origin', signal, headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString() });
			const payload = await response.json().catch(() => { throw new Error(analyticsErrors.wp_response); });
			if (!response.ok || payload?.success !== true || !isRecord(payload.data)) {
				const code = payload?.data?.code;
				throw new Error(Object.hasOwn(errors, code) ? errors[code] : Object.hasOwn(analyticsErrors, code) ? analyticsErrors[code] : analyticsErrors.default);
			}
			return payload.data;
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
		const [report, setReport] = useState(null);
		const [error, setError] = useState('');
		const [loading, setLoading] = useState(true);
		const [verification, setVerification] = useState(null);
		const [verifying, setVerifying] = useState(false);
		const [verifyError, setVerifyError] = useState('');
		async function verifyTracking() {
			if (verifying || !analytics?.trackingReady) return;
			setVerifying(true); setVerifyError(''); setVerification(null);
			try {
				const body = new window.URLSearchParams({ action: 'wphogkit_analytics', _ajax_nonce: analytics.nonce, operation: 'verify' });
				const response = await window.fetch(analytics.action, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString() });
				const payload = await response.json();
				if (!response.ok || payload?.success !== true || !['pageviews', 'pageleaves', 'pages', 'sessions'].every(key => safeInteger(payload.data?.[key])) || !isText(payload.data?.host) || !isText(payload.data?.checkedAtUtc)) {
					const code = payload?.data?.code;
					throw new Error(code === 'forbidden' ? __('Tracking verification needs the optional query:read permission on your PostHog server key. Your normal reports still work without it.', 'wp-hogkit') : code === 'invalid_site_host' ? __('This site hostname cannot be checked automatically.', 'wp-hogkit') : Object.hasOwn(analyticsErrors, code) ? analyticsErrors[code] : analyticsErrors.default);
				}
				setVerification(payload.data);
			} catch (reason) { setVerifyError(reason instanceof Error && isText(reason.message) ? reason.message : analyticsErrors.default); }
			finally { setVerifying(false); }
		}
		useEffect(() => {
			if (!analytics || !analytics.moduleSettingsAvailable || !analytics.enabled || analytics.connectionState !== 'saved') return;
			const controller = new window.AbortController();
			setLoading(true);
			setReport(null);
			setError('');
			const body = new window.URLSearchParams({ action: 'wphogkit_analytics', _ajax_nonce: analytics.nonce, days });
			window.fetch(analytics.action, {
				method: 'POST', credentials: 'same-origin',
				signal: controller.signal,
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString()
			}).then(response => response.json().then(payload => ({ response, payload })).catch(() => { throw new Error(analyticsErrors.wp_response); })).then(({ response, payload }) => {
				if (controller.signal.aborted) return;
				if (!response.ok || !payload || payload.success !== true || !isRecord(payload.data) || !isRecord(payload.data.metrics) || !isRecord(payload.data.comparison) || !Array.isArray(payload.data.topPages) || !Array.isArray(payload.data.topSources) || !Array.isArray(payload.data.goals)) {
					const code = payload && isRecord(payload.data) && typeof payload.data.code === 'string' ? payload.data.code : 'default';
					let message = Object.hasOwn(analyticsErrors, code) ? analyticsErrors[code] : analyticsErrors.default;
					const httpStatus = payload && isRecord(payload.data) ? Number(payload.data.http_status) : 0;
					if (Number.isInteger(httpStatus) && httpStatus >= 400 && httpStatus <= 599) message += ' ' + __('PostHog HTTP status:', 'wp-hogkit') + ' ' + httpStatus + '.';
					throw new Error(message);
				}
				setReport(payload.data);
			}).catch(reason => {
				if (!controller.signal.aborted) setError(reason instanceof Error && isText(reason.message) ? reason.message : analyticsErrors.default);
			}).finally(() => {
				if (!controller.signal.aborted) setLoading(false);
			});
			return () => controller.abort();
		}, [analytics, days]);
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
			const percent = comparison && comparison.percent !== null && comparison.percent !== undefined && Number.isFinite(Number(comparison.percent)) ? Number(comparison.percent) : null;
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
			? h('ul', { className: 'hk-analytics-list' }, items.map((item, index) => {
				const label = name === 'page' ? [item.host, item.path].filter(isText).join('') : item[name];
				return h('li', { className: 'hk-analytics-row', key: name + '-' + index },
					h('span', { className: 'hk-analytics-name' }, label),
					h('span', { className: 'hk-analytics-value' }, Number(item[countKey]).toLocaleString() + ' ' + countLabel)
				);
			}))
			: h('p', { className: 'hk-muted' }, __('No data is available for this section in the selected period.', 'wp-hogkit')));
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
		);
	}
	function App() {
		const saved = themeValues.includes(config.appearance) ? config.appearance : 'auto';
		const [appearance, setAppearance] = useState(saved);
		const render = { overview, analytics: AnalyticsPage, products: catalog, settings, diagnostics };
		useEffect(() => {
			if (!config.rememberAction) return;
			const body = new window.URLSearchParams({ action: 'wphogkit_remember_workspace', _ajax_nonce: config.rememberAction.nonce, view: current });
			window.fetch(config.rememberAction.url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString(), keepalive: true }).catch(() => {});
		}, []);
		return h('div', { className: 'hk-app', 'data-theme': appearance },
			h('header', { className: 'hk-header' },
				h('div', { className: 'hk-header-main' },
					h('div', { className: 'hk-brand' }, h('span', { className: 'hk-mark', 'aria-hidden': true }, 'HK'), h('strong', null, 'WP HogKit'), h('span', { className: 'hk-version' }, config.version)),
					h('div', { className: 'hk-header-controls' },
						h('span', { className: 'hk-status' }, enabledCount === 0 ? __('No enabled products', 'wp-hogkit') : enabledCount === null ? __('Product status unavailable', 'wp-hogkit') : __('Products enabled', 'wp-hogkit') + ': ' + enabledCount),
						config.appearanceAction ? h('form', { className: 'hk-appearance', method: 'post', action: config.appearanceAction.url },
							h('input', { type: 'hidden', name: 'action', value: 'wphogkit_save_appearance' }),
							h('input', { type: 'hidden', name: '_wpnonce', value: config.appearanceAction.nonce }),
							h('input', { type: 'hidden', name: 'return_view', value: current }),
							h('label', { htmlFor: 'hk-appearance' }, __('Appearance', 'wp-hogkit')),
							h('select', { id: 'hk-appearance', name: 'appearance', value: appearance, onChange: (event) => setAppearance(event.target.value) },
								h('option', { value: 'auto' }, __('Automatic', 'wp-hogkit')),
								h('option', { value: 'light' }, __('Light', 'wp-hogkit')),
								h('option', { value: 'dark' }, __('Dark', 'wp-hogkit'))
							),
							h('button', { type: 'submit', className: 'hk-button', disabled: appearance === saved }, __('Save', 'wp-hogkit'))
						) : null
					)
				),
				h('nav', { className: 'hk-nav', 'aria-label': __('HogKit navigation', 'wp-hogkit') },
					Object.keys(views).filter(key => Object.hasOwn(config.links, key) && (key !== 'analytics' || Object.hasOwn(config.activeWorkspaces, key) || current === key)).map(key => h('a', { key, href: config.links[key], 'aria-current': current === key ? 'page' : undefined }, views[key]))
				)
			),
			h('main', { className: 'hk-content' }, current === 'analytics' ? h(AnalyticsPage) : render[current]())
		);
	}
	wp.element.createRoot(mount).render(h(App));
}());
