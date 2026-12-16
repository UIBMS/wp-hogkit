/* global wp */
/* WP HogKit foundation; uses the WordPress-provided Element and i18n runtimes. */
(function () {
	'use strict';
	const mount = document.getElementById('wphogkit-root');
	if (!mount || !window.wp || !wp.element || !wp.i18n) return;
	const __ = wp.i18n.__;
	const h = wp.element.createElement;
	const { useState } = wp.element;
	const views = {
		overview: __('Overview', 'wp-hogkit'),
		products: __('Products', 'wp-hogkit'),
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
		saved: __('PostHog project access verified. Connection saved.', 'wp-hogkit'),
		verified: __('The saved connection passed the read-only project access check.', 'wp-hogkit'),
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
				typeof value.verifiedAt !== 'string' || !/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(value.verifiedAt)) return null;
			Object.assign(state, { region: value.region, projectId: value.projectId, verifiedAt: value.verifiedAt });
		}
		return { ...state, vaultAvailable: value.vaultAvailable, canRemove: value.canRemove, canReplace: value.canReplace };
	}
	function normalizeConfig(raw) {
		if (!isRecord(raw) || raw.contract !== 1 || !isText(raw.version) || !isRecord(raw.links)) return null;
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
		return { version: raw.version, current, links, appearance: themeValues.includes(raw.appearance) ? raw.appearance : 'auto', appearanceAction, catalog, storage, connection: normalizeConnection(raw, current), connectionAction, connectionNotice };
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
			groups.length === 0 ? h('p', null, __('Product catalog unavailable.', 'wp-hogkit')) : h('div', { className: 'hk-catalog' }, groups.map(group => h('section', { className: 'hk-product-group', key: group.id },
				h('h2', null, group.label),
				group.products.map(product => h('div', { className: 'hk-product-row', key: product.id },
					h('div', null, h('h3', null, product.name), h('p', null, product.description)),
					h('span', { className: 'hk-status' }, productLabel(product))
				))
			)))
		);
	}
	function overview() {
		return h('div', null,
			pageTitle(views.overview, __('Plugin status', 'wp-hogkit')),
			h('div', { className: 'hk-overview-grid' },
				section(__('Getting started', 'wp-hogkit'), h('div', { className: 'hk-stack' },
					h('p', null, __('Connect a PostHog project in Settings. Product integrations remain inactive.', 'wp-hogkit')),
					h('a', { className: 'hk-button hk-primary', href: config.links.settings || config.links.products }, config.links.settings ? __('Connection settings', 'wp-hogkit') : __('Browse products', 'wp-hogkit'))
				)),
				section(__('Core status', 'wp-hogkit'), h('div', null,
					status(__('Foundation', 'wp-hogkit'), __('Installed', 'wp-hogkit')),
					status(__('PostHog connection', 'wp-hogkit'), connectionLabel()),
					status(__('Enabled products', 'wp-hogkit'), enabledCount === null ? __('Unavailable', 'wp-hogkit') : String(enabledCount)),
					status(__('Visitor tracking', 'wp-hogkit'), __('Inactive', 'wp-hogkit'))
				))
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
				status(__('Server API key', 'wp-hogkit'), __('Stored encrypted', 'wp-hogkit'))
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
					h('p', { id: 'hk-api-key-help' }, __('Use a personal or service-account API key limited to this project with project:read. Not a public capture token. HogKit sends one read-only HTTPS request when you verify.', 'wp-hogkit')),
					h('button', { type: 'submit', className: 'hk-button hk-primary', disabled: !enabled }, c.state === 'saved' ? __('Verify & replace connection', 'wp-hogkit') : __('Verify & save connection', 'wp-hogkit'))
				)
			),
			c.canRemove || c.state === 'saved' ? h('div', { className: 'hk-connection-actions' },
				c.state === 'saved' ? h('form', { method: 'post', action: action.url }, connectionFields('test'),
					h('button', { type: 'submit', className: 'hk-button' }, __('Test saved connection', 'wp-hogkit'))) : null,
				c.canRemove ? h('form', { method: 'post', action: action.url }, connectionFields('disconnect'),
					h('button', { type: 'submit', className: 'hk-button' }, __('Remove local connection', 'wp-hogkit'))) : null
			) : null
		);
	}
	function settings() {
		const storage = config.storage;
		if (!storage) {
			return h('div', null, pageTitle(views.settings, __('Foundation configuration', 'wp-hogkit')), h('p', { role: 'status' }, __('Storage configuration unavailable. No settings have been changed.', 'wp-hogkit')));
		}
		const mb = (value) => (Number(value) / 1000000).toLocaleString();
		return h('div', null,
			pageTitle(views.settings, __('Foundation configuration', 'wp-hogkit')),
			h('div', { className: 'hk-overview-grid' },
				section(__('Connection', 'wp-hogkit'), connectionPanel()),
				section(__('Privacy and collection', 'wp-hogkit'), h('div', null,
					status(__('Collection', 'wp-hogkit'), __('Disabled', 'wp-hogkit')),
					h('p', null, __('No visitor data is sent or collected by this foundation.', 'wp-hogkit'))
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
				status(__('Remote requests', 'wp-hogkit'), __('Manual verification only', 'wp-hogkit')),
				status(__('Background jobs', 'wp-hogkit'), __('None', 'wp-hogkit')),
				status(__('Diagnostic records', 'wp-hogkit'), __('Not implemented', 'wp-hogkit'))
			))
		);
	}
	function App() {
		const saved = themeValues.includes(config.appearance) ? config.appearance : 'auto';
		const [appearance, setAppearance] = useState(saved);
		const render = { overview, products: catalog, settings, diagnostics };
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
					Object.keys(views).filter(key => Object.hasOwn(config.links, key)).map(key => h('a', { key, href: config.links[key], 'aria-current': current === key ? 'page' : undefined }, views[key]))
				)
			),
			h('main', { className: 'hk-content' }, render[current]())
		);
	}
	wp.element.createRoot(mount).render(h(App));
}());
