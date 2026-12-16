const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {pathToFileURL}=require('node:url');
const {join}=require('node:path');
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{})});
 const context=await browser.newContext({viewport:{width:1440,height:1000},colorScheme:'light'});
 const page=await context.newPage(); const errors=[],network=[];
 page.on('pageerror',e=>errors.push(e.message));page.on('request',r=>{if(/^https?:/.test(r.url()))network.push(r.url())});
 const url=pathToFileURL(join(__dirname,'hogkit-dashboard.html')).href;
 await page.goto(url);await page.locator('h1').waitFor();
 assert.equal(await page.locator('h1').textContent(),'Overview');
 assert.equal(await page.locator('.metric').count(),4);
 // Theme modes and persist.
 await page.selectOption('#themePicker','dark');assert.equal(await page.locator('html').getAttribute('data-theme'),'dark');
 await page.selectOption('#themePicker','auto');await page.emulateMedia({colorScheme:'dark'});await page.waitForFunction(()=>document.documentElement.dataset.theme==='dark');assert.equal(await page.locator('html').getAttribute('data-theme'),'dark');
 await page.emulateMedia({colorScheme:'light'});await page.waitForFunction(()=>document.documentElement.dataset.theme==='light');assert.equal(await page.locator('html').getAttribute('data-theme'),'light');
 // Date range.
 await page.selectOption('#periodSelect','30');assert.equal(await page.locator('.metric .value').first().textContent(),'24,851');
 // Widget dialog: hide chart and reorder sources.
 await page.click('#customize');await page.locator('#widgetDialog').waitFor({state:'visible'});
 await page.uncheck('#widget-activity');await page.click('#up-sources');await page.click('#saveWidgets');
 assert.equal(await page.locator('[data-chart=activity]').count(),0);
 await page.reload();assert.equal(await page.locator('[data-chart=activity]').count(),0);assert.equal(await page.locator('#periodSelect').inputValue(),'30');
 await page.click('#customize');await page.click('#resetWidgets');await page.click('#saveWidgets');assert.equal(await page.locator('[data-chart=activity]').count(),1);
 // Product search, filter and workspace navigation.
 await page.click('[data-page=products]');await page.fill('#productSearch','heatmap');assert.equal(await page.locator('.product-row').count(),1);
 await page.fill('#productSearch','');await page.selectOption('#productFilter','enabled');assert.equal(await page.locator('.product-row').count(),1);
 await page.click('[data-go=web]');assert.equal(await page.locator('h1').textContent(),'Web Analytics');
 await page.click('[data-tab=audience]');assert.equal(await page.locator('h2').first().textContent(),'Devices');
 await page.click('[data-tab=configuration]');await page.uncheck('[data-pref=vitals]');
 await page.click('[data-page=products]');await page.selectOption('#productFilter','all');await page.uncheck('[data-enable-web]');
 assert.equal(await page.locator('#productPicker').isDisabled(),true);
 await page.click('[data-page=overview]');assert.equal(await page.locator('.empty h2').textContent(),'No products enabled');
 await page.click('[data-page=products]');await page.check('[data-enable-web]');
 await page.selectOption('#productPicker','web');assert.equal(await page.locator('h1').textContent(),'Web Analytics');
 await page.click('[data-page=settings]');await page.click('#toggleConnection');await page.click('[data-page=overview]');assert.equal(await page.locator('.empty h2').textContent(),'Connect a PostHog project');
 await page.click('[data-page=settings]');await page.click('#toggleConnection');await page.click('[data-page=diagnostics]');assert.equal(await page.locator('h1').textContent(),'Diagnostics');
 await page.click('[data-page=overview]');await page.setViewportSize({width:390,height:844});await page.waitForTimeout(100);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
 await page.click('[data-page=products]');assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
 await page.click('[data-page=settings]');assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
 await page.click('[data-page=overview]');await page.click('#customize');assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);await page.keyboard.press('Escape');
 assert.equal(await page.locator('#widgetDialog').evaluate(el=>el.open),false);
 assert.deepEqual(errors,[]);assert.deepEqual(network,[]);
 console.log('PASS: navigation, theme modes, date range, widget customization/persistence, module filtering/toggle, workspace tabs, simulated connection, 390px responsive layout, Escape dismissal, no JS errors or network requests');
 await browser.close();
})().catch(err=>{console.error(err);process.exit(1)});
