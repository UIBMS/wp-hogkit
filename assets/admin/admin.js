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
		return { version: raw.version, current, links, appearance: themeValues.includes(raw.appearance) ? raw.appearance : 'auto', appearanceAction, catalog, storage };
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
					h('p', null, __('WP HogKit is installed. PostHog connection and product integrations will arrive in subsequent development versions.', 'wp-hogkit')),
					h('a', { className: 'hk-button hk-primary', href: config.links.products }, __('Browse products', 'wp-hogkit'))
				)),
				section(__('Core status', 'wp-hogkit'), h('div', null,
					status(__('Foundation', 'wp-hogkit'), __('Installed', 'wp-hogkit')),
					status(__('PostHog connection', 'wp-hogkit'), __('Not configured', 'wp-hogkit')),
					status(__('Enabled products', 'wp-hogkit'), enabledCount === null ? __('Unavailable', 'wp-hogkit') : String(enabledCount)),
					status(__('Visitor tracking', 'wp-hogkit'), __('Inactive', 'wp-hogkit'))
				))
			)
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
				section(__('Connection', 'wp-hogkit'), h('p', null, __('Connection management is not implemented in this version. No credentials are required or stored.', 'wp-hogkit'))),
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
			pageTitle(views.diagnostics, __('Local foundation status; no remote connection tests.', 'wp-hogkit')),
			section(__('Integration status', 'wp-hogkit'), h('div', null,
				status(__('Plugin version', 'wp-hogkit'), config.version),
				status(__('Module engine', 'wp-hogkit'), __('Available', 'wp-hogkit')),
				status(__('Database schema', 'wp-hogkit'), __('Foundation settings only', 'wp-hogkit')),
				status(__('PostHog SDK', 'wp-hogkit'), __('Not loaded', 'wp-hogkit')),
				status(__('Remote requests', 'wp-hogkit'), __('Inactive', 'wp-hogkit')),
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
