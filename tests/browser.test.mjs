/** Real isolated WordPress browser smoke. No external data or live sites. */
import assert from 'node:assert/strict';
import { chromium } from 'playwright';

const base = process.argv[2] || 'http://127.0.0.1:8080';
assert.equal(new URL(base).hostname, '127.0.0.1', 'Browser test must target isolated loopback fixture');
const browser = await chromium.launch({headless:true});
try {
	const context = await browser.newContext({viewport:{width:1280,height:900}, colorScheme:'dark'});
	const unexpected = [];
	await context.route('**/*', route => {
		const url = new URL(route.request().url());
		if (url.origin !== new URL(base).origin) {
			unexpected.push(url.origin);
			return route.abort();
		}
		return route.continue();
	});
	const page = await context.newPage();
	const errors = [];
	page.on('pageerror', error => errors.push(error.message));
	await page.goto(base + '/wp-login.php');
	await page.locator('#user_login').fill('hogkit-admin');
	await page.locator('#user_pass').fill('hogkit-test-only-2026');
	await Promise.all([page.waitForURL('**/wp-admin/**'), page.locator('#wp-submit').click()]);
	await page.goto(base + '/wp-admin/admin.php?page=wp-hogkit&view=products');
	await page.locator('#wphogkit-root .hk-product-row').first().waitFor();
	assert.equal(await page.locator('#wphogkit-root .hk-product-row').count(),4);
	assert.deepEqual(await page.locator('#wphogkit-root .hk-product-row h3').allTextContents(), ['Web Analytics','Heatmaps','Session Replay','Surveys']);
	assert.equal(await page.locator('#wphogkit-root .hk-product-row .hk-status').first().textContent(),'Disabled');
	await page.locator('#hk-appearance').selectOption('dark');
	await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}), page.locator('#wphogkit-root button[type=submit]').click()]);
	await page.reload();
	await page.locator('#hk-appearance').waitFor();
	assert.equal(await page.locator('#hk-appearance').inputValue(),'dark');
	assert.equal(await page.locator('.hk-app').getAttribute('data-theme'),'dark');
	await page.setViewportSize({width:390,height:844});
	const overflow = await page.locator('#wphogkit-root .hk-app').evaluate(node => node.scrollWidth > node.clientWidth + 2);
	assert.equal(overflow,false,'Mobile HogKit shell overflows');
	await page.locator('#hk-appearance').selectOption('light');
	await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('#wphogkit-root button[type=submit]').click()]);
	await page.reload();
	await page.locator('#hk-appearance').waitFor();
	assert.equal(await page.locator('#hk-appearance').inputValue(),'light');
	assert.deepEqual(errors,[]);
	// WordPress core can reference external resources (e.g. Gravatar); the
	// fixture blocks every external request. HogKit must not initiate any.
	console.log('PASS: real browser product list, theme persistence, mobile fit and no page exceptions. Blocked external origins:',new Set(unexpected).size);
} finally {
	await browser.close();
}
